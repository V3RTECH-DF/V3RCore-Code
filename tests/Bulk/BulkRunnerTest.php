<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Bulk;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use V3R\Core\Bulk\BulkItem;
use V3R\Core\Bulk\BulkRejected;
use V3R\Core\Bulk\BulkResult;
use V3R\Core\Bulk\BulkRunner;
use V3R\Core\Bulk\BulkSelectionException;
use V3R\Core\Bulk\BulkWarning;
use V3R\Core\Support\Logger;

final class BulkRunnerTest extends TestCase {

	/** @var list<array{string, string, array<string, mixed>}> */
	private array $log = array();

	private function runner(): BulkRunner {
		return new BulkRunner(
			new Logger(
				function ( string $level, string $message, array $context ): void {
					$this->log[] = array( $level, $message, $context );
				}
			)
		);
	}

	private static function allow(): callable {
		return static function (): bool {
			return true;
		};
	}

	/**
	 * @param BulkItem[] $items
	 * @return list<int|string>
	 */
	private static function ids( array $items ): array {
		return array_values(
			array_map(
				static function ( BulkItem $item ) {
					return $item->getId();
				},
				$items
			)
		);
	}

	public function test_each_outcome_lands_in_its_own_bucket_and_errors_do_not_stop_the_batch(): void {
		$executed = array();
		$result   = $this->runner()->run(
			array( 1, 2, 3, 4, 5, 6, 7 ),
			self::allow(),
			static function ( $id ) use ( &$executed ) {
				$executed[] = $id;
				if ( 1 === $id ) {
					throw new RuntimeException( 'SQLSTATE[HY000] tabela wp_x' );
				}
				if ( 2 === $id ) {
					throw new BulkRejected( 'Já está paga.' );
				}
				if ( 3 === $id ) {
					return new BulkWarning( 'O aviso não saiu.' );
				}
				if ( 4 === $id ) {
					return false;
				}
				if ( 5 === $id ) {
					return new \WP_Error( 'db', 'Deadlock na linha 3' );
				}
				if ( 6 === $id ) {
					throw new \TypeError( 'argumento errado' );
				}

				return null;
			},
			static function ( $id ): string {
				return "Item {$id}";
			}
		);

		self::assertSame( array( 1, 2, 3, 4, 5, 6, 7 ), $executed, 'não pode parar no primeiro erro' );
		self::assertSame( array( 7 ), self::ids( $result->getCompleted() ) );
		self::assertSame( array( 3 ), self::ids( $result->getCompletedWithWarning() ) );
		self::assertSame( array( 2 ), self::ids( $result->getRejected() ) );
		self::assertSame( array( 1, 4, 5, 6 ), self::ids( $result->getFailed() ) );
		self::assertSame( 'Já está paga.', $result->getRejected()[0]->getReason() );
		self::assertSame( 'O aviso não saiu.', $result->getCompletedWithWarning()[0]->getReason() );
		self::assertSame( 7, $result->total() );
	}

	public function test_technical_message_never_reaches_the_response_but_reaches_the_log(): void {
		$result = $this->runner()->run(
			array( 9, 10 ),
			self::allow(),
			static function ( $id ) {
				if ( 9 === $id ) {
					throw new RuntimeException( 'SQLSTATE segredo' );
				}

				return new \WP_Error( 'db', 'Deadlock interno' );
			}
		);

		$json = (string) json_encode( $result );
		self::assertStringNotContainsString( 'SQLSTATE', $json );
		self::assertStringNotContainsString( 'Deadlock', $json );
		self::assertSame( BulkRunner::FAILURE_REASON, $result->getFailed()[0]->getReason() );
		self::assertCount( 2, $this->log );
		self::assertStringContainsString( 'SQLSTATE segredo', $this->log[0][2]['error'] );
		self::assertSame( 9, $this->log[0][2]['id'] );
		self::assertStringContainsString( 'Deadlock interno', $this->log[1][2]['error'] );
	}

	public function test_only_true_authorizes_and_unavailable_items_are_not_revealed(): void {
		$executed = array();
		$labelled = array();
		$answers  = array(
			1 => true,
			2 => false,
			3 => 'Só o financeiro pode.',
			4 => null,
			5 => 1,
			6 => new \WP_Error( 'x', 'y' ),
		);
		$result   = $this->runner()->run(
			array_keys( $answers ),
			static function ( $id ) use ( $answers ) {
				return $answers[ $id ];
			},
			static function ( $id ) use ( &$executed ): void {
				$executed[] = $id;
			},
			static function ( $id ) use ( &$labelled ): string {
				$labelled[] = $id;

				return "Item {$id}";
			}
		);

		self::assertSame( array( 1 ), $executed );
		self::assertSame( array( 1, 3 ), $labelled, 'item indisponível nunca tem o rótulo consultado' );
		self::assertSame( array( 2, 3, 4, 5, 6 ), self::ids( $result->getRejected() ) );
		self::assertNull( $result->getRejected()[0]->getLabel() );
		self::assertSame( BulkRunner::UNAVAILABLE_REASON, $result->getRejected()[0]->getReason() );
		self::assertSame( 'Item 3', $result->getRejected()[1]->getLabel() );
		self::assertSame( 'Só o financeiro pode.', $result->getRejected()[1]->getReason() );
	}

	public function test_exceptions_from_authorization_are_classified_like_execution(): void {
		$result = $this->runner()->run(
			array( 1, 2, 3 ),
			static function ( $id ): bool {
				if ( 1 === $id ) {
					throw new BulkRejected( 'Encerrado.' );
				}
				if ( 2 === $id ) {
					throw new RuntimeException( 'banco fora' );
				}

				return true;
			},
			static function (): void {}
		);

		self::assertSame( array( 1 ), self::ids( $result->getRejected() ) );
		self::assertSame( array( 2 ), self::ids( $result->getFailed() ) );
		self::assertSame( array( 3 ), self::ids( $result->getCompleted() ) );
	}

	public function test_duplicate_ids_are_processed_and_counted_once(): void {
		$calls  = 0;
		$result = $this->runner()->run(
			array( 5, '5', 5, ' 5 ', 'abc', 'abc' ),
			self::allow(),
			static function () use ( &$calls ): void {
				++$calls;
			}
		);

		self::assertSame( 2, $calls );
		self::assertSame( array( 5, 'abc' ), self::ids( $result->getCompleted() ) );
		self::assertSame( 2, $result->total() );
	}

	/** @return array<string, array{mixed}> */
	public function invalidIds(): array {
		return array(
			'zero'       => array( 0 ),
			'zero texto' => array( '0' ),
			'negativo'   => array( '-3' ),
			'vazio'      => array( '' ),
			'booleano'   => array( true ),
			'array'      => array( array( 1 ) ),
			'decimal'    => array( 1.5 ),
			'nulo'       => array( null ),
		);
	}

	/**
	 * @dataProvider invalidIds
	 * @param mixed $bad
	 */
	public function test_an_invalid_id_refuses_the_whole_batch_instead_of_being_dropped( $bad ): void {
		$calls = 0;
		try {
			$this->runner()->run(
				array( 1, $bad ),
				self::allow(),
				static function () use ( &$calls ): void {
					++$calls;
				}
			);
			self::fail( 'deveria recusar' );
		} catch ( BulkSelectionException $e ) {
			self::assertSame( 'selecao_invalida', $e->getErrorCode() );
		}
		self::assertSame( 0, $calls );
	}

	public function test_above_the_limit_nothing_is_touched(): void {
		$calls = 0;
		$touch = static function () use ( &$calls ): bool {
			++$calls;

			return true;
		};

		try {
			$this->runner()->run( array( 1, 2, 3 ), $touch, $touch, null, 2 );
			self::fail( 'deveria recusar' );
		} catch ( BulkSelectionException $e ) {
			$error = $e->toWpError();
			self::assertSame( 'lote_acima_do_teto', $error->get_error_code() );
			self::assertSame(
				array(
					'status'   => 422,
					'contagem' => 3,
					'teto'     => 2,
				),
				$error->get_error_data()
			);
		}
		self::assertSame( 0, $calls, 'nem autorização pode rodar' );
	}

	public function test_at_the_limit_after_deduplication_the_batch_runs_and_without_limit_nothing_is_cut(): void {
		$noop = static function (): void {};

		self::assertSame( 2, $this->runner()->run( array( 1, 2, 2 ), self::allow(), $noop, null, 2 )->total() );
		self::assertSame( 1000, $this->runner()->run( range( 1, 1000 ), self::allow(), $noop )->total() );
	}

	public function test_a_non_positive_limit_is_a_programming_error(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->runner()->run( array(), self::allow(), static function (): void {}, null, 0 );
	}

	public function test_a_failing_label_or_log_sink_does_not_change_the_outcome(): void {
		$runner = new BulkRunner(
			new Logger(
				static function (): void {
					throw new RuntimeException( 'log fora' );
				}
			)
		);
		$result = $runner->run(
			array( 1, 2 ),
			self::allow(),
			static function ( $id ): void {
				if ( 1 === $id ) {
					throw new RuntimeException( 'x' );
				}
			},
			static function (): string {
				throw new RuntimeException( 'sem nome' );
			}
		);

		self::assertSame( array( 2 ), self::ids( $result->getCompleted() ) );
		self::assertSame( array( 1 ), self::ids( $result->getFailed() ) );
		self::assertNull( $result->getCompleted()[0]->getLabel() );
	}

	public function test_the_rest_shape_is_stable(): void {
		$result = new BulkResult(
			array( new BulkItem( 1, 'Ana' ) ),
			array(),
			array( new BulkItem( 2, null, 'Item indisponível' ) ),
			array()
		);

		self::assertSame(
			'{"concluidos":[{"id":1,"nome":"Ana"}],"recusados":[{"id":2,"nome":null,"motivo":"Item indisponível"}],"falhos":[],'
			. '"contagens":{"concluidos":1,"concluidosComRessalva":0,"recusados":1,"falhos":0,"total":2}}',
			json_encode( $result, JSON_UNESCAPED_UNICODE )
		);

		$warned = new BulkResult( array(), array( new BulkItem( 3, null, 'aviso' ) ) );
		self::assertArrayHasKey( 'concluidosComRessalva', $warned->toArray() );
	}

	public function test_a_result_cannot_hold_the_same_item_twice(): void {
		$this->expectException( InvalidArgumentException::class );
		new BulkResult( array( new BulkItem( 1 ) ), array(), array( new BulkItem( 1, null, 'x' ) ) );
	}
}
