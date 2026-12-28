<?php

/**
 * Migration 005 — Compteurs atomiques et purge du journal MCP.
 *
 * Additive et rejouable. Les lignes du journal déjà présentes ont été écrites sans
 * verrou : la vérification repart de la dernière d'entre elles.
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
 * Runs migration 005 once. The version option is written only on success.
 *
 * @return void
 */
function g2rd_mcp_run_migration_005(): void {
	if ( '1' === \get_option( 'g2rd_mcp_db_version_005', '' ) ) {
		return;
	}

	global $wpdb;
	$audit    = $wpdb->prefix . 'g2rd_mcp_audit_log';
	$counters = $wpdb->prefix . 'g2rd_mcp_counters';
	$charset  = $wpdb->get_charset_collate();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Migration code; table and column names are literals.
	if ( false === $wpdb->query( "CREATE TABLE IF NOT EXISTS `{$counters}` (bucket VARCHAR(100) NOT NULL, hits INT UNSIGNED NOT NULL, expires_at BIGINT UNSIGNED NOT NULL, PRIMARY KEY (bucket), KEY expires_at (expires_at)) ENGINE=InnoDB {$charset}" ) ) {
		return;
	}
	if ( null === $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `{$audit}` LIKE %s", 'purged_mac' ) )
		&& false === $wpdb->query( "ALTER TABLE `{$audit}` ADD COLUMN `purged_mac` VARCHAR(64) NULL" ) ) {
		return;
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	( new McpAuditLog( new McpEncryption() ) )->set_baseline();
	\delete_option( 'g2rd_mcp_audit_chain_seed' );

	\update_option( 'g2rd_mcp_db_version_005', '1', false );
}
