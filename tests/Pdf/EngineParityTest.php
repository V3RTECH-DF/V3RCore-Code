<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Pdf;

use V3R\Core\Pdf\GotenbergConfig;
use V3R\Core\Pdf\GotenbergEngine;
use V3R\Core\Pdf\PdfDocument;
use V3R\Core\Pdf\QrCode;
use V3R\Core\Tests\Pdf\Support\CurlTransport;
use V3R\Core\Tests\Pdf\Support\EngineComparison;
use V3R\Core\Tests\Pdf\Support\PdfTestCase;

/**
 * Integração OPCIONAL com um Gotenberg de verdade (V3R_GOTENBERG_URL, ou o de
 * desenvolvimento em 127.0.0.1:3745). Sem serviço, é pulado.
 *
 * @group gotenberg
 */
final class EngineParityTest extends PdfTestCase {

	private function gotenberg(): GotenbergEngine {
		$env = getenv( 'V3R_GOTENBERG_URL' );
		$url = false === $env || '' === $env ? 'http://127.0.0.1:3745' : $env;

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- só em teste.
		if ( ! function_exists( 'curl_init' ) || false === @file_get_contents( $url . '/health', false, stream_context_create( array( 'http' => array( 'timeout' => 2 ) ) ) ) ) {
			$this->markTestSkipped( "Gotenberg não responde em {$url}." );
		}

		return new GotenbergEngine( new GotenbergConfig( $url ), array( CurlTransport::class, 'post' ) );
	}

	private function receipt(): PdfDocument {
		$this->write( 'assets/logo.png', $this->png( 40, 20, 127 ) );
		$qr   = ( new QrCode( 'chillerlan\\QRCode\\QRCode' ) )->dataUri( 'https://site.example/v/AB12' );
		$rows = '';

		for ( $i = 1; $i <= 100; $i++ ) {
			$rows .= "<tr><td>Doação nº {$i} — São João</td><td>R$ {$i},00</td></tr>";
		}

		return ( new PdfDocument( '<h1>Recibo de doação</h1><p>Ficha final do fluxo financeiro — confirmação.</p><img src="' . $qr . '" style="width:30mm"><table style="width:100%">' . $rows . '</table>' ) )
			->withHeader( '<div><img src="logo.png" style="width:20mm"> Associação Coração</div>' )
			->withFooter( '<div>Página {PAGENO} de {nb}</div>' )
			->withAssets( array( $this->dir . '/assets' ) )
			->withMetadata( 'Recibo nº 1', 'Associação Coração' )
			->withPdfA();
	}

	public function test_both_engines_give_an_acceptably_equal_document(): void {
		$engine   = $this->gotenberg();
		$document = $this->receipt();
		$local    = $this->mpdf()->render( $document );
		$remote   = $engine->render( $document );

		$this->assertSame( array(), EngineComparison::differences( $local, $remote ) );

		foreach ( array( $local, $remote ) as $bytes ) {
			$pdf   = $this->inspect( $bytes );
			$pages = $pdf->pages();

			$this->assertGreaterThan( 1, count( $pages ) );
			$this->assertTrue( $pdf->declaresPdfA1b() );
			$this->assertTrue( $pdf->fontsAreEmbedded() );
			$this->assertSame( 'Recibo nº 1', $pdf->info( 'Title' ) );

			foreach ( $pages as $index => $page ) {
				$this->assertStringContainsString( 'Associação Coração', $page );
				$this->assertStringContainsString( 'Página ' . ( $index + 1 ) . ' de ' . count( $pages ), $page );
			}
		}

		$this->assertStringStartsWith( 'v3r-pdf-engine:gotenberg', $this->inspect( $remote )->info( 'Keywords' ) );
	}

	/** Controle negativo: a comparação precisa acusar documentos que não se equivalem. */
	public function test_the_comparison_does_see_differences(): void {
		$first  = $this->mpdf()->render( new PdfDocument( '<p>um dois</p>' ) );
		$second = $this->mpdf()->render( new PdfDocument( '<p>um três</p><pagebreak /><p>x</p>' ) );

		$found = EngineComparison::differences( $first, $second );

		$this->assertContains( 'páginas: 1 × 2', $found );
		$this->assertContains( "palavra 'dois': 1 × 0", $found );
		$this->assertSame( array(), EngineComparison::differences( $first, $first ) );
	}

	/** V3RCore-Code#74: capa sem faixas nos dois motores, com a numeração do documento inteiro nas demais. */
	public function test_cover_page_without_bands_in_both_engines(): void {
		$engine   = $this->gotenberg();
		$document = $this->receipt()->withoutBandsOnFirstPage();

		foreach ( array( $this->mpdf()->render( $document ), $engine->render( $document ) ) as $bytes ) {
			$pdf   = $this->inspect( $bytes );
			$pages = $pdf->pages();
			$total = count( $pages );

			$this->assertGreaterThan( 1, $total );
			$this->assertTrue( $pdf->declaresPdfA1b() );
			$this->assertSame( 'Recibo nº 1', $pdf->info( 'Title' ) );
			$this->assertStringContainsString( 'Recibo de doação', $pages[0] );
			$this->assertStringNotContainsString( 'Associação Coração', $pages[0] );
			$this->assertStringNotContainsString( 'Página 1 de', $pages[0] );

			foreach ( array_slice( $pages, 1, null, true ) as $index => $page ) {
				$this->assertStringContainsString( 'Associação Coração', $page );
				$this->assertStringContainsString( 'Página ' . ( $index + 1 ) . ' de ' . $total, $page );
			}
		}

		$one   = $engine->render( ( new PdfDocument( '<p>Folha única</p>' ) )->withFooter( 'Página {PAGENO}' )->withoutBandsOnFirstPage() );
		$pages = $this->inspect( $one )->pages();
		$this->assertCount( 1, $pages );
		$this->assertStringContainsString( 'Folha única', $pages[0] );
		$this->assertStringNotContainsString( 'Página', $pages[0] );
	}
}
