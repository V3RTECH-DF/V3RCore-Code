<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Audit;

use V3R\Core\Audit\AuditRetention;

final class AuditRetentionTest extends AuditTestCase {

	private const DAY = 86400;

	public function testAnulaIpENavegadorSoDepoisDe180DiasSemApagarALinha(): void {
		$old    = $this->log()->record( $this->event( 'proposal.accepted' )->on( 'proposal', 1 ) );
		$recent = $this->log()->record( $this->event( 'proposal.accepted' )->on( 'proposal', 2 ) );
		$this->age( $old, 180 * self::DAY + 120 );
		$this->age( $recent, 180 * self::DAY - 120 );
		$before = $this->row( $old );

		$this->log()->runScheduledRetention();

		$after = $this->row( $old );
		$this->assertNull( $after['ip'] );
		$this->assertNull( $after['user_agent'] );
		unset( $before['ip'], $before['user_agent'], $after['ip'], $after['user_agent'] );
		$this->assertSame( $before, $after );
		$this->assertSame( '203.0.113.7', $this->row( $recent )['ip'] );
		$this->assertSame( 'Navegador de teste', $this->row( $recent )['user_agent'] );
	}

	public function testAnulaONavegadorMesmoSemIp(): void {
		unset( $_SERVER['REMOTE_ADDR'] );
		$id = $this->log()->record( $this->event( 'proposal.accepted' ) );
		$this->age( $id, 181 * self::DAY );

		$this->log()->runScheduledRetention();

		$this->assertNull( $this->row( $id )['user_agent'] );
	}

	public function testSemPrazoDeGuardaNuncaApaga(): void {
		$id = $this->log()->record( $this->event() );
		$this->age( $id, 3650 * self::DAY );

		$this->log()->runScheduledRetention();

		$this->assertSame( 1, $this->log()->page()['total'] );
	}

	public function testPrazoDeGuardaApagaSoAsVencidasERepetirNaoMuda(): void {
		$expired = $this->log()->record( $this->event() );
		$kept    = $this->log()->record( $this->event() );
		$this->age( $expired, 365 * self::DAY + 120 );
		$this->age( $kept, 365 * self::DAY - 120 );
		$retention = new AuditRetention( $this->db, self::TABLE, 365 ); // @phpstan-ignore argument.type

		$this->assertSame( 1, $retention->run()['deleted'] );
		$this->assertSame(
			array(
				'anonymized' => 0,
				'deleted'    => 0,
				'pending'    => false,
			),
			$retention->run()
		);
		$this->assertSame( array(), $this->row( $expired ) );
		$this->assertNotSame( array(), $this->row( $kept ) );
	}

	public function testPrazoDeGuardaZeroERecusado(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->log( 0 );
	}

	public function testLoteLimitadoEContinuacaoAgendada(): void {
		$total = AuditRetention::BATCH_SIZE * AuditRetention::MAX_BATCHES + 1;
		$date  = gmdate( 'Y-m-d H:i:s', time() - 200 * self::DAY );
		$this->db->query(
			'INSERT INTO ' . self::TABLE . " (occurred_at, actor_type, action, ip)
			WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < {$total})
			SELECT '{$date}', 'system', 'proposal.accepted', '192.0.2.1' FROM n"
		);
		$remaining = 'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE ip IS NOT NULL';

		$this->log()->runScheduledRetention();

		$this->assertSame( '1', $this->db->get_var( $remaining ) );
		$this->assertSame( array( array( 'single', '', 'v3r_audit_retention_demo_auditoria' ) ), $GLOBALS['v3r_core_test_cron_calls'] );

		$this->log()->runScheduledRetention();

		$this->assertSame( '0', $this->db->get_var( $remaining ) );
		$this->assertCount( 1, $GLOBALS['v3r_core_test_cron_calls'] );
	}

	public function testFalhaDoBancoNaoEContadaComoSucesso(): void {
		$id = $this->log()->record( $this->event( 'proposal.accepted' ) );
		$this->age( $id, 181 * self::DAY );
		$this->db->failOn = 'UPDATE';

		$this->expectException( \V3R\Core\Audit\AuditException::class );
		( new AuditRetention( $this->db, self::TABLE ) )->run(); // @phpstan-ignore argument.type
	}
}
