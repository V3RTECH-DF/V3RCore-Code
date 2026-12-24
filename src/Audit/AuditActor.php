<?php
declare(strict_types=1);

namespace V3R\Core\Audit;

/**
 * Quem fez: usuário, sistema, visitante ou titular de dados. O rótulo é texto
 * livre, fica guardado com a linha e não é anonimizado pela biblioteca.
 */
final class AuditActor {

	public const USER    = 'user';
	public const SYSTEM  = 'system';
	public const VISITOR = 'visitor';
	public const SUBJECT = 'subject';

	/** @var string */
	private $type;

	/** @var int|null */
	private $id;

	/** @var string|null */
	private $label;

	private function __construct( string $type, ?int $id, ?string $label ) {
		if ( null !== $id && $id <= 0 ) {
			throw new \InvalidArgumentException( 'O id do ator é positivo ou nulo.' );
		}

		$this->type  = $type;
		$this->id    = $id;
		$this->label = $label;
	}

	public static function user( int $id, ?string $label = null ): self {
		return new self( self::USER, $id, $label );
	}

	public static function system( ?string $label = null ): self {
		return new self( self::SYSTEM, null, $label );
	}

	public static function visitor( ?string $label = null ): self {
		return new self( self::VISITOR, null, $label );
	}

	/** Titular de dados (doador, cliente), com ou sem cadastro. */
	public static function subject( ?int $id = null, ?string $label = null ): self {
		return new self( self::SUBJECT, $id, $label );
	}

	/** @return array<int, string> */
	public static function types(): array {
		return array( self::USER, self::SYSTEM, self::VISITOR, self::SUBJECT );
	}

	public function type(): string {
		return $this->type;
	}

	public function id(): ?int {
		return $this->id;
	}

	public function label(): ?string {
		return $this->label;
	}
}
