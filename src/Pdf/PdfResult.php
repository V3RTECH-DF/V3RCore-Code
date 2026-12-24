<?php
declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions -- arquivo local de quem chama; a biblioteca roda também sem o WordPress carregado.

namespace V3R\Core\Pdf;

/** Bytes gerados e por qual motor — o mesmo dado vai no metadado do arquivo. */
final class PdfResult {

	/** @var string */
	private $bytes;

	/** @var string */
	private $engine;

	/** @var string|null */
	private $fallbackFrom;

	/** @var string|null */
	private $fallbackReason;

	public function __construct( string $bytes, string $engine, ?string $fallbackFrom = null, ?string $fallbackReason = null ) {
		$this->bytes          = $bytes;
		$this->engine         = $engine;
		$this->fallbackFrom   = $fallbackFrom;
		$this->fallbackReason = $fallbackReason;
	}

	public function bytes(): string {
		return $this->bytes;
	}

	public function engine(): string {
		return $this->engine;
	}

	public function usedFallback(): bool {
		return null !== $this->fallbackFrom;
	}

	public function fallbackFrom(): ?string {
		return $this->fallbackFrom;
	}

	public function fallbackReason(): ?string {
		return $this->fallbackReason;
	}

	/**
	 * Grava o arquivo. Grava num temporário ao lado e renomeia, para nunca
	 * deixar um PDF pela metade no caminho final.
	 *
	 * @throws PdfException Pasta inexistente ou sem escrita.
	 */
	public function saveTo( string $path ): void {
		$dir = dirname( $path );

		if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
			throw new PdfException( "PDF: a pasta de destino '{$dir}' não existe ou não aceita escrita." );
		}

		$temp = $path . '.' . bin2hex( random_bytes( 6 ) ) . '.tmp';

		if ( strlen( $this->bytes ) !== file_put_contents( $temp, $this->bytes ) || ! rename( $temp, $path ) ) {
			if ( is_file( $temp ) ) {
				unlink( $temp );
			}

			throw new PdfException( "PDF: não foi possível gravar '{$path}'." );
		}
	}
}
