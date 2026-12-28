<?php

/**
 * Migration 004 — Permissions granulaires des jetons MCP.
 *
 * Additive et rejouable. NULL = jeton sans restriction propre (liste historique
 * figée) : aucune ligne existante n'est modifiée.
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
 * Runs migration 004 once. The version option is written only on success.
 *
 * @return void
 */
function g2rd_mcp_run_migration_004(): void {
	if ( '1' === \get_option( 'g2rd_mcp_db_version_004', '' ) ) {
		return;
	}

	global $wpdb;
	$table = $wpdb->prefix . 'g2rd_mcp_tokens';

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration code; table and column are literals.
	if ( null === $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", 'permissions' ) )
		&& false === $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `permissions` TEXT NULL" ) ) {
		return;
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	\update_option( 'g2rd_mcp_db_version_004', '1', false );
}
