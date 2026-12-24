<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Pdf\Support;

/** Lê um PDF pronto com as ferramentas do poppler (pdftotext, pdfinfo, pdffonts). */
final class PdfInspector {

	/** @var string */
	private $bytes;

	public function __construct( string $bytes ) {
		$this->bytes = $bytes;
	}

	public static function available(): bool {
		foreach ( array( 'pdftotext', 'pdfinfo', 'pdffonts', 'pdftoppm' ) as $tool ) {
			if ( '' === trim( (string) shell_exec( 'command -v ' . $tool ) ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- só em teste.
				return false;
			}
		}

		return true;
	}

	/** @return array<int,string> Texto de cada página. */
	public function pages(): array {
		$pages = explode( "\f", $this->run( 'pdftotext -enc UTF-8', '-' ) );
		array_pop( $pages );

		return $pages;
	}

	public function text(): string {
		return implode( "\n", $this->pages() );
	}

	public function info( string $field ): string {
		return 1 === preg_match( '~^' . preg_quote( $field, '~' ) . ':\s*(.*)$~m', $this->run( 'pdfinfo -enc UTF-8' ), $found ) ? trim( $found[1] ) : '';
	}

	/** @return array<int,string> Nomes das fontes embutidas, sem o prefixo do subconjunto. */
	public function fontNames(): array {
		$names = array();

		foreach ( array_slice( explode( "\n", trim( $this->run( 'pdffonts' ) ) ), 2 ) as $line ) {
			$names[] = (string) preg_replace( '~^[A-Z]{6}\+~', '', (string) strtok( $line, ' ' ) );
		}

		return array_values( array_unique( $names ) );
	}

	/** Distância, em pontos, do topo da primeira página até a palavra. */
	public function wordTop( string $word ): float {
		preg_match( '~yMin="([\d.]+)"[^>]*>' . preg_quote( $word, '~' ) . '</word>~', $this->run( 'pdftotext -bbox', '-' ), $found );

		return (float) ( $found[1] ?? -1000 );
	}

	/** Há fonte no arquivo, e todas estão embutidas. */
	public function fontsAreEmbedded(): bool {
		$lines = array_slice( explode( "\n", trim( $this->run( 'pdffonts' ) ) ), 2 );

		foreach ( $lines as $line ) {
			if ( 1 !== preg_match( '~\s(yes|no)\s+(yes|no)\s+(yes|no)\s+\d+\s+\d+$~', $line, $found ) || 'yes' !== $found[1] ) {
				return false;
			}
		}

		return array() !== $lines;
	}

	/** Declara PDF/A-1b no XMP e traz o perfil de cor de saída. */
	public function declaresPdfA1b(): bool {
		return 1 === preg_match( '~pdfaid:part(>|=["\'])1~', $this->bytes )
			&& 1 === preg_match( '~pdfaid:conformance(>|=["\'])B~', $this->bytes )
			&& false !== strpos( $this->bytes, '/OutputIntent' );
	}

	private function run( string $command, string $output = '' ): string {
		$file = (string) tempnam( sys_get_temp_dir(), 'v3rpdf' );

		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- só em teste.
		try {
			file_put_contents( $file, $this->bytes );

			return (string) shell_exec( $command . ' ' . escapeshellarg( $file ) . ' ' . $output . ' 2>/dev/null' );
		} finally {
			unlink( $file );
		}
		// phpcs:enable
	}
}
