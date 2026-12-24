<?php
declare(strict_types=1);

namespace V3R\Core\Audit;

/**
 * Filtros da consulta e do export. Valor inválido lança exceção em vez de ser
 * ignorado: ignorar um filtro mostraria mais linhas do que o pedido.
 */
final class AuditFilter {

	/** @var array<int, array{0: string, 1: int|string}> Cláusula SQL e valor. */
	private $clauses = array();

	/** @var array<string, int|string> O mesmo, legível, para registrar no export. */
	private $described = array();

	/** @var int|null */
	private $organizationId;

	/** A partir deste instante, inclusive. */
	public function since( \DateTimeInterface $instant ): self {
		return $this->with( 'since', 'occurred_at >= %s', gmdate( 'Y-m-d H:i:s', $instant->getTimestamp() ) );
	}

	/** Antes deste instante (exclusive). Para "até o dia X", passe o início do dia seguinte. */
	public function before( \DateTimeInterface $instant ): self {
		return $this->with( 'before', 'occurred_at < %s', gmdate( 'Y-m-d H:i:s', $instant->getTimestamp() ) );
	}

	public function actor( string $type, ?int $id = null ): self {
		if ( ! in_array( $type, AuditActor::types(), true ) ) {
			throw new \InvalidArgumentException( "Tipo de ator inválido: '{$type}'." );
		}

		$filter = $this->with( 'actor_type', 'actor_type = %s', $type );

		return null === $id ? $filter : $filter->with( 'actor_id', 'actor_id = %d', self::positive( $id ) );
	}

	public function action( string $action ): self {
		return $this->with( 'action', 'action = %s', self::filled( $action ) );
	}

	/**
	 * @param string          $type Tipo do objeto.
	 * @param int|string|null $id   Id do objeto.
	 */
	public function object( string $type, $id = null ): self {
		$filter = $this->with( 'object_type', 'object_type = %s', self::filled( $type ) );

		return null === $id ? $filter : $filter->with( 'object_id', 'object_id = %s', self::filled( (string) $id ) );
	}

	public function organization( int $organizationId ): self {
		$filter                 = $this->with( 'organization_id', 'organization_id = %d', self::positive( $organizationId ) );
		$filter->organizationId = $organizationId;

		return $filter;
	}

	public function organizationId(): ?int {
		return $this->organizationId;
	}

	/** @return array<int, array{0: string, 1: int|string}> */
	public function clauses(): array {
		return $this->clauses;
	}

	/** @return array<string, int|string> */
	public function describe(): array {
		return $this->described;
	}

	/**
	 * @param string     $name   Nome legível do filtro.
	 * @param string     $clause Cláusula com um marcador.
	 * @param int|string $value  Valor do marcador.
	 */
	private function with( string $name, string $clause, $value ): self {
		$clone                     = clone $this;
		$clone->clauses[]          = array( $clause, $value );
		$clone->described[ $name ] = $value;

		return $clone;
	}

	private static function positive( int $value ): int {
		if ( $value <= 0 ) {
			throw new \InvalidArgumentException( 'O id do filtro é positivo.' );
		}

		return $value;
	}

	private static function filled( string $value ): string {
		if ( '' === $value ) {
			throw new \InvalidArgumentException( 'Filtro vazio: não aplique o filtro em vez de passar texto vazio.' );
		}

		return $value;
	}
}
