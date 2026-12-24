<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Pdf;

use PHPUnit\Framework\TestCase;

/**
 * A mPDF e a biblioteca de QR são prefixadas por plugin: uma referência literal
 * a elas na biblioteca apontaria para uma classe que não existe no pacote (e a
 * conferência de publicação da casa reprova).
 */
final class OptInTest extends TestCase {

	public function test_no_code_names_the_optional_libraries(): void {
		$files = glob( dirname( __DIR__, 2 ) . '/src/Pdf/*.php' );

		$this->assertNotEmpty( $files );

		foreach ( (array) $files as $file ) {
			foreach ( token_get_all( (string) file_get_contents( (string) $file ) ) as $token ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- só em teste.
				if ( ! is_array( $token ) || in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML ), true ) ) {
					continue;
				}

				$this->assertDoesNotMatchRegularExpression( '~\b(Mpdf\\\\+|chillerlan\\\\+)~', $token[1], basename( (string) $file ) );
			}
		}
	}

	public function test_the_libraries_are_not_required_by_the_core(): void {
		$composer = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/composer.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- só em teste.

		$this->assertArrayNotHasKey( 'mpdf/mpdf', $composer['require'] );
		$this->assertArrayNotHasKey( 'chillerlan/php-qrcode', $composer['require'] );
		$this->assertArrayHasKey( 'mpdf/mpdf', $composer['suggest'] );
	}
}
