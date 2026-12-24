<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Pdf;

use PHPUnit\Framework\TestCase;
use V3R\Core\Pdf\GotenbergConfig;
use V3R\Core\Pdf\GotenbergEngine;
use V3R\Core\Pdf\PdfDocument;
use V3R\Core\Pdf\PdfRenderException;

final class GotenbergEngineTest extends TestCase {

	/** @var array<int,array{url:string,args:array<string,mixed>}> */
	private $calls = array();

	/**
	 * @param mixed $response Resposta do transporte falso.
	 */
	private function engine( $response = null, ?GotenbergConfig $config = null ): GotenbergEngine {
		$response = $response ?? array(
			'response' => array( 'code' => 200 ),
			'body'     => '%PDF-1.7 ok',
		);

		return new GotenbergEngine(
			$config ?? new GotenbergConfig( 'https://pdf.example/gotenberg/' ),
			function ( string $url, array $args ) use ( $response ) {
				$this->calls[] = array(
					'url'  => $url,
					'args' => $args,
				);

				return $response;
			}
		);
	}

	private function field( string $name, string $value ): string {
		return "name=\"{$name}\"\r\n\r\n{$value}\r\n";
	}

	public function test_request_carries_paper_margins_and_only_the_declared_bands(): void {
		$this->engine()->render(
			( new PdfDocument( '<html><head></head><body><p>Ação</p></body></html>' ) )
				->withPaper( 'A5', PdfDocument::LANDSCAPE )
				->withMargins( 20, 15, 22, 16 )
				->withFooter( 'Página {PAGENO} de {nb}' )
		);

		$args = $this->calls[0]['args'];
		$body = $args['body'];

		$this->assertSame( 'https://pdf.example/gotenberg/forms/chromium/convert/html', $this->calls[0]['url'] );
		$this->assertSame( 0, $args['redirection'] );
		$this->assertSame( 30, $args['timeout'] );
		$this->assertArrayNotHasKey( 'Authorization', $args['headers'] );

		foreach (
			array(
				'paperWidth'        => '210mm',
				'paperHeight'       => '148mm',
				'marginTop'         => '20mm',
				'marginRight'       => '15mm',
				'marginBottom'      => '22mm',
				'marginLeft'        => '16mm',
				'preferCssPageSize' => 'false',
				'printBackground'   => 'true',
			) as $name => $value
		) {
			$this->assertStringContainsString( $this->field( $name, $value ), $body );
		}

		$this->assertStringNotContainsString( 'name="pdfa"', $body );
		$this->assertStringContainsString( 'filename="index.html"', $body );
		$this->assertStringContainsString( 'filename="footer.html"', $body );
		$this->assertStringNotContainsString( 'filename="header.html"', $body );
		$this->assertStringContainsString( '<span class="pageNumber"></span> de <span class="totalPages"></span>', $body );
		// Os dois arquivos (corpo e rodapé) levam a política, cada um.
		$this->assertMatchesRegularExpression( '~filename="index\.html".*?\r\n\r\n<!DOCTYPE html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\';~s', $body );
		$this->assertSame( 2, substr_count( $body, 'http-equiv="Content-Security-Policy"' ) );
	}

	public function test_pdfa_and_basic_auth_when_configured(): void {
		$this->engine( null, new GotenbergConfig( 'https://pdf.example', 'ana', 's3nha', 45 ) )
			->render( ( new PdfDocument( '<p>x</p>' ) )->withPdfA() );

		$args = $this->calls[0]['args'];

		$this->assertStringContainsString( $this->field( 'pdfa', 'PDF/A-1b' ), $args['body'] );
		$this->assertSame( 'Basic ' . base64_encode( 'ana:s3nha' ), $args['headers']['Authorization'] );
		$this->assertSame( 45, $args['timeout'] );
	}

	/** @return array<string,array{0:mixed,1:string}> */
	public static function failures(): array {
		return array(
			'redirecionamento' => array(
				array(
					'response' => array( 'code' => 302 ),
					'body'     => '',
				),
				'redirecionamento',
			),
			'erro do serviço'  => array(
				array(
					'response' => array( 'code' => 503 ),
					'body'     => '%PDF-',
				),
				'HTTP 503',
			),
			'não é PDF'        => array(
				array(
					'response' => array( 'code' => 200 ),
					'body'     => '<html>portal cativo</html>',
				),
				'não devolveu um PDF',
			),
			'sem conexão'      => array( new \WP_Error( 'http_request_failed', 'tempo esgotado' ), 'indisponível' ),
		);
	}

	/**
	 * @dataProvider failures
	 *
	 * @param mixed  $response Resposta do transporte.
	 * @param string $message  Trecho esperado no erro.
	 */
	public function test_failures_are_clear_errors( $response, string $message ): void {
		$this->expectException( PdfRenderException::class );
		$this->expectExceptionMessage( $message );

		$this->engine( $response )->render( new PdfDocument( '<p>x</p>' ) );
	}

	/** @return array<string,array{0:string,1:string,2:string}> */
	public static function badAddresses(): array {
		return array(
			'outro esquema'        => array( 'ftp://pdf.example', '', '' ),
			'arquivo'              => array( 'file:///etc', '', '' ),
			'sem servidor'         => array( 'pdf.example', '', '' ),
			'credencial no URL'    => array( 'https://a:b@pdf.example', '', '' ),
			'consulta'             => array( 'https://pdf.example/?x=1', '', '' ),
			'âncora'               => array( 'https://pdf.example/#x', '', '' ),
			'senha por http aberto' => array( 'http://pdf.example', 'ana', 'x' ),
		);
	}

	/** @dataProvider badAddresses */
	public function test_config_refuses( string $url, string $user, string $password ): void {
		$this->expectException( \InvalidArgumentException::class );

		new GotenbergConfig( $url, $user, $password );
	}

	public function test_config_accepts_the_legitimate_ones(): void {
		$this->assertSame( 'http://127.0.0.1:3000', ( new GotenbergConfig( 'http://127.0.0.1:3000/', 'ana', 'x' ) )->url() );
		$this->assertSame( 'http://gotenberg:3000', ( new GotenbergConfig( 'http://gotenberg:3000' ) )->url() );
		$this->assertSame( 'http://gotenberg:3000', ( new GotenbergConfig( 'http://gotenberg:3000', 'a', 'b', 30, true ) )->url() );
		$this->assertNull( GotenbergConfig::fromArray( array( 'url' => '  ' ) ) );
		$config = GotenbergConfig::fromArray(
			array(
				'url'     => 'https://pdf.example',
				'timeout' => '5',
			)
		);
		$this->assertNotNull( $config );
		$this->assertSame( 5, $config->timeout() );
	}

	public function test_from_array_accepts_the_insecure_auth_permission(): void {
		$settings = array(
			'url'      => 'http://gotenberg:3000',
			'user'     => 'ana',
			'password' => 'x',
		);

		foreach ( array( true, '1' ) as $yes ) {
			$config = GotenbergConfig::fromArray( $settings + array( 'allowInsecureAuth' => $yes ) );
			$this->assertNotNull( $config );
			$this->assertNotNull( $config->authorization() );
		}

		foreach ( array( array(), array( 'allowInsecureAuth' => false ), array( 'allowInsecureAuth' => '0' ), array( 'allowInsecureAuth' => 'false' ) ) as $no ) {
			try {
				GotenbergConfig::fromArray( $settings + $no );
				$this->fail( 'senha por http aceita com ' . json_encode( $no ) );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertStringContainsString( 'https', $e->getMessage() );
			}
		}
	}

	public function test_header_and_footer_distance_goes_to_the_band_margins(): void {
		$document = ( new PdfDocument( '<p>x</p>' ) )->withHeader( 'topo' )->withFooter( 'base' );

		$this->engine()->render( $document );
		$this->engine()->render( $document->withHeaderFooterDistance( 8, 10.5 ) );

		$rules = array(
			array( 'margin-top:5mm', 'margin-bottom:5mm' ),
			array( 'margin-top:8mm', 'margin-bottom:10.5mm' ),
		);

		foreach ( $rules as $call => $expected ) {
			foreach ( $expected as $rule ) {
				$this->assertStringContainsString( $rule, $this->calls[ $call ]['args']['body'] );
			}
		}
	}

	public function test_negative_band_distance_is_refused(): void {
		$this->expectException( \InvalidArgumentException::class );

		( new PdfDocument( '<p>x</p>' ) )->withHeaderFooterDistance( -1, 5 );
	}

	/**
	 * @param array<int,mixed> $responses Uma resposta por chamada, na ordem.
	 */
	private function sequence( array $responses ): GotenbergEngine {
		return new GotenbergEngine(
			new GotenbergConfig( 'https://pdf.example' ),
			function ( string $url, array $args ) use ( &$responses ) {
				$this->calls[] = array(
					'url'  => $url,
					'args' => $args,
				);

				return array_shift( $responses );
			}
		);
	}

	/** @return array{response:array{code:int},body:string} */
	private static function reply( int $code, string $body ): array {
		return array(
			'response' => array( 'code' => $code ),
			'body'     => $body,
		);
	}

	/**
	 * V3RCore-Code#74: o Chromium põe as faixas em toda página. A capa sai à
	 * parte, sem elas; as demais saem do documento inteiro com faixas (a
	 * numeração continua a do todo) e as duas partes se juntam no fim.
	 */
	public function test_cover_page_is_rendered_apart_and_merged(): void {
		$result = $this->sequence( array( self::reply( 200, '%PDF-capa' ), self::reply( 200, '%PDF-resto' ), self::reply( 200, '%PDF-junto' ) ) )->render(
			( new PdfDocument( '<p>x</p>' ) )->withHeader( 'topo' )->withFooter( 'base' )
				->withMetadata( 'Contrato' )->withPdfA()->withoutBandsOnFirstPage()
		);

		$this->assertSame( '%PDF-junto', $result );
		$this->assertCount( 3, $this->calls );

		$cover = $this->calls[0]['args']['body'];
		$this->assertStringEndsWith( '/forms/chromium/convert/html', $this->calls[0]['url'] );
		$this->assertStringContainsString( $this->field( 'nativePageRanges', '1' ), $cover );
		$this->assertStringNotContainsString( 'filename="header.html"', $cover );
		$this->assertStringNotContainsString( 'filename="footer.html"', $cover );
		// A capa já vai convertida: se o documento tiver uma página só, ela é o resultado.
		$this->assertStringContainsString( $this->field( 'pdfa', 'PDF/A-1b' ), $cover );

		$rest = $this->calls[1]['args']['body'];
		$this->assertStringContainsString( $this->field( 'nativePageRanges', '2-' ), $rest );
		$this->assertStringContainsString( 'filename="header.html"', $rest );
		$this->assertStringContainsString( 'filename="footer.html"', $rest );
		$this->assertStringNotContainsString( 'name="pdfa"', $rest );

		$merge = $this->calls[2]['args'];
		$this->assertSame( 'https://pdf.example/forms/pdfengines/merge', $this->calls[2]['url'] );
		$this->assertSame( 0, $merge['redirection'] );
		$this->assertMatchesRegularExpression( '~filename="1\.pdf"\r\nContent-Type: application/pdf\r\n\r\n%PDF-capa\r\n.*filename="2\.pdf"\r\nContent-Type: application/pdf\r\n\r\n%PDF-resto\r\n~s', $merge['body'] );
		$this->assertStringContainsString( $this->field( 'pdfa', 'PDF/A-1b' ), $merge['body'] );
		$this->assertStringContainsString( '"Title":"Contrato"', $merge['body'] );
	}

	public function test_cover_of_a_one_page_document_is_the_whole_document(): void {
		$result = $this->sequence( array( self::reply( 200, '%PDF-capa' ), self::reply( 400, "The page ranges '2-' (nativePageRanges) exceeds the page count" ) ) )->render(
			( new PdfDocument( '<p>x</p>' ) )->withFooter( 'base' )->withPdfA()->withoutBandsOnFirstPage()
		);

		$this->assertSame( '%PDF-capa', $result );
		$this->assertCount( 2, $this->calls );
	}

	public function test_cover_other_failures_are_still_errors(): void {
		$this->expectException( PdfRenderException::class );
		$this->expectExceptionMessage( 'HTTP 400' );

		$this->sequence( array( self::reply( 200, '%PDF-capa' ), self::reply( 400, 'campo inválido' ) ) )->render(
			( new PdfDocument( '<p>x</p>' ) )->withFooter( 'base' )->withoutBandsOnFirstPage()
		);
	}

	public function test_cover_without_bands_is_a_single_ordinary_request(): void {
		$this->engine()->render( ( new PdfDocument( '<p>x</p>' ) )->withoutBandsOnFirstPage() );

		$this->assertCount( 1, $this->calls );
		$this->assertStringNotContainsString( 'nativePageRanges', $this->calls[0]['args']['body'] );
	}
}
