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

	/** As formas de pedir DejaVu Sans que caíam na condensada. */
	public function test_font_list_with_dejavu_sans_embeds_the_regular_width(): void {
		$cases = array(
			'<p style="font-family: \'DejaVu Sans, Arial, sans-serif\'">Ação</p>',
			'<style>p{font-family: DejaVu Sans, Arial, sans-serif}</style><p>Ação</p>',
			'<table><tr><td style="font-family: sans-serif">Ação</td></tr></table>',
			'<p style="font-family: Arial">Ação</p>',
		);

		foreach ( $cases as $html ) {
			$fonts = $this->inspect( $this->mpdf()->render( new PdfDocument( $html ) ) )->fontNames();

			$this->assertContains( 'DejaVuSans', $fonts, $html );
			$this->assertNotContains( 'DejaVuSansCondensed', $fonts, $html );
		}
	}

	public function test_plugin_can_still_choose_the_sans_list(): void {
		$engine = new MpdfEngine( 'Mpdf\\Mpdf', $this->dir . '/tmp', array( 'sans_fonts' => array( 'dejavusanscondensed', 'sans-serif' ) ) );
		$fonts  = $this->inspect( $engine->render( new PdfDocument( '<p style="font-family: sans-serif">x</p>' ) ) )->fontNames();

		$this->assertContains( 'DejaVuSansCondensed', $fonts );
	}

	/** Tabela, cabeçalho e rodapé não herdam o CSS do corpo: a correção não pode depender dele. */
	public function test_text_is_extracted_without_ligatures_everywhere(): void {
		$words    = 'Sofia, flor, fique, ffi ffl';
		$document = ( new PdfDocument( "<p>P {$words} <b>{$words}</b> <i>{$words}</i> <b><i>{$words}</i></b></p><table><tr><th>TH {$words}</th><td>TD {$words}</td></tr></table><p style=\"font-family: monospace\">M {$words}</p>" ) )
			->withHeader( "<div>H {$words}</div>" )
			->withFooter( "<table><tr><td>F {$words}</td></tr></table>" );

		foreach ( array( $document, $document->withPdfA()->withBaseStyle( false ) ) as $case ) {
			$text = $this->inspect( $this->mpdf()->render( $case ) )->text();

			$this->assertDoesNotMatchRegularExpression( '~[\x{FB00}-\x{FB04}]~u', $text );
			$this->assertSame( 9, substr_count( (string) preg_replace( '~\s+~', ' ', $text ), $words ), $text );
		}
	}

	public function test_header_and_footer_distance_moves_both_bands(): void {
		$document = ( new PdfDocument( '<p>corpo</p>' ) )->withHeader( '<div>TOPO</div>' )->withFooter( '<div>BASE</div>' );
		$default  = $this->inspect( $this->mpdf()->render( $document ) );
		$moved    = $this->inspect( $this->mpdf()->render( $document->withHeaderFooterDistance( 8, 10 ) ) );
		$mm       = 72 / 25.4;

		$this->assertEqualsWithDelta( 3 * $mm, $moved->wordTop( 'TOPO' ) - $default->wordTop( 'TOPO' ), 0.5 );
		$this->assertEqualsWithDelta( 5 * $mm, $default->wordTop( 'BASE' ) - $moved->wordTop( 'BASE' ), 0.5 );
	}

	public function test_availability_is_answered_without_rendering(): void {
		$this->assertTrue( $this->mpdf()->isAvailable() );
		$this->assertTrue(
			( new MpdfEngine(
				static function (): object {
					throw new \LogicException( 'a consulta não constrói o motor' );
				},
				$this->dir . '/tmp'
			) )->isAvailable()
		);
		$this->assertFalse( ( new MpdfEngine( 'Nada\\Mpdf\\Inexistente', $this->dir . '/tmp' ) )->isAvailable() );
	}

	// phpcs:disable WordPress.WP.AlternativeFunctions -- só em teste.

	/** @return array<int,string> Arquivos de ttfonts/ que o bloco do Strauss em docs/pdf.md manda empacotar. */
	private static function documentedFontFiles(): array {
		preg_match_all( '~"ttfonts/([^"]+)"~', (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/pdf.md' ), $found );

		return $found[1];
	}

	public function test_documented_minimal_font_set_is_enough(): void {
		$files = self::documentedFontFiles();
		$this->assertNotEmpty( $files, 'docs/pdf.md não lista arquivos de ttfonts/' );

		$source = dirname( __DIR__, 2 ) . '/vendor/mpdf/mpdf/ttfonts/';
		mkdir( $this->dir . '/assets/ttfonts' );

		foreach ( $files as $file ) {
			copy( $source . $file, $this->dir . '/assets/ttfonts/' . $file );
		}

		$html = '<p>Ação <b>coração</b> <i>informação</i> <b><i>João</i></b></p>'
			. '<p style="font-family: serif"><b>serifa</b></p><p><code>codigo</code> <tt>fixa</tt></p>'
			. '<p style="font-family: dejavusanscondensed">condensada</p><p style="font-family: garuda">outra</p>'
			. '<p>ausente 漢 𠀋 😀 fim</p><barcode code="12345" type="C39" />';

		// Com e sem a fonte de reserva da mPDF, que um plugin pode ligar.
		foreach ( array( false, true ) as $substitutions ) {
			$engine = new MpdfEngine(
				'Mpdf\\Mpdf',
				$this->dir . '/tmp' . (int) $substitutions,
				array(
					'fontDir'          => array( $this->dir . '/assets/ttfonts' ),
					'useSubstitutions' => $substitutions,
				)
			);
			$pdf    = $this->inspect( $engine->render( ( new PdfDocument( $html ) )->withPdfA() ) );

			$this->assertTrue( $pdf->declaresPdfA1b() );
			$this->assertTrue( $pdf->fontsAreEmbedded() );

			foreach ( array( 'Ação', 'coração', 'informação', 'João', 'serifa', 'codigo', 'fixa', 'condensada', 'outra', 'ausente', 'fim' ) as $word ) {
				$this->assertStringContainsString( $word, $pdf->text() );
			}

			$names = $pdf->fontNames();
			sort( $names );
			$this->assertSame( array( 'DejaVuSans', 'DejaVuSans-Bold', 'DejaVuSans-BoldOblique', 'DejaVuSans-Oblique' ), $names );
		}
	}
	// phpcs:enable

	/** V3RCore-Code#74: capa sem faixas; as demais páginas mantêm a numeração do documento inteiro. */
	public function test_cover_page_has_no_bands_and_the_rest_keep_numbering(): void {
		$pages = $this->inspect( $this->mpdf()->render( $this->longDocument()->withoutBandsOnFirstPage() ) )->pages();
		$total = count( $pages );

		$this->assertGreaterThan( 2, $total );
		$this->assertStringNotContainsString( 'Cabeçalho da Associação', $pages[0] );
		$this->assertStringNotContainsString( 'Página 1 de', $pages[0] );
		$this->assertStringContainsString( 'Doação, coração e informação: São João.', $pages[0] );

		foreach ( array_slice( $pages, 1, null, true ) as $index => $page ) {
			$this->assertStringContainsString( 'Cabeçalho da Associação', $page );
			$this->assertStringContainsString( 'Página ' . ( $index + 1 ) . ' de ' . $total, $page );
		}
	}

	/** V3RCore-Code#74: PNG estragado não derruba o documento; o resto sai e o log aponta a imagem. */
	public function test_corrupt_image_renders_blank_and_logs(): void {
		$this->write( 'assets/estragada.png', $this->corruptPng() );
		$this->write( 'assets/boa.png', $this->png( 8, 8 ) );
		$log   = $this->dir . '/php.log';
		$antes = ini_set( 'error_log', $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- desviado só durante o teste, para ler o log.

		try {
			$bytes = $this->mpdf()->render(
				( new PdfDocument( '<p>Contrato de locação</p><img src="estragada.png"><img src="boa.png"><p>Cláusula final</p>' ) )
					->withAssets( array( $this->dir . '/assets' ) )
			);
		} finally {
			ini_set( 'error_log', (string) $antes ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- restaura o destino original.
		}

		$text   = $this->inspect( $bytes )->text();
		$logged = (string) file_get_contents( $log ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- arquivo de log do próprio teste.
		$this->assertStringContainsString( 'Contrato de locação', $text );
		$this->assertStringContainsString( 'Cláusula final', $text );
		$this->assertStringContainsString( "imagem corrompida: 'estragada.png'", $logged );
		$this->assertStringNotContainsString( 'boa.png', $logged );
	}
}
