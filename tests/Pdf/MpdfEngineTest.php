<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Pdf;

use V3R\Core\Pdf\MpdfEngine;
use V3R\Core\Pdf\PdfAssetException;
use V3R\Core\Pdf\PdfDocument;
use V3R\Core\Pdf\PdfRenderException;
use V3R\Core\Tests\Pdf\Support\PdfTestCase;

final class MpdfEngineTest extends PdfTestCase {

	private function longDocument(): PdfDocument {
		return ( new PdfDocument( str_repeat( '<p>Doação, coração e informação: São João.</p>', 120 ) ) )
			->withHeader( '<div>Cabeçalho da Associação</div>' )
			->withFooter( '<div>Página {PAGENO} de {nb}</div>' );
	}

	public function test_header_footer_and_accents_on_every_page(): void {
		$pages = $this->inspect( $this->mpdf()->render( $this->longDocument() ) )->pages();
		$total = count( $pages );

		$this->assertGreaterThan( 2, $total );

		foreach ( $pages as $index => $page ) {
			$this->assertStringContainsString( 'Cabeçalho da Associação', $page );
			$this->assertStringContainsString( 'Página ' . ( $index + 1 ) . ' de ' . $total, $page );
			$this->assertStringContainsString( 'Doação, coração e informação: São João.', $page );
		}
	}

	public function test_pdfa_is_declared_only_when_asked_and_fonts_are_embedded(): void {
		$document = new PdfDocument( '<p style="font-family:sans-serif">Ação</p><p style="font-family:Arial">Útil</p>' );
		$pdfA     = $this->inspect( $this->mpdf()->render( $document->withPdfA() ) );

		$this->assertTrue( $pdfA->declaresPdfA1b() );
		$this->assertTrue( $pdfA->fontsAreEmbedded() );
		$this->assertStringContainsString( 'Ação', $pdfA->text() );
		$this->assertFalse( $this->inspect( $this->mpdf()->render( $document ) )->declaresPdfA1b() );
	}

	public function test_paper_orientation_and_metadata(): void {
		$pdf = $this->inspect(
			$this->mpdf()->render(
				( new PdfDocument( '<p>x</p>' ) )
					->withPaper( 'A6', PdfDocument::LANDSCAPE )
					->withMetadata( 'Recibo nº 7', 'Associação São José', 'Solidário' )
			)
		);

		$this->assertMatchesRegularExpression( '~^419\.\d* x 297\.\d*~', $pdf->info( 'Page size' ) );
		$this->assertSame( 'Recibo nº 7', $pdf->info( 'Title' ) );
		$this->assertSame( 'Associação São José', $pdf->info( 'Author' ) );
		$this->assertSame( 'Solidário', $pdf->info( 'Creator' ) );
		$this->assertSame( 'v3r-pdf-engine:mpdf', $pdf->info( 'Keywords' ) );
	}

	public function test_image_bigger_than_the_pcre_limit_is_embedded(): void {
		$this->write( 'assets/grande.png', $this->png( 700, 700, 0, true ) );
		$this->assertGreaterThan( (int) ini_get( 'pcre.backtrack_limit' ), 4 * filesize( $this->dir . '/assets/grande.png' ) / 3 );

		$bytes = $this->mpdf()->render(
			( new PdfDocument( '<img src="grande.png" style="width:80mm">' ) )->withAssets( array( $this->dir . '/assets' ) )
		);

		$this->assertGreaterThan( 500000, strlen( $bytes ) );
	}

	public function test_factory_callable_receives_the_configuration(): void {
		$seen   = array();
		$engine = new MpdfEngine(
			static function ( array $config ) use ( &$seen ): object {
				$seen  = $config;
				$class = 'Mpdf\\Mpdf';

				return new $class( $config );
			},
			$this->dir . '/tmp',
			array(
				'default_font' => 'dejavuserif',
				'tempDir'      => '/nao/pode/vencer',
			)
		);

		$engine->render( new PdfDocument( '<p>x</p>' ) );

		$this->assertSame( 'dejavuserif', $seen['default_font'] );
		$this->assertSame( $this->dir . '/tmp', $seen['tempDir'] );
	}

	public function test_missing_library_is_a_clear_render_error(): void {
		$this->expectException( PdfRenderException::class );
		$this->expectExceptionMessage( 'prefixar mpdf/mpdf' );

		( new MpdfEngine( 'Nada\\Mpdf\\Inexistente', $this->dir . '/tmp' ) )->render( new PdfDocument( '<p>x</p>' ) );
	}

	public function test_external_image_in_header_is_refused_before_the_library(): void {
		$this->expectException( PdfAssetException::class );

		$this->mpdf()->render( ( new PdfDocument( '<p>x</p>' ) )->withHeader( '<img src="http://mal.example/x.png">' ) );
	}
}
