<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

/**
 * Recurso local que deveria existir e não está utilizável: arquivo ausente ou
 * acima de 5 MB. Ao contrário do recurso proibido, não impede o documento:
 * a guarda o troca por um pixel transparente e registra no log.
 */
final class PdfMissingAssetException extends PdfAssetException {
}
