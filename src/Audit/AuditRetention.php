<?php
declare(strict_types=1);

namespace V3R\Core\Audit;

/**
 * Única peça que altera linhas já gravadas. Não recebe data de corte: anula IP
 * e navegador com mais de PROOF_DATA_DAYS e, se o plugin declarou prazo de
 * guarda, apaga as linhas vencidas. Repetir não muda nada.
 */
final class AuditRetention {

	/** Regra da casa (V3RCore-Code#72): não é configurável. */
	public const PROOF_DATA_DAYS = 180;

	public const BATCH_SIZE = 500;

	public const MAX_BATCHES = 20;

	private const DAY_SECONDS = 86400;

	/** @var \wpdb */
	private $db;

	/** @var string */
	private $table;

	/** @var int|null */
	private $rowDays;

	/**
	 * @param \wpdb    $db      Banco do WordPress.
	 * @param string   $table   Nome completo da tabela.
	 * @param int|null $rowDays Prazo de guarda das linhas. Nulo: nunca apaga.
	 *
	 * @throws \InvalidArgumentException Prazo menor que 1 dia.
	 */
	public function __construct( $db, string $table, ?int $rowDays = null ) {
		if ( null !== $rowDays && $rowDays < 1 ) {
			throw new \InvalidArgumentException( 'O prazo de guarda das linhas é de ao menos 1 dia, ou nulo.' );
		}

		$this->db      = $db;
		$this->table   = $table;
		$this->rowDays = $rowDays;
	}

	/**
	 * Um lote limitado por execução.
	 *
	 * @return array{anonymized: int, deleted: int, pending: bool} `pending`: sobrou trabalho.
	 *
	 * @throws AuditException Em falha do banco.
	 */
	public function run(): array {
		list( $anonymized, $pending ) = $this->inBatches(
			self::PROOF_DATA_DAYS,
			' AND ( ip IS NOT NULL OR user_agent IS NOT NULL )',
			"UPDATE {$this->table} SET ip = NULL, user_agent = NULL"
		);

		$deleted = 0;

		if ( null !== $this->rowDays ) {
			list( $deleted, $morePending ) = $this->inBatches( $this->rowDays, '', "DELETE FROM {$this->table}" );

			$pending = $pending || $morePending;
		}

		return array(
			'anonymized' => $anonymized,
			'deleted'    => $deleted,
			'pending'    => $pending,
		);
	}

	/**
	 * @return array{0: int, 1: bool} Linhas afetadas e se ainda pode haver mais.
	 *
	 * @throws AuditException Em falha do banco.
	 */
	private function inBatches( int $days, string $condition, string $command ): array {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * self::DAY_SECONDS );
		$total  = 0;

		for ( $batch = 0; $batch < self::MAX_BATCHES; $batch++ ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			// @phpstan-ignore-next-line argument.type (tabela e cláusulas são da biblioteca; os valores vão pelos marcadores)
			$ids = $this->db->get_col( (string) $this->db->prepare( "SELECT id FROM {$this->table} WHERE occurred_at < %s{$condition} ORDER BY id ASC LIMIT %d", $cutoff, self::BATCH_SIZE ) );

			if ( '' !== $this->db->last_error ) {
				throw new AuditException( 'Falha ao ler as linhas vencidas da auditoria.' );
			}

			if ( array() === $ids ) {
				return array( $total, false );
			}

			$list = implode( ',', array_map( 'intval', $ids ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			if ( false === $this->db->query( "{$command} WHERE id IN ({$list})" ) ) {
				throw new AuditException( 'Falha ao aplicar a retenção da auditoria.' );
			}

			$total += count( $ids );

			if ( count( $ids ) < self::BATCH_SIZE ) {
				return array( $total, false );
			}
		}

		return array( $total, true );
	}
}
