<?php
declare(strict_types=1);

namespace V3R\Core\HumanProof;

/**
 * Recusa da prova contra robô, com o status HTTP e o código do protocolo da
 * V3RLib: 422 `prova_humana_invalida` ou 503 `prova_humana_indisponivel`.
 */
final class HumanProofException extends \RuntimeException {

	public const CODE_INVALID = 'prova_humana_invalida';

	public const CODE_UNAVAILABLE = 'prova_humana_indisponivel';

	/** @var string */
	private $errorCode;

	/** @var int */
	private $status;

	private function __construct( string $errorCode, int $status, string $message ) {
		parent::__construct( $message );

		$this->errorCode = $errorCode;
		$this->status    = $status;
	}

	public static function invalid(): self {
		return new self( self::CODE_INVALID, 422, 'A verificação de que você não é um robô não confere ou venceu. Tente de novo.' );
	}

	public static function unavailable(): self {
		return new self( self::CODE_UNAVAILABLE, 503, 'A verificação de que você não é um robô está indisponível agora. Tente de novo em instantes.' );
	}

	public function getErrorCode(): string {
		return $this->errorCode;
	}

	public function getStatus(): int {
		return $this->status;
	}

	/**
	 * Corpo da resposta, no mesmo formato da V3RLib.
	 *
	 * @return array{codigo: string, erro: string}
	 */
	public function toBody(): array {
		return array(
			'codigo' => $this->errorCode,
			'erro'   => $this->getMessage(),
		);
	}
}
