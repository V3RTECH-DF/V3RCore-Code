<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Audit;

use V3R\Core\Audit\AuditSchema;

final class AuditSchemaTest extends AuditTestCase {

	public function testInstalaUmaVezEGravaAVersao(): void {
		$this->assertSame( AuditSchema::VERSION, get_option( 'v3r_audit_schema_demo_auditoria' ) );

		$before = count( $this->db->log );
		$this->log()->boot();

		$this->assertCount( $before, $this->db->log );
	}

	public function testDbDeltaQueNaoCriaATabelaNaoMarcaAVersao(): void {
		$schema = new AuditSchema(
			$this->db, // @phpstan-ignore argument.type
			'outra_auditoria',
			static function (): void {
			}
		);

		$this->assertFalse( $schema->maybeInstall() );
		$this->assertFalse( get_option( 'v3r_audit_schema_outra_auditoria' ) );
	}

	public function testSqlNoFormatoDoDbDelta(): void {
		$sql = ( new AuditSchema( $this->db, 'demo_auditoria' ) )->createSql(); // @phpstan-ignore argument.type

		$this->assertStringContainsString( 'CREATE TABLE wp_demo_auditoria (', $sql );
		$this->assertStringContainsString( "PRIMARY KEY  (id),\n", $sql );

		foreach ( AuditSchema::COLUMNS as $column ) {
			$this->assertMatchesRegularExpression( "/^{$column} /m", $sql );
		}
	}

	public function testNomeDeTabelaComSqlERecusado(): void {
		$this->expectException( \InvalidArgumentException::class );
		new AuditSchema( $this->db, 'x; DROP TABLE y' ); // @phpstan-ignore argument.type
	}

	public function testRegisterAgendaDiarioUmaVezEDesagenda(): void {
		$log                                 = $this->log();
		$GLOBALS['v3r_core_test_cron_calls'] = array();
		$log->boot();
		$GLOBALS['v3r_core_test_cron_scheduled']['v3r_audit_retention_demo_auditoria'] = true;
		$log->boot();
		$log->unschedule();

		$this->assertSame(
			array(
				array( 'schedule', 'daily', 'v3r_audit_retention_demo_auditoria' ),
				array( 'clear', '', 'v3r_audit_retention_demo_auditoria' ),
			),
			$GLOBALS['v3r_core_test_cron_calls']
		);
	}

	/** @return array<string, array<int, callable>> */
	private static function actions(): array {
		return $GLOBALS['v3r_core_test_actions'];
	}

	public function testRegisterPrendeARetencaoNoGanchoAgendado(): void {
		$GLOBALS['v3r_core_test_actions'] = array();
		$log                              = $this->log();
		$log->register();

		$actions = self::actions();
		$this->assertSame( array( $log, 'runScheduledRetention' ), $actions['v3r_audit_retention_demo_auditoria'][0] );
		$this->assertSame( array( $log, 'boot' ), end( $actions['init'] ) );

		$GLOBALS['v3r_core_test_actions'] = array();
	}
}
