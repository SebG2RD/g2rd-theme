<?php
/**
 * Proxy API : identifiants non publiés aux visiteurs, redirections refusées.
 *
 * @package G2RD\Tests
 */

declare(strict_types=1);

namespace G2RD\Tests;

use G2RD\ApiConnector;
use PHPUnit\Framework\TestCase;
use WP_Error;
use WP_Post;
use WP_REST_Request;

final class ApiConnectorTest extends TestCase {

	protected function setUp(): void {
		global $g2rd_user_can, $g2rd_parsed_blocks, $g2rd_localized, $g2rd_post_store;

		$g2rd_user_can      = true;
		$g2rd_localized     = [];
		$g2rd_post_store    = [ 0 => new WP_Post() ];
		$g2rd_parsed_blocks = [
			[
				'blockName'   => 'g2rd/block-api',
				'attrs'       => [
					'blockId'       => 'a1',
					'connectorType' => 'server',
					'apiHeaders'    => [ [ 'key' => 'Authorization', 'value' => 'Bearer SECRET' ] ],
					'apiBody'       => 'BODY',
				],
				'innerBlocks' => [],
			],
		];
	}

	protected function tearDown(): void {
		global $g2rd_user_can, $g2rd_parsed_blocks, $g2rd_post_store;

		$g2rd_user_can      = true;
		$g2rd_parsed_blocks = [];
		$g2rd_post_store    = [];
	}

	public function test_visitor_never_receives_server_credentials(): void {
		global $g2rd_user_can, $g2rd_localized;
		$g2rd_user_can = false;

		( new ApiConnector() )->localizeViewScript();

		self::assertSame( [], $g2rd_localized['g2rdApiData']['credentials'] );
		self::assertStringNotContainsString( 'SECRET', json_encode( $g2rd_localized ) );
	}

	public function test_user_allowed_on_proxy_still_receives_credentials(): void {
		global $g2rd_localized;

		( new ApiConnector() )->localizeViewScript();

		self::assertSame( 'BODY', $g2rd_localized['g2rdApiData']['credentials']['a1']['apiBody'] );
	}

	public function test_proxy_does_not_follow_redirects(): void {
		global $g2rd_remote_request_args, $g2rd_remote_response;
		$g2rd_remote_response = [ 'response' => [ 'code' => 302 ], 'body' => '' ];

		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'url', 'https://93.184.216.34/' );
		$request->set_param( 'method', 'GET' );

		$result = ( new ApiConnector() )->handleProxyRequest( $request );

		self::assertSame( 0, $g2rd_remote_request_args['redirection'] );
		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'proxy_redirect_refused', $result->get_error_code() );
	}
}
