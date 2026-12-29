<?php
/**
 * MCP — historique chiffré des changements réversibles et restauration avec détection de conflit.
 *
 * Couvre les contenus (champs, métadonnées, catégories, étiquettes) et les réglages modifiés par
 * les outils du cœur. Seuls les champs réellement changés sont conservés, 30 jours. Un jeton ne
 * voit que ses propres changements ; une ressource modifiée depuis n'est jamais restaurée.
 *
 * @package    G2RD
 * @since      1.47.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Records and reverts changes made by confirmed MCP writes.
 */
class McpHistory {

	/** Outil => argument qui désigne le contenu ('' : réglage du site). */
	private const RECORDED = [
		'g2rd_update-post'      => 'post_id',
		'g2rd_update-post-meta' => 'post_id',
		'g2rd_update-seo-data'  => 'post_id',
		'g2rd_update-media'     => 'media_id',
		'g2rd_update-option'    => '',
	];

	private const POST_FIELDS = [ 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_date', 'post_date_gmt' ];

	private const TAXONOMIES = [ 'category', 'post_tag' ];

	/** Métadonnées tenues par WordPress, sans intérêt à restaurer. */
	private const IGNORED_META = [ '_edit_lock', '_edit_last', '_encloseme', '_pingme', '_wp_old_slug', '_wp_old_date' ];

	/** Au-delà, le changement n'est pas conservé. */
	private const MAX_BYTES = 2097152;

	/** Conservation, en secondes. */
	private const RETENTION = 2592000;

	private const TABLE_SUFFIX = 'g2rd_mcp_changes';

	/** @param McpEncryption $crypto Chiffrement des valeurs conservées. */
	public function __construct( private McpEncryption $crypto ) {}

	/**
	 * État d'une ressource avant ou après une écriture.
	 *
	 * @param string               $tool Outil.
	 * @param array<string, mixed> $args Arguments.
	 * @return array{0: int, 1: array<string, mixed>}|null Identifiant et champs ; null si non suivi.
	 */
	public function capture( string $tool, array $args ): ?array {
		if ( ! isset( self::RECORDED[ $tool ] ) ) {
			return null;
		}

		if ( '' === self::RECORDED[ $tool ] ) {
			$key = (string) ( $args['option_key'] ?? '' );

			return '' === $key ? null : [ 0, [ "option:{$key}" => \get_option( $key, null ) ] ];
		}

		$id = \absint( $args[ self::RECORDED[ $tool ] ] ?? 0 );

		return $id > 0 && null !== \get_post( $id ) ? [ $id, $this->post_state( $id ) ] : null;
	}

	/**
	 * Conserve ce qui a changé entre deux états. Ne fait jamais échouer l'écriture.
	 *
	 * @param array{0: int, 1: array<string, mixed>}                  $before Avant.
	 * @param array{0: int, 1: array<string, mixed>}                  $after  Après.
	 * @param array{user_id: int, token_id: int, operation_id: string} $actor  Demandeur.
	 * @param string                                                  $tool   Outil.
	 */
	public function record( array $before, array $after, array $actor, string $tool ): void {
		global $wpdb;

		$old = [];
		$new = [];
		foreach ( \array_keys( $before[1] + $after[1] ) as $field ) {
			$was = $before[1][ $field ] ?? null;
			$is  = $after[1][ $field ] ?? null;
			if ( $was !== $is ) {
				$old[ $field ] = $was;
				$new[ $field ] = $is;
			}
		}
		if ( [] === $old ) {
			return;
		}

		$json = \wp_json_encode( [ 'before' => $old, 'after' => $new ] );
		if ( ! \is_string( $json ) || \strlen( $json ) > self::MAX_BYTES ) {
			return;
		}
		$encrypted = $this->crypto->encrypt( $json );
		if ( '' === $encrypted ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$wpdb->prefix . self::TABLE_SUFFIX,
			[
				'change_id'    => \wp_generate_uuid4(),
				'user_id'      => $actor['user_id'],
				'token_id'     => $actor['token_id'],
				'operation_id' => $actor['operation_id'],
				'tool'         => $tool,
				'object_id'    => $before[0],
				'data_enc'     => $encrypted,
				'created_at'   => \gmdate( 'Y-m-d H:i:s' ),
			]
		);
	}

	/** @return array<int, array<string, mixed>> Les 50 derniers changements du jeton. */
	public function recent( int $user_id, int $token_id ): array {
		return \array_map( fn( array $row ): array => $this->present( $row, null ), $this->rows( $user_id, $token_id ) );
	}

	/**
	 * @param string                  $change_id Identifiant.
	 * @param int                     $user_id   Propriétaire du jeton.
	 * @param int                     $token_id  Jeton.
	 * @param array<int, string>|null $granted   Permissions : sans droit de lecture, les valeurs sont tues.
	 * @return array<string, mixed>|null
	 */
	public function get( string $change_id, int $user_id, int $token_id, ?array $granted ): ?array {
		$rows = '' === $change_id ? [] : $this->rows( $user_id, $token_id, $change_id );

		return [] === $rows ? null : $this->present( $rows[0], $granted ?? [] );
	}

	/**
	 * Un changement du jeton, sur une cible que son propriétaire peut encore modifier.
	 *
	 * @param string $change_id Identifiant.
	 * @param int    $user_id   Propriétaire du jeton.
	 * @param int    $token_id  Jeton.
	 * @return array<string, mixed>|null Champs sans valeur, pour le récapitulatif de confirmation.
	 */
	public function find( string $change_id, int $user_id, int $token_id ): ?array {
		$change = $this->get( $change_id, $user_id, $token_id, [] );
		if ( null === $change ) {
			return null;
		}
		$id = (int) $change['object_id'];

		return \user_can( $user_id, $id > 0 ? 'edit_post' : 'manage_options', $id ) ? $change : null;
	}

	/**
	 * Remet les valeurs d'avant, si rien n'a changé depuis.
	 *
	 * @param string                  $change_id Identifiant.
	 * @param int                     $user_id   Propriétaire du jeton, utilisateur courant.
	 * @param int                     $token_id  Jeton.
	 * @param array<int, string>|null $granted   Permissions du jeton au moment de l'exécution.
	 * @return string Message d'erreur, vide en cas de succès.
	 */
	public function restore( string $change_id, int $user_id, int $token_id, ?array $granted ): string {
		global $wpdb;

		$row  = ( '' === $change_id ? [] : $this->rows( $user_id, $token_id, $change_id ) )[0] ?? null;
		$data = null === $row ? null : $this->decode( $row );
		if ( null === $row || null === $data ) {
			return 'Change not found.';
		}
		if ( ! empty( $row['restored_at'] ) ) {
			return 'This change has already been restored.';
		}

		$tool = (string) $row['tool'];
		$id   = (int) $row['object_id'];
		$args = $id > 0 ? [ self::RECORDED[ $tool ] ?? 'post_id' => $id ] : [];
		// Restaurer, c'est écrire : le droit de l'outil d'origine reste exigé.
		if ( ! McpAuthorization::allows_call( $granted, $tool, $args ) ) {
			return 'The token no longer has the permission of the original tool.';
		}
		if ( ! \current_user_can( $id > 0 ? 'edit_post' : 'manage_options', $id ) ) {
			return 'Insufficient capability.';
		}

		$current = $id > 0 ? $this->post_state( $id ) : [];
		foreach ( $data['after'] as $field => $expected ) {
			$now = $id > 0 ? ( $current[ $field ] ?? null ) : \get_option( \substr( $field, 7 ), null );
			// Comparaison après le même aller-retour JSON que la valeur conservée.
			if ( \json_decode( (string) \wp_json_encode( $now ), true ) !== $expected ) {
				return "Conflict: {$field} has changed since this operation. Nothing was restored.";
			}
		}

		$written = $this->apply( $id, $data['before'] );

		// Relu : un filtre d'enregistrement peut avoir transformé ou refusé une valeur.
		$current = $id > 0 ? $this->post_state( $id ) : [];
		$differs = [];
		foreach ( $data['before'] as $field => $wanted ) {
			$now = $id > 0 ? ( $current[ $field ] ?? null ) : \get_option( \substr( $field, 7 ), null );
			if ( \json_decode( (string) \wp_json_encode( $now ), true ) !== $wanted ) {
				$differs[] = $field;
			}
		}
		if ( ! $written || [] !== $differs ) {
			return 'Restore incomplete, check: ' . \implode( ', ', [] === $differs ? \array_keys( $data['before'] ) : $differs );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $wpdb->prefix . self::TABLE_SUFFIX, [ 'restored_at' => \gmdate( 'Y-m-d H:i:s' ) ], [ 'id' => (int) $row['id'] ] );

		return '';
	}

	/** Supprime les changements au-delà de la conservation. */
	public function prune(): void {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SUFFIX;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from server constant.
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE created_at < %s", \gmdate( 'Y-m-d H:i:s', \time() - self::RETENTION ) ) );
	}

	/**
	 * @param int                  $id     Contenu, 0 pour un réglage.
	 * @param array<string, mixed> $values Champs à écrire.
	 * @return bool
	 */
	private function apply( int $id, array $values ): bool {
		$post = [];
		foreach ( $values as $field => $value ) {
			if ( \str_starts_with( $field, 'option:' ) ) {
				$key = \substr( $field, 7 );
				null === $value ? \delete_option( $key ) : \update_option( $key, $value );
			} elseif ( \str_starts_with( $field, 'meta:' ) ) {
				$key = \substr( $field, 5 );
				\delete_post_meta( $id, $key );
				foreach ( (array) $value as $item ) {
					\add_post_meta( $id, $key, \wp_slash( $item ) );
				}
			} elseif ( \str_starts_with( $field, 'terms:' ) ) {
				\wp_set_object_terms( $id, \array_map( 'absint', (array) $value ), \substr( $field, 6 ) );
			} else {
				$post[ $field ] = $value;
			}
		}

		if ( [] === $post ) {
			return true;
		}
		$result = \wp_update_post( \wp_slash( [ 'ID' => $id, 'edit_date' => true ] + $post ), true );

		return ! \is_wp_error( $result ) && $result;
	}

	/** @return array<string, mixed> Champs suivis d'un contenu. */
	private function post_state( int $id ): array {
		$post  = \get_post( $id );
		$state = [];
		foreach ( self::POST_FIELDS as $field ) {
			$state[ $field ] = (string) ( $post->$field ?? '' );
		}

		foreach ( (array) \get_post_meta( $id ) as $key => $values ) {
			if ( ! \in_array( $key, self::IGNORED_META, true ) ) {
				// Un objet sérialisé reviendrait en tableau après JSON : cette métadonnée n'est pas suivie.
				$values = \array_map( 'maybe_unserialize', (array) $values );
				$object = false;
				\array_walk_recursive(
					$values,
					static function ( $value ) use ( &$object ): void {
						$object = $object || \is_object( $value );
					}
				);
				if ( ! $object ) {
					$state[ "meta:{$key}" ] = $values;
				}
			}
		}

		foreach ( self::TAXONOMIES as $taxonomy ) {
			$terms = \wp_get_object_terms( $id, $taxonomy, [ 'fields' => 'ids' ] );
			if ( \is_array( $terms ) && [] !== $terms ) {
				$terms = \array_map( 'intval', $terms );
				\sort( $terms );
				$state[ "terms:{$taxonomy}" ] = $terms;
			}
		}

		return $state;
	}

	/**
	 * @param array<string, mixed>    $row     Ligne.
	 * @param array<int, string>|null $granted Null : liste, sans les champs.
	 * @return array<string, mixed>
	 */
	private function present( array $row, ?array $granted ): array {
		$change = [
			'change_id'    => (string) $row['change_id'],
			'operation_id' => (string) $row['operation_id'],
			'tool'         => (string) $row['tool'],
			'object_id'    => (int) $row['object_id'],
			'created_at'   => (string) $row['created_at'],
			'restored'     => ! empty( $row['restored_at'] ),
		];
		$data = null === $granted ? null : $this->decode( $row );
		if ( null === $data ) {
			return $change;
		}

		$id   = (int) $row['object_id'];
		$read = $id > 0 ? 'g2rd_get-post' : 'g2rd_get-options';
		$may  = McpAuthorization::allows_call( $granted, $read, $id > 0 ? [ 'post_id' => $id ] : [] );
		foreach ( $data['before'] as $field => $before ) {
			// Les métadonnées peuvent porter des données de tiers : leurs valeurs ne sortent jamais.
			$shown              = $may && ! \str_starts_with( $field, 'meta:' );
			$change['fields'][] = [ 'field' => $field ] + ( $shown ? [ 'before' => $before, 'after' => $data['after'][ $field ] ?? null ] : [] );
		}

		return $change;
	}

	/**
	 * @param array<string, mixed> $row Ligne.
	 * @return array{before: array<string, mixed>, after: array<string, mixed>}|null
	 */
	private function decode( array $row ): ?array {
		$plain = $this->crypto->decrypt( (string) $row['data_enc'] );
		$data  = false === $plain ? null : \json_decode( $plain, true );

		return \is_array( $data ) && isset( $data['before'], $data['after'] ) ? $data : null;
	}

	/** @return array<int, array<string, mixed>> */
	private function rows( int $user_id, int $token_id, string $change_id = '' ): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SUFFIX;
		$where = '' === $change_id ? '' : $wpdb->prepare( ' AND change_id = %s', $change_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table from server constant, condition prepared above.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE user_id = %d AND token_id = %d", $user_id, $token_id ) . $where . ' ORDER BY id DESC LIMIT 50', \ARRAY_A );
	}
}
