<?php

/**
 * Migration 006 — Opérations MCP : identifiant, sceau, idempotence et résultat.
 *
 * Additive et rejouable. Tant qu'elle n'a pas abouti, l'insertion dans la file échoue
 * (accès refusé). Les demandes en attente d'avant la migration n'ont pas de sceau :
 * elles sont refusées et doivent être refaites.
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
 * Runs migration 006 once. The version option is written only on success.
 *
 * @return void
 */
function g2rd_mcp_run_migration_006(): void {
	if ( '1' === \get_option( 'g2rd_mcp_db_version_006', '' ) ) {
		return;
	}

	global $wpdb;
	$table   = $wpdb->prefix . 'g2rd_mcp_confirmation_queue';
	$columns = [
		'operation_id'     => "VARCHAR(36) NOT NULL DEFAULT ''",
		'seal'             => "VARCHAR(64) NOT NULL DEFAULT ''",
		'args_hash'        => "VARCHAR(64) NOT NULL DEFAULT ''",
		'idempotency_hash' => 'VARCHAR(64) NULL',
		'risk'             => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
		'success'          => 'TINYINT UNSIGNED NULL',
		'message'          => 'TEXT NULL',
		'duration_ms'      => 'INT UNSIGNED NULL',
	];

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Migration code; table, column names and types are literals.
	foreach ( $columns as $column => $type ) {
		if ( null === $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $column ) )
			&& false === $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$type}" ) ) {
			return;
		}
	}
	if ( false === $wpdb->query( "ALTER TABLE `{$table}` MODIFY status ENUM('pending','confirmed','rejected','expired','cancelled') NOT NULL DEFAULT 'pending'" ) ) {
		return;
	}
	if ( null === $wpdb->get_row( $wpdb->prepare( "SHOW INDEX FROM `{$table}` WHERE Key_name = %s", 'operation' ) )
		&& false === $wpdb->query( "ALTER TABLE `{$table}` ADD KEY operation (operation_id), ADD KEY token_args (token_id, args_hash)" ) ) {
		return;
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

	\update_option( 'g2rd_mcp_db_version_006', '1', false );
}
