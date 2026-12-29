<?php
/**
 * SDK MCP G2RD — enregistrement d'un outil métier par un thème enfant ou une extension.
 *
 * Le thème parent garde l'authentification, les permissions (« ext.<nom> »), les confirmations et
 * le journal. L'appelant ne déclare que sa fonctionnalité : une écriture passe toujours par la
 * confirmation de l'administrateur, et l'exécution se fait sous le compte du propriétaire du jeton.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Standard, secure-by-default way to add an MCP tool.
 */
class McpSdk {

	/**
	 * @param string               $name Nom unique, « g2rd_ » suivi de minuscules, chiffres ou tirets (64 au plus).
	 * @param array<string, mixed> $tool {
	 *     description : string, obligatoire.
	 *     writes      : bool, obligatoire ; true met l'appel en file de confirmation.
	 *     execute     : callable( array $args, int $user_id ): mixed, obligatoire ; WP_Error en cas d'échec.
	 *     properties  : propriétés du schéma JSON des arguments.
	 *     required    : arguments obligatoires.
	 *     capability  : capacité WordPress exigée (manage_options par défaut).
	 *     risk        : 1 à 4 pour une écriture (1 par défaut).
	 * }
	 * @return bool False si la déclaration est invalide : l'outil n'est alors pas enregistré.
	 */
	public static function register( string $name, array $tool ): bool {
		$valid = 1 === \preg_match( '/^g2rd_[a-z0-9-]{1,59}$/', $name )
			&& '' !== \trim( (string) ( $tool['description'] ?? '' ) )
			&& \is_bool( $tool['writes'] ?? null )
			&& \is_callable( $tool['execute'] ?? null );

		if ( ! $valid ) {
			\_doing_it_wrong( __METHOD__, \esc_html( 'Invalid MCP tool declaration: ' . $name ), '1.47.0' );

			return false;
		}

		$writes     = $tool['writes'];
		$capability = (string) ( $tool['capability'] ?? 'manage_options' );
		$execute    = $tool['execute'];
		$entry      = [ 'name' => $name ] + McpRestBridge::define(
			(string) $tool['description'],
			$writes ? 'editor' : 'read_only',
			$capability,
			(array) ( $tool['properties'] ?? [] ),
			(array) ( $tool['required'] ?? [] )
		);

		$entry['confirm']  = $writes;
		$entry['risk']     = $writes ? \min( 4, \max( 1, (int) ( $tool['risk'] ?? 1 ) ) ) : 0;
		$entry['callback'] = static fn( array $args, array $gate ): array => self::run( $execute, $args, (int) ( $gate['user_id'] ?? 0 ), $capability );

		\add_filter( 'g2rd_mcp_abilities', static fn( array $registry ): array => $registry + [ $name => $entry ] );

		return true;
	}

	/**
	 * @param callable             $execute    Fonction métier.
	 * @param array<string, mixed> $args       Arguments validés contre le schéma pour une écriture.
	 * @param int                  $user_id    Propriétaire du jeton.
	 * @param string               $capability Capacité exigée.
	 * @return array<string, mixed> Réponse d'outil MCP.
	 */
	private static function run( callable $execute, array $args, int $user_id, string $capability ): array {
		$result = McpRestBridge::as_user(
			$user_id,
			$capability,
			static function () use ( $execute, $args, $user_id ): array {
				try {
					$data = $execute( $args, $user_id );
				} catch ( \Throwable $e ) {
					// Le détail reste hors de la réponse : il peut contenir des chemins ou des requêtes.
					return McpRestBridge::failure( 'The tool failed.' );
				}

				return \is_wp_error( $data ) ? McpRestBridge::failure( $data->get_error_message() ) : McpRestBridge::success( $data );
			}
		);

		$response = [
			'content' => [
				[
					'type' => 'text',
					'text' => $result['ok'] ? (string) \wp_json_encode( $result['data'] ) : $result['error'],
				],
			],
		];

		return $result['ok'] ? $response : $response + [ 'isError' => true ];
	}
}
