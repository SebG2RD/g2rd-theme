<?php
/**
 * MCP FluentCart — écriture réversible et non financière sur les commandes.
 *
 * Seule opération : une note interne dans l'historique d'activité de la commande
 * (table fct_activity, via l'assistant fluent_cart_add_log du plugin). La colonne
 * `note` de la commande n'est pas touchée : elle porte le message saisi par le
 * client au paiement et alimente le code court {{order.note}} des e-mails.
 *
 * @package    G2RD
 * @since      1.45.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Write access to FluentCart orders, limited to internal notes.
 */
class McpFluentCartWrite {

	/** Nom de l'outil. */
	private const ADD_NOTE = 'g2rd_add-fluentcart-order-note';

	/** Longueur maximale d'une note, en caractères. */
	private const MAX_NOTE_LENGTH = 2000;

	/** @return bool True si FluentCart expose ce qui est utilisé ici. */
	public static function is_available(): bool {
		return \class_exists( '\FluentCart\App\Models\Order' )
			&& \class_exists( '\FluentCart\App\Services\Permission\PermissionManager' )
			&& \function_exists( 'fluent_cart_add_log' );
	}

	/** @return array<string, array<string, mixed>> Définitions d'outils, indexées par nom. */
	public static function tools(): array {
		return [
			self::ADD_NOTE => [
				'name'           => self::ADD_NOTE,
				'description'    => 'Adds an internal note to the activity log of a FluentCart order. Staff only: nothing is sent to the customer, and no status, amount or payment changes. Plain text. Requires administrator email confirmation.',
				'required_scope' => 'editor',
				'wp_capability'  => 'manage_options',
				'inputSchema'    => [
					'type'                 => 'object',
					'properties'           => [
						'order_id' => [
							'type'        => 'integer',
							'description' => 'FluentCart order ID, as returned by g2rd_list-orders.',
							'minimum'     => 1,
						],
						'note'     => [
							'type'        => 'string',
							'description' => 'Plain text, no HTML.',
							'minLength'   => 1,
							'maxLength'   => self::MAX_NOTE_LENGTH,
						],
					],
					'required'             => [ 'order_id', 'note' ],
					'additionalProperties' => false,
				],
			],
		];
	}

	/**
	 * @param string               $tool Nom de l'outil.
	 * @param array<string, mixed> $args order_id, note.
	 * @return string Message d'erreur, chaîne vide si tout est valide.
	 */
	public static function validate( string $tool, array $args ): string {
		if ( self::ADD_NOTE !== $tool ) {
			return 'Unknown tool.';
		}
		if ( ! self::is_available() ) {
			return 'FluentCart is not active on this site, or its version is not supported.';
		}
		if ( [] !== \array_diff( \array_keys( $args ), [ 'order_id', 'note' ] ) ) {
			return 'Unknown argument. Allowed: order_id, note.';
		}

		$id = $args['order_id'] ?? null;
		if ( ! \is_int( $id ) || $id < 1 ) {
			return 'order_id must be a positive integer.';
		}

		$note = $args['note'] ?? null;
		if ( ! \is_string( $note ) || '' === \trim( $note ) ) {
			return 'note must be a non-empty string.';
		}
		if ( \mb_strlen( $note ) > self::MAX_NOTE_LENGTH ) {
			return 'note must not exceed ' . self::MAX_NOTE_LENGTH . ' characters.';
		}
		// Ce que l'administrateur approuve doit être exactement ce qui sera écrit.
		if ( \sanitize_textarea_field( $note ) !== \trim( \str_replace( "\r\n", "\n", $note ) ) ) {
			return 'note must be plain text: no HTML, no "<", no percent-encoded sequences.';
		}

		try {
			$exists = (int) \FluentCart\App\Models\Order::where( 'id', $id )->count() > 0;
		} catch ( \Throwable $e ) {
			return 'FluentCart could not be read. Check that the plugin is up to date.';
		}

		return $exists ? '' : 'Order not found.';
	}

	/**
	 * @param string               $tool Nom de l'outil.
	 * @param array<string, mixed> $args order_id, note.
	 * @return string Récapitulatif en texte brut pour la page de confirmation.
	 */
	public static function describe( string $tool, array $args ): string {
		if ( self::ADD_NOTE !== $tool || ! \is_int( $args['order_id'] ?? null ) || ! \is_string( $args['note'] ?? null ) ) {
			return \__( 'Opération FluentCart non reconnue.', 'g2rd' );
		}

		return \sprintf(
			/* translators: 1: numéro de commande, 2: texte de la note. */
			\__( "Ajouter une note interne à la commande FluentCart n° %1\$d (visible par l'équipe seulement, aucun e-mail au client) :\n%2\$s", 'g2rd' ),
			$args['order_id'],
			\trim( $args['note'] )
		);
	}

	/**
	 * S'exécute sous l'identité du propriétaire du jeton.
	 *
	 * @param string               $tool Nom de l'outil.
	 * @param array<string, mixed> $args order_id, note.
	 * @return array{ok: bool, summary: string, error: string}
	 */
	public static function execute( string $tool, array $args ): array {
		try {
			if ( ! \current_user_can( 'manage_options' )
				|| ! self::is_available()
				|| ! \FluentCart\App\Services\Permission\PermissionManager::hasPermission( 'orders/manage' ) ) {
				return self::failure( \__( 'Droits insuffisants, ou FluentCart indisponible.', 'g2rd' ) );
			}

			$error = self::validate( $tool, $args );
			if ( '' !== $error ) {
				return self::failure( $error );
			}

			$log = \fluent_cart_add_log(
				\__( 'Note ajoutée par un assistant IA', 'g2rd' ),
				\sanitize_textarea_field( $args['note'] ),
				'info',
				[
					'module_name' => 'order',
					'module_id'   => $args['order_id'],
					'module_type' => \FluentCart\App\Models\Order::class,
					'log_type'    => 'activity',
				]
			);
			if ( ! \is_object( $log ) || empty( $log->id ) ) {
				return self::failure( \__( "FluentCart n'a pas enregistré la note.", 'g2rd' ) );
			}

			return [
				'ok'      => true,
				'summary' => \sprintf(
					/* translators: %d: numéro de commande. */
					\__( 'Note interne ajoutée à la commande FluentCart n° %d.', 'g2rd' ),
					$args['order_id']
				),
				'error'   => '',
			];
		} catch ( \Throwable $e ) {
			return self::failure( \__( "La note n'a pas pu être ajoutée. Vérifiez que FluentCart est à jour.", 'g2rd' ) );
		}
	}

	/** @return array{ok: false, summary: string, error: string} */
	private static function failure( string $message ): array {
		return [
			'ok'      => false,
			'summary' => '',
			'error'   => $message,
		];
	}
}
