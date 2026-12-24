<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions -- arquivo de teste, sem WordPress carregado.

namespace V3R\Core\Tests\Pdf;

use V3R\Core\Pdf\GotenbergConfig;
use V3R\Core\Pdf\GotenbergEngine;
use V3R\Core\Pdf\PdfAssetException;
use V3R\Core\Pdf\PdfDocument;
use V3R\Core\Pdf\PdfException;
use V3R\Core\Pdf\PdfRenderException;
use V3R\Core\Pdf\PdfService;
use V3R\Core\Support\Logger;
use V3R\Core\Tests\Pdf\Support\PdfTestCase;

final class PdfServiceTest extends PdfTestCase {

	/** @var array<int,string> */
	private $log = array();

	private function logger(): Logger {
		return new Logger(
			function ( string $level, string $message ): void {
				$this->log[] = $level . ': ' . $message;
			}
		);
	}

	private function brokenGotenberg(): GotenbergEngine {
		return new GotenbergEngine(
			new GotenbergConfig( 'https://pdf.example' ),
			static function (): array {
				return array(
					'response' => array( 'code' => 500 ),
					'body'     => '',
				);
			}
		);
	}

	public function test_without_explicit_fallback_the_failure_is_an_error(): void {
		$service = new PdfService( $this->brokenGotenberg(), null, $this->logger() );

		try {
			$service->renderToFile( new PdfDocument( '<p>x</p>' ), $this->dir . '/doc.pdf' );
			$this->fail( 'Deveria ter falhado.' );
		} catch ( PdfRenderException $e ) {
			$this->assertStringContainsString( 'HTTP 500', $e->getMessage() );
		}

		$this->assertFileDoesNotExist( $this->dir . '/doc.pdf' );
		$this->assertStringContainsString( 'error: PDF: motor gotenberg falhou', $this->log[0] );
	}

	public function test_with_fallback_it_is_recorded_and_written_into_the_file(): void {
		$result = ( new PdfService( $this->brokenGotenberg(), $this->mpdf(), $this->logger() ) )
			->renderToFile( new PdfDocument( '<p>Ação</p>' ), $this->dir . '/doc.pdf' );

		$this->assertSame( 'mpdf', $result->engine() );
		$this->assertTrue( $result->usedFallback() );
		$this->assertSame( 'gotenberg', $result->fallbackFrom() );
		$this->assertStringContainsString( 'HTTP 500', (string) $result->fallbackReason() );
		$this->assertCount( 2, $this->log );
		$this->assertSame( $result->bytes(), file_get_contents( $this->dir . '/doc.pdf' ) );
		$this->assertSame(
			'v3r-pdf-engine:mpdf; v3r-pdf-fallback-from:gotenberg',
			$this->inspect( $result->bytes() )->info( 'Keywords' )
		);
	}

	public function test_refused_html_never_falls_back(): void {
		$service = new PdfService( $this->brokenGotenberg(), $this->mpdf(), $this->logger() );

		$this->expectException( PdfAssetException::class );
		$service->render( new PdfDocument( '<img src="http://mal.example/x.png">' ) );
	}

	public function test_site_without_gotenberg_uses_the_local_engine(): void {
		$result = PdfService::forSite( $this->mpdf(), GotenbergConfig::fromArray( array() ), true )->render( new PdfDocument( '<p>x</p>' ) );

		$this->assertSame( 'mpdf', $result->engine() );
		$this->assertFalse( $result->usedFallback() );
	}

	public function test_site_with_gotenberg_only_falls_back_when_the_plugin_asks(): void {
		// Sem WordPress não há wp_remote_post: o Gotenberg falha sem tocar a rede.
		$config = new GotenbergConfig( 'https://pdf.example' );

		$result = PdfService::forSite( $this->mpdf(), $config, true, $this->logger() )->render( new PdfDocument( '<p>x</p>' ) );
		$this->assertSame( 'gotenberg', $result->fallbackFrom() );

		$this->expectException( PdfRenderException::class );
		PdfService::forSite( $this->mpdf(), $config, false, $this->logger() )->render( new PdfDocument( '<p>x</p>' ) );
	}

	public function test_saving_to_a_missing_folder_is_an_error(): void {
		$this->expectException( PdfException::class );

		( new PdfService( $this->mpdf() ) )->renderToFile( new PdfDocument( '<p>x</p>' ), $this->dir . '/nao-existe/doc.pdf' );
	}

	public function test_document_rejects_unknown_paper(): void {
		$this->expectException( \InvalidArgumentException::class );

		( new PdfDocument( '' ) )->withPaper( 'A9' );
	}
}
