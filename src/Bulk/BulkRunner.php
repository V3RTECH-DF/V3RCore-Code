<?php
declare(strict_types=1);

namespace V3R\Core\Bulk;

use InvalidArgumentException;
use Throwable;
use V3R\Core\Support\Logger;

/**
 * Executor SÍNCRONO de ação em lote: para cada item autoriza, executa e
 * classifica. Nunca para no primeiro erro. Não há fila nem assíncrono aqui.
 */
final class BulkRunner {

	public const UNAVAILABLE_REASON = 'Item indisponível';
	public const FAILURE_REASON     = 'Falha ao processar este item. Tente de novo.';
	public const REJECTED_REASON    = 'Item recusado.';
	public const WARNING_REASON     = 'Concluído com ressalva.';

	private const MAX_REASON = 500;
	private const MAX_LABEL  = 200;
	private const MAX_ID     = 128;

	/** @var Logger */
	private $logger;

	/**
	 * @param Logger|null $logger Destino do erro técnico. Nulo usa error_log():
	 *                            falha de lote nunca fica sem rastro.
	 */
	public function __construct( ?Logger $logger = null ) {
		$this->logger = $logger ?? new Logger(
			static function ( string $level, string $message, array $context ): void {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( "v3r-core [{$level}] {$message} " . (string) json_encode( $context ) );
			}
		);
	}

	/**
	 * @param array<mixed>                  $ids       Ids escolhidos (inteiro positivo ou texto). Repetidos contam uma vez.
	 * @param callable(int|string): mixed   $authorize Só `true` libera. Texto: recusado com esse motivo. Qualquer
	 *                                                 outro retorno: recusado como "Item indisponível", sem rótulo
	 *                                                 (não revela se o item existe).
	 * @param callable(int|string): mixed   $execute   Sucesso: não devolva nada. BulkWarning: concluído com ressalva.
	 *                                                 `false` ou WP_Error: falho. BulkRejected: recusado. Outra exceção: falho.
	 * @param callable(int|string): ?string $label     Rótulo do item; chamado antes de executar.
	 * @param int|null                      $limit     Teto de itens. Nulo: sem teto. Acima dele nada é tocado.
	 * @throws BulkSelectionException Id inválido ou lote acima do teto.
	 * @throws InvalidArgumentException Teto menor que 1.
	 */
	public function run( array $ids, callable $authorize, callable $execute, ?callable $label = null, ?int $limit = null ): BulkResult {
		if ( null !== $limit && $limit < 1 ) {
			throw new InvalidArgumentException( 'O teto do lote deve ser um inteiro positivo.' );
		}

		$ids = $this->normalizeIds( $ids );

		if ( null !== $limit && count( $ids ) > $limit ) {
			throw BulkSelectionException::aboveLimit( count( $ids ), $limit );
		}

		$completed = array();
		$warnings  = array();
		$rejected  = array();
		$failed    = array();

		foreach ( $ids as $id ) {
			$name = null;

			try {
				$decision = $authorize( $id );

				if ( true !== $decision ) {
					if ( is_string( $decision ) ) {
						$rejected[] = new BulkItem( $id, $this->label( $label, $id ), $this->reason( $decision, self::REJECTED_REASON ) );
					} else {
						$rejected[] = new BulkItem( $id, null, self::UNAVAILABLE_REASON );
					}
					continue;
				}

				$name    = $this->label( $label, $id );
				$outcome = $execute( $id );

				if ( $outcome instanceof BulkWarning ) {
					$warnings[] = new BulkItem( $id, $name, $this->reason( $outcome->getReason(), self::WARNING_REASON ) );
				} elseif ( false === $outcome || $outcome instanceof \WP_Error ) {
					$this->log( $id, $outcome instanceof \WP_Error ? $outcome->get_error_message() : 'a execução devolveu false' );
					$failed[] = new BulkItem( $id, $name, self::FAILURE_REASON );
				} else {
					$completed[] = new BulkItem( $id, $name );
				}
			} catch ( BulkRejected $e ) {
				$rejected[] = new BulkItem( $id, $name ?? $this->label( $label, $id ), $this->reason( $e->getMessage(), self::REJECTED_REASON ) );
			} catch ( Throwable $e ) {
				$this->log( $id, get_class( $e ) . ': ' . $e->getMessage() );
				$failed[] = new BulkItem( $id, $name, self::FAILURE_REASON );
			}
		}

		return new BulkResult( $completed, $warnings, $rejected, $failed );
	}

	/**
	 * Inteiro em texto ("12") vira inteiro, para "12" e 12 serem o mesmo item.
	 * Id inválido recusa o lote: descartar em silêncio esconderia um item.
	 *
	 * @param array<mixed> $ids
	 * @return list<int|string>
	 * @throws BulkSelectionException Id inválido.
	 */
	private function normalizeIds( array $ids ): array {
		$unique = array();

		foreach ( $ids as $id ) {
			if ( is_string( $id ) ) {
				$id = trim( $id );
				if ( 1 === preg_match( '/^-?(0|[1-9][0-9]{0,17})$/', $id ) ) {
					$id = (int) $id;
				}
			}

			$valid = is_int( $id ) ? $id > 0 : ( is_string( $id ) && '' !== $id && strlen( $id ) <= self::MAX_ID );
			if ( ! $valid ) {
				throw BulkSelectionException::invalidId();
			}

			$unique[ (string) $id ] = $id;
		}

		return array_values( $unique );
	}

	/**
	 * Falha ao montar o rótulo não derruba o item: ele fica sem nome.
	 *
	 * @param callable|null $label
	 * @param int|string    $id
	 */
	private function label( ?callable $label, $id ): ?string {
		if ( null === $label ) {
			return null;
		}

		try {
			$name = $label( $id );
		} catch ( Throwable $e ) {
			$this->log( $id, 'rótulo: ' . $e->getMessage() );

			return null;
		}

		if ( ! is_string( $name ) || '' === trim( $name ) ) {
			return null;
		}

		return mb_substr( trim( $name ), 0, self::MAX_LABEL );
	}

	private function reason( string $reason, string $fallback ): string {
		return '' === trim( $reason ) ? $fallback : mb_substr( $reason, 0, self::MAX_REASON );
	}

	/**
	 * @param int|string $id
	 */
	private function log( $id, string $error ): void {
		try {
			$this->logger->error(
				'lote: item falhou',
				array(
					'id'    => $id,
					'error' => $error,
				)
			);
		} catch ( Throwable $e ) {
			return; // O destino do log nunca derruba o lote.
		}
	}
}
