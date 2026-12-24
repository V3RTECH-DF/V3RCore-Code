<?php
declare(strict_types=1);

namespace V3R\Core\Signing;

/**
 * Recusa de um serviço de assinatura com o código dele preservado
 * (V3RCore-Code#31). É uma `SigningException` comum: quem já trata a exceção
 * do contrato continua funcionando, e `getErrorCode()` segue
 * `FALHA_NA_ASSINATURA`, porque aquele vocabulário é do assinador local.
 *
 * O que ela acrescenta é o código para quem DECIDE
 * (`SignerServiceErrorCode`); a mensagem continua sendo o que se MOSTRA.
 * Código sem a forma de código vira null: texto arbitrário de fora não entra
 * em log nem em auditoria.
 */
final class SignerRefusalException extends SigningException {

	/** @var string|null */
	private $serviceErrorCode;

	/** @var int */
	private $httpStatus;

	/** @var string */
	private $serviceMessage;

	public function __construct( ?string $serviceErrorCode, string $message, int $httpStatus = 0, string $serviceMessage = '', ?\Throwable $previous = null ) {
		parent::__construct( self::FALHA_NA_ASSINATURA, $message, 0, $previous );
		$this->serviceErrorCode = SignerServiceErrorCode::isAcceptable( $serviceErrorCode ) ? $serviceErrorCode : null;
		$this->httpStatus       = $httpStatus;
		$this->serviceMessage   = $serviceMessage;
	}

	/** O `codigo` da resposta, ou null (contrato antigo, ou valor sem forma de código). */
	public function serviceErrorCode(): ?string {
		return $this->serviceErrorCode;
	}

	public function httpStatus(): int {
		return $this->httpStatus;
	}

	/** O `erro` da resposta, em português, para mostrar. */
	public function serviceMessage(): string {
		return $this->serviceMessage;
	}
}
