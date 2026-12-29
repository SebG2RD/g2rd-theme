/**
 * Toute permission annoncée par McpAuthorization doit avoir sa case à cocher :
 * une ressource ou une action oubliée dans TokenPermissions la masquerait sans erreur.
 */
const fs = require( 'fs' );
const path = require( 'path' );
import {
	groupPermissions,
	togglePermission,
} from '../../blocks/g2rd-options-page/src/components/TokenPermissions';

// Fourni par WordPress à l'exécution, pas installé : seules les fonctions pures sont testées ici.
jest.mock( '@wordpress/components', () => ( {} ), { virtual: true } );

const php = fs.readFileSync(
	path.join( __dirname, '../../classes/class-mcp-authorization.php' ),
	'utf8'
);
const table = ( name ) =>
	php.match( new RegExp( `const ${ name } = \\[([\\s\\S]*?)\\];` ) )[ 1 ];
const core = [
	...new Set(
		[ ...( table( 'LEGACY' ) + table( 'EXPLICIT' ) ).matchAll( /=>\s*'([^']+)'/g ) ].map(
			( m ) => m[ 1 ]
		)
	),
];

test( 'chaque permission du cœur a une case', () => {
	const rows = groupPermissions( core ).flatMap( ( g ) => g.rows );
	const items = rows.flatMap( ( r ) => r.items );

	expect( items.map( ( i ) => i.id ).sort() ).toEqual( [ ...core ].sort() );
	expect( items.find( ( i ) => i.id === 'wordpress.batch' ).action ).toBe( 'execute' );
} );

test( 'écrire coche lire ; décocher lire retire les écritures de la ligne', () => {
	const read = 'wordpress.posts.read';
	const write = 'wordpress.posts.write';
	const exp = 'wordpress.posts.export';
	const other = 'wordpress.media.write';

	expect( togglePermission( [], write, true, core ) ).toEqual( [ write, read ] );
	expect(
		togglePermission( [ read, write, exp, other ], read, false, core )
	).toEqual( [ exp, other ] );
	expect( togglePermission( [ read, write ], write, false, core ) ).toEqual( [ read ] );
	// Sans lecture sur la ligne (ou sans ressource), rien n'est ajouté.
	expect(
		togglePermission( [], 'wordpress.cron.write', true, core )
	).toEqual( [ 'wordpress.cron.write' ] );
	expect( togglePermission( [], 'wordpress.batch', true, core ) ).toEqual( [ 'wordpress.batch' ] );
} );
