<?php
/**
 * Tâche planifiée du serveur MCP : intégrité du journal, conservation, alertes.
 *
 * @package   G2RD
 * @since     1.47.0
 * @license   EUPL-1.2
 * @copyright (c) 2026 Sebastien GERARD
 */

namespace G2RD;

/**
 * Vérifie le journal, applique sa conservation et prévient l'administrateur.
 */
class McpMaintenance {

	public const HOOK = 'g2rd_mcp_maintenance';

	/** Option : dernier rapport d'intégrité. */
	public const REPORT_OPTION = 'g2rd_mcp_integrity';

	/** Une même alerte n'est pas renvoyée avant ce délai. */
	private const ALERT_WINDOW = 21600;

	/** @var McpAuditLog Journal. */
	private McpAuditLog $audit;

	/** @var McpRateLimiter Compteurs. */
	private McpRateLimiter $limiter;

	/** @var McpAnomalyDetector Détecteur. */
	private McpAnomalyDetector $anomalies;

	/**
	 * @param McpAuditLog|null        $audit     Journal.
	 * @param McpRateLimiter|null     $limiter   Compteurs.
	 * @param McpAnomalyDetector|null $anomalies Détecteur.
	 */
	public function __construct( ?McpAuditLog $audit = null, ?McpRateLimiter $limiter = null, ?McpAnomalyDetector $anomalies = null ) {
		$crypto          = new McpEncryption();
		$this->audit     = $audit ?? new McpAuditLog( $crypto );
		$this->limiter   = $limiter ?? new McpRateLimiter( $crypto );
		$this->anomalies = $anomalies ?? new McpAnomalyDetector();
	}

	/** @return void */
	public function register_hooks(): void {
		\add_action( self::HOOK, [ $this, 'run' ] );
		\add_action( 'init', [ $this, 'schedule' ] );
		\add_action( 'switch_theme', [ $this, 'unschedule' ] );
	}

	/** @return void */
	public function schedule(): void {
		if ( ! \wp_next_scheduled( self::HOOK ) ) {
			\wp_schedule_event( \time(), 'hourly', self::HOOK );
		}
	}

	/** @return void */
	public function unschedule(): void {
		\wp_clear_scheduled_hook( self::HOOK );
	}

	/** @return void */
	public function run(): void {
		$this->limiter->prune();
		( new McpJobs() )->recover();
		( new McpHistory( new McpEncryption() ) )->prune();

		if ( $this->verify()['valid'] ) {
			$this->audit->purge( true );
		}

		foreach ( $this->anomalies->detect() as $anomaly ) {
			if ( 'medium' === $anomaly['severity'] ) {
				continue;
			}
			$detail  = (array) $anomaly['detail'];
			$subject = (string) ( $detail['ip_address'] ?? $detail['token_id'] ?? '' );
			$lines   = [];
			foreach ( $detail as $key => $value ) {
				$lines[] = "{$key} : {$value}";
			}
			$this->alert( $anomaly['type'] . '|' . $subject, "activité anormale ({$anomaly['type']})", \implode( "\n", $lines ) );
		}
	}

	/**
	 * Vérifie le journal, mémorise le rapport et alerte s'il est rompu.
	 *
	 * @return array{valid: bool, checked: int, broken_at: int|null, checked_at: string}
	 */
	public function verify(): array {
		$report = $this->audit->verify_integrity() + [ 'checked_at' => \gmdate( 'c' ) ];
		\update_option( self::REPORT_OPTION, $report, false );

		if ( ! $report['valid'] ) {
			$this->alert( 'integrity', 'journal d\'audit altéré', 'La chaîne du journal est rompue à l\'entrée ' . ( $report['broken_at'] ?? 'inconnue' ) . '. La purge est suspendue.' );
		}

		return $report;
	}

	/**
	 * Envoie une alerte par e-mail, au plus une fois par sujet dans la fenêtre.
	 *
	 * @param string $key   Sujet de l'alerte.
	 * @param string $title Objet du message.
	 * @param string $body  Corps, sans secret.
	 * @return void
	 */
	private function alert( string $key, string $title, string $body ): void {
		if ( 1 !== $this->limiter->hit( 'alert', $key, self::ALERT_WINDOW ) ) {
			return;
		}

		\wp_mail(
			(string) \get_option( 'admin_email' ),
			'[MCP] Alerte : ' . $title,
			$body . "\n\nSite : " . \home_url() . "\nDétail dans la page d'options G2RD, onglet Tokens (journal d'audit)."
		);
	}
}
