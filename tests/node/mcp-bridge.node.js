/**
 * Le bridge MCP n'envoie jamais le jeton en clair sur le réseau.
 */
'use strict';

const { test } = require( 'node:test' );
const assert = require( 'node:assert' );
const { spawn, spawnSync } = require( 'node:child_process' );
const http = require( 'node:http' );
const path = require( 'node:path' );

const BRIDGE = path.join( __dirname, '../../tools/g2rd-mcp-bridge.js' );

// stdin vide : le bridge accepte la configuration puis se termine sans rien envoyer.
const start = ( url ) =>
	spawnSync( process.execPath, [ BRIDGE ], {
		input: '',
		encoding: 'utf8',
		env: { ...process.env, G2RD_MCP_URL: url, G2RD_MCP_TOKEN: 'jeton-factice' },
	} ).status;

test( 'refuse le HTTP vers un hôte distant', () => {
	for ( const url of [ 'http://example.com/mcp', 'http://localhost.example.com/mcp', 'http://site.local/mcp', 'ftp://example.com/mcp' ] ) {
		assert.strictEqual( start( url ), 1, url );
	}
} );

test( 'accepte HTTPS et le HTTP de développement local', () => {
	for ( const url of [ 'https://example.com/mcp', 'http://localhost:8080/mcp', 'http://127.0.0.1/mcp', 'http://[::1]/mcp', 'http://site.localhost/mcp' ] ) {
		assert.strictEqual( start( url ), 0, url );
	}
} );

test( 'un refus sans identifiant reste rattaché à la requête', async () => {
	// Le serveur refuse le transport avant de lire le contenu : il ne connaît pas l’id.
	const server = http.createServer( ( req, res ) => {
		res.writeHead( 403, { 'Content-Type': 'application/json' } );
		res.end( JSON.stringify( { jsonrpc: '2.0', error: { code: -32001, message: 'HTTPS required' }, id: null } ) );
	} );
	await new Promise( ( done ) => server.listen( 0, '127.0.0.1', done ) );

	const child = spawn( process.execPath, [ BRIDGE ], {
		env: { ...process.env, G2RD_MCP_URL: `http://127.0.0.1:${ server.address().port }/mcp`, G2RD_MCP_TOKEN: 'jeton-factice' },
	} );
	let out = '';
	child.stdout.on( 'data', ( chunk ) => { out += chunk; } );
	child.stdin.end( JSON.stringify( { jsonrpc: '2.0', method: 'tools/list', id: 42 } ) + '\n' );
	await new Promise( ( done ) => child.on( 'close', done ) );
	server.close();

	const reply = JSON.parse( out.trim() );
	assert.strictEqual( reply.id, 42 );
	assert.strictEqual( reply.error.message, 'HTTPS required' );
} );

test( 'une requête annulée ne reçoit pas de réponse', async () => {
	// Le serveur ne répond jamais : sans annulation, le bridge attendrait le délai.
	const server = http.createServer( () => {} );
	await new Promise( ( done ) => server.listen( 0, '127.0.0.1', done ) );

	const child = spawn( process.execPath, [ BRIDGE ], {
		env: { ...process.env, G2RD_MCP_URL: `http://127.0.0.1:${ server.address().port }/mcp`, G2RD_MCP_TOKEN: 'jeton-factice' },
		timeout: 10_000,
	} );
	let out = '';
	child.stdout.on( 'data', ( chunk ) => { out += chunk; } );
	child.stdin.end(
		JSON.stringify( { jsonrpc: '2.0', method: 'tools/list', id: 7 } ) + '\n' +
		JSON.stringify( { jsonrpc: '2.0', method: 'notifications/cancelled', params: { requestId: 7 } } ) + '\n'
	);
	const code = await new Promise( ( done ) => child.on( 'close', done ) );
	server.closeAllConnections();
	server.close();

	assert.strictEqual( code, 0 );
	assert.strictEqual( out, '' );
} );

test( 'la version renvoyée par initialize, et elle seule, est annoncée ensuite', async () => {
	const seen = [];
	const server = http.createServer( ( req, res ) => {
		let data = '';
		req.on( 'data', ( chunk ) => { data += chunk; } );
		req.on( 'end', () => {
			const { id, method } = JSON.parse( data );
			seen.push( [ method, req.headers[ 'mcp-protocol-version' ] ] );
			res.writeHead( 200, { 'Content-Type': 'application/json' } );
			res.end( JSON.stringify( { jsonrpc: '2.0', id, result: { protocolVersion: '2025-11-25' } } ) );
		} );
	} );
	await new Promise( ( done ) => server.listen( 0, '127.0.0.1', done ) );

	const child = spawn( process.execPath, [ BRIDGE ], {
		env: { ...process.env, G2RD_MCP_URL: `http://127.0.0.1:${ server.address().port }/mcp`, G2RD_MCP_TOKEN: 'jeton-factice' },
		timeout: 10_000,
	} );
	child.stdin.write( JSON.stringify( { jsonrpc: '2.0', method: 'initialize', id: 1, params: { protocolVersion: '2025-03-26' } } ) + '\n' );
	// Le client attend la réponse d'initialize avant d'envoyer la suite.
	await new Promise( ( done ) => child.stdout.once( 'data', done ) );
	child.stdin.end( JSON.stringify( { jsonrpc: '2.0', method: 'tools/list', id: 2 } ) + '\n' );
	await new Promise( ( done ) => child.on( 'close', done ) );
	server.close();

	assert.deepStrictEqual( seen, [ [ 'initialize', undefined ], [ 'tools/list', '2025-11-25' ] ] );
} );
