<?php
declare(strict_types=1);

namespace V3R\Core\HumanProof;

/**
 * Segredo e nonces gastos em `wp_options`, por SQL direto, sem passar pela
 * API de opções nem por cache.
 *
 * Por que não `add_option()`: ele confere a existência (pelo cache) e depois
 * grava com `ON DUPLICATE KEY UPDATE`, ou seja, não é atômico — duas
 * requisições simultâneas podem as duas "criar" a mesma opção. `INSERT
 * IGNORE` sobre a chave única de `option_name` deixa exatamente uma inserir,
 * com ou sem cache de objeto, e nada que o cache despeje faz o nonce valer de
 * novo.
 *
 * Os nonces vencidos são apagados a cada consumo (varredura só do prefixo,
 * pelo índice de `option_name`), sem WP-Cron para agendar e desagendar. Apagar
 * o vencido é seguro porque a prova vencida é recusada antes de chegar aqui;
 * a folga de um minuto cobre relógios diferentes entre servidores.
 */
final class WordPressHumanProofStorage implements HumanProofStorageInterface {

	public const SECRET_OPTION = 'v3r_human_proof_secret';

	public const NONCE_PREFIX = 'v3r_hp_nonce_';

	private const CLEANUP_MARGIN_SECONDS = 60;

	/** @var object|null */
	private $db;

	/**
	 * @param object|null $db Um `wpdb`. Padrão: o `$wpdb` global, lido só quando usado.
	 */
	public function __construct( $db = null ) {
		$this->db = $db;
	}

	public function getSecret(): ?string {
		$db = $this->db();

		// @phpstan-ignore-next-line argument.type (o nome da tabela vem do próprio wpdb; os valores vão por %s)
		$sql   = $db->prepare( "SELECT option_value FROM {$db->options} WHERE option_name = %s", self::SECRET_OPTION );
		$value = $db->get_var( (string) $sql );

		if ( '' !== $db->last_error ) {
			throw new \RuntimeException( 'Falha ao ler o segredo da prova contra robô.' );
		}

		return null === $value ? null : (string) $value;
	}

	public function createSecret( string $secret ): string {
		$this->insertIgnore( self::SECRET_OPTION, $secret );

		$stored = $this->getSecret();

		if ( null === $stored ) {
			throw new \RuntimeException( 'Segredo da prova contra robô não foi gravado.' );
		}

		return $stored;
	}

	public function replaceSecret( string $expected, string $secret ): bool {
		$db = $this->db();

		// @phpstan-ignore-next-line argument.type (o nome da tabela vem do próprio wpdb; os valores vão por %s)
		$sql     = $db->prepare( "UPDATE {$db->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $secret, self::SECRET_OPTION, $expected );
		$changed = $db->query( (string) $sql );

		if ( false === $changed ) {
			throw new \RuntimeException( 'Falha ao trocar o segredo da prova contra robô.' );
		}

		return 1 === (int) $changed;
	}

	public function consumeNonce( string $nonce, int $expiresAt ): bool {
		// Em hexadecimal porque a coluna não distingue maiúsculas de minúsculas.
		$inserted = $this->insertIgnore( self::NONCE_PREFIX . hash( 'sha256', $nonce ), (string) $expiresAt );

		$this->deleteExpired( time() - self::CLEANUP_MARGIN_SECONDS );

		return $inserted;
	}

	private function insertIgnore( string $name, string $value ): bool {
		$db = $this->db();

		// @phpstan-ignore-next-line argument.type (o nome da tabela vem do próprio wpdb; os valores vão por %s)
		$sql      = $db->prepare( "INSERT IGNORE INTO {$db->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $value );
		$affected = $db->query( (string) $sql );

		if ( false === $affected ) {
			throw new \RuntimeException( 'Falha ao gravar na prova contra robô.' );
		}

		return 1 === (int) $affected;
	}

	/**
	 * Limpeza oportunista: se falhar, a prova segue valendo — sobra só linha
	 * velha, apagada na próxima.
	 */
	private function deleteExpired( int $before ): void {
		$db   = $this->db();
		$like = $db->esc_like( self::NONCE_PREFIX ) . '%';

		// @phpstan-ignore-next-line argument.type (o nome da tabela vem do próprio wpdb; os valores vão por %s e %d)
		$sql = $db->prepare( "DELETE FROM {$db->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d", $like, $before );
		$db->query( (string) $sql );
	}

	/**
	 * @return \wpdb
	 *
	 * @throws \RuntimeException Fora do WordPress.
	 */
	private function db() {
		$db = $this->db ?? ( $GLOBALS['wpdb'] ?? null );

		if ( ! is_object( $db ) ) {
			throw new \RuntimeException( 'Banco do WordPress indisponível.' );
		}

		/** @var \wpdb $db */
		return $db;
	}
}
