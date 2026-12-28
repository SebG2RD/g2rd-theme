<?php
/**
 * MCP WooCommerce — écriture réversible et non financière sur les commandes.
 *
 * Seule opération : ajouter une note PRIVÉE. Jamais de note client (elle envoie un
 * e-mail), ni statut, remboursement, montant ou stock. Passe par l'API CRUD de
 * WooCommerce, compatible HPOS.
 *
 * @package    G2RD
 * @since      1.45.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Write access to WooCommerce orders, limited to private notes.
 */
class McpWooOrderWrite {

	private const ADD_NOTE = 'g2rd_add-woo-order-note';

	/** Longueur maximale d'une note, en caractères : elle doit rester relisible à la confirmation. */
	private const MAX_NOTE_LENGTH = 1000;

	/** @return bool True si WooCommerce expose ce qui est utilisé ici. */
	public static function is_available(): bool {
		return \class_exists( 'WC_Order' ) && \function_exists( 'wc_get_order' ) && \function_exists( 'wc_get_order_statuses' );
	}

	/** @return array<string, array<string, mixed>> Outils indexés par nom. */
	public static function tools(): array {
		return [
			self::ADD_NOTE => [
				'name'           => self::ADD_NOTE,
				'description'    => 'Adds a PRIVATE note to a WooCommerce order. The customer never sees it and no e-mail is sent. It does not change the order status, amounts or stock. Plain text only. Requires administrator email confirmation.',
				'required_scope' => 'editor',
				'wp_capability'  => 'manage_options',
				'inputSchema'    => [
					'type'                 => 'object',
					'properties'           => [
						'order_id' => [
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'WooCommerce order ID (the "id" field of g2rd_list-woo-orders).',
						],
						'note'     => [
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => self::MAX_NOTE_LENGTH,
							'description' => 'Plain text note, no HTML. Visible to shop staff only.',
						],
					],
					'required'             => [ 'order_id', 'note' ],
					'additionalProperties' => false,
				],
			],
		];
	}

	/**
	 * Appelée avant la mise en file, puis de nouveau à l'exécution.
	 *
	 * @param string               $tool Nom de l'outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return string Message d'erreur, ou chaîne vide si tout est valide.
	 */
	public static function validate( string $tool, array $args ): string {
		if ( self::ADD_NOTE !== $tool ) {
			return 'Unknown tool.';
		}
		if ( \array_diff_key( $args, \array_flip( [ 'order_id', 'note' ] ) ) ) {
			return 'Only order_id and note are accepted.';
		}
		if ( ! \is_int( $args['order_id'] ?? null ) || $args['order_id'] < 1 ) {
			return 'order_id must be a positive integer.';
		}
		if ( ! \is_string( $args['note'] ?? null ) ) {
			return 'note must be a string.';
		}

		$note = self::note( $args );
		// Refus plutôt que nettoyage : le texte approuvé est exactement le texte enregistré.
		if ( '' === $note ) {
			return 'note must not be empty.';
		}
		// preg_match renvoie false sur un UTF-8 invalide : refusé aussi. Les caractères de
		// direction (bidi) pourraient maquiller le texte affiché à l'administrateur.
		if ( 0 !== \preg_match( '/[^\P{Cc}\n\t]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $note ) ) {
			return 'note must be valid UTF-8 text without control characters.';
		}
		if ( \mb_strlen( $note, 'UTF-8' ) > self::MAX_NOTE_LENGTH ) {
			return 'note must not exceed ' . self::MAX_NOTE_LENGTH . ' characters.';
		}
		if ( \wp_strip_all_tags( $note ) !== $note ) {
			return 'note must be plain text, without HTML.';
		}
		if ( ! self::is_available() ) {
			return 'WooCommerce is not active on this site, or its version is not supported.';
		}

		try {
			return self::order( $args['order_id'] ) ? '' : 'Order not found.';
		} catch ( \Throwable $e ) {
			return 'WooCommerce could not be read. Check that the plugin is up to date.';
		}
	}

	/**
	 * Récapitulatif en texte brut pour la page de confirmation (à échapper à l'affichage).
	 *
	 * @param string               $tool Nom de l'outil.
	 * @param array<string, mixed> $args Arguments.
	 */
	public static function describe( string $tool, array $args ): string {
		$error = self::validate( $tool, $args );
		if ( '' !== $error ) {
			return $error;
		}

		try {
			$number = (string) self::order( $args['order_id'] )->get_order_number();
		} catch ( \Throwable $e ) {
			$number = '#' . $args['order_id'];
		}

		return \sprintf(
			/* translators: 1: order number, 2: note text. */
			\__( 'Ajouter une note privée (invisible du client, aucun e-mail envoyé) à la commande n° %1$s : « %2$s »', 'g2rd' ),
			$number,
			self::note( $args )
		);
	}

	/**
	 * Exécute l'opération, avec l'utilisateur propriétaire du token déjà courant.
	 *
	 * @param string               $tool Nom de l'outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return array{ok: bool, summary: string, error: string}
	 */
	public static function execute( string $tool, array $args ): array {
		try {
			// Même capacité que l'ajout d'une note dans l'administration WooCommerce.
			if ( ! \current_user_can( 'edit_shop_orders' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- capacité WooCommerce.
				return self::result( '', 'You are not allowed to edit orders.' );
			}

			$error = self::validate( $tool, $args );
			if ( '' !== $error ) {
				return self::result( '', $error );
			}

			$order = self::order( $args['order_id'] );
			// wp_insert_comment() retire un niveau d'échappement ; 0 = note privée.
			$note_id = (int) $order->add_order_note( \wp_slash( self::note( $args ) ), 0, true );
			if ( $note_id < 1 ) {
				return self::result( '', 'WooCommerce did not save the note.' );
			}

			return self::result(
				\sprintf(
					/* translators: 1: note ID, 2: order number. */
					\__( 'Note privée n° %1$d ajoutée à la commande n° %2$s.', 'g2rd' ),
					$note_id,
					(string) $order->get_order_number()
				)
			);
		} catch ( \Throwable $e ) {
			return self::result( '', 'WooCommerce could not add the note.' );
		}
	}

	// ── Aides privées ─────────────────────────────────────────────────────────

	/**
	 * @param int $id Identifiant.
	 * @return \WC_Order|null Commande modifiable : ni remboursement, ni corbeille, ni brouillon de paiement.
	 */
	private static function order( int $id ): ?\WC_Order {
		$order = \wc_get_order( $id );
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || 'checkout-draft' === $order->get_status() ) {
			return null;
		}

		return \array_key_exists( 'wc-' . $order->get_status(), \wc_get_order_statuses() ) ? $order : null;
	}

	/** @param array<string, mixed> $args note (chaîne). */
	private static function note( array $args ): string {
		return \trim( \str_replace( [ "\r\n", "\r" ], "\n", $args['note'] ) );
	}

	/** @return array{ok: bool, summary: string, error: string} */
	private static function result( string $summary, string $error = '' ): array {
		return [
			'ok'      => '' === $error,
			'summary' => $summary,
			'error'   => $error,
		];
	}
}
