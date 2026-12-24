<?php
declare(strict_types=1);

namespace V3R\Core\Audit;

/** Falha do banco no registro de auditoria: quem chama decide se desfaz a operação. */
final class AuditException extends \RuntimeException {
}
