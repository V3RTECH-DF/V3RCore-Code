<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set -- teste sem WordPress; o fuso diferente de UTC é o que o teste exercita.

namespace V3R\Core\Tests\Audit;

use PHPUnit\Framework\TestCase;
use V3R\Core\Audit\AuditActor;
use V3R\Core\Audit\AuditCatalog;
use V3R\Core\Audit\AuditEvent;
use V3R\Core\Audit\AuditLog;
use V3R\Core\Tests\Audit\Support\FakeWpdb;

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

abstract class AuditTestCase extends TestCase {

	protected const TABLE = 'wp_demo_auditoria';

	/** @var FakeWpdb */
	protected $db;

	/** @var array<mixed> */
	private $server;

	/** @var string */
	private $timezone;

	protected function setUp(): void {
		$this->db       = new FakeWpdb();
		$this->server   = $_SERVER;
		$this->timezone = date_default_timezone_get();

		$GLOBALS['v3r_core_test_options']        = array();
		$GLOBALS['v3r_core_test_cron_calls']     = array();
		$GLOBALS['v3r_core_test_cron_scheduled'] = array();

		// Fuso diferente de UTC: data local gravada por engano aparece.
		date_default_timezone_set( 'America/Sao_Paulo' );

		$_SERVER['REMOTE_ADDR']          = '203.0.113.7';
		$_SERVER['HTTP_USER_AGENT']      = 'Navegador de teste';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9';

		$this->log()->boot();

		// O agendamento da preparação não é o que os testes observam.
		$GLOBALS['v3r_core_test_cron_calls'] = array();
	}

	protected function tearDown(): void {
		$_SERVER = $this->server;
		date_default_timezone_set( $this->timezone );

		$GLOBALS['v3r_core_test_options']        = array();
		$GLOBALS['v3r_core_test_cron_calls']     = array();
		$GLOBALS['v3r_core_test_cron_scheduled'] = array();
	}

	protected function catalog(): AuditCatalog {
		return ( new AuditCatalog() )
			->add( 'item.edited', 'Item editado' )
			->addProof( 'proposal.accepted', 'Proposta aceita' );
	}

	protected function log( ?int $rowDays = null, ?callable $ipResolver = null ): AuditLog {
		return new AuditLog( 'demo_auditoria', $this->catalog(), $rowDays, $ipResolver, $this->db, array( $this->db, 'dbDelta' ) );
	}

	protected function event( string $action = 'item.edited' ): AuditEvent {
		return AuditEvent::of( $action, AuditActor::user( 7, 'Ana' ) );
	}

	/** Envelhece uma linha direto no banco: a biblioteca não aceita data de fora. */
	protected function age( int $id, int $seconds ): void {
		$date = gmdate( 'Y-m-d H:i:s', time() - $seconds );
		$this->db->query( 'UPDATE ' . self::TABLE . " SET occurred_at = '{$date}' WHERE id = {$id}" );
	}

	/** @return array<string, string|null> */
	protected function row( int $id ): array {
		return $this->db->get_results( 'SELECT * FROM ' . self::TABLE . " WHERE id = {$id}" )[0] ?? array();
	}
}
