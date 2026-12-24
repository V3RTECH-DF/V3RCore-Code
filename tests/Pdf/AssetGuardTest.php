<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.WP.EnqueuedResources -- arquivo de teste, sem WordPress carregado.

namespace V3R\Core\Tests\Pdf;

use V3R\Core\Pdf\AssetGuard;
use V3R\Core\Pdf\PdfAssetException;
use V3R\Core\Pdf\PdfDocument;
use V3R\Core\Tests\Pdf\Support\PdfTestCase;

final class AssetGuardTest extends PdfTestCase {

	private function guard( bool $pdfA = false ): AssetGuard {
		$document = ( new PdfDocument( '' ) )->withAssets(
			array( $this->dir . '/assets' ),
			array( 'https://site.example/uploads' => $this->dir . '/assets' )
		);

		return new AssetGuard( $document->withPdfA( $pdfA ) );
	}

	protected function setUp(): void {
		parent::setUp();
		$this->write( 'assets/logo.png', $this->png( 4, 4 ) );
		$this->write( 'assets/nota.txt', 'segredo' );
		$this->write( 'fora.png', $this->png( 4, 4 ) );
		symlink( $this->dir . '/fora.png', $this->dir . '/assets/atalho.png' );
	}

	/** @return array<string,array{0:string}> */
	public static function refused(): array {
		return array(
			'http'                   => array( '<img src="http://mal.example/x.png">' ),
			'https sem aspas'        => array( '<img src=https://mal.example/x.png>' ),
			'protocolo relativo'     => array( '<img src="//mal.example/x.png">' ),
			'maiúsculas'             => array( '<IMG SRC="HTTP://mal.example/x.png">' ),
			'entidade no esquema'    => array( '<img src="http&#58;//mal.example/x.png">' ),
			'phar'                   => array( '<img src="phar://x.phar/a.png">' ),
			'barra no lugar espaço'  => array( '<img/src="http://mal.example/x.png">' ),
			'maior-que no atributo'  => array( '<img alt="a>b" src="http://mal.example/x.png">' ),
			'fora da pasta'          => array( '<img src="{dir}/fora.png">' ),
			'subindo pasta'          => array( '<img src="../fora.png">' ),
			'atalho para fora'       => array( '<img src="atalho.png">' ),
			'subindo pela URL'       => array( '<img src="https://site.example/uploads/%2e%2e/fora.png">' ),
			'URL parecida'           => array( '<img src="https://site.example/uploads.mal.example/logo.png">' ),
			'arquivo que não é foto' => array( '<img src="nota.txt">' ),
			'fundo de tabela'        => array( '<td background="http://mal.example/x.png">' ),
			'css no atributo'        => array( '<div style="background:url(http://mal.example/x.png)">' ),
			'css no bloco'           => array( '<style>body{background:url("http://mal.example/x.png")}</style>' ),
			'css import'             => array( '<style>@import "http://mal.example/x.css";</style>' ),
			'css disfarçado'         => array( '<style>body{background:\\75rl(http://mal.example/x.png)}</style>' ),
			'svg image'              => array( '<svg><image href="http://mal.example/x.png"/></svg>' ),
			'svg por dentro'         => array( '<img src="data:image/svg+xml,%3Csvg%3E%3Cimage href=%22http://mal.example/x%22/%3E%3C/svg%3E">' ),
			'iframe'                 => array( '<iframe src="x"></iframe>' ),
			'folha externa'          => array( '<link rel="stylesheet" href="http://mal.example/x.css">' ),
			'base'                   => array( '<base href="http://mal.example/">' ),
			'anexo da mPDF'          => array( '<annotation file="/etc/passwd" />' ),
			'redirecionamento'       => array( '<meta http-equiv="refresh" content="0;url=http://mal.example">' ),
		);
	}

	/** @dataProvider refused */
	public function test_refuses( string $html ): void {
		$this->expectException( PdfAssetException::class );
		$this->guard()->process( str_replace( '{dir}', $this->dir, $html ) );
	}

	/**
	 * Logo apagada ou grande demais não pode impedir o recibo: sai em branco e
	 * vai para o log. Recurso proibido continua recusado (ver `refused`).
	 */
	public function test_missing_or_oversized_local_file_renders_blank_and_logs(): void {
		$log   = $this->dir . '/php.log';
		$antes = ini_set( 'error_log', $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- desviado só durante o teste, para ler o log.
		$this->write( 'assets/grande.png', $this->png( 4, 4 ) . str_repeat( "\0", 5242881 ) );

		try {
			$html = $this->guard()->process( '<p>Recibo</p><img src="sumiu.png"><img src="grande.png">' );
		} finally {
			ini_set( 'error_log', (string) $antes ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- restaura o destino original.
		}

		$this->assertStringContainsString( '<p>Recibo</p>', $html );
		$this->assertSame( 2, substr_count( $html, 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJ' ) );
		$logged = (string) file_get_contents( $log );
		$this->assertStringContainsString( "arquivo não encontrado: 'sumiu.png'", $logged );
		$this->assertStringContainsString( "arquivo acima de 5 MB: 'grande.png'", $logged );
	}

	/** V3RCore-Code#74: imagem estragada, em arquivo ou embutida, vira espaço em branco e vai para o log. */
	public function test_corrupt_image_renders_blank_and_logs(): void {
		$log     = $this->dir . '/php.log';
		$antes   = ini_set( 'error_log', $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- desviado só durante o teste, para ler o log.
		$corrupt = $this->corruptPng();
		$this->write( 'assets/estragada.png', $corrupt );

		try {
			$html = $this->guard()->process( '<img src="estragada.png"><img src="data:image/png;base64,' . base64_encode( $corrupt ) . '"><img src="logo.png">' );
		} finally {
			ini_set( 'error_log', (string) $antes ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- restaura o destino original.
		}

		$this->assertSame( 2, substr_count( $html, 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJ' ) );
		$this->assertStringContainsString( base64_encode( $this->png( 4, 4 ) ), $html );
		$logged = (string) file_get_contents( $log );
		$this->assertStringContainsString( "imagem corrompida: 'estragada.png'", $logged );
		$this->assertStringContainsString( "imagem corrompida: 'data:'", $logged );
	}

	public function test_external_url_is_named_as_such_without_being_fetched(): void {
		$this->expectException( PdfAssetException::class );
		$this->expectExceptionMessage( 'recurso externo recusado' );

		$this->guard()->process( '<img src="https://mal.example/x.png">' );
	}

	public function test_local_file_url_map_and_css_become_data_uri(): void {
		$html = $this->guard()->process(
			'<img src="logo.png"><img src="' . $this->dir . '/assets/logo.png"><img src="https://site.example/uploads/logo.png?ver=2"><div style="background:url(logo.png)">ç</div>'
		);

		$this->assertSame( 4, substr_count( $html, 'data:image/png;base64,' ) );
		$this->assertStringNotContainsString( 'logo.png', $html );
		$this->assertStringContainsString( 'ç', $html );
	}

	public function test_links_text_and_harmless_markup_survive(): void {
		$html = '<!DOCTYPE html><p class="a">2 < 3 e <a href="https://site.example/x?a=1&amp;b=2">link</a></p><style>p > a { color: #000; }</style>';

		$this->assertSame(
			'<!DOCTYPE html><p class="a">2 &lt; 3 e <a href="https://site.example/x?a=1&amp;b=2">link</a></p><style>p > a { color: #000; }</style>',
			$this->guard()->process( $html )
		);
	}

	public function test_drops_what_would_open_a_second_way_to_a_file(): void {
		$html = $this->guard()->process( '<img src="logo.png" orig_src="/etc/passwd" srcset="http://mal.example/x.png 2x"><script>fetch("http://mal.example")</script>' );

		$this->assertStringNotContainsString( 'passwd', $html );
		$this->assertStringNotContainsString( 'mal.example', $html );
	}

	public function test_malformed_names_cannot_smuggle_markup_to_the_engine(): void {
		// `"` e `data-y'` não são nomes de atributo: saem. O legítimo fica.
		$html = $this->guard()->process( '<p " data-y\'="2" data-x="1">a</p><img"src="/etc/passwd">' );

		$this->assertSame( '<p data-x="1">a</p>&lt;img"src="/etc/passwd">', $html );
	}

	public function test_non_utf8_is_refused(): void {
		$this->expectException( PdfAssetException::class );
		$this->guard()->process( "<p>a\xe7\xe3o</p>" );
	}

	public function test_transparency_is_flattened_to_white_only_for_pdfa(): void {
		$this->write( 'assets/vazado.png', $this->png( 4, 4, 127 ) );

		$pixel = function ( bool $pdfA ): array {
			preg_match( '~base64,([^"]+)~', $this->guard( $pdfA )->process( '<img src="vazado.png">' ), $found );
			$image = imagecreatefromstring( (string) base64_decode( $found[1] ?? '', true ) );
			$this->assertNotFalse( $image );

			return imagecolorsforindex( $image, (int) imagecolorat( $image, 1, 1 ) );
		};

		$this->assertSame(
			array(
				'red'   => 255,
				'green' => 255,
				'blue'  => 255,
				'alpha' => 0,
			),
			$pixel( true )
		);
		$this->assertSame( 127, $pixel( false )['alpha'] );
	}
}
