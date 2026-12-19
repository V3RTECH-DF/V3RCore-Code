<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Admin\Nav;

use PHPUnit\Framework\TestCase;
use V3R\Core\Admin\Nav\Registry;
use V3R\Core\Admin\Nav\Screen;

/**
 * V3RCore-Code#38 — o identificador de tela vira `?page=<slug>`, espaço
 * GLOBAL do WordPress. Dois plugins declarando o mesmo slug colidem sem erro
 * (o último a registrar vence). Cada plugin embute a própria cópia
 * prefixada da biblioteca, então o registro dos slugs é compartilhado por
 * uma global de nome fixo — mesmo padrão do `MenuOrder` — e a repetição
 * entre plugins vira AVISO ao desenvolvedor (`_doing_it_wrong`), nunca erro
 * em produção.
 *
 * Duas cópias são simuladas como em `MenuOrderCoexistenceTest`: o fonte é
 * recarregado sob outro namespace, com outro estado estático — o que o
 * Strauss faz no empacotamento.
 */
final class RegistrySlugCollisionTest extends TestCase {

	private const OTHER_NAMESPACE = 'V3RCoreTestOutraCopiaRegistry\\Vendor\\V3R\\Core\\Admin\\Nav';

	protected function setUp(): void {
		Registry::resetSharedOwnersForTests();
		$GLOBALS['v3r_core_test_doing_it_wrong'] = array();
		self::loadOtherCopy();
	}

	protected function tearDown(): void {
		Registry::resetSharedOwnersForTests();
		$GLOBALS['v3r_core_test_doing_it_wrong'] = array();
	}

	private static function loadOtherCopy(): void {
		if ( class_exists( self::OTHER_NAMESPACE . '\\Registry', false ) ) {
			return;
		}

		$src = dirname( __DIR__, 3 ) . '/src/Admin/Nav/';

		foreach ( array( 'Screen', 'Group', 'Registry' ) as $class ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lê o fonte da própria biblioteca em disco, não uma URL remota.
			$code = file_get_contents( $src . $class . '.php' );

			self::assertIsString( $code, "Fonte de {$class} ilegível — sem ele o teste não prova nada." );

			$code = str_replace(
				'namespace V3R\\Core\\Admin\\Nav;',
				'namespace ' . self::OTHER_NAMESPACE . ';',
				$code
			);
			$code = preg_replace( '/^<\?php\s*declare\(strict_types=1\);/', '', $code );

			eval( $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- carrega uma segunda cópia da própria biblioteca sob outro namespace, o que o Strauss faz no empacotamento; é o objeto deste teste.
		}
	}

	/** @return array<int, array{function: string, message: string, version: string}> */
	private function warnings(): array {
		/** @var array<int, array{function: string, message: string, version: string}> $warnings */
		$warnings = $GLOBALS['v3r_core_test_doing_it_wrong'];

		return $warnings;
	}

	public function test_mesmo_slug_em_dois_plugins_gera_aviso_nomeando_os_dois_e_o_slug(): void {
		$flow = new Registry( 'v3rflow' );
		$lgpd = new Registry( 'v3rlgpd' );

		$flow->add( new Screen( 'painel', 'Painel', null, 'perm' ) );
		self::assertSame( array(), $this->warnings(), 'Primeira declaração não é colisão.' );

		$lgpd->add( new Screen( 'painel', 'Painel', null, 'perm' ) );

		$warnings = $GLOBALS['v3r_core_test_doing_it_wrong'];
		self::assertIsArray( $warnings );
		self::assertCount( 1, $warnings );
		$message = (string) ( $warnings[0]['message'] ?? '' );
		self::assertStringContainsString( 'painel', $message );
		self::assertStringContainsString( 'v3rflow', $message );
		self::assertStringContainsString( 'v3rlgpd', $message );
	}

	public function test_colisao_entre_copias_prefixadas_da_biblioteca_e_detectada(): void {
		/** @var class-string<Registry> $otherRegistry */
		$otherRegistry = self::OTHER_NAMESPACE . '\\Registry';
		/** @var class-string<Screen> $otherScreen */
		$otherScreen = self::OTHER_NAMESPACE . '\\Screen';

		// Instâncias das classes da OUTRA cópia (duck typing, como no site).
		$daOutraCopia = new $otherRegistry( 'v3rhelp' );
		$daOutraCopia->add( new $otherScreen( 'dashboard', 'Dashboard', null, 'perm' ) );

		$nossa = new Registry( 'v3revent' );
		$nossa->add( new Screen( 'dashboard', 'Dashboard', null, 'perm' ) );

		self::assertCount( 1, $this->warnings(), 'O registro precisa ser compartilhado entre cópias — senão a colisão que importa nunca é vista.' );
		self::assertStringContainsString( 'v3rhelp', $this->warnings()[0]['message'] );
		self::assertStringContainsString( 'v3revent', $this->warnings()[0]['message'] );
		self::assertStringContainsString( 'dashboard', $this->warnings()[0]['message'] );
	}

	public function test_slugs_diferentes_ou_prefixados_nao_geram_aviso(): void {
		// Controle negativo: a regra da família (slug começa com o do produto)
		// nunca avisa.
		$flow = new Registry( 'v3rflow' );
		$lgpd = new Registry( 'v3rlgpd' );

		$flow->add( new Screen( 'v3rflow-painel', 'Painel', null, 'perm' ) );
		$lgpd->add( new Screen( 'v3rlgpd-painel', 'Painel', null, 'perm' ) );
		$lgpd->add( new Screen( 'v3rlgpd-ropa', 'ROPA', null, 'perm' ) );

		self::assertSame( array(), $this->warnings() );
	}

	public function test_o_mesmo_plugin_repetir_o_slug_ou_ter_dois_registries_nao_avisa(): void {
		// A declaração é acumulativa (§2); dois Registry do mesmo produto (o
		// caso do Flow, uma Navigation no boot e outra na tela) não são
		// "dois plugins".
		$a = new Registry( 'v3rflow' );
		$b = new Registry( 'v3rflow' );

		$a->add( new Screen( 'v3rflow-painel', 'Painel', null, 'perm' ) );
		$a->add( new Screen( 'v3rflow-painel', 'Painel', null, 'perm' ) );
		$b->add( new Screen( 'v3rflow-painel', 'Painel', null, 'perm' ) );

		self::assertSame( array(), $this->warnings() );
	}

	public function test_colisao_nao_e_erro_nem_muda_o_que_o_registry_guarda(): void {
		// O aviso é de desenvolvedor: nenhuma exceção, e a declaração
		// segue acumulada como sempre.
		$flow = new Registry( 'v3rflow' );
		$lgpd = new Registry( 'v3rlgpd' );

		$flow->add( new Screen( 'painel', 'Do Flow', null, 'perm' ) );
		$lgpd->add( new Screen( 'painel', 'Do LGPD', null, 'perm' ) );

		$doFlow = $flow->findScreen( 'painel' );
		$doLgpd = $lgpd->findScreen( 'painel' );
		self::assertNotNull( $doFlow );
		self::assertNotNull( $doLgpd );
		self::assertSame( 'Do Flow', $doFlow->label() );
		self::assertSame( 'Do LGPD', $doLgpd->label() );
	}

	public function test_terceiro_plugin_no_mesmo_slug_avisa_de_novo_e_nomeia_os_anteriores(): void {
		( new Registry( 'a' ) )->add( new Screen( 'painel', 'x', null, 'p' ) );
		( new Registry( 'b' ) )->add( new Screen( 'painel', 'x', null, 'p' ) );
		( new Registry( 'c' ) )->add( new Screen( 'painel', 'x', null, 'p' ) );

		self::assertCount( 2, $this->warnings() );
		$last = $this->warnings()[1]['message'];
		self::assertStringContainsString( '"a"', $last );
		self::assertStringContainsString( '"b"', $last );
		self::assertStringContainsString( '"c"', $last );
	}

	public function test_registry_sem_nome_assume_o_plugin_pelo_arquivo_que_o_criou(): void {
		// Adoção sem mudar nada: quem não passa o nome continua protegido,
		// com o rótulo derivado de quem chamou `new Registry()`.
		$anonymous = new Registry();

		self::assertNotSame( '', $anonymous->owner() );
		self::assertSame( 'RegistrySlugCollisionTest.php', $anonymous->owner() );

		$explicit = new Registry( '  v3rflow  ' );
		self::assertSame( 'v3rflow', $explicit->owner() );
	}

	public function test_registry_sem_nome_dentro_de_pasta_de_plugin_usa_o_nome_da_pasta(): void {
		self::assertSame(
			'v3rlgpd',
			Registry::ownerFromFile( '/var/www/html/wp-content/plugins/v3rlgpd/src/includes/Core/Nav/Bootstrap.php' )
		);
		self::assertSame(
			'meu-mu',
			Registry::ownerFromFile( '/var/www/html/wp-content/mu-plugins/meu-mu/boot.php' )
		);
		self::assertSame( 'solto.php', Registry::ownerFromFile( '/qualquer/lugar/solto.php' ) );
	}
}
