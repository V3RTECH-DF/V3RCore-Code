<?php
declare(strict_types=1);

namespace V3R\Core\Audit;

/**
 * O que será registrado. Imutável: cada método devolve uma cópia. Data, IP e
 * navegador não se informam: quem os define é o AuditLog.
 */
final class AuditEvent {

	/** @var string */
	private $action;

	/** @var AuditActor */
	private $actor;

	/** @var string */
	private $objectType = '';

	/** @var string|null */
	private $objectId;

	/** @var array<mixed>|null */
	private $before;

	/** @var array<mixed>|null */
	private $after;

	/** @var int|null */
	private $organizationId;

	private function __construct( string $action, AuditActor $actor ) {
		$this->action = $action;
		$this->actor  = $actor;
	}

	public static function of( string $action, AuditActor $actor ): self {
		return new self( $action, $actor );
	}

	/**
	 * @param string          $type Tipo do objeto.
	 * @param int|string|null $id   Guardado como texto.
	 */
	public function on( string $type, $id = null ): self {
		$clone             = clone $this;
		$clone->objectType = $type;
		$clone->objectId   = null === $id ? null : (string) $id;

		return $clone;
	}

	/**
	 * Estado antes e depois. A biblioteca grava o que receber: não mande senha,
	 * token nem IP aqui dentro.
	 *
	 * @param array<mixed>|null $before
	 * @param array<mixed>|null $after
	 */
	public function changes( ?array $before, ?array $after ): self {
		$clone         = clone $this;
		$clone->before = $before;
		$clone->after  = $after;

		return $clone;
	}

	public function organization( ?int $organizationId ): self {
		if ( null !== $organizationId && $organizationId <= 0 ) {
			throw new \InvalidArgumentException( 'O id da organização é positivo ou nulo.' );
		}

		$clone                 = clone $this;
		$clone->organizationId = $organizationId;

		return $clone;
	}

	public function action(): string {
		return $this->action;
	}

	public function actor(): AuditActor {
		return $this->actor;
	}

	public function objectType(): string {
		return $this->objectType;
	}

	public function objectId(): ?string {
		return $this->objectId;
	}

	/** @return array<mixed>|null */
	public function before(): ?array {
		return $this->before;
	}

	/** @return array<mixed>|null */
	public function after(): ?array {
		return $this->after;
	}

	public function organizationId(): ?int {
		return $this->organizationId;
	}
}
