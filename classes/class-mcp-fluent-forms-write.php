<?php
/**
 * MCP Fluent Forms — écritures réversibles, exécutées après confirmation administrateur.
 *
 * Passe par les services du plugin (FormService, SubmissionService), jamais par du
 * SQL. Aucune suppression. Le service des entrées n'est jamais utilisé pour lire :
 * SubmissionService::find() marque l'entrée comme lue.
 *
 * @package    G2RD
 * @since      1.45.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Reversible writes on Fluent Forms.
 */
class McpFluentFormsWrite {

	private const UPDATE_FORM  = 'g2rd_update-form';
	private const ENTRY_STATUS = 'g2rd_update-form-entry-status';
	private const ENTRY_NOTE   = 'g2rd_add-form-entry-note';

	/** Statuts d'un formulaire. Le plugin ne les contrôle pas : cette liste est la seule barrière. */
	private const FORM_STATUSES = [ 'published', 'unpublished' ];

	/**
	 * Statuts d'entrée écrits par l'agent. Une entrée dans un autre état (spam,
	 * étape d'un add-on) n'est pas modifiée : on ne saurait pas l'y remettre.
	 */
	private const ENTRY_STATUSES = [ 'unread', 'read', 'trashed' ];

	private const MAX_TITLE = 200;
	private const MAX_NOTE  = 2000;

	/** @return bool True si Fluent Forms est actif et expose ce qui est écrit ici. */
	public static function is_available(): bool {
		return \function_exists( 'fluentFormApi' )
			&& \class_exists( '\FluentForm\App\Models\Submission' )
			&& \class_exists( '\FluentForm\App\Services\Form\FormService' )
			&& \class_exists( '\FluentForm\App\Services\Submission\SubmissionService' )
			&& \class_exists( '\FluentForm\App\Helpers\Helper' )
			&& \class_exists( '\FluentForm\App\Modules\Acl\Acl' );
	}

	/** @return array<string, array<string, mixed>> Définitions des outils, indexées par nom. */
	public static function tools(): array {
		return [
			self::UPDATE_FORM  => self::tool(
				self::UPDATE_FORM,
				'Rename a Fluent Forms form and/or publish or unpublish it. An unpublished form no longer accepts submissions. Requires admin confirmation.',
				[
					'form_id' => self::id_schema( 'Form ID (see g2rd_list-forms).' ),
					'title'   => [
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => self::MAX_TITLE,
						'description' => 'New title, plain text.',
					],
					'status'  => [
						'type' => 'string',
						'enum' => self::FORM_STATUSES,
					],
				],
				[ 'form_id' ]
			),
			self::ENTRY_STATUS => self::tool(
				self::ENTRY_STATUS,
				'Mark a Fluent Forms entry as unread or read, or move it to the trash (restore it with read or unread). Nothing is deleted, but a trashed entry no longer counts toward the form entry limit. Requires admin confirmation.',
				[
					'entry_id' => self::id_schema( 'Entry ID (see g2rd_list-form-entries).' ),
					'status'   => [
						'type' => 'string',
						'enum' => self::ENTRY_STATUSES,
					],
				],
				[ 'entry_id', 'status' ]
			),
			self::ENTRY_NOTE   => self::tool(
				self::ENTRY_NOTE,
				'Add an internal note to a Fluent Forms entry, visible to site staff only. The note cannot be removed through MCP. Requires admin confirmation.',
				[
					'entry_id' => self::id_schema( 'Entry ID (see g2rd_list-form-entries).' ),
					'note'     => [
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => self::MAX_NOTE,
						'description' => 'Note, plain text without HTML.',
					],
				],
				[ 'entry_id', 'note' ]
			),
		];
	}

	/**
	 * @param string               $tool Nom de l'outil.
	 * @param array<string, mixed> $args Arguments de l'outil.
	 * @return string Vide si valides, message d'erreur sinon.
	 */
	public static function validate( string $tool, array $args ): string {
		try {
			return self::check( $tool, $args );
		} catch ( \Throwable $e ) {
			return 'Fluent Forms could not be read. Check that the plugin is up to date.';
		}
	}

	/**
	 * Récapitulatif pour la page de confirmation. Aucune réponse de visiteur.
	 *
	 * @param string               $tool Nom de l'outil.
	 * @param array<string, mixed> $args Arguments de l'outil.
	 */
	public static function describe( string $tool, array $args ): string {
		$error = self::validate( $tool, $args );
		if ( '' !== $error ) {
			return $error;
		}

		try {
			if ( self::UPDATE_FORM === $tool ) {
				$form  = self::form( $args['form_id'] );
				$lines = [ \sprintf( /* translators: 1: ID du formulaire, 2: titre. */ \__( 'Formulaire Fluent Forms n° %1$d « %2$s »', 'g2rd' ), $args['form_id'], $form->title ) ];
				if ( isset( $args['title'] ) ) {
					$lines[] = \sprintf( /* translators: 1: ancien titre, 2: nouveau titre. */ \__( 'Titre : « %1$s » -> « %2$s »', 'g2rd' ), $form->title, $args['title'] );
				}
				if ( isset( $args['status'] ) ) {
					$lines[] = \sprintf( /* translators: 1: ancien statut, 2: nouveau statut. */ \__( 'Statut : %1$s -> %2$s', 'g2rd' ), $form->status, $args['status'] );
				}

				return \implode( "\n", $lines );
			}

			$entry = self::entry( $args['entry_id'] );
			$form  = self::form( (int) $entry->form_id );
			$head  = \sprintf( /* translators: 1: numéro de l'entrée, 2: ID de l'entrée, 3: titre du formulaire. */ \__( 'Entrée n° %1$d (ID %2$d) du formulaire « %3$s »', 'g2rd' ), (int) $entry->serial_number, $args['entry_id'], $form->title );

			$text = $head . "\n" . ( self::ENTRY_STATUS === $tool
				? \sprintf( /* translators: 1: ancien statut, 2: nouveau statut. */ \__( 'Statut : %1$s -> %2$s', 'g2rd' ), $entry->status, $args['status'] )
				: \sprintf( /* translators: %s: texte de la note. */ \__( 'Ajout de la note : %s', 'g2rd' ), $args['note'] ) );
			// Fluent Forms ne compte pas la corbeille dans ses limites d'entrées.
			if ( 'trashed' === ( $args['status'] ?? '' ) ) {
				$text .= "\n" . \__( 'La corbeille ne compte plus dans la limite d\'entrées du formulaire : une place se libère.', 'g2rd' );
			}

			return $text;
		} catch ( \Throwable $e ) {
			return 'Fluent Forms could not be read. Check that the plugin is up to date.';
		}
	}

	/**
	 * Exécute l'écriture avec les droits de l'utilisateur courant (propriétaire du jeton).
	 *
	 * @param string               $tool Nom de l'outil.
	 * @param array<string, mixed> $args Arguments de l'outil.
	 * @return array{ok: bool, summary: string, error: string}
	 */
	public static function execute( string $tool, array $args ): array {
		try {
			// Avant la validation : un appelant sans droit n'apprend pas quels identifiants existent.
			if ( ! \current_user_can( 'manage_options' ) ) {
				return self::failure( 'Permission denied.' );
			}

			$error = self::check( $tool, $args );
			if ( '' !== $error ) {
				return self::failure( $error );
			}

			$is_form    = self::UPDATE_FORM === $tool;
			$form_id    = $is_form ? $args['form_id'] : (int) self::entry( $args['entry_id'] )->form_id;
			$permission = $is_form ? 'fluentform_forms_manager' : 'fluentform_manage_entries';
			// Droits du plugin, restriction par formulaire comprise. Acl::verify() exigerait un nonce.
			if ( ! \FluentForm\App\Modules\Acl\Acl::hasPermission( $permission, $form_id ) ) {
				return self::failure( 'Permission denied by Fluent Forms.' );
			}

			if ( $is_form ) {
				return self::update_form( $args );
			}

			return self::ENTRY_STATUS === $tool
				? self::update_entry_status( $args )
				: self::add_note( $args );
		} catch ( \Throwable $e ) {
			return self::failure( 'Fluent Forms could not apply the change.' );
		}
	}

	// ── Écritures ─────────────────────────────────────────────────────────────

	/**
	 * @param array<string, mixed> $args form_id, title, status.
	 * @return array{ok: bool, summary: string, error: string}
	 */
	private static function update_form( array $args ): array {
		$attributes = [
			'form_id' => $args['form_id'],
			// Le service exige un titre. Jamais de formFields : les champs restent intacts.
			// shortcut: le service repasse le titre actuel dans sanitize_text_field() ; un titre
			// importé contenant du HTML serait nettoyé lors d'un simple changement de statut.
			'title'   => $args['title'] ?? (string) self::form( $args['form_id'] )->title,
		];
		if ( isset( $args['status'] ) ) {
			$attributes['status'] = $args['status'];
		}

		( new \FluentForm\App\Services\Form\FormService() )->update( $attributes );

		return self::success( \sprintf( /* translators: %d: ID du formulaire. */ \__( 'Formulaire n° %d mis à jour.', 'g2rd' ), $args['form_id'] ) );
	}

	/**
	 * @param array<string, mixed> $args entry_id, status.
	 * @return array{ok: bool, summary: string, error: string}
	 */
	private static function update_entry_status( array $args ): array {
		( new \FluentForm\App\Services\Submission\SubmissionService() )->updateStatus(
			[
				'entry_id' => $args['entry_id'],
				'status'   => $args['status'],
			]
		);

		return self::success( \sprintf( /* translators: 1: ID de l'entrée, 2: statut. */ \__( 'Entrée ID %1$d : statut %2$s.', 'g2rd' ), $args['entry_id'], $args['status'] ) );
	}

	/**
	 * @param array<string, mixed> $args entry_id, note.
	 * @return array{ok: bool, summary: string, error: string}
	 */
	private static function add_note( array $args ): array {
		( new \FluentForm\App\Services\Submission\SubmissionService() )->storeNote(
			$args['entry_id'],
			[
				'note' => [
					'content' => $args['note'],
					'status'  => '',
				],
			]
		);

		return self::success( \sprintf( /* translators: %d: ID de l'entrée. */ \__( 'Note ajoutée à l\'entrée ID %d.', 'g2rd' ), $args['entry_id'] ) );
	}

	// ── Aides privées ─────────────────────────────────────────────────────────

	/**
	 * @param string               $tool Nom de l'outil.
	 * @param array<string, mixed> $args Arguments de l'outil.
	 */
	private static function check( string $tool, array $args ): string {
		$definition = self::tools()[ $tool ] ?? null;
		if ( null === $definition ) {
			return 'Unknown tool.';
		}
		if ( ! self::is_available() ) {
			return 'Fluent Forms is not active on this site, or its version is not supported.';
		}

		$schema = $definition['inputSchema'];
		if ( \array_diff_key( $args, $schema['properties'] ) ) {
			return 'Unknown argument. Allowed: ' . \implode( ', ', \array_keys( $schema['properties'] ) ) . '.';
		}
		foreach ( $schema['required'] as $name ) {
			if ( ! \array_key_exists( $name, $args ) ) {
				return 'Missing argument: ' . $name . '.';
			}
		}
		foreach ( $args as $name => $value ) {
			$rule = $schema['properties'][ $name ];
			if ( 'integer' === $rule['type'] ) {
				if ( ! \is_int( $value ) || $value < 1 ) {
					return $name . ' must be a positive integer.';
				}
			} elseif ( isset( $rule['enum'] ) ) {
				if ( ! \in_array( $value, $rule['enum'], true ) ) {
					return $name . ' must be one of: ' . \implode( ', ', $rule['enum'] ) . '.';
				}
			} elseif ( ! self::is_plain_text( $name, $value, $rule['maxLength'] ) ) {
				return $name . ' must be non-empty plain text (no HTML), at most ' . $rule['maxLength'] . ' characters.';
			}
		}

		if ( self::UPDATE_FORM === $tool ) {
			if ( ! isset( $args['title'] ) && ! isset( $args['status'] ) ) {
				return 'Give title, status, or both.';
			}

			return self::form( $args['form_id'] ) ? '' : 'Form not found. Use g2rd_list-forms to get valid form_id values.';
		}

		$entry = self::entry( $args['entry_id'] );
		if ( ! $entry || ! self::form( (int) $entry->form_id ) ) {
			return 'Entry not found. Use g2rd_list-form-entries to get valid entry_id values.';
		}

		if ( self::ENTRY_STATUS === $tool ) {
			$mutable = \FluentForm\App\Helpers\Helper::getMutableEntryStatuses( (int) $entry->form_id, $args['entry_id'] );
			$allowed = \array_intersect( self::ENTRY_STATUSES, \array_keys( (array) $mutable ) );
			if ( ! \in_array( (string) $entry->status, $allowed, true ) || ! \in_array( $args['status'], $allowed, true ) ) {
				return 'This status change is not allowed for this entry. Handle it in Fluent Forms.';
			}
		}

		return '';
	}

	/** Texte enregistré tel quel : ce que l'administrateur confirme est ce qui est écrit. */
	private static function is_plain_text( string $name, mixed $value, int $max ): bool {
		if ( ! \is_string( $value ) || '' === \trim( $value ) || \mb_strlen( $value ) > $max ) {
			return false;
		}

		$clean = 'note' === $name ? \sanitize_textarea_field( $value ) : \sanitize_text_field( $value );

		return $clean === $value;
	}

	/** @return object|null */
	private static function form( int $id ): ?object {
		return \fluentFormApi( 'forms' )->find( $id ) ?: null;
	}

	/** @return object|null */
	private static function entry( int $id ): ?object {
		foreach ( \FluentForm\App\Models\Submission::where( 'id', $id )->get() as $entry ) {
			return $entry;
		}

		return null;
	}

	/** @return array<string, mixed> */
	private static function id_schema( string $description ): array {
		return [
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => $description,
		];
	}

	/**
	 * @param string                              $name        Nom de l'outil.
	 * @param string                              $description Description.
	 * @param array<string, array<string, mixed>> $properties  Propriétés du schéma.
	 * @param string[]                            $required    Propriétés obligatoires.
	 * @return array<string, mixed>
	 */
	private static function tool( string $name, string $description, array $properties, array $required ): array {
		return [
			'name'           => $name,
			'description'    => $description,
			'required_scope' => 'editor',
			'wp_capability'  => 'manage_options',
			'inputSchema'    => [
				'type'                 => 'object',
				'properties'           => $properties,
				'required'             => $required,
				'additionalProperties' => false,
			],
		];
	}

	/** @return array{ok: bool, summary: string, error: string} */
	private static function success( string $summary ): array {
		return [
			'ok'      => true,
			'summary' => $summary,
			'error'   => '',
		];
	}

	/** @return array{ok: bool, summary: string, error: string} */
	private static function failure( string $error ): array {
		return [
			'ok'      => false,
			'summary' => '',
			'error'   => $error,
		];
	}
}
