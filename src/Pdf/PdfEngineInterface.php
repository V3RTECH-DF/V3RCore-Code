<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

/** HTML + opções (PdfDocument) → bytes de PDF. */
interface PdfEngineInterface {

	/** Nome curto e estável do motor: vai no metadado do documento. */
	public function name(): string;

	/**
	 * @throws PdfAssetException  Recurso recusado no HTML.
	 * @throws PdfRenderException O motor falhou.
	 */
	public function render( PdfDocument $document ): string;
}
