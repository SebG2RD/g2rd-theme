<?php
/**
 * MCP Environment Policy
 *
 * Décide ce que le serveur MCP croit de son environnement réseau : l'adresse du
 * client et, derrière un proxy déclaré, les en-têtes transmis.
 *
 * Exemple wp-config.php (adresses exactes, pas de plages CIDR) :
 *   define( 'G2RD_MCP_TRUSTED_PROXIES', [ '10.0.0.1', '10.0.0.2' ] );
 *
 * @package    G2RD
 * @since      1.45.0
 * @license    EUPL-1.2
 * @copyright  (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Network trust rules for the MCP endpoint.
 */
class McpEnvironmentPolicy {

	/** @var array<int, string> Adresses des proxys de confiance. */
	private array $trusted_proxies;

	/**
	 * @param array<int, string>|null $trusted_proxies Null : lit G2RD_MCP_TRUSTED_PROXIES.
	 */
	public function __construct( ?array $trusted_proxies = null ) {
		if ( null === $trusted_proxies ) {
			$trusted_proxies = \defined( 'G2RD_MCP_TRUSTED_PROXIES' ) && \is_array( \G2RD_MCP_TRUSTED_PROXIES )
				? \G2RD_MCP_TRUSTED_PROXIES
				: [];
		}

		$this->trusted_proxies = $trusted_proxies;
	}

	/**
	 * Adresse du client. X-Forwarded-For n'est lu que si la requête vient d'un proxy déclaré.
	 *
	 * @return string Adresse IP, ou 'unknown'.
	 */
	public function client_ip(): string {
		$remote = $this->remote_addr();

		if ( ! $this->from_trusted_proxy() ) {
			return $remote;
		}

		$forwarded = \sanitize_text_field( \wp_unslash( (string) ( $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- validé par filter_var ci-dessous.

		// Chaque proxy ajoute à droite : la partie gauche est écrite par le client.
		foreach ( \array_reverse( \explode( ',', $forwarded ) ) as $entry ) {
			$ip = \filter_var( \trim( $entry ), \FILTER_VALIDATE_IP );
			if ( false === $ip ) {
				break;
			}
			if ( ! \in_array( $ip, $this->trusted_proxies, true ) ) {
				return $ip;
			}
		}

		return $remote;
	}

	/** @return bool True si la connexion vient d'un proxy déclaré. */
	private function from_trusted_proxy(): bool {
		return \in_array( $this->remote_addr(), $this->trusted_proxies, true );
	}

	/** @return string REMOTE_ADDR validée, ou 'unknown'. */
	private function remote_addr(): string {
		$raw = \sanitize_text_field( \wp_unslash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- validé par filter_var.

		return (string) ( \filter_var( $raw, \FILTER_VALIDATE_IP ) ?: 'unknown' );
	}
}
