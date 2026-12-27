<?php
/**
 * MCP — règles communes aux outils de lecture des extensions.
 *
 * @package    G2RD
 * @since      1.45.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Pagination, filtres de date et erreurs des outils de lecture.
 */
class McpReadTool {

	/** Taille de page maximale. */
	private const MAX_PER_PAGE = 50;

	/**
	 * Une version inattendue du plugin donne une erreur d'outil, pas un HTTP 500.
	 *
	 * @param string   $plugin    Nom affiché du plugin.
	 * @param bool     $available Le plugin expose-t-il ce qui est lu.
	 * @param callable $read      Lecture à exécuter.
	 * @return array<string, mixed>
	 */
	public static function guard( string $plugin, bool $available, callable $read ): array {
		if ( ! $available ) {
			return self::error( $plugin . ' is not active on this site, or its version is not supported.' );
		}

		try {
			return $read();
		} catch ( \Throwable $e ) {
			return self::error( $plugin . ' could not be read. Check that the plugin is up to date.' );
		}
	}

	/** @return array{ok: false, error: string} */
	public static function error( string $message ): array {
		return [
			'ok'    => false,
			'error' => $message,
		];
	}

	/** @param array<string, mixed> $args page. */
	public static function page( array $args ): int {
		return \max( 1, (int) ( $args['page'] ?? 1 ) );
	}

	/** @param array<string, mixed> $args per_page. */
	public static function per_page( array $args ): int {
		return \min( self::MAX_PER_PAGE, \max( 1, (int) ( $args['per_page'] ?? 20 ) ) );
	}

	/**
	 * Date stricte AAAA-MM-JJ : aucun opérateur ne doit atteindre la requête du plugin.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @param string               $key  date_from ou date_to.
	 * @return string|null|false Date, null si absente, false si refusée.
	 */
	public static function date( array $args, string $key ): string|null|false {
		$value = $args[ $key ] ?? '';
		if ( '' === $value ) {
			return null;
		}

		if ( ! \is_string( $value ) || ! \preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts ) ) {
			return false;
		}

		return \checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ? $value : false;
	}
}
