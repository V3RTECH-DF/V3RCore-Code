<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

/**
 * O código de autenticidade foi emitido, mas o documento não ficou pronto
 * (geração, assinatura ou selo). Nada é entregue; o código vai junto para o
 * plugin poder reaproveitá-lo na nova tentativa.
 */
class PdfIssueException extends PdfException {

	/** @var string */
	private $authenticityCode;

	public function __construct( string $authenticityCode, string $message, ?\Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );
		$this->authenticityCode = $authenticityCode;
	}

	public function authenticityCode(): string {
		return $this->authenticityCode;
	}
}
