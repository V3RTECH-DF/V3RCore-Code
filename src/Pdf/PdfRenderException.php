<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

/** O motor não conseguiu produzir o PDF. É a única falha que admite fallback. */
class PdfRenderException extends PdfException {
}
