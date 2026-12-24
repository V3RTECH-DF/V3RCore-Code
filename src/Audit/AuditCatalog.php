<?php
declare(strict_types=1);

namespace V3R\Core\Audit;

/**
 * Ações que o plugin audita. Ação fora daqui é recusada na gravação. Só a
 * ação declarada com `addProof()` guarda IP e navegador.
 */
final class AuditCatalog {

	/** Ação da própria biblioteca, presente em todo catálogo. */
	public const EXPORTED = 'v3r.audit_exported';

	/** @var array<string, array{label: string, proof: bool}> */
	private $actions = array(
		self::EXPORTED => array(
			'label' => 'Auditoria exportada',
			'proof' => false,
		),
	);

	/** Ação comum: nunca grava IP nem navegador. */
	public function add( string $action, string $label ): self {
		return $this->declareAction( $action, $label, false );
	}

	/** Ação que é prova (ex.: aceite de proposta): grava IP e navegador por até 180 dias. */
	public function addProof( string $action, string $label ): self {
		return $this->declareAction( $action, $label, true );
	}

	public function has( string $action ): bool {
		return isset( $this->actions[ $action ] );
	}

	public function isProof( string $action ): bool {
		return $this->has( $action ) && $this->actions[ $action ]['proof'];
	}

	/** @return array<string, string> Ação => rótulo, para o filtro da tela. */
	public function labels(): array {
		return array_map(
			static function ( array $definition ): string {
				return $definition['label'];
			},
			$this->actions
		);
	}

	private function declareAction( string $action, string $label, bool $proof ): self {
		if ( 1 !== preg_match( '/^[A-Za-z0-9_.:-]{1,100}$/D', $action ) ) {
			throw new \InvalidArgumentException( "Nome de ação inválido: '{$action}'." );
		}

		if ( $this->has( $action ) ) {
			throw new \InvalidArgumentException( "Ação declarada duas vezes (ou reservada da biblioteca): '{$action}'." );
		}

		$this->actions[ $action ] = array(
			'label' => $label,
			'proof' => $proof,
		);

		return $this;
	}
}
