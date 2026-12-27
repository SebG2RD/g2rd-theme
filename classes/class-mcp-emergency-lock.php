<?php

/**
 * Verrou d'urgence du module MCP.
 *
 * Deux niveaux : « writes » gèle les écritures (y compris celles en attente de
 * confirmation), « all » refuse tout accès. La constante G2RD_MCP_LOCK de
 * wp-config.php ne peut pas être abaissée depuis l'administration.
 *
 * @package   G2RD
 * @copyright Copyright (c) 2026, G2RD Agence Web
 * @license   EUPL-1.2
 */

namespace G2RD;

if ( ! \defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class McpEmergencyLock
 */
class McpEmergencyLock {

	private const OPTION = 'g2rd_mcp_lock';

	/** Du moins au plus strict. */
	private const LEVELS = [ 'off', 'writes', 'all' ];

	/** @return string Niveau effectif : le plus strict de la constante et de l'option. */
	public function level(): string {
		return self::LEVELS[ \max( $this->rank( \get_option( self::OPTION, 'off' ) ), $this->rank( $this->minimum() ) ) ];
	}

	/** @return string Niveau imposé par wp-config.php, « off » sans constante. */
	public function minimum(): string {
		return \defined( 'G2RD_MCP_LOCK' ) ? self::LEVELS[ $this->rank( \constant( 'G2RD_MCP_LOCK' ) ) ] : 'off';
	}

	/**
	 * @param string $level off, writes ou all.
	 * @return bool False si le niveau est inconnu (rien n'est changé).
	 */
	public function set( string $level ): bool {
		if ( ! \in_array( $level, self::LEVELS, true ) ) {
			return false;
		}

		\update_option( self::OPTION, $level, true );

		return true;
	}

	/**
	 * @param string $required_scope Portée exigée par l'action (read_only = lecture).
	 * @return bool True si le verrou interdit cette action.
	 */
	public function blocks( string $required_scope ): bool {
		$level = $this->level();

		return 'all' === $level || ( 'writes' === $level && 'read_only' !== $required_scope );
	}

	/**
	 * Une valeur illisible vaut le niveau le plus strict.
	 *
	 * @param mixed $level Valeur lue.
	 * @return int
	 */
	private function rank( mixed $level ): int {
		$rank = \array_search( $level, self::LEVELS, true );

		return false === $rank ? 2 : (int) $rank;
	}
}
