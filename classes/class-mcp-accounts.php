<?php
/**
 * MCP — écritures sur les comptes et les événements WP-Cron, sous confirmation renforcée.
 *
 * Bornes : jamais le propriétaire du jeton ni un compte ayant plus de droits qu'un Éditeur,
 * rôles attribuables limités aux droits de l'Éditeur, ni mot de passe ni e-mail modifiables,
 * aucune définition de rôle, aucun événement WP-Cron créé.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * User and WP-Cron write tools.
 */
class McpAccounts {

	/** Événements jamais supprimés : mises à jour et entretien du cœur, du thème et des files. */
	private const KEPT_HOOKS = '/^(wp_|g2rd_|action_scheduler|recovery_mode|delete_expired_transients|publish_future_post|do_pings|upgrader_scheduled_cleanup|importer_scheduled_cleanup)/';

	/** @return array<string, array<string, mixed>> */
	public static function tools(): array {
		$id     = [ 'type' => 'integer', 'minimum' => 1 ];
		$string = [ 'type' => 'string' ];
		$event  = [ 'hook' => $string, 'next_run' => [ 'type' => 'string', 'description' => 'As returned by g2rd_get-cron-jobs.' ] ];

		return McpRestBridge::named( [
			'g2rd_create-user'       => McpRestBridge::define( 'Creates an account with at most Editor capabilities; the person receives the link to set a password (requires password confirmation).', 'editor', 'create_users', [ 'username' => $string, 'email' => $string, 'role' => $string, 'display_name' => $string ], [ 'username', 'email', 'role' ] ),
			'g2rd_update-user'       => McpRestBridge::define( 'Changes the displayed name or role of an account. Never e-mail or password (requires password confirmation).', 'editor', 'edit_users', [ 'user_id' => $id, 'expected_login' => $string, 'role' => $string, 'display_name' => $string ], [ 'user_id', 'expected_login' ] ),
			'g2rd_delete-user'       => McpRestBridge::define( 'Deletes an account and gives its content to "reassign_to" (requires password confirmation).', 'editor', 'delete_users', [ 'user_id' => $id, 'expected_login' => $string, 'reassign_to' => $id ], [ 'user_id', 'expected_login', 'reassign_to' ] ),
			'g2rd_run-cron-event'    => McpRestBridge::define( 'Runs an existing WP-Cron event now (requires password confirmation).', 'editor', 'manage_options', $event, [ 'hook', 'next_run' ] ),
			'g2rd_delete-cron-event' => McpRestBridge::define( 'Removes an existing WP-Cron event added by a plugin (requires password confirmation).', 'editor', 'manage_options', $event, [ 'hook', 'next_run' ] ),
		] );
	}

	/** @return bool Fonctions du cœur de WordPress. */
	public static function is_available(): bool {
		return true;
	}

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return string Message d'erreur, vide si la demande peut être mise en file.
	 */
	public static function validate( string $name, array $args ): string {
		if ( \str_ends_with( $name, '-cron-event' ) ) {
			return self::cron_error( $name, $args );
		}

		$role = (string) ( $args['role'] ?? '' );
		if ( '' !== $role && ! self::is_assignable_role( $role ) ) {
			return 'This role cannot be assigned here.';
		}
		if ( 'g2rd_create-user' === $name ) {
			return '' === \sanitize_user( (string) ( $args['username'] ?? '' ), true ) || ! \is_email( (string) ( $args['email'] ?? '' ) ) ? 'Provide a valid "username" and "email".' : '';
		}

		$error = self::target_error( \absint( $args['user_id'] ?? 0 ), (string) ( $args['expected_login'] ?? '' ) );
		if ( '' !== $error ) {
			return $error;
		}
		if ( 'g2rd_delete-user' === $name ) {
			$heir = \absint( $args['reassign_to'] ?? 0 );
			return $heir === \absint( $args['user_id'] ) || ! \get_userdata( $heir ) ? '"reassign_to" must be another existing account.' : '';
		}

		return '' === $role && ! isset( $args['display_name'] ) ? 'Nothing to change.' : '';
	}

	/**
	 * Exécute une écriture confirmée, sous le compte déjà positionné par la file.
	 *
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return array{ok: bool, error: string}
	 */
	public static function execute( string $name, array $args ): array {
		$error = self::validate( $name, $args );
		if ( '' !== $error ) {
			return [ 'ok' => false, 'error' => $error ];
		}

		$user_id = \absint( $args['user_id'] ?? 0 );
		$body    = [];
		if ( isset( $args['role'] ) ) {
			$body['roles'] = [ (string) $args['role'] ];
		}
		if ( isset( $args['display_name'] ) ) {
			$body['name'] = \sanitize_text_field( (string) $args['display_name'] );
		}

		switch ( $name ) {
			case 'g2rd_create-user':
				$result = McpRestBridge::call(
					'POST',
					'/wp/v2/users',
					[
						'username' => \sanitize_user( (string) $args['username'], true ),
						'email'    => (string) $args['email'],
						'password' => \wp_generate_password( 32 ),
					] + $body
				);
				if ( $result['ok'] ) {
					\wp_new_user_notification( (int) $result['data']['id'], null, 'user' );
				}
				break;
			case 'g2rd_update-user':
				$result = McpRestBridge::call( 'POST', '/wp/v2/users/' . $user_id, $body );
				break;
			case 'g2rd_delete-user':
				$result = McpRestBridge::call( 'DELETE', '/wp/v2/users/' . $user_id, [ 'force' => true, 'reassign' => \absint( $args['reassign_to'] ) ] );
				break;
			default:
				return self::change_cron( $name, $args );
		}

		return [ 'ok' => $result['ok'], 'error' => $result['error'] ];
	}

	/**
	 * @param string               $name Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return string Récapitulatif pour l'e-mail et la page de confirmation, comptes nommés.
	 */
	public static function describe( string $name, array $args ): string {
		$lines = [ McpSiteEditor::describe( $name, $args ) ];
		foreach ( [ 'user_id' => 'Compte visé', 'reassign_to' => 'Contenus donnés à' ] as $key => $label ) {
			$user = empty( $args[ $key ] ) ? false : \get_userdata( \absint( $args[ $key ] ) );
			if ( $user ) {
				$lines[] = $label . ' : ' . $user->user_login . ' (' . \implode( ', ', (array) $user->roles ) . ')';
			}
		}

		return \implode( "\n", $lines );
	}

	/**
	 * @param string $slug Rôle.
	 * @return bool True si ce rôle n'accorde rien de plus que le rôle Éditeur.
	 */
	public static function is_assignable_role( string $slug ): bool {
		$role   = \get_role( $slug );
		$editor = \get_role( 'editor' );

		return 'administrator' !== $slug && $role && $editor
			&& [] === \array_diff_key( \array_filter( $role->capabilities ), \array_filter( $editor->capabilities ) );
	}

	/** @return string Pourquoi ce compte ne peut pas être modifié, vide sinon. */
	private static function target_error( int $user_id, string $expected_login ): string {
		$user = \get_userdata( $user_id );
		if ( ! $user || $user->user_login !== $expected_login ) {
			return 'No account matches "user_id" and "expected_login".';
		}
		if ( \get_current_user_id() === $user_id ) {
			return 'The owner of the token cannot be changed.';
		}
		$editor = \get_role( 'editor' );
		$held   = \array_diff_key( \array_filter( (array) $user->allcaps ), \array_filter( (array) ( $editor->capabilities ?? [] ) ), \array_flip( (array) $user->roles ) );

		return [] === $held && ! \is_super_admin( $user_id ) ? '' : 'This account has more than Editor capabilities.';
	}

	/**
	 * @param array<string, mixed> $args Arguments.
	 * @return array{timestamp: int, events: array<int, array<string, mixed>>}
	 */
	private static function events( array $args ): array {
		$timestamp = (int) \strtotime( (string) ( $args['next_run'] ?? '' ) . ' UTC' );
		$cron      = \_get_cron_array();

		return [
			'timestamp' => $timestamp,
			'events'    => \array_values( (array) ( $cron[ $timestamp ][ (string) ( $args['hook'] ?? '' ) ] ?? [] ) ),
		];
	}

	/** @return string */
	private static function cron_error( string $name, array $args ): string {
		$hook = (string) ( $args['hook'] ?? '' );
		if ( \str_starts_with( $hook, 'g2rd_' ) || ( 'g2rd_delete-cron-event' === $name && 1 === \preg_match( self::KEPT_HOOKS, $hook ) ) ) {
			return 'This event is protected.';
		}

		return [] === self::events( $args )['events'] ? 'No such event: read g2rd_get-cron-jobs again.' : '';
	}

	/** @return array{ok: bool, error: string} */
	private static function change_cron( string $name, array $args ): array {
		$found = self::events( $args );
		$hook  = (string) $args['hook'];
		foreach ( $found['events'] as $event ) {
			if ( 'g2rd_run-cron-event' === $name ) {
				// Un événement ponctuel est retiré avant : WP-Cron ne doit pas le rejouer.
				if ( empty( $event['schedule'] ) ) {
					\wp_unschedule_event( $found['timestamp'], $hook, (array) $event['args'] );
				}
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- événement existant.
				\do_action_ref_array( $hook, (array) $event['args'] );
			} elseif ( false === \wp_unschedule_event( $found['timestamp'], $hook, (array) $event['args'] ) ) {
				return [ 'ok' => false, 'error' => 'The event could not be removed.' ];
			}
		}

		return [ 'ok' => true, 'error' => '' ];
	}
}
