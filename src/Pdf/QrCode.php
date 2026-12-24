<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

/**
 * QR code como PNG em `data:`, para o MESMO HTML servir aos dois motores (o
 * `<barcode>` da mPDF não existe no Chromium).
 *
 * A biblioteca de QR é opt-in do plugin (chillerlan/php-qrcode 5 ou 6,
 * prefixada por ele): aqui chegam o nome da classe, ou uma fábrica que devolve
 * o objeto já configurado. Dela só se usa a matriz; o PNG é escrito aqui, em
 * tons de cinza e sem transparência (aceito em PDF/A-1b), sem depender de GD.
 */
final class QrCode {

	/** @var string|callable */
	private $factory;

	/**
	 * @param string|callable $factory Nome (prefixado) da classe QRCode, ou `fn(): object`.
	 */
	public function __construct( $factory ) {
		$this->factory = $factory;
	}

	/**
	 * $modulePixels é o lado de cada módulo, em pixels.
	 *
	 * Biblioteca de QR ausente ou incompatível lança PdfRenderException.
	 *
	 * @throws \InvalidArgumentException Texto vazio.
	 */
	public function dataUri( string $text, int $modulePixels = 8 ): string {
		if ( '' === $text ) {
			throw new \InvalidArgumentException( 'QrCode: texto vazio.' );
		}

		return 'data:image/png;base64,' . base64_encode( $this->png( $this->matrix( $text ), max( 1, $modulePixels ) ) );
	}

	/**
	 * @return array<int,array<int,bool>>
	 *
	 * @throws PdfRenderException Biblioteca de QR ausente ou incompatível.
	 */
	private function matrix( string $text ): array {
		$generator = $this->generator();

		if ( ! is_object( $generator ) || ! method_exists( $generator, 'addByteSegment' ) || ! method_exists( $generator, 'getQRMatrix' ) ) {
			throw new PdfRenderException( 'QrCode: a classe informada não é a QRCode 5 ou 6.' );
		}

		$generator->addByteSegment( $text );
		$matrix = $generator->getQRMatrix();

		// 6.x tem getBooleanMatrix(); 5.x usa getMatrix( true ).
		if ( is_object( $matrix ) && method_exists( $matrix, 'getBooleanMatrix' ) ) {
			return $matrix->getBooleanMatrix();
		}

		return $matrix->getMatrix( true );
	}

	/**
	 * @return mixed Objeto QRCode (classe conhecida só pelo plugin).
	 *
	 * @throws PdfRenderException Biblioteca de QR ausente.
	 */
	private function generator() {
		$factory = $this->factory;

		if ( is_string( $factory ) && class_exists( $factory ) ) {
			return new $factory();
		}

		if ( is_callable( $factory ) ) {
			return $factory();
		}

		throw new PdfRenderException( 'QrCode indisponível: o plugin precisa declarar e prefixar chillerlan/php-qrcode e informar o nome da classe.' );
	}

	/**
	 * @param array<int,array<int,bool>> $matrix
	 */
	private function png( array $matrix, int $scale ): string {
		$size = count( $matrix ) * $scale;
		$rows = '';

		foreach ( $matrix as $row ) {
			$line = '';

			foreach ( $row as $dark ) {
				$line .= str_repeat( $dark ? "\x00" : "\xff", $scale );
			}

			// Byte 0 = linha sem filtro.
			$rows .= str_repeat( "\x00" . $line, $scale );
		}

		return "\x89PNG\r\n\x1a\n"
			. $this->chunk( 'IHDR', pack( 'NNCCCCC', $size, $size, 8, 0, 0, 0, 0 ) )
			. $this->chunk( 'IDAT', (string) gzcompress( $rows, 9 ) )
			. $this->chunk( 'IEND', '' );
	}

	private function chunk( string $type, string $data ): string {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}
}
