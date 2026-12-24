<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

/**
 * O HTML pede um recurso que a biblioteca não entrega a nenhum motor: URL
 * externa, arquivo fora das pastas declaradas, arquivo ausente ou formato que
 * não é imagem. Nunca é motivo de fallback — o defeito é do documento.
 */
class PdfAssetException extends PdfException {
}
