<?php
declare(strict_types=1);

namespace V3R\Core\Bulk;

use InvalidArgumentException;
use JsonSerializable;

/**
 * Resultado imutável de uma ação em lote: concluídos, concluídos com ressalva,
 * recusados (regra de negócio) e falhos (erro técnico). Os grupos são
 * disjuntos e somam o total. O formato de toArray() é contrato de resposta
 * REST (docs/acoes-em-lote.md), o mesmo `ResultadoLote` da V3RLib.
 */
final class BulkResult implements JsonSerializable {

	/** @var list<BulkItem> */
	private $completed;

	/** @var list<BulkItem> */
	private $completedWithWarning;

	/** @var list<BulkItem> */
	private $rejected;

	/** @var list<BulkItem> */
	private $failed;

	/**
	 * @param BulkItem[] $completed
	 * @param BulkItem[] $completedWithWarning
	 * @param BulkItem[] $rejected
	 * @param BulkItem[] $failed
	 * @throws InvalidArgumentException O mesmo id em dois lugares.
	 */
	public function __construct( array $completed = array(), array $completedWithWarning = array(), array $rejected = array(), array $failed = array() ) {
		$seen = array();
		foreach ( array( $completed, $completedWithWarning, $rejected, $failed ) as $group ) {
			foreach ( $group as $item ) {
				$key = (string) $item->getId();
				if ( isset( $seen[ $key ] ) ) {
					throw new InvalidArgumentException( "Item repetido no resultado do lote: {$key}" );
				}
				$seen[ $key ] = true;
			}
		}

		$this->completed            = array_values( $completed );
		$this->completedWithWarning = array_values( $completedWithWarning );
		$this->rejected             = array_values( $rejected );
		$this->failed               = array_values( $failed );
	}

	/** @return list<BulkItem> */
	public function getCompleted(): array {
		return $this->completed;
	}

	/** @return list<BulkItem> */
	public function getCompletedWithWarning(): array {
		return $this->completedWithWarning;
	}

	/** @return list<BulkItem> */
	public function getRejected(): array {
		return $this->rejected;
	}

	/** @return list<BulkItem> */
	public function getFailed(): array {
		return $this->failed;
	}

	public function total(): int {
		return $this->counts()['total'];
	}

	/**
	 * @return array{concluidos: int, concluidosComRessalva: int, recusados: int, falhos: int, total: int}
	 */
	public function counts(): array {
		$completed = count( $this->completed );
		$warning   = count( $this->completedWithWarning );
		$rejected  = count( $this->rejected );
		$failed    = count( $this->failed );

		return array(
			'concluidos'            => $completed,
			'concluidosComRessalva' => $warning,
			'recusados'             => $rejected,
			'falhos'                => $failed,
			'total'                 => $completed + $warning + $rejected + $failed,
		);
	}

	/**
	 * `concluidosComRessalva` só existe quando há ao menos uma ressalva (V3RLib §29).
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		$serialize = static function ( BulkItem $item ): array {
			return $item->toArray();
		};

		$data = array( 'concluidos' => array_map( $serialize, $this->completed ) );

		if ( array() !== $this->completedWithWarning ) {
			$data['concluidosComRessalva'] = array_map( $serialize, $this->completedWithWarning );
		}

		$data['recusados'] = array_map( $serialize, $this->rejected );
		$data['falhos']    = array_map( $serialize, $this->failed );
		$data['contagens'] = $this->counts();

		return $data;
	}

	/**
	 * @return array<string, mixed>
	 */
	#[\ReturnTypeWillChange]
	public function jsonSerialize() {
		return $this->toArray();
	}
}
