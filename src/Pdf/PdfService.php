<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

use V3R\Core\Support\Logger;

/**
 * Porta de entrada: escolhe o motor do site e gera. Não há troca silenciosa —
 * o site que configurou o Gotenberg recebe erro quando ele falha. Só quando o
 * plugin passa um motor reserva a falha é registrada e o documento sai por
 * ele, dizendo isso no metadado e no resultado.
 */
final class PdfService {

	/** @var PdfEngineInterface */
	private $engine;

	/** @var PdfEngineInterface|null */
	private $fallback;

	/** @var Logger */
	private $logger;

	public function __construct( PdfEngineInterface $engine, ?PdfEngineInterface $fallback = null, ?Logger $logger = null ) {
		$this->engine   = $engine;
		$this->fallback = $fallback;
		$this->logger   = $logger ?? new Logger(
			static function ( string $level, string $message ): void {
				error_log( '[v3r-core] ' . $level . ': ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a troca de motor não pode passar sem registro.
			}
		);
	}

	/**
	 * Motor do site: sem Gotenberg configurado, o local; com ele, o Gotenberg.
	 *
	 * $fallbackToLocal cai para o motor local quando o Gotenberg falhar.
	 */
	public static function forSite( PdfEngineInterface $local, ?GotenbergConfig $gotenberg = null, bool $fallbackToLocal = false, ?Logger $logger = null ): self {
		if ( null === $gotenberg ) {
			return new self( $local, null, $logger );
		}

		return new self( new GotenbergEngine( $gotenberg ), $fallbackToLocal ? $local : null, $logger );
	}

	/**
	 * Recurso recusado no HTML lança PdfAssetException.
	 *
	 * @throws PdfRenderException Nenhum motor permitido gerou o documento.
	 */
	public function render( PdfDocument $document ): PdfResult {
		try {
			return new PdfResult( $this->engine->render( $document ), $this->engine->name() );
		} catch ( PdfRenderException $e ) {
			$this->logger->error( 'PDF: motor ' . $this->engine->name() . ' falhou: ' . $e->getMessage() );

			if ( null === $this->fallback ) {
				throw $e;
			}

			$this->logger->warning( 'PDF: gerando pelo motor reserva ' . $this->fallback->name() . '.' );

			$bytes = $this->fallback->render( $document->withKeyword( 'v3r-pdf-fallback-from:' . $this->engine->name() ) );

			return new PdfResult( $bytes, $this->fallback->name(), $this->engine->name(), $e->getMessage() );
		}
	}

	public function renderToFile( PdfDocument $document, string $path ): PdfResult {
		$result = $this->render( $document );
		$result->saveTo( $path );

		return $result;
	}
}
