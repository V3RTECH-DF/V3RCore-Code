<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions -- arquivo de teste, sem WordPress carregado.

namespace V3R\Core\Tests\Pdf;

use V3R\Core\Pdf\AuthenticPdfIssuer;
use V3R\Core\Pdf\PdfDocument;
use V3R\Core\Pdf\PdfIssueException;
use V3R\Core\Pdf\PdfService;
use V3R\Core\Pdf\QrCode;
use V3R\Core\Signing\AuthenticityRegistry;
use V3R\Core\Signing\SigningMode;
use V3R\Core\Tests\Licensing\Storage\InMemoryKeyValueStore;
use V3R\Core\Tests\Pdf\Support\PdfTestCase;

final class AuthenticPdfIssuerTest extends PdfTestCase {

	/** @var AuthenticityRegistry */
	private $registry;

	private function issuer(): AuthenticPdfIssuer {
		$this->registry = new AuthenticityRegistry( new InMemoryKeyValueStore(), 'teste' );

		return new AuthenticPdfIssuer( new PdfService( $this->mpdf() ), $this->registry, new QrCode( 'chillerlan\\QRCode\\QRCode' ) );
	}

	private static function url(): callable {
		return static function ( string $code ): string {
			return 'https://site.example/v/' . $code;
		};
	}

	public function test_code_is_printed_and_the_seal_is_of_the_signed_file(): void {
		$issuer = $this->issuer();
		$path   = $this->dir . '/recibo.pdf';
		$before = '';

		$issued = $issuer->issue(
			( new PdfDocument( '<p>Recibo</p>' ) )->withFooter( '<div>Rodapé da casa</div>' ),
			$path,
			SigningMode::CERTIFICADO_DIGITAL,
			self::url(),
			static function ( string $file ) use ( &$before ): void {
				$before = (string) hash_file( 'sha256', $file );
				// Como o assinador real, reescreve o arquivo no lugar.
				file_put_contents( $file, "\n% assinado\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- só em teste.
			},
			'recibo:9'
		);

		$code = $issued->record()->code();
		$text = $this->inspect( (string) file_get_contents( $path ) )->text();

		$this->assertStringContainsString( $code, $text );
		$this->assertStringContainsString( 'https://site.example/v/' . $code, $text );
		$this->assertStringContainsString( 'Rodapé da casa', $text );
		$this->assertSame( 'https://site.example/v/' . $code, QrCodeTest::decode( (string) file_get_contents( $path ), $this->dir ) );
		$this->assertSame( hash_file( 'sha256', $path ), $issued->record()->fileHash() );
		$this->assertNotSame( $before, $issued->record()->fileHash() );
		$this->assertSame( 'recibo:9', $issued->record()->sourceReference() );
		$this->assertFalse( $this->registry->verifyFile( $code, $path )->wasTampered() );
	}

	public function test_signer_that_writes_another_file_leaves_no_unsigned_copy(): void {
		$signed = $this->dir . '/assinado.pdf';
		$issued = $this->issuer()->issue(
			new PdfDocument( '<p>x</p>' ),
			$this->dir . '/recibo.pdf',
			SigningMode::CERTIFICADO_DIGITAL,
			self::url(),
			static function ( string $file ) use ( $signed ): string {
				file_put_contents( $signed, file_get_contents( $file ) . "\n% assinado\n" );

				return $signed;
			}
		);

		$this->assertSame( $signed, $issued->path() );
		$this->assertFileDoesNotExist( $this->dir . '/recibo.pdf' );
		$this->assertSame( hash_file( 'sha256', $signed ), $issued->record()->fileHash() );
	}

	public function test_failed_signature_delivers_nothing_and_the_code_can_be_reused(): void {
		$issuer = $this->issuer();
		$path   = $this->dir . '/recibo.pdf';
		$code   = '';

		try {
			$issuer->issue(
				new PdfDocument( '<p>x</p>' ),
				$path,
				SigningMode::CERTIFICADO_DIGITAL,
				self::url(),
				static function (): void {
					throw new \RuntimeException( 'senha errada' );
				}
			);
			$this->fail( 'Deveria ter falhado.' );
		} catch ( PdfIssueException $e ) {
			$code = $e->authenticityCode();
		}

		$this->assertFileDoesNotExist( $path );
		$orphan = $this->registry->find( $code );
		$this->assertNotNull( $orphan );
		$this->assertFalse( $orphan->isSealed() );

		$again = $issuer->issue( new PdfDocument( '<p>x</p>' ), $path, SigningMode::CERTIFICADO_DIGITAL, self::url(), null, null, $code );

		$this->assertSame( $code, $again->record()->code() );
		$this->assertTrue( $again->record()->isSealed() );

		// Selado: não se reimprime por cima.
		$this->expectException( PdfIssueException::class );
		$issuer->issue( new PdfDocument( '<p>y</p>' ), $path, SigningMode::CERTIFICADO_DIGITAL, self::url(), null, null, $code );
	}

	public function test_url_that_is_not_web_is_refused(): void {
		$issuer = $this->issuer();

		$this->expectException( PdfIssueException::class );
		$issuer->issue(
			new PdfDocument( '<p>x</p>' ),
			$this->dir . '/x.pdf',
			SigningMode::CERTIFICADO_DIGITAL,
			static function (): string {
				return 'javascript:alert(1)';
			}
		);
	}
}
