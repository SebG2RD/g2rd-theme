<?php

/**
 * Migration 008 — Historique des changements réversibles MCP.
 *
 * Additive et rejouable. Les valeurs avant et après sont chiffrées.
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
 * Runs migration 008 once. The version option is written only on success.
 *
 * @return void
 */
function g2rd_mcp_run_migration_008(): void {
	if ( '1' === \get_option( 'g2rd_mcp_db_version_008', '' ) ) {
		return;
	}

	global $wpdb;
	$table   = $wpdb->prefix . 'g2rd_mcp_changes';
	$charset = $wpdb->get_charset_collate();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Migration code; table name from server constant.
	$created = $wpdb->query(
		"CREATE TABLE IF NOT EXISTS `{$table}` (
			id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			change_id    VARCHAR(36)     NOT NULL,
			user_id      BIGINT UNSIGNED NOT NULL,
			token_id     BIGINT UNSIGNED NOT NULL,
			operation_id VARCHAR(36)     NOT NULL DEFAULT '',
			tool         VARCHAR(64)     NOT NULL,
			object_id    BIGINT UNSIGNED NOT NULL DEFAULT 0,
			data_enc     LONGTEXT        NOT NULL,
			created_at   DATETIME        NOT NULL,
			restored_at  DATETIME        NULL,
			PRIMARY KEY  (id),
			KEY change_id (change_id),
			KEY token_created (token_id, created_at)
		) {$charset};"
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

	if ( false === $created ) {
		return;
	}

	\update_option( 'g2rd_mcp_db_version_008', '1', false );
}
