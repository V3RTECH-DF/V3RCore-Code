<?php
declare(strict_types=1);

namespace V3R\Core\Bulk;

/**
 * Devolvida pela execução quando o item foi feito, mas com aviso ("liberada,
 * mas o convite não saiu"). O texto é lido pela pessoa.
 */
final class BulkWarning {

	/** @var string */
	private $reason;

	public function __construct( string $reason ) {
		$this->reason = $reason;
	}

	public function getReason(): string {
		return $this->reason;
	}
}
