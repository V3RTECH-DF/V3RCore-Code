<?php
declare(strict_types=1);

namespace V3R\Core\Bulk;

use RuntimeException;

/**
 * O lote inteiro foi recusado ANTES de tocar em qualquer item: seleção
 * inválida ou acima do teto. Mesmos códigos e status (422) da V3RLib §29.
 */
final class BulkSelectionException extends RuntimeException {

	public const INVALID_SELECTION = 'selecao_invalida';
	public const ABOVE_LIMIT       = 'lote_acima_do_teto';

	/** @var string */
	private $errorCode;

	/** @var array<string, int> */
	private $details;

	/**
	 * @param string             $errorCode
	 * @param string             $message
	 * @param array<string, int> $details
	 */
	private function __construct( string $errorCode, string $message, array $details = array() ) {
		parent::__construct( $message );
		$this->errorCode = $errorCode;
		$this->details   = $details;
	}

	public static function invalidId(): self {
		return new self( self::INVALID_SELECTION, 'A seleção tem um item inválido. Nada foi feito.' );
	}

	public static function aboveLimit( int $count, int $limit ): self {
		return new self(
			self::ABOVE_LIMIT,
			"A seleção tem {$count} itens e o limite por lote é {$limit}. Nada foi feito.",
			array(
				'contagem' => $count,
				'teto'     => $limit,
			)
		);
	}

	public function getErrorCode(): string {
		return $this->errorCode;
	}

	/** @return array<string, int> `contagem` e `teto`, quando acima do teto. */
	public function getDetails(): array {
		return $this->details;
	}

	/** Resposta de erro da rota REST. */
	public function toWpError(): \WP_Error {
		return new \WP_Error( $this->errorCode, $this->getMessage(), array( 'status' => 422 ) + $this->details );
	}
}
