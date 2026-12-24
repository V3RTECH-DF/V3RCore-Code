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

	public function test_qr_is_readable_in_the_printed_page(): void {
		if ( '' === trim( (string) shell_exec( 'command -v zbarimg' ) ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- só em teste.
			$this->markTestSkipped( 'Sem zbarimg para ler o QR.' );
		}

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
}
