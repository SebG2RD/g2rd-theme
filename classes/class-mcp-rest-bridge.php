<?php
/**
 * MCP — appels à l'API REST interne sous le compte du propriétaire d'un jeton, et briques
 * communes aux outils qui passent par elle.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Internal REST calls and tool definition helpers.
 */
class McpRestBridge {

	/**
	 * @param string               $method Verbe HTTP.
	 * @param string               $route  Route interne, vide si la demande est mal formée.
	 * @param array<string, mixed> $params Paramètres.
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	public static function call( string $method, string $route, array $params = [] ): array {
		if ( '' === $route ) {
			return self::failure( 'Invalid type or identifier.' );
		}

		$request = new \WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$response = \rest_do_request( $request );

		if ( $response->is_error() ) {
			// Pas as_error() : des extensions renvoient une erreur sans code.
			$body = $response->get_data();

			return self::failure( \is_array( $body ) && \is_string( $body['message'] ?? null ) ? $body['message'] : 'The request could not be completed.' );
		}

		return self::success( \rest_get_server()->response_to_data( $response, false ) );
	}

	/**
	 * Exécute une lecture sous le compte du propriétaire du jeton, capacité vérifiée.
	 *
	 * @param int      $user_id    Propriétaire.
	 * @param string   $capability Capacité exigée par l'outil.
	 * @param callable $read       Lecture, renvoie un résultat success() ou failure().
	 * @return array{ok: bool, data: mixed, error: string}
	 */
	public static function as_user( int $user_id, string $capability, callable $read ): array {
		$previous = \get_current_user_id();
		\wp_set_current_user( $user_id );

		try {
			return \current_user_can( $capability ) ? $read() : self::failure( 'Insufficient capability.' );
		} finally {
			\wp_set_current_user( $previous );
		}
	}

	/** @return array{ok: bool, data: mixed, error: string} */
	public static function success( mixed $data ): array {
		return [
			'ok'    => true,
			'data'  => $data,
			'error' => '',
		];
	}

	/** @return array{ok: bool, data: mixed, error: string} */
	public static function failure( string $error ): array {
		return [
			'ok'    => false,
			'data'  => null,
			'error' => $error,
		];
	}

	/**
	 * @param string               $description Description.
	 * @param string               $scope       Portée.
	 * @param string               $capability  Capacité WordPress.
	 * @param array<string, mixed> $properties  Propriétés du schéma.
	 * @param array<int, string>   $required    Propriétés obligatoires.
	 * @return array<string, mixed> Définition d'outil, sans son nom.
	 */
	public static function define( string $description, string $scope, string $capability, array $properties, array $required = [] ): array {
		return [
			'description'    => $description,
			'required_scope' => $scope,
			'wp_capability'  => $capability,
			'inputSchema'    => [
				'type'       => 'object',
				'properties' => [] === $properties ? new \stdClass() : $properties,
				'required'   => $required,
			],
		];
	}

	/**
	 * @param array<string, array<string, mixed>> $tools Définitions par nom.
	 * @return array<string, array<string, mixed>> Les mêmes, avec leur nom.
	 */
	public static function named( array $tools ): array {
		foreach ( $tools as $name => $tool ) {
			$tools[ $name ] = [ 'name' => $name ] + $tool;
		}

		return $tools;
	}

	/**
	 * @param array<int, string> $values Valeurs.
	 * @return array<string, mixed> Propriété de schéma.
	 */
	public static function enum( array $values ): array {
		return [
			'type' => 'string',
			'enum' => $values,
		];
	}
}
