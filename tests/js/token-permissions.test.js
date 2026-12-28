/**
 * Toute permission annoncée par McpAuthorization doit avoir sa case à cocher :
 * une ressource ou une action oubliée dans TokenPermissions la masquerait sans erreur.
 */
const fs = require( 'fs' );
const path = require( 'path' );
import { groupPermissions } from '../../blocks/g2rd-options-page/src/components/TokenPermissions';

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
