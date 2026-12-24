<?php
declare(strict_types=1);

namespace V3R\Core\Bulk;

use RuntimeException;

/**
 * Recusa de um item por regra de negócio ("já está paga"). Lançada pela
 * autorização ou pela execução: o item vai para "recusados" com esta mensagem,
 * que é lida pela pessoa. Qualquer outra exceção vai para "falhos" com motivo
 * genérico.
 */
final class BulkRejected extends RuntimeException {}
