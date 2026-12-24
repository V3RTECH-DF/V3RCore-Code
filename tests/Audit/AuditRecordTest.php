<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Audit;

use V3R\Core\Audit\AuditActor;
use V3R\Core\Audit\AuditCatalog;
use V3R\Core\Audit\AuditEvent;
use V3R\Core\Audit\AuditException;

final class AuditRecordTest extends AuditTestCase {

	public function testGravaOsCamposEmUtc(): void {
		$start = gmdate( 'Y-m-d H:i:s' );
		$id    = $this->log()->record(
			$this->event()->on( 'item', 42 )->changes( array( 'nome' => 'Antes' ), array( 'nome' => 'Ação' ) )->organization( 3 )
		);
		$row   = $this->row( $id );

		$this->assertGreaterThanOrEqual( $start, $row['occurred_at'] );
		$this->assertLessThanOrEqual( gmdate( 'Y-m-d H:i:s' ), $row['occurred_at'] );
		$this->assertSame( array( 'user', '7', 'Ana', '3' ), array( $row['actor_type'], $row['actor_id'], $row['actor_label'], $row['organization_id'] ) );
		$this->assertSame( array( 'item.edited', 'item', '42' ), array( $row['action'], $row['object_type'], $row['object_id'] ) );
		$this->assertSame( '{"nome":"Antes"}', $row['before_state'] );
		$this->assertSame( '{"nome":"Ação"}', $row['after_state'] );
	}

	public function testCamposOpcionaisFicamNulosEIdTextoPassa(): void {
		$row = $this->row( $this->log()->record( AuditEvent::of( 'item.edited', AuditActor::system() )->on( 'option', 'meu_ajuste' ) ) );

		$this->assertSame( 'meu_ajuste', $row['object_id'] );

		foreach ( array( 'actor_id', 'actor_label', 'organization_id', 'before_state', 'after_state' ) as $column ) {
			$this->assertNull( $row[ $column ], $column );
		}
	}

	public function testAcaoComumNaoGravaIpNemNavegador(): void {
		$called = false;
		$log    = $this->log(
			null,
			static function () use ( &$called ): string {
				$called = true;

				return '192.0.2.1';
			}
		);
		$row    = $this->row( $log->record( $this->event() ) );

		$this->assertNull( $row['ip'] );
		$this->assertNull( $row['user_agent'] );
		$this->assertFalse( $called );
	}

	public function testAcaoDeProvaGravaRemoteAddrENaoOCabecalhoDoCliente(): void {
		$row = $this->row( $this->log()->record( $this->event( 'proposal.accepted' ) ) );

		$this->assertSame( '203.0.113.7', $row['ip'] );
		$this->assertSame( 'Navegador de teste', $row['user_agent'] );
	}

	public function testResolvedorDeIpParaProxyEValorInvalido(): void {
		$good = $this->log(
			null,
			static function (): string {
				return '2001:db8::1';
			}
		);
		$bad  = $this->log(
			null,
			static function (): string {
				return '198.51.100.9, 10.0.0.1';
			}
		);

		$this->assertSame( '2001:db8::1', $this->row( $good->record( $this->event( 'proposal.accepted' ) ) )['ip'] );
		$this->assertNull( $this->row( $bad->record( $this->event( 'proposal.accepted' ) ) )['ip'] );
	}

	public function testNavegadorLongoOuInvalidoECortadoSemRecusarAGravacao(): void {
		$_SERVER['HTTP_USER_AGENT'] = "a\nb\xC3" . str_repeat( 'x', 600 );

		$agent = (string) $this->row( $this->log()->record( $this->event( 'proposal.accepted' ) ) )['user_agent'];

		$this->assertSame( 500, mb_strlen( $agent ) );
		$this->assertTrue( mb_check_encoding( $agent, 'UTF-8' ) );
		$this->assertStringStartsWith( 'a b', $agent );
	}

	public function testAcaoForaDoCatalogoERecusada(): void {
		try {
			$this->log()->record( $this->event( 'item.removed' ) );
			$this->fail( 'Ação fora do catálogo foi aceita.' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertStringContainsString( 'item.removed', $e->getMessage() );
		}

		$this->assertSame( 0, $this->log()->page()['total'] );
	}

	public function testCatalogoRecusaRepeticaoEAcaoReservada(): void {
		foreach ( array( 'item.edited', AuditCatalog::EXPORTED, 'com espaço', '' ) as $name ) {
			try {
				$this->catalog()->add( $name, 'X' );
				$this->fail( "Aceitou '{$name}'." );
			} catch ( \InvalidArgumentException $e ) {
				$this->addToAssertionCount( 1 );
			}
		}
	}

	public function testObjetoLongoDemaisERecusadoEmVezDeCortado(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->log()->record( $this->event()->on( 'item', str_repeat( '9', 192 ) ) );
	}

	public function testFalhaDoBancoViraExcecaoParaOPluginDesfazer(): void {
		$this->db->failOn = 'INSERT';

		$this->expectException( AuditException::class );
		$this->log()->record( $this->event() );
	}

	public function testGravarNaoAbreNemFechaTransacaoPorContaPropria(): void {
		$this->db->query( 'BEGIN' );
		$this->log()->record( $this->event() );
		$this->db->query( 'ROLLBACK' );

		$this->assertSame( 0, $this->log()->page()['total'] );
		$this->assertStringContainsString( 'ENGINE=InnoDB', $this->schemaSql() );
	}

	private function schemaSql(): string {
		return ( new \V3R\Core\Audit\AuditSchema( $this->db, 'demo_auditoria' ) )->createSql(); // @phpstan-ignore argument.type
	}
}
