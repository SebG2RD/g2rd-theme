<?php

/**
 * Migration 003 — Liaison des jetons MCP au site, à l'environnement et à une version de sécurité.
 *
 * Additive et rejouable : seules les lignes sans liaison sont complétées, aucune
 * liaison existante n'est réécrite. Tant qu'elle n'a pas abouti, les jetons sont
 * refusés (colonnes absentes = accès refusé).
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
 * Runs migration 003 once. The version option is written only on success.
 *
 * @return void
 */
function g2rd_mcp_run_migration_003(): void {
	if ( '1' === \get_option( 'g2rd_mcp_db_version_003', '' ) ) {
		return;
	}
	// Les jetons sont liés au domaine et à l'environnement lus ici : cron système et WP-CLI
	// peuvent en voir d'autres que les requêtes web, qui refuseraient ensuite tous les jetons.
	if ( \wp_doing_cron() || ( \defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}

	global $wpdb;
	$table   = $wpdb->prefix . 'g2rd_mcp_tokens';
	// Pas « site_id » : wpdb force ce nom de colonne en entier (wpdb::$field_types).
	$columns = [
		'site_hash'          => 'VARCHAR(64) NULL',
		'environments'     => 'VARCHAR(100) NULL',
		'security_version' => 'INT UNSIGNED NOT NULL DEFAULT 0',
	];

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Migration code; table, column names and types are literals.
	foreach ( $columns as $column => $type ) {
		if ( null === $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $column ) ) ) {
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$type}" );
		}
	}

	// Les jetons existants sont liés au site courant.
	$bound = $wpdb->query(
		$wpdb->prepare(
			"UPDATE `{$table}` SET site_hash = %s, environments = %s, security_version = %d WHERE site_hash IS NULL",
			McpTokenManager::site_id(),
			\wp_get_environment_type(),
			McpTokenManager::security_version()
		)
	);

	if ( false === $bound ) {
		return;
	}

	// Les anciens préfixes contenaient 16 caractères du secret : seul « g2rd_ » est gardé.
	$erased = $wpdb->query(
		$wpdb->prepare( "UPDATE `{$table}` SET token_prefix = %s WHERE token_prefix LIKE %s", 'g2rd_', $wpdb->esc_like( 'g2rd_' ) . '%' )
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

	if ( false !== $erased ) {
		\update_option( 'g2rd_mcp_db_version_003', '1', false );
	}
}
