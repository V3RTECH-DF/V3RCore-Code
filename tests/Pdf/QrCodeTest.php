<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Pdf;

use V3R\Core\Pdf\PdfDocument;
use V3R\Core\Pdf\PdfRenderException;
use V3R\Core\Pdf\QrCode;
use V3R\Core\Tests\Pdf\Support\PdfTestCase;

final class QrCodeTest extends PdfTestCase {

	/** Lê o QR da primeira página do PDF como um celular leria. */
	public static function decode( string $pdf, string $dir ): string {
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- só em teste.
		file_put_contents( $dir . '/qr.pdf', $pdf );
		shell_exec( 'pdftoppm -r 150 -f 1 -l 1 -png -singlefile ' . escapeshellarg( $dir . '/qr.pdf' ) . ' ' . escapeshellarg( $dir . '/qr' ) );

		return trim( (string) shell_exec( 'zbarimg -q --raw ' . escapeshellarg( $dir . '/qr.png' ) . ' 2>/dev/null' ) );
		// phpcs:enable
	}

	private function requireZbar(): void {
		if ( '' === trim( (string) shell_exec( 'command -v zbarimg' ) ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- só em teste.
			$this->markTestSkipped( 'Sem zbarimg para ler o QR.' );
		}
	}

	public function test_qr_is_readable_in_the_printed_page(): void {
		$this->requireZbar();

		$uri = ( new QrCode( 'chillerlan\\QRCode\\QRCode' ) )->dataUri( 'https://site.example/v/AB12' );
		$pdf = $this->mpdf()->render( ( new PdfDocument( '<img src="' . $uri . '" style="width:30mm">' ) )->withPdfA() );

		$this->assertSame( 'https://site.example/v/AB12', self::decode( $pdf, $this->dir ) );
	}

	public function test_the_6x_matrix_api_is_used_when_present(): void {
		$generator = new class() {
			public function addByteSegment( string $data ): void {
			}

			public function getQRMatrix(): object {
				return new class() {
					/** @return array<int,array<int,bool>> */
					public function getBooleanMatrix(): array {
						return array( array( true, false ), array( false, true ) );
					}
				};
			}
		};

		$uri   = ( new QrCode(
			static function () use ( $generator ): object {
				return $generator;
			}
		) )->dataUri( 'x', 1 );
		$image = imagecreatefromstring( (string) base64_decode( (string) substr( $uri, 22 ), true ) );
		$this->assertNotFalse( $image );

		$this->assertSame( 2, imagesx( $image ) );
		$this->assertSame( 0, imagecolorsforindex( $image, (int) imagecolorat( $image, 0, 0 ) )['red'] );
		$this->assertSame( 255, imagecolorsforindex( $image, (int) imagecolorat( $image, 1, 0 ) )['red'] );
	}

	public function test_absent_library_is_a_clear_error(): void {
		$this->expectException( PdfRenderException::class );

		( new QrCode( 'Nada\\QRCode' ) )->dataUri( 'x' );
	}

	/** @return array<string,array{0:string}> */
	public static function levels(): array {
		return array(
			'L' => array( 'L' ),
			'M' => array( 'M' ),
			'Q' => array( 'Q' ),
			'H' => array( 'H' ),
		);
	}

	/** Lê o nível gravado no próprio símbolo impresso no PDF. */
	private function printedLevel( string $uri ): int {
		$this->requireZbar();
		$pdf = $this->mpdf()->render( new PdfDocument( '<img src="' . $uri . '" style="width:40mm">' ) );
		$this->assertSame( 'https://site.example/v/AB12', self::decode( $pdf, $this->dir ) );

		$png = (string) base64_decode( (string) substr( $uri, 22 ), true );
		// Sem zona de silêncio própria no PNG: acrescenta a margem para o leitor.
		$code = imagecreatefromstring( $png );
		$this->assertNotFalse( $code );
		$canvas = imagecreatetruecolor( imagesx( $code ) + 64, imagesy( $code ) + 64 );
		$this->assertNotFalse( $canvas );
		imagefill( $canvas, 0, 0, 0xFFFFFF );
		imagecopy( $canvas, $code, 32, 32, 0, 0, imagesx( $code ), imagesy( $code ) );
		ob_start();
		imagepng( $canvas );

		$read = ( new \chillerlan\QRCode\QRCode() )->readFromBlob( (string) ob_get_clean() );

		return $read->eccLevel->getLevel();
	}

	/**
	 * @dataProvider levels
	 */
	public function test_requested_error_correction_level_is_the_printed_one( string $level ): void {
		$uri = ( new QrCode( 'chillerlan\\QRCode\\QRCode' ) )->dataUri( 'https://site.example/v/AB12', 8, $level );

		$this->assertSame( constant( \chillerlan\QRCode\Common\EccLevel::class . '::' . $level ), $this->printedLevel( $uri ) );
	}

	public function test_without_a_level_the_library_default_and_the_factory_choice_are_kept(): void {
		$qr   = new QrCode( 'chillerlan\\QRCode\\QRCode' );
		$text = 'https://site.example/v/AB12';

		$this->assertSame( $qr->dataUri( $text, 8, 'L' ), $qr->dataUri( $text ) );

		// Objeto reaproveitado pela fábrica: o nível pedido numa chamada não fica nele.
		$options    = new \chillerlan\QRCode\QROptions( array( 'eccLevel' => \chillerlan\QRCode\Common\EccLevel::H ) );
		$shared     = new \chillerlan\QRCode\QRCode( $options );
		$factory    = static function () use ( $shared ): object {
			$shared->clearSegments();

			return $shared;
		};
		$configured = new QrCode( $factory );
		$high       = $qr->dataUri( $text, 8, 'H' );

		$this->assertSame( $high, $configured->dataUri( $text ) );
		$this->assertNotSame( $high, $configured->dataUri( $text, 8, 'L' ) );
		$this->assertSame( $high, $configured->dataUri( $text ) );
	}

	public function test_unknown_level_is_refused(): void {
		$this->expectException( \InvalidArgumentException::class );

		( new QrCode( 'chillerlan\\QRCode\\QRCode' ) )->dataUri( 'x', 8, 'Z' );
	}
}
