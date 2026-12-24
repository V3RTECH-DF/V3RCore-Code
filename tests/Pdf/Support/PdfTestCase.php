<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Pdf\Support;

use PHPUnit\Framework\TestCase;
use V3R\Core\Pdf\MpdfEngine;

/** Pasta temporária por teste (removida no fim) e o motor mPDF de verdade. */
abstract class PdfTestCase extends TestCase {

	/** @var string */
	protected $dir = '';

	// phpcs:disable WordPress.WP.AlternativeFunctions -- só em teste.
	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/v3r-pdf-test-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir . '/assets', 0700, true );
	}

	protected function tearDown(): void {
		self::remove( $this->dir );
	}

	private static function remove( string $path ): void {
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );

			return;
		}

		foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $entry ) {
			self::remove( $path . '/' . $entry );
		}

		rmdir( $path );
	}

	protected function write( string $name, string $content ): string {
		file_put_contents( $this->dir . '/' . $name, $content );

		return $this->dir . '/' . $name;
	}
	// phpcs:enable

	protected function mpdf(): MpdfEngine {
		return new MpdfEngine( 'Mpdf\\Mpdf', self::fontCache() );
	}

	/** Cache de fontes da mPDF: um por processo (não refaz a cada teste), removido no fim. */
	private static function fontCache(): string {
		static $dir = null;

		if ( null === $dir ) {
			$dir = sys_get_temp_dir() . '/v3r-pdf-test-fontes-' . bin2hex( random_bytes( 6 ) );
			register_shutdown_function(
				static function () use ( $dir ): void {
					if ( is_dir( $dir ) ) {
						self::remove( $dir );
					}
				}
			);
		}

		return $dir;
	}

	protected function inspect( string $bytes ): PdfInspector {
		if ( ! PdfInspector::available() ) {
			$this->markTestSkipped( 'Sem poppler (pdftotext/pdfinfo) para ler o PDF.' );
		}

		return new PdfInspector( $bytes );
	}

	/** PNG de uma cor só; com $alpha 127, totalmente transparente. */
	protected function png( int $width, int $height, int $alpha = 0, bool $noise = false ): string {
		$image = imagecreatetruecolor( $width, $height );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imagefilledrectangle( $image, 0, 0, $width, $height, (int) imagecolorallocatealpha( $image, 0, 0, 0, $alpha ) );

		if ( $noise ) {
			for ( $x = 0; $x < $width; $x++ ) {
				for ( $y = 0; $y < $height; $y++ ) {
					imagesetpixel( $image, $x, $y, random_int( 0, 0xFFFFFF ) );
				}
			}
		}

		ob_start();
		imagepng( $image );

		return (string) ob_get_clean();
	}

	/** PNG de cabeçalho válido e dados estragados (CRC errado): o tamanho se lê, a imagem não abre. */
	protected function corruptPng(): string {
		$bytes  = $this->png( 16, 16, 0, true );
		$offset = (int) strpos( $bytes, 'IDAT' ) + 8;

		$bytes[ $offset + 5 ] = chr( ord( $bytes[ $offset + 5 ] ) ^ 0xFF );
		$bytes[ $offset + 6 ] = chr( ord( $bytes[ $offset + 6 ] ) ^ 0xFF );

		return $bytes;
	}
}
