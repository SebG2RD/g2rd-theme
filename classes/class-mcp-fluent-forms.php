<?php
/**
 * MCP Fluent Forms — lecture seule des formulaires et des entrées.
 *
 * Passe par l'API PHP du plugin (fluentFormApi) et son modèle Submission, jamais
 * par du SQL. L'API des entrées compte après avoir paginé (total faux dès la
 * page 2) et ne sait pas exclure la corbeille : d'où le modèle.
 *
 * Données personnelles : une réponse n'est lisible que si elle correspond à une
 * option prédéfinie du formulaire. Tout le reste est masqué, ce qui retire aussi
 * au visiteur la possibilité d'écrire des consignes à l'agent. Pas de recherche
 * dans les entrées : le nombre de résultats révélerait les valeurs masquées.
 * L'adresse IP, le navigateur et l'URL d'origine ne sont jamais retournés.
 *
 * @package    G2RD
 * @since      1.45.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Read-only access to Fluent Forms.
 */
class McpFluentForms {

	/** Valeur retournée à la place d'une réponse non lisible. */
	public const MASK = '[masqué]';

	/** Statuts d'entrée acceptés en filtre. */
	public const STATUSES = [ 'all', 'unread', 'read', 'trashed' ];

	/** Champs dont les réponses viennent d'une liste fermée. */
	private const CHOICE_ELEMENTS = [ 'select', 'input_radio', 'input_checkbox', 'ratings', 'net_promoter_score' ];

	/** Taille de page maximale. */
	private const MAX_PER_PAGE = 50;

	/** @return bool True si Fluent Forms est actif et expose ce qui est lu ici. */
	public static function is_available(): bool {
		return \function_exists( 'fluentFormApi' ) && \class_exists( '\FluentForm\App\Models\Submission' );
	}

	/**
	 * @param array<string, mixed> $args page, per_page, search (titre du formulaire).
	 * @return array<string, mixed>
	 */
	public static function list_forms( array $args ): array {
		return self::guard( static fn(): array => self::read_forms( $args ) );
	}

	/**
	 * @param array<string, mixed> $args form_id.
	 * @return array<string, mixed>
	 */
	public static function get_form( array $args ): array {
		return self::guard( static fn(): array => self::read_form( $args ) );
	}

	/**
	 * @param array<string, mixed> $args form_id, page, per_page, status.
	 * @return array<string, mixed>
	 */
	public static function list_entries( array $args ): array {
		return self::guard( static fn(): array => self::read_entries( $args ) );
	}

	// ── Lectures ──────────────────────────────────────────────────────────────

	/**
	 * @param array<string, mixed> $args page, per_page, search.
	 * @return array<string, mixed>
	 */
	private static function read_forms( array $args ): array {
		$result = \fluentFormApi( 'forms' )->forms(
			[
				'page'     => self::page( $args ),
				'per_page' => self::per_page( $args ),
				'search'   => \sanitize_text_field( (string) ( $args['search'] ?? '' ) ),
			]
		);

		return [
			'ok'    => true,
			'total' => (int) $result['total'],
			'forms' => \array_map(
				static fn( object $form ): array => [
					'id'         => (int) $form->id,
					'title'      => (string) $form->title,
					'status'     => (string) $form->status,
					'entries'    => (int) ( $form->total_Submissions ?? 0 ), // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- nom fixé par Fluent Forms.
					'unread'     => (int) ( $form->unread_count ?? 0 ),
					'created_at' => (string) $form->created_at,
				],
				\array_values( (array) $result['data'] )
			),
		];
	}

	/**
	 * @param array<string, mixed> $args form_id.
	 * @return array<string, mixed>
	 */
	private static function read_form( array $args ): array {
		$form = self::find_form( $args );
		if ( \is_array( $form ) ) {
			return $form;
		}

		$fields = [];
		foreach ( self::inputs( $form ) as $name => $input ) {
			$field = [
				'name'  => (string) $name,
				'label' => (string) ( $input['admin_label'] ?? $name ),
				'type'  => (string) ( $input['element'] ?? '' ),
			];
			if ( ! empty( $input['options'] ) ) {
				$field['options'] = $input['options'];
			}
			$fields[] = $field;
		}

		return [
			'ok'     => true,
			'id'     => (int) $form->id,
			'title'  => (string) $form->title,
			'status' => (string) $form->status,
			'fields' => $fields,
		];
	}

	/**
	 * @param array<string, mixed> $args form_id, page, per_page, status.
	 * @return array<string, mixed>
	 */
	private static function read_entries( array $args ): array {
		$form = self::find_form( $args );
		if ( \is_array( $form ) ) {
			return $form;
		}

		$status = (string) ( $args['status'] ?? 'all' );
		$query  = \FluentForm\App\Models\Submission::where( 'form_id', (int) $form->id );
		// « all » exclut la corbeille, comme le compteur de g2rd_list-forms.
		if ( 'all' !== $status && \in_array( $status, self::STATUSES, true ) ) {
			$query->where( 'status', $status );
		} else {
			$query->where( 'status', '!=', 'trashed' );
		}

		$total = (int) $query->count();
		$rows  = $query->orderBy( 'id', 'DESC' )
			->limit( self::per_page( $args ) )
			->offset( ( self::page( $args ) - 1 ) * self::per_page( $args ) )
			->get();
		$inputs = self::inputs( $form );

		$entries = [];
		foreach ( $rows as $entry ) {
			$response = (array) \json_decode( (string) $entry->response, true );
			$values   = [];
			// Seuls les champs du formulaire : les clés techniques restent sur le site.
			foreach ( $inputs as $name => $input ) {
				if ( \array_key_exists( $name, $response ) ) {
					$values[ $name ] = self::mask( $response[ $name ], $input );
				}
			}
			$entries[] = [
				'id'         => (int) $entry->id,
				'number'     => (int) $entry->serial_number,
				'status'     => (string) $entry->status,
				'created_at' => (string) $entry->created_at,
				'values'     => $values,
			];
		}

		return [
			'ok'      => true,
			'form_id' => (int) $form->id,
			'total'   => $total,
			'entries' => $entries,
		];
	}

	// ── Aides privées ─────────────────────────────────────────────────────────

	/**
	 * Une version inattendue du plugin donne une erreur d'outil, pas un HTTP 500.
	 *
	 * @param callable $read Lecture à exécuter.
	 * @return array<string, mixed>
	 */
	private static function guard( callable $read ): array {
		if ( ! self::is_available() ) {
			return self::error( 'Fluent Forms is not active on this site, or its version is not supported.' );
		}

		try {
			return $read();
		} catch ( \Throwable $e ) {
			return self::error( 'Fluent Forms could not be read. Check that the plugin is up to date.' );
		}
	}

	/**
	 * Retourne la réponse si chaque valeur est une option du champ, le masque sinon.
	 *
	 * @param mixed                $value Réponse enregistrée.
	 * @param array<string, mixed> $input Définition du champ.
	 * @return mixed
	 */
	private static function mask( mixed $value, array $input ): mixed {
		if ( '' === $value || [] === $value || null === $value ) {
			return $value;
		}

		if ( ! \in_array( $input['element'] ?? '', self::CHOICE_ELEMENTS, true ) ) {
			return self::MASK;
		}

		$options = (array) ( $input['options'] ?? [] );
		foreach ( (array) $value as $choice ) {
			if ( ! \is_scalar( $choice ) || ! \array_key_exists( (string) $choice, $options ) ) {
				return self::MASK;
			}
		}

		return $value;
	}

	/**
	 * @param array<string, mixed> $args Arguments contenant form_id.
	 * @return object|array<string, mixed> Le formulaire, ou la réponse d'erreur.
	 */
	private static function find_form( array $args ): object|array {
		$id   = \absint( $args['form_id'] ?? 0 );
		$form = $id > 0 ? \fluentFormApi( 'forms' )->find( $id ) : null;

		return $form ? $form : self::error( 'Form not found. Use g2rd_list-forms to get valid form_id values.' );
	}

	/** @return array<string, array<string, mixed>> Champs du formulaire, indexés par nom. */
	private static function inputs( object $form ): array {
		return (array) \fluentFormApi( 'forms' )->form( $form )->inputs( [ 'admin_label', 'element', 'options' ] );
	}

	/** @param array<string, mixed> $args Arguments. */
	private static function page( array $args ): int {
		return \max( 1, (int) ( $args['page'] ?? 1 ) );
	}

	/** @param array<string, mixed> $args Arguments. */
	private static function per_page( array $args ): int {
		return \min( self::MAX_PER_PAGE, \max( 1, (int) ( $args['per_page'] ?? 20 ) ) );
	}

	/** @return array{ok: false, error: string} */
	private static function error( string $message ): array {
		return [ 'ok' => false, 'error' => $message ];
	}
}
