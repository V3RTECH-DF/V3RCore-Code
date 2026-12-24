<?php
declare(strict_types=1);

namespace V3R\Core\Bulk;

/**
 * Um item dentro de um grupo do resultado. Imutável.
 */
final class BulkItem {

	/** @var int|string */
	private $id;

	/** @var string|null */
	private $label;

	/** @var string|null */
	private $reason;

	/**
	 * @param int|string  $id
	 * @param string|null $label  Nome para a pessoa; nulo quando não há ou não pode ser revelado.
	 * @param string|null $reason Motivo (recusado, falho ou ressalva); nulo no concluído.
	 */
	public function __construct( $id, ?string $label = null, ?string $reason = null ) {
		$this->id     = $id;
		$this->label  = $label;
		$this->reason = $reason;
	}

	/**
	 * @return int|string
	 */
	public function getId() {
		return $this->id;
	}

	public function getLabel(): ?string {
		return $this->label;
	}

	public function getReason(): ?string {
		return $this->reason;
	}

	/**
	 * @return array{id: int|string, nome: string|null, motivo?: string}
	 */
	public function toArray(): array {
		$data = array(
			'id'   => $this->id,
			'nome' => $this->label,
		);

		if ( null !== $this->reason ) {
			$data['motivo'] = $this->reason;
		}

		return $data;
	}
}
