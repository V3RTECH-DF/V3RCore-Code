<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Updater;

use PHPUnit\Framework\TestCase;
use V3R\Core\Updater\AutoUpdateOptIn;

/**
 * V3RCore-Code#59: o plugin nasce com a atualização automática do WordPress
 * LIGADA, uma única vez; depois disso a escolha do administrador manda.
 *
 * Os testes usam um "WordPress" de memória (opções + lista), inspecionam o
 * que foi realmente gravado e cobrem o lado "não deve".
 */
final class AutoUpdateOptInTest extends TestCase {

	private const LISTA = 'auto_update_plugins';

	/** @var array<string, mixed> opções de rede (site_option) */
	private array $siteOptions = array();

	private bool $autoUpdatesEnabled = true;

	/**
	 * @return mixed
	 */
	private function lista() {
		return $this->siteOptions[ self::LISTA ] ?? null;
	}

	/**
	 * @return mixed
	 */
	private static function listaDaRede() {
		return $GLOBALS['v3r_core_test_puc_site_options'][ self::LISTA ] ?? null;
	}

	private function make( string $basename = 'v3rprop/v3rprop.php', string $slug = 'v3rprop' ): AutoUpdateOptIn {
		return new AutoUpdateOptIn(
			$basename,
			$slug,
			function ( string $key, $defaultValue ) {
				return array_key_exists( $key, $this->siteOptions ) ? $this->siteOptions[ $key ] : $defaultValue;
			},
			function ( string $key, $value ): void {
				$this->siteOptions[ $key ] = $value;
			},
			function (): bool {
				return $this->autoUpdatesEnabled;
			}
		);
	}

	public function test_primeira_carga_liga_a_atualizacao_automatica_do_plugin(): void {
		$this->make()->apply();

		self::assertSame( array( 'v3rprop/v3rprop.php' ), $this->siteOptions[ self::LISTA ] );
	}

	public function test_nao_mexe_nos_outros_plugins_da_lista(): void {
		$this->siteOptions[ self::LISTA ] = array( 'outro/outro.php', 'v3rhelp/v3rhelp.php' );

		$this->make()->apply();

		self::assertSame( array( 'outro/outro.php', 'v3rhelp/v3rhelp.php', 'v3rprop/v3rprop.php' ), $this->siteOptions[ self::LISTA ] );
	}

	public function test_nao_duplica_quando_ja_esta_na_lista(): void {
		$this->siteOptions[ self::LISTA ] = array( 'v3rprop/v3rprop.php' );

		$this->make()->apply();

		self::assertSame( array( 'v3rprop/v3rprop.php' ), $this->siteOptions[ self::LISTA ] );
	}

	public function test_desligar_pelo_painel_persiste_nas_cargas_seguintes(): void {
		$this->make()->apply();
		// Administrador desliga pelo painel: o WordPress tira o plugin da lista.
		$this->siteOptions[ self::LISTA ] = array();

		// Nova versão do plugin, nova carga, nova instância.
		$this->make()->apply();
		$this->make()->apply();

		self::assertSame( array(), $this->siteOptions[ self::LISTA ] );
	}

	public function test_marca_e_por_plugin_e_nao_impede_outro_plugin_da_casa(): void {
		$this->make( 'v3rprop/v3rprop.php', 'v3rprop' )->apply();
		$this->make( 'v3rhelp/v3rhelp.php', 'v3rhelp' )->apply();

		self::assertSame( array( 'v3rprop/v3rprop.php', 'v3rhelp/v3rhelp.php' ), $this->siteOptions[ self::LISTA ] );
		self::assertArrayHasKey( AutoUpdateOptIn::markKey( 'v3rprop' ), $this->siteOptions );
		self::assertArrayHasKey( AutoUpdateOptIn::markKey( 'v3rhelp' ), $this->siteOptions );
		self::assertNotSame( AutoUpdateOptIn::markKey( 'v3rprop' ), AutoUpdateOptIn::markKey( 'v3rhelp' ) );
	}

	public function test_atualizacao_automatica_desabilitada_no_site_nao_grava_lista_nem_marca(): void {
		$this->autoUpdatesEnabled = false;

		$this->make()->apply();

		self::assertSame( array(), $this->siteOptions, 'nada gravado quando o site desligou o recurso por completo' );

		// Quando o site religar o recurso, o plugin ainda recebe a ligação inicial.
		$this->autoUpdatesEnabled = true;
		$this->make()->apply();

		self::assertSame( array( 'v3rprop/v3rprop.php' ), $this->lista() );
	}

	public function test_lista_corrompida_nao_e_array_vira_lista_valida(): void {
		$this->siteOptions[ self::LISTA ] = 'lixo';

		$this->make()->apply();

		self::assertSame( array( 'v3rprop/v3rprop.php' ), $this->siteOptions[ self::LISTA ] );
	}

	public function test_nao_regrava_a_lista_depois_da_marca(): void {
		$escritas = 0;
		$opt      = new AutoUpdateOptIn(
			'v3rprop/v3rprop.php',
			'v3rprop',
			function ( string $key, $defaultValue ) {
				return array_key_exists( $key, $this->siteOptions ) ? $this->siteOptions[ $key ] : $defaultValue;
			},
			function ( string $key, $value ) use ( &$escritas ): void {
				++$escritas;
				$this->siteOptions[ $key ] = $value;
			},
			function (): bool {
				return true;
			}
		);

		$opt->apply();
		$depois = $escritas;
		$opt->apply();
		$opt->apply();

		self::assertSame( 2, $depois, 'lista + marca na primeira carga' );
		self::assertSame( $depois, $escritas, 'cargas seguintes não gravam nada' );
	}

	public function test_fabrica_do_wordpress_grava_so_em_site_option_nunca_em_option(): void {
		// Fronteira multisite: a lista `auto_update_plugins` do WordPress é
		// global da rede (core usa get_site_option); a marca segue a lista,
		// para que um subsite não religue o que o super administrador
		// desligou. Gravar em `update_option` (por site) quebraria isso.
		$antesOpcoes                               = $GLOBALS['v3r_core_test_options'] ?? array();
		$antesRede                                 = $GLOBALS['v3r_core_test_puc_site_options'] ?? array();
		$GLOBALS['v3r_core_test_options']          = array();
		$GLOBALS['v3r_core_test_puc_site_options'] = array();

		try {
			$opt = AutoUpdateOptIn::forWordPress( '/wp-content/plugins/v3rprop/v3rprop.php', 'v3rprop' );
			self::assertNotNull( $opt );
			$opt->apply();

			self::assertSame( array(), $GLOBALS['v3r_core_test_options'], 'nada em update_option' );
			self::assertSame(
				array( 'v3rprop/v3rprop.php' ),
				self::listaDaRede()
			);
			self::assertArrayHasKey( AutoUpdateOptIn::markKey( 'v3rprop' ), $GLOBALS['v3r_core_test_puc_site_options'] );

			// Super admin desliga na rede; novo carregamento não religa.
			$GLOBALS['v3r_core_test_puc_site_options'][ self::LISTA ] = array();
			$novo = AutoUpdateOptIn::forWordPress( '/wp-content/plugins/v3rprop/v3rprop.php', 'v3rprop' );
			self::assertNotNull( $novo );
			$novo->apply();
			self::assertSame( array(), $GLOBALS['v3r_core_test_puc_site_options'][ self::LISTA ] );
		} finally {
			$GLOBALS['v3r_core_test_options']          = $antesOpcoes;
			$GLOBALS['v3r_core_test_puc_site_options'] = $antesRede;
		}
	}

	public function test_register_do_atualizador_liga_a_atualizacao_automatica_uma_vez(): void {
		$antes                                     = $GLOBALS['v3r_core_test_puc_site_options'] ?? array();
		$GLOBALS['v3r_core_test_puc_site_options'] = array();

		try {
			$transport = new \V3R\Core\Tests\Licensing\Transport\FakeHttpTransport();
			$api       = new \V3R\Core\Licensing\HttpApiClient(
				'https://licencas.example.com/wp-json/v3r-license/v1',
				$transport,
				new \V3R\Core\Licensing\SignatureVerifier( \V3R\Core\Tests\Fixtures\Ed25519TestKeys::PUBLIC_KEY_BASE64 )
			);
			$store     = new \V3R\Core\Tests\Licensing\Storage\InMemoryKeyValueStore();
			$manager   = new \V3R\Core\Licensing\LicenseManager(
				'v3rprop',
				$api,
				new \V3R\Core\Licensing\LicenseStorage( 'v3rprop', $store, new \V3R\Core\Tests\Licensing\Storage\InMemoryKeyValueStore() ),
				'1.0.0'
			);
			$checker   = new \V3R\Core\Updater\UpdateChecker( '/wp-content/plugins/v3rprop/v3rprop.php', 'v3rprop', $manager, new \V3R\Core\Updater\UpdateGate() );

			$checker->register();

			self::assertSame( array( 'v3rprop/v3rprop.php' ), self::listaDaRede() );
		} finally {
			$GLOBALS['v3r_core_test_puc_site_options'] = $antes;
		}
	}
}
