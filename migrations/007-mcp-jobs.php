<?php

/**
 * Migration 007 — Tâches MCP en arrière-plan.
 *
 * Additive et rejouable. La table ne contient aucun argument : ils restent chiffrés
 * dans la file de confirmation.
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
 * Runs migration 007 once. The version option is written only on success.
 *
 * @return void
 */
function g2rd_mcp_run_migration_007(): void {
	if ( '1' === \get_option( 'g2rd_mcp_db_version_007', '' ) ) {
		return;
	}

	global $wpdb;
	$table   = $wpdb->prefix . 'g2rd_mcp_jobs';
	$charset = $wpdb->get_charset_collate();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Migration code; table name from server constant.
	$created = $wpdb->query(
		"CREATE TABLE IF NOT EXISTS `{$table}` (
			id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			job_id     VARCHAR(36)     NOT NULL,
			queue_id   BIGINT UNSIGNED NOT NULL,
			user_id    BIGINT UNSIGNED NOT NULL,
			token_id   BIGINT UNSIGNED NOT NULL,
			ip_address VARCHAR(45)     NOT NULL DEFAULT '',
			status     ENUM('queued','running','stopped','completed','cancelled') NOT NULL DEFAULT 'queued',
			total      SMALLINT UNSIGNED NOT NULL,
			done       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			succeeded  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			failed     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			in_flight  SMALLINT UNSIGNED NULL,
			attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,
			error      VARCHAR(64)     NOT NULL DEFAULT '',
			results    MEDIUMTEXT      NOT NULL,
			created_at DATETIME        NOT NULL,
			updated_at DATETIME        NOT NULL,
			PRIMARY KEY  (id),
			KEY job_id (job_id),
			KEY token_status (token_id, status)
		) {$charset};"
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

	if ( false === $created ) {
		return;
	}

	\update_option( 'g2rd_mcp_db_version_007', '1', false );
}
