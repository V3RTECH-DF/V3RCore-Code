<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.WP.EnqueuedResources -- arquivo de teste, sem WordPress carregado.

namespace V3R\Core\Tests\Pdf;

use V3R\Core\Pdf\AssetGuard;
use V3R\Core\Pdf\MpdfEngine;
use V3R\Core\Pdf\PdfAssetException;
use V3R\Core\Pdf\PdfDocument;
use V3R\Core\Tests\Pdf\Support\PdfTestCase;

/**
 * A mPDF relê o HTML por expressões regulares, sem respeitar as aspas do que a
 * barreira conferiu (V3RCore-Code#75). Tudo aqui passa pelo motor de verdade:
 * a imagem de fora (30×20) não pode entrar no PDF, e o documento tem de sair.
 */
final class MpdfReparseTest extends PdfTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->write( 'fora.png', $this->png( 30, 20 ) );
		$this->write( 'fora.css', 'p { background: url(' . $this->dir . '/fora.png); }' );
		$this->write( 'assets/fundo.png', $this->png( 30, 20 ) );
	}

	/** PNG 2×2 em data URI, com o `=` de preenchimento do base64. */
	private function dataImage(): string {
		$bytes = $this->png( 2, 2 );
		// Sobra depois do fim do PNG é ignorada; aqui só força o preenchimento.
		$bytes .= str_repeat( "\0", strlen( $bytes ) % 3 === 1 ? 0 : ( 4 - strlen( $bytes ) % 3 ) % 3 );
		$uri    = 'data:image/png;base64,' . base64_encode( $bytes );
		$this->assertStringEndsWith( '=', $uri );

		return $uri;
	}

	/**
	 * @param string              $html   Corpo, com os marcadores de caminho.
	 * @param string              $header Cabeçalho.
	 * @param array<string,mixed> $config Ajustes da mPDF.
	 */
	private function render( string $html, string $header = '', array $config = array() ): string {
		$document = ( new PdfDocument( str_replace( array( '{fora}', '{css}', '{ok}' ), array( $this->dir . '/fora.png', $this->dir . '/fora.css', $this->dataImage() ), $html ) ) )
			->withAssets( array( $this->dir . '/assets' ) );

		if ( '' !== $header ) {
			$document = $document->withHeader( str_replace( '{fora}', $this->dir . '/fora.png', $header ) );
		}

		return ( new MpdfEngine( 'Mpdf\\Mpdf', $this->dir . '/tmp', $config ) )->render( $document );
	}

	private static function hasOutsideImage( string $pdf ): bool {
		return 1 === preg_match( '~/Width 30\s*/Height 20\b~', $pdf );
	}

	/** Controle positivo: sem ele, "a imagem não entrou" passaria por não sabermos vê-la. */
	public function test_a_declared_image_of_the_same_size_is_seen_in_the_pdf(): void {
		$this->assertTrue( self::hasOutsideImage( $this->render( '<p>Recibo</p><img src="fundo.png">' ) ) );
		$this->assertTrue( self::hasOutsideImage( $this->render( '<pre style="background-image:url(fundo.png)">x</pre>' ) ) );
		$this->assertTrue( self::hasOutsideImage( $this->render( '<style>p{background:url(fundo.png)}</style><p>x</p>' ) ) );
	}

	/** @return array<string,array{0:string,1?:string}> */
	public static function smuggled(): array {
		$img = static function ( string $attr ): array {
			return array( '<p>Recibo</p><img ' . $attr . ' src="{ok}">' );
		};

		return array(
			'aspas simples no alt'       => $img( 'alt="x\' src=\'{fora}\' y=\'"' ),
			'espaço antes do igual'      => $img( 'alt="x\' src =\'{fora}\' y =\'"' ),
			'sem aspas no alt'           => $img( 'alt="x src={fora} y"' ),
			'aspas simples no title'     => $img( 'title="x\' src=\'{fora}\' y=\'"' ),
			'sem aspas no class'         => $img( 'class="x src={fora} y"' ),
			'aspas simples no class'     => $img( 'class="x\' src=\'{fora}\' y=\'"' ),
			'sem aspas no style'         => $img( 'style="x src={fora} y"' ),
			'aspas simples no style'     => $img( 'style="x\' src=\'{fora}\' y=\'"' ),
			'quebra de linha e tab'      => $img( "alt=\"x\nsrc={fora}\ty\"" ),
			'retorno de carro no nome'   => $img( "alt=\"x s\rrc={fora} y\"" ),
			'atributo orig_src'          => $img( 'alt="x orig_src={fora} y"' ),
			'entidade decimal'           => $img( 'alt="x&#39; src&#61;&#39;{fora}&#39; y&#61;&#39;"' ),
			'entidade hexadecimal'       => $img( 'alt="x&#x27; src&#x3D;&#x27;{fora}&#x27; y&#x3D;&#x27;"' ),
			'entidade com zeros'         => $img( 'alt="x&#0039; src&#0061;{fora} y"' ),
			'entidade nomeada'           => $img( 'alt="x&apos; src&equals;&apos;{fora}&apos;&#32;y&equals;&apos;"' ),
			'entidade só no igual'       => $img( 'alt="x src&#61;{fora} y"' ),
			'sem a aspa final, simples'  => array( '<p>Recibo</p><img alt="x\' src=\'{fora}\' y=\'>' ),
			'sem a aspa final, sem'      => array( '<p>Recibo</p><img alt="x src={fora} y>' ),
			'import no texto'            => array( '<p>Recibo @import url({css})</p>' ),
			'import com aspas no texto'  => array( '<p>Recibo @IMPORT "{css}";</p>' ),
			'import no atributo'         => array( '<p title="@import url({css})">Recibo</p>' ),
			'import partido'             => array( "<p>Recibo @imp<!-- -->ort url({css}) @imp\rort url({css})</p>" ),
			'style do cabeçalho'         => array( '<p>Recibo</p>', '<style>p{content:"<img src=\'{fora}\'>"}</style>' ),
			'referência no pre'          => array( '<pre title="$2">Recibo a b=1 style=background-image:url({fora}) y</pre>' ),
		);
	}

	/** @dataProvider smuggled */
	public function test_text_never_becomes_a_resource( string $html, string $header = '' ): void {
		$pdf = $this->render( $html, $header );

		$this->assertStringStartsWith( '%PDF-', $pdf );
		$this->assertFalse( self::hasOutsideImage( $pdf ), 'a imagem de fora das pastas entrou no PDF' );
		$this->assertStringContainsString( 'Recibo', $this->inspect( $pdf )->text() );
	}

	/** @return array<string,array{0:string}> */
	public static function reparsedTags(): array {
		return array(
			'toc'          => array( '<toc toc-prehtml="&lt;img src={fora}&gt;" />' ),
			'tocpagebreak' => array( '<tocpagebreak toc-prehtml="&lt;img src={fora}&gt;" />' ),
			'indexinsert'  => array( '<indexinsert />' ),
		);
	}

	/** @dataProvider reparsedTags */
	public function test_tags_that_turn_text_back_into_html_are_refused( string $html ): void {
		$this->expectException( PdfAssetException::class );
		$this->render( $html );
	}

	/** @return array<string,array{0:string,1:string}> */
	public static function links(): array {
		return array(
			'consulta relativa'      => array( 'pagina.php?a=1&amp;b=2', 'pagina.php?a=1&b=2' ),
			'consulta sem entidade'  => array( 'pagina.php?a=1&b=2', 'pagina.php?a=1&b=2' ),
			'endereço completo'      => array( 'https://site.example/x?a=1&amp;b=2', 'https://site.example/x?a=1&b=2' ),
			'aspas não escapam'      => array( 'https://site.example/a&quot; style=&quot;x', 'https://site.example/a%22%20style=%22x' ),
			'referência não expande' => array( 'https://site.example/a$0b', 'https://site.example/a%240b' ),
		);
	}

	/** @dataProvider links */
	public function test_link_destination( string $href, string $expected ): void {
		$pdf = $this->render( '<p><a href="' . $href . '">link</a></p>' );

		preg_match_all( '~/URI \((.*?)\)>>~s', $pdf, $found );
		$this->assertSame( array( $expected ), array_values( array_unique( $found[1] ) ) );
	}

	/** Sem ponto nem arroba a mPDF trata o link como âncora interna; o que ela recebe tem de ser o original. */
	public function test_guard_leaves_the_query_of_a_link_alone(): void {
		$this->assertSame(
			'<a href="?a=1&amp;b=2">x</a>',
			( new AssetGuard( new PdfDocument( '' ) ) )->process( '<a href="?a=1&amp;b=2">x</a>' )
		);
	}

	public function test_quoted_font_names_still_apply(): void {
		foreach ( array(
			'DejaVu Sans' => 'DejaVuSans',
			'DejaVu Serif' => 'DejaVuSerif',
		) as $family => $font ) {
			foreach ( array( "<p style=\"font-family: '{$family}'\">Ação</p>", "<style>p{font-family: '{$family}'}</style><p>Ação</p>" ) as $html ) {
				$this->assertContains( $font, $this->inspect( $this->render( $html ) )->fontNames(), $html );
			}
		}
	}

	public function test_padded_data_image_is_embedded(): void {
		$this->assertSame( 1, preg_match( '~/Width 2\s*/Height 2\b~', $this->render( '<img src="{ok}">' ) ) );
	}

	/** O texto que a mPDF mostra: campo de formulário e anotação de `title`. */
	public function test_quotes_and_equals_stay_readable_where_mpdf_shows_them(): void {
		$text = "D'Ávila disse 'a=b' e x = y, chave='v'";
		$attr = htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
		$pdf  = $this->render( '<p>x <input type="text" size="60" value="' . $attr . '"></p><p><span title="' . $attr . '">nota</span></p>', '', array( 'title2annots' => true ) );
		$seen = str_replace( "\u{2019}", "'", $text );

		$this->assertStringContainsString( $seen, str_replace( array( "\u{00A0}", "\u{2019}" ), array( ' ', "'" ), $this->inspect( $pdf )->text() ) );
		$this->assertStringNotContainsString( '&#', $this->inspect( $pdf )->text() );

		preg_match( '~/Contents \(\xFE\xFF(.*?)\)\s*/~s', $pdf, $found );
		$note = (string) mb_convert_encoding( stripslashes( $found[1] ?? '' ), 'UTF-8', 'UTF-16BE' );
		$this->assertSame( $seen, str_replace( array( "\u{00A0}", "\u{2019}", '&#039;' ), array( ' ', "'", "'" ), $note ) );
	}

	/** O que o Chromium recebe: o mesmo texto, a menos do espaço fixo antes de `nome=`. */
	public function test_guard_keeps_alt_and_title_text(): void {
		$text = "Ana 'Aninha' <Souza> \"x\" a=b c = d e='f' & g";
		$attr = htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
		// Apóstrofo cru logo depois de `=` é o único que muda (vira curvo).
		$out = ( new AssetGuard( new PdfDocument( '' ) ) )->process( '<p alt="' . $attr . '" title="' . $attr . '" data-x="e=\'f\'">x</p>' );

		preg_match_all( '~(?:alt|title|data-x)="([^"]*)"~', $out, $found );

		$this->assertSame(
			array( $text, $text, "e=\u{2019}f'" ),
			array_map(
				static function ( string $value ): string {
					return str_replace( "\u{00A0}", ' ', html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				},
				$found[1]
			)
		);
	}
}
