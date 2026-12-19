<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- teste local, sem WordPress carregado.

namespace V3R\Core\Tests\Signing;

use PHPUnit\Framework\TestCase;
use V3R\Core\Signing\EphemeralSecretFile;

/**
 * Diretório de reserva em camadas (V3RCore-Code#61, item 4), replicando a
 * ordem e as proteções de V3RProp_Secret_Temp (V3RProp#62): temporário do
 * sistema -> pasta privada protegida; nunca uma pasta proibida (pública).
 *
 * Tudo acontece em diretórios criados aqui e removidos no tearDown. As
 * chamadas diretas de filesystem são de teste, sem WordPress carregado.
 */
final class EphemeralSecretFileFallbackTest extends TestCase {

	/** @var string */
	private $base;

	protected function setUp(): void {
		$this->base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'v3r-core-fallback-test-' . bin2hex( random_bytes( 6 ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		mkdir( $this->base . '/uploads/cache', 0755, true );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		mkdir( $this->base . '/systmp', 0755, true );
	}

	protected function tearDown(): void {
		$this->rrmdir( $this->base );
		parent::tearDown();
	}

	private function rrmdir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.PHP.NoSilencedErrors.Discouraged
		@chmod( $dir, 0755 );
		foreach ( array_diff( (array) scandir( $dir ), array( '.', '..' ) ) as $f ) {
			$p = $dir . '/' . $f;
			if ( is_dir( $p ) && ! is_link( $p ) ) {
				$this->rrmdir( $p );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
				@unlink( $p );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged
		@rmdir( $dir );
	}

	/**
	 * @return string[]
	 */
	private function filesIn( string $dir ): array {
		return array_values( array_map( 'strval', array_diff( (array) scandir( $dir ), array( '.', '..' ) ) ) );
	}

	public function testCamada1FuncionandoNaoTocaNaPastaDeReserva(): void {
		$reserva = $this->base . '/uploads/v3r_private_tmp';

		$file = EphemeralSecretFile::write( 'SEGREDO', $this->base . '/systmp', $reserva );

		$this->assertSame( $this->base . '/systmp', dirname( $file->path() ) );
		$this->assertSame( '0600', substr( sprintf( '%o', fileperms( $file->path() ) ), -4 ) );
		$this->assertDirectoryDoesNotExist( $reserva, 'a pasta de reserva nem é criada quando a camada 1 funciona' );

		$file->dispose();
	}

	public function testCaiNaPastaPrivadaProtegidaQuandoATemporariaNaoFunciona(): void {
		$reserva = $this->base . '/uploads/v3r_private_tmp';

		$file = EphemeralSecretFile::write( 'SEGREDO', $this->base . '/systmp-inexistente', $reserva );

		$this->assertSame( $reserva, dirname( $file->path() ) );
		$this->assertSame( 'SEGREDO', file_get_contents( $file->path() ) );
		$this->assertSame( '0600', substr( sprintf( '%o', fileperms( $file->path() ) ), -4 ) );
		$this->assertMatchesRegularExpression( '/v3r-core-signing-[0-9a-f]{32}\.tmp$/', $file->path() );
		$htaccess = (string) file_get_contents( $reserva . '/.htaccess' );
		$this->assertStringContainsString( 'Require all denied', $htaccess, 'Apache 2.4: só Deny from all não protege sem mod_access_compat' );
		$this->assertStringContainsString( 'Deny from all', $htaccess, 'Apache 2.2, como na pasta do certificado do V3RProp' );
		$this->assertFileExists( $reserva . '/index.php' );
		$this->assertStringContainsString( 'Silence is golden', (string) file_get_contents( $reserva . '/index.php' ) );

		$path = $file->path();
		$file->dispose();
		$this->assertFileDoesNotExist( $path, 'limpeza também na camada 2' );
		$this->assertFileExists( $reserva . '/.htaccess', 'a proteção da pasta não é removida junto' );
	}

	public function testProtecaoExistenteNaoESobrescrita(): void {
		$reserva = $this->base . '/uploads/v3r_private_tmp';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		mkdir( $reserva, 0755, true );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $reserva . '/.htaccess', "Require all denied\n" );

		$file = EphemeralSecretFile::write( 'S', $this->base . '/nada', $reserva );

		$this->assertSame( "Require all denied\n", file_get_contents( $reserva . '/.htaccess' ) );
		$file->dispose();
	}

	public function testTemporarioDoSistemaDentroDeAreaPublicaNaoECandidato(): void {
		$dirs = EphemeralSecretFile::candidateDirectories( null, $this->base . '/uploads/priv', $this->base . '/uploads', $this->base . '/uploads/tmp-publico' );
		$this->assertSame( array( $this->base . '/uploads/priv' ), $dirs );

		// Controle negativo: fora da área pública, o temporário entra, antes da reserva.
		$dirs = EphemeralSecretFile::candidateDirectories( null, $this->base . '/uploads/priv', $this->base . '/uploads', $this->base . '/systmp' );
		$this->assertSame( array( $this->base . '/systmp', $this->base . '/uploads/priv' ), $dirs );

		// Prefixo de nome parecido não é "dentro".
		$dirs = EphemeralSecretFile::candidateDirectories( null, null, $this->base . '/uploads', $this->base . '/uploads-outro/tmp' );
		$this->assertSame( array( $this->base . '/uploads-outro/tmp' ), $dirs );
	}

	public function testNuncaGravaEmPastaProibidaNemPorLinkSimbolico(): void {
		$cache = $this->base . '/uploads/cache';
		symlink( $cache, $this->base . '/atalho' );

		foreach ( array( $cache, $cache . '/sub', $this->base . '/atalho' ) as $tentativa ) {
			try {
				EphemeralSecretFile::write( 'SEGREDO', $tentativa, null, array( $cache ) );
				$this->fail( 'deveria recusar gravar em pasta proibida: ' . $tentativa );
			} catch ( \RuntimeException $e ) {
				$this->assertStringContainsString( 'nenhum diretório', $e->getMessage() );
			}
		}

		$this->assertSame( array(), $this->filesIn( $cache ), 'nada gravado na pasta pública' );
	}

	public function testPulaPastaProibidaEUsaAProximaCamada(): void {
		$cache   = $this->base . '/uploads/cache';
		$reserva = $this->base . '/uploads/v3r_private_tmp';

		$file = EphemeralSecretFile::write( 'SEGREDO', $cache, $reserva, array( $cache ) );

		$this->assertSame( $reserva, dirname( $file->path() ) );
		$this->assertSame( array(), $this->filesIn( $cache ) );
		$file->dispose();
	}

	public function testReservaProibidaTambemEPulada(): void {
		$cache = $this->base . '/uploads/cache';

		$this->expectException( \RuntimeException::class );
		EphemeralSecretFile::write( 'SEGREDO', $this->base . '/nada', $cache . '/reserva', array( $cache ) );
	}

	public function testSemReservaEComCamadaPrimariaFalhandoLancaComoAntes(): void {
		// Compatibilidade: sem reserva informada, o comportamento é o de sempre.
		$this->expectException( \RuntimeException::class );
		EphemeralSecretFile::write( 'SEGREDO', $this->base . '/inexistente' );
	}

	public function testDiretorioSemPermissaoDeEscritaEDescartado(): void {
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'root escreve em diretório 0555.' );
		}

		$ro = $this->base . '/readonly';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		mkdir( $ro, 0555 );

		$file = EphemeralSecretFile::write( 'SEGREDO', $ro, $this->base . '/uploads/priv' );

		$this->assertSame( $this->base . '/uploads/priv', dirname( $file->path() ) );
		$this->assertSame( array(), $this->filesIn( $ro ) );
		$file->dispose();
	}

	public function testSweepOrphansNaReservaRemoveSobrasMasNuncaAProtecao(): void {
		$reserva = $this->base . '/uploads/v3r_private_tmp';
		$file    = EphemeralSecretFile::write( 'S', $this->base . '/nada', $reserva );
		$velho   = $file->path();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
		touch( $velho, time() - 7200 );

		$removidos = EphemeralSecretFile::sweepOrphans( $reserva, 3600 );

		$this->assertSame( 1, $removidos );
		$this->assertFileDoesNotExist( $velho );
		$this->assertFileExists( $reserva . '/.htaccess' );
		$this->assertFileExists( $reserva . '/index.php' );
	}
}
