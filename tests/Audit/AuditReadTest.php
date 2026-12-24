<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set -- teste sem WordPress; o fuso diferente de UTC é o que o teste exercita.

namespace V3R\Core\Tests\Audit;

use DateTimeImmutable;
use V3R\Core\Audit\AuditActor;
use V3R\Core\Audit\AuditCatalog;
use V3R\Core\Audit\AuditEvent;
use V3R\Core\Audit\AuditException;
use V3R\Core\Audit\AuditFilter;
use V3R\Core\Audit\AuditLog;
use V3R\Core\Audit\AuditRetention;

final class AuditReadTest extends AuditTestCase {

	/** Três linhas em datas conhecidas; a mais nova por data NÃO é a de maior id. */
	private function seed(): void {
		$log = $this->log();
		$log->record( $this->event()->on( 'item', 1 )->organization( 1 ) );
		$log->record( AuditEvent::of( 'proposal.accepted', AuditActor::subject( 9, 'Titular' ) )->on( 'proposal', 2 )->organization( 2 ) );
		$log->record( AuditEvent::of( 'item.edited', AuditActor::system( 'cron' ) )->on( 'item', 3 )->organization( 1 ) );

		foreach ( array(
			1 => '2026-03-02 00:00:00',
			2 => '2026-03-03 00:00:00',
			3 => '2026-03-01 00:00:00',
		) as $id => $date ) {
			$this->db->query( 'UPDATE ' . self::TABLE . " SET occurred_at = '{$date}' WHERE id = {$id}" );
		}
	}

	/** @return array<int, int> */
	private function ids( ?AuditFilter $filter ): array {
		return array_column( $this->log()->page( $filter )['items'], 'id' );
	}

	public function testCadaFiltroRestringe(): void {
		$this->seed();
		$filter = new AuditFilter();

		$this->assertSame( array( 2, 1, 3 ), $this->ids( null ) );
		$this->assertSame( array( 2, 1 ), $this->ids( $filter->since( new DateTimeImmutable( '2026-03-02 00:00:00 UTC' ) ) ) );
		$this->assertSame( array( 3 ), $this->ids( $filter->before( new DateTimeImmutable( '2026-03-02 00:00:00 UTC' ) ) ) );
		// Meia-noite de São Paulo é 03h UTC.
		$this->assertSame( array( 2 ), $this->ids( $filter->since( new DateTimeImmutable( '2026-03-02 00:00:00 -03:00' ) ) ) );
		$this->assertSame( array( 2 ), $this->ids( $filter->actor( AuditActor::SUBJECT ) ) );
		$this->assertSame( array( 1 ), $this->ids( $filter->actor( AuditActor::USER, 7 ) ) );
		$this->assertSame( array(), $this->ids( $filter->actor( AuditActor::USER, 8 ) ) );
		$this->assertSame( array( 2 ), $this->ids( $filter->action( 'proposal.accepted' ) ) );
		$this->assertSame( array( 1, 3 ), $this->ids( $filter->object( 'item' ) ) );
		$this->assertSame( array( 3 ), $this->ids( $filter->object( 'item', 3 ) ) );
		$this->assertSame( array( 1, 3 ), $this->ids( $filter->organization( 1 ) ) );
		$this->assertSame( array( 1 ), $this->ids( $filter->organization( 1 )->object( 'item', '1' ) ) );
		$this->assertSame( array(), $this->ids( $filter->action( "x' OR '1'='1" ) ) );
	}

	public function testFiltroInvalidoEExcecaoENaoEIgnorado(): void {
		$invalid = array(
			static function (): void {
				( new AuditFilter() )->organization( 0 );
			},
			static function (): void {
				( new AuditFilter() )->actor( 'admin' );
			},
			static function (): void {
				( new AuditFilter() )->action( '' );
			},
		);

		foreach ( $invalid as $call ) {
			try {
				$call();
				$this->fail( 'Filtro inválido aceito.' );
			} catch ( \InvalidArgumentException $e ) {
				$this->addToAssertionCount( 1 );
			}
		}
	}

	public function testPaginacaoEFormatoDoItem(): void {
		$this->seed();
		$second = $this->log()->page( null, 2, 2 );

		$this->assertSame( array( 3, 2, 2, 2 ), array( $second['total'], $second['page'], $second['perPage'], $second['totalPages'] ) );
		$this->assertSame( array( 3 ), array_column( $second['items'], 'id' ) );
		$this->assertSame( '2026-03-01T00:00:00Z', $second['items'][0]['occurredAt'] );
		$this->assertSame( 'Item editado', $second['items'][0]['actionLabel'] );
		$this->assertSame( 200, $this->log()->page( null, 1, 100000 )['perPage'] );
	}

	public function testFalhaDeLeituraNaoPareceListaVazia(): void {
		$this->db->failOn = 'SELECT';

		$this->expectException( AuditException::class );
		$this->log()->page();
	}

	public function testExportEscreveOFiltradoERegistraASiMesmo(): void {
		$this->seed();
		$stream = fopen( 'php://memory', 'w+' );
		$this->assertIsResource( $stream );

		$written = $this->log()->exportCsv( $stream, AuditActor::user( 5, 'Bia' ), ( new AuditFilter() )->organization( 1 ) );

		rewind( $stream );
		$lines = explode( "\n", trim( (string) stream_get_contents( $stream ) ) );
		$this->assertSame( 2, $written );
		$this->assertCount( 3, $lines );
		$this->assertStringStartsWith( "\xEF\xBB\xBF", $lines[0] );
		$this->assertStringContainsString( '2026-03-02 00:00:00', $lines[1] );
		$this->assertStringContainsString( '2026-03-01 00:00:00', $lines[2] );

		$record = $this->log()->page( ( new AuditFilter() )->action( AuditCatalog::EXPORTED ) )['items'];
		$this->assertCount( 1, $record );
		$this->assertSame( array( 'user', 5, 1 ), array( $record[0]['actorType'], $record[0]['actorId'], $record[0]['organizationId'] ) );
		$this->assertSame(
			array(
				'filters' => array( 'organization_id' => 1 ),
				'rows'    => 2,
			),
			$record[0]['after']
		);
		$this->assertNull( $record[0]['ip'] );
	}

	public function testExportSemRegistroNaoEntregaNada(): void {
		$this->seed();
		$this->db->failOn = 'INSERT';
		$stream           = fopen( 'php://memory', 'w+' );
		$this->assertIsResource( $stream );

		try {
			$this->log()->exportCsv( $stream, AuditActor::user( 5 ) );
			$this->fail( 'Exportou sem registrar.' );
		} catch ( AuditException $e ) {
			$this->assertSame( 0, ftell( $stream ) );
		}
	}

	public function testExportPassaDeUmLoteSemRepetirNemPular(): void {
		$this->db->query(
			'INSERT INTO ' . self::TABLE . " (occurred_at, actor_type, action, object_id)
			WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 1203)
			SELECT CASE WHEN i % 2 THEN '2026-01-01 00:00:00' ELSE '2026-01-02 00:00:00' END, 'system', 'item.edited', i FROM n"
		);
		$stream = fopen( 'php://memory', 'w+' );
		$this->assertIsResource( $stream );

		$this->assertSame( 1203, $this->log()->exportCsv( $stream, AuditActor::system() ) );

		rewind( $stream );
		fgetcsv( $stream, 0, ';', '"', '' );
		$ids = array();

		while ( false !== ( $line = fgetcsv( $stream, 0, ';', '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$ids[] = (string) ( $line[7] ?? '' );
		}

		$this->assertCount( 1203, $ids );
		$this->assertCount( 1203, array_unique( $ids ) );
	}

	public function testCelulaQueViraFormulaEDesarmada(): void {
		$_SERVER['HTTP_USER_AGENT'] = '=HYPERLINK("http://exemplo.test")';
		$this->log()->record( $this->event( 'proposal.accepted' ) );
		$stream = fopen( 'php://memory', 'w+' );
		$this->assertIsResource( $stream );

		$this->log()->exportCsv( $stream, AuditActor::system() );

		rewind( $stream );
		$this->assertStringContainsString( "'=HYPERLINK", (string) stream_get_contents( $stream ) );
	}

	public function testNaoHaCaminhoPublicoDeEdicaoOuExclusao(): void {
		$public = static function ( string $type ): array {
			$names = array();

			// @phpstan-ignore-next-line argument.type (recebe só as duas classes abaixo)
			foreach ( ( new \ReflectionClass( $type ) )->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
				$names[] = $method->getName();
			}

			sort( $names );

			return $names;
		};

		$this->assertSame(
			array( '__construct', 'boot', 'catalog', 'exportCsv', 'page', 'record', 'register', 'runScheduledRetention', 'tableName', 'unschedule' ),
			$public( AuditLog::class )
		);
		$this->assertSame( array( '__construct', 'run' ), $public( AuditRetention::class ) );

		$from = count( $this->db->log );
		$this->seedWithoutAging();
		$this->log()->page();
		$stream = fopen( 'php://memory', 'w+' );
		$this->assertIsResource( $stream );
		$this->log()->exportCsv( $stream, AuditActor::system() );

		foreach ( array_slice( $this->db->log, $from ) as $sql ) {
			$this->assertMatchesRegularExpression( '/^(SELECT|INSERT) /', $sql );
		}
	}

	private function seedWithoutAging(): void {
		$this->log()->record( $this->event() );
	}
}
