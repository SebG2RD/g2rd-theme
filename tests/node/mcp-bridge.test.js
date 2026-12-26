/**
 * Le bridge MCP n'envoie jamais le jeton en clair sur le réseau.
 */
'use strict';

const { test } = require( 'node:test' );
const assert = require( 'node:assert' );
const { spawnSync } = require( 'node:child_process' );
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
	for ( const url of [ 'http://example.com/mcp', 'http://localhost.example.com/mcp', 'ftp://example.com/mcp' ] ) {
		assert.strictEqual( start( url ), 1, url );
	}
} );

test( 'accepte HTTPS et le HTTP de développement local', () => {
	for ( const url of [ 'https://example.com/mcp', 'http://localhost:8080/mcp', 'http://127.0.0.1/mcp', 'http://[::1]/mcp', 'http://site.local/mcp', 'http://site.test/mcp' ] ) {
		assert.strictEqual( start( url ), 0, url );
	}
} );
