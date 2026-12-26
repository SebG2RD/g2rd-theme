<?php
/**
 * MCP Environment Policy
 *
 * Décide ce que le serveur MCP croit de son environnement réseau : l'adresse du
 * client, les en-têtes d'un proxy déclaré et les requêtes à refuser d'emblée.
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

	/** @var int Taille maximale d'une requête : au-dessus des 3 Mio de la file de confirmation. */
	private const MAX_REQUEST_BYTES = 4194304;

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

	/**
	 * Contrôle le transport avant toute lecture du contenu de la requête.
	 *
	 * @param \WP_REST_Request $request Requête entrante.
	 * @return array{status: int, message: string}|null Null si la requête est acceptable.
	 */
	public function transport_violation( \WP_REST_Request $request ): ?array {
		if ( ! $this->is_secure( $request ) && 'local' !== \wp_get_environment_type() ) {
			return [ 'status' => 403, 'message' => 'HTTPS required' ];
		}

		$hosts = $this->allowed_hosts();
		$host  = \strtolower( (string) \preg_replace( '/:\d+$/', '', (string) ( $request->get_header( 'host' ) ?? '' ) ) );
		if ( '' !== $host && ! \in_array( $host, $hosts, true ) ) {
			return [ 'status' => 403, 'message' => 'Host not allowed' ];
		}

		// Seuls les navigateurs envoient Origin : absent pour le bridge et les clients serveur.
		$origin = (string) ( $request->get_header( 'origin' ) ?? '' );
		if ( '' !== $origin && ! \in_array( \strtolower( (string) \wp_parse_url( $origin, \PHP_URL_HOST ) ), $hosts, true ) ) {
			return [ 'status' => 403, 'message' => 'Origin not allowed' ];
		}

		$limit = (int) \apply_filters( 'g2rd_mcp_max_request_bytes', self::MAX_REQUEST_BYTES );
		if ( \strlen( (string) $request->get_body() ) > $limit ) {
			return [ 'status' => 413, 'message' => 'Request too large' ];
		}

		return null;
	}

	/** @return bool True si la requête est arrivée chiffrée. */
	private function is_secure( \WP_REST_Request $request ): bool {
		return \is_ssl()
			|| ( $this->from_trusted_proxy() && 'https' === \strtolower( (string) ( $request->get_header( 'x-forwarded-proto' ) ?? '' ) ) );
	}

	/** @return array<int, string> Noms d'hôte du site, en minuscules. */
	private function allowed_hosts(): array {
		$hosts = [
			(string) \wp_parse_url( \home_url(), \PHP_URL_HOST ),
			(string) \wp_parse_url( \site_url(), \PHP_URL_HOST ),
		];

		/** Domaines supplémentaires du site (alias, domaine par langue). */
		return \array_map( 'strtolower', (array) \apply_filters( 'g2rd_mcp_allowed_hosts', $hosts ) );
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
