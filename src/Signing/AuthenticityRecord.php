<?php
declare(strict_types=1);

namespace V3R\Core\Signing;

use DateTimeImmutable;

/**
 * O que fica guardado de um documento, associado ao código de autenticidade
 * (issue #27, #28): quando foi emitido, com qual modo de assinatura e —
 * só depois de selado — o resumo criptográfico (sha256) do arquivo final.
 *
 * O código é emitido ANTES de o arquivo final existir, porque ele é
 * impresso DENTRO do documento: `fileHash()` nasce nulo em `issue()` e só
 * passa a existir quando `AuthenticityRegistry::seal()` grava o resumo do
 * arquivo já pronto. `isSealed()` é como quem consome distingue os dois
 * momentos sem inspecionar `null` por conta própria. É esse resumo —
 * gravado depois, nunca no instante da emissão — que permite a
 * `AuthenticityRegistry::verifyFile()` dizer se um arquivo apresentado
 * depois é o mesmo que foi selado, sem recalcular nada a partir dos campos
 * do documento.
 *
 * Objeto imutável: seal() nunca muda esta instância, produz outra
 * (`sealedWith()`) para persistir.
 */
final class AuthenticityRecord {

	/** @var string */
	private $code;

	/** @var string */
	private $mode;

	/** @var DateTimeImmutable */
	private $emittedAt;

	/**
	 * Null antes de selado — deliberado, não um valor "ainda inválido": é
	 * o que representa o intervalo real entre emitir o código e ter o
	 * arquivo final para calcular o resumo dele.
	 *
	 * @var string|null
	 */
	private $fileHash;

	/**
	 * Identificador OPACO do documento de origem, fornecido pelo plugin
	 * (ex.: "proposta:4821") — a biblioteca não o interpreta, só o guarda
	 * junto do código (V3RCore-Code#61). Null em registro antigo ou quando o
	 * plugin não informou.
	 *
	 * @var string|null
	 */
	private $sourceReference;

	/**
	 * Detalhe do motivo do modo ATUAL, em texto do plugin (mais fino que
	 * `SigningModeReason`). Nunca vai à conferência pública.
	 *
	 * @var string|null
	 */
	private $reasonDetail;

	/**
	 * Trocas de modo, da mais antiga à mais recente. Cada item:
	 * `from`, `to`, `at` (ATOM), `reason` (SigningModeReason) e `detail`.
	 *
	 * @var array<int, array{from: string, to: string, at: string, reason: string, detail: string|null}>
	 */
	private $modeHistory;

	/** Limite do identificador do documento de origem. */
	public const MAX_SOURCE_REFERENCE_LENGTH = 255;

	/** Limite do detalhe do motivo. */
	public const MAX_REASON_DETAIL_LENGTH = 500;

	/**
	 * @param string                                                                                       $code            Código de autenticidade.
	 * @param string                                                                                       $mode            Um dos valores de SigningMode.
	 * @param DateTimeImmutable                                                                            $emittedAt       Instante da emissão.
	 * @param string|null                                                                                  $fileHash        Sha256 do arquivo selado, ou null.
	 * @param string|null                                                                                  $sourceReference Identificador opaco do documento de origem.
	 * @param string|null                                                                                  $reasonDetail    Detalhe do motivo do modo atual.
	 * @param array<int, array{from: string, to: string, at: string, reason: string, detail: string|null}> $modeHistory     Trocas de modo, da mais antiga à mais recente.
	 *
	 * @throws \InvalidArgumentException Modo desconhecido; referência/detalhe acima do limite;
	 *                                    histórico com formato inválido.
	 */
	public function __construct(
		string $code,
		string $mode,
		DateTimeImmutable $emittedAt,
		?string $fileHash = null,
		?string $sourceReference = null,
		?string $reasonDetail = null,
		array $modeHistory = array()
	) {
		if ( ! SigningMode::isValid( $mode ) ) {
			throw new \InvalidArgumentException( "AuthenticityRecord: modo desconhecido '{$mode}'." );
		}

		if ( null !== $sourceReference && strlen( $sourceReference ) > self::MAX_SOURCE_REFERENCE_LENGTH ) {
			throw new \InvalidArgumentException( 'AuthenticityRecord: referência do documento acima de ' . self::MAX_SOURCE_REFERENCE_LENGTH . ' caracteres.' );
		}

		if ( null !== $reasonDetail && strlen( $reasonDetail ) > self::MAX_REASON_DETAIL_LENGTH ) {
			throw new \InvalidArgumentException( 'AuthenticityRecord: detalhe do motivo acima de ' . self::MAX_REASON_DETAIL_LENGTH . ' caracteres.' );
		}

		foreach ( $modeHistory as $entry ) {
			if ( ! is_array( $entry ) || ! self::isValidHistoryEntry( $entry ) ) {
				throw new \InvalidArgumentException( 'AuthenticityRecord: item do histórico de modo inválido.' );
			}
		}

		$this->code            = $code;
		$this->mode            = $mode;
		$this->emittedAt       = $emittedAt;
		$this->fileHash        = $fileHash;
		$this->sourceReference = $sourceReference;
		$this->reasonDetail    = $reasonDetail;
		$this->modeHistory     = array_values( $modeHistory );
	}

	/**
	 * @param array<mixed> $entry
	 */
	private static function isValidHistoryEntry( array $entry ): bool {
		foreach ( array( 'from', 'to', 'at', 'reason' ) as $key ) {
			if ( ! isset( $entry[ $key ] ) || ! is_string( $entry[ $key ] ) ) {
				return false;
			}
		}

		return SigningMode::isValid( $entry['from'] )
			&& SigningMode::isValid( $entry['to'] )
			&& SigningModeReason::isValid( $entry['reason'] )
			&& false !== DateTimeImmutable::createFromFormat( DATE_ATOM, $entry['at'] )
			&& ( ! array_key_exists( 'detail', $entry ) || null === $entry['detail'] || is_string( $entry['detail'] ) );
	}

	public function code(): string {
		return $this->code;
	}

	public function mode(): string {
		return $this->mode;
	}

	public function emittedAt(): DateTimeImmutable {
		return $this->emittedAt;
	}

	/**
	 * Identificador opaco do documento de origem, ou null. Dado interno:
	 * não vai à conferência pública (ver `toPublicArray()`).
	 */
	public function sourceReference(): ?string {
		return $this->sourceReference;
	}

	/**
	 * Detalhe do motivo do modo atual, ou null. Dado interno: não vai à
	 * conferência pública.
	 */
	public function reasonDetail(): ?string {
		return $this->reasonDetail;
	}

	/**
	 * Histórico de trocas de modo (de, para, quando, motivo, detalhe), da
	 * mais antiga à mais recente; vazio se o modo nunca mudou. Para painel e
	 * API autenticados — nunca para a rota pública.
	 *
	 * @return array<int, array{from: string, to: string, at: string, reason: string, detail: string|null}>
	 */
	public function modeHistory(): array {
		return $this->modeHistory;
	}

	/**
	 * Sha256 hexadecimal do arquivo tal como selado, ou null antes de
	 * `AuthenticityRegistry::seal()` gravá-lo — ver `isSealed()`.
	 */
	public function fileHash(): ?string {
		return $this->fileHash;
	}

	/**
	 * Falso entre `issue()` e `seal()`: o código já existe, mas ainda não
	 * há resumo para conferir nada contra ele. `AuthenticityVerification`
	 * trata esse intervalo como um terceiro estado, nunca como
	 * adulteração (issue #28).
	 */
	public function isSealed(): bool {
		return null !== $this->fileHash;
	}

	/**
	 * Novo registro, com o resumo do arquivo final gravado — mesma
	 * identidade (código, modo, data de emissão), só o resumo muda.
	 * Não decide sozinho se pode substituir um registro já selado; quem
	 * decide isso é `AuthenticityRegistry::seal()`, que é quem conhece a
	 * regra de "mesmo resumo é idempotente, resumo diferente é recusado".
	 */
	public function sealedWith( string $fileHash ): self {
		return new self( $this->code, $this->mode, $this->emittedAt, $fileHash, $this->sourceReference, $this->reasonDetail, $this->modeHistory );
	}

	/**
	 * Novo registro com a referência do documento de origem (e, se ainda
	 * não houver, o detalhe do motivo) — tudo o mais igual (V3RCore-Code#64).
	 * Quem decide se pode anexar é `AuthenticityRegistry::attachSourceReference()`.
	 */
	public function withSourceReference( string $sourceReference, ?string $reasonDetail ): self {
		return new self( $this->code, $this->mode, $this->emittedAt, $this->fileHash, $sourceReference, $this->reasonDetail ?? $reasonDetail, $this->modeHistory );
	}

	/**
	 * Novo registro com o modo trocado — MESMO código, mesma emissão e mesmo
	 * resumo; só o modo, o detalhe corrente e o histórico mudam
	 * (V3RCore-Code#61). Não valida nada além do vocabulário: quem decide se a
	 * troca é permitida é `AuthenticityRegistry::changeMode()`.
	 *
	 * @param string $newMode Um dos valores de SigningMode.
	 * @param string $reason  Um dos valores de SigningModeReason.
	 */
	public function withModeChange( string $newMode, string $reason, ?string $detail, DateTimeImmutable $at ): self {
		$history   = $this->modeHistory;
		$history[] = array(
			'from'   => $this->mode,
			'to'     => $newMode,
			'at'     => $at->format( DATE_ATOM ),
			'reason' => $reason,
			'detail' => $detail,
		);

		return new self( $this->code, $newMode, $this->emittedAt, $this->fileHash, $this->sourceReference, $detail, $history );
	}

	/**
	 * Visão segura para a conferência PÚBLICA: só o que quem recebeu o
	 * documento precisa saber — o código, o modo ATUAL (a verdade, mesmo
	 * depois de uma troca), a data de emissão e se já foi selado. Nunca a
	 * referência do documento de origem, o detalhe do motivo nem o
	 * histórico de trocas (que podem trazer mensagem de erro interna e
	 * identificadores do plugin).
	 *
	 * @return array{code: string, mode: string, emitted_at: string, sealed: bool}
	 */
	public function toPublicArray(): array {
		return array(
			'code'       => $this->code,
			'mode'       => $this->mode,
			'emitted_at' => $this->emittedAt->format( DATE_ATOM ),
			'sealed'     => $this->isSealed(),
		);
	}

	/**
	 * Formato de persistência via KeyValueStoreInterface (issue #27: "a
	 * conferência é consulta, não recálculo" — o registro é lido de volta
	 * tal como foi guardado, nunca reconstruído a partir de outra coisa).
	 * `file_hash` só aparece depois de selado — antes disso, o campo
	 * simplesmente não existe no array persistido (issue #28).
	 *
	 * `source_ref`, `reason_detail` e `mode_history` também só aparecem quando
	 * existem (V3RCore-Code#61): registro sem eles grava exatamente o mesmo
	 * array de antes.
	 *
	 * @return array{code: string, mode: string, emitted_at: string, file_hash?: string, source_ref?: string, reason_detail?: string, mode_history?: array<int, array{from: string, to: string, at: string, reason: string, detail: string|null}>}
	 */
	public function toArray(): array {
		$data = array(
			'code'       => $this->code,
			'mode'       => $this->mode,
			'emitted_at' => $this->emittedAt->format( DATE_ATOM ),
		);

		if ( null !== $this->fileHash ) {
			$data['file_hash'] = $this->fileHash;
		}

		if ( null !== $this->sourceReference ) {
			$data['source_ref'] = $this->sourceReference;
		}

		if ( null !== $this->reasonDetail ) {
			$data['reason_detail'] = $this->reasonDetail;
		}

		if ( array() !== $this->modeHistory ) {
			$data['mode_history'] = $this->modeHistory;
		}

		return $data;
	}

	/**
	 * @param array<string, mixed> $data Formato produzido por toArray(). 'file_hash' é
	 *                                    opcional (issue #28) — registro gravado antes da
	 *                                    #28 sempre o tem e continua lendo exatamente como
	 *                                    antes; registro emitido e ainda não selado não tem.
	 *
	 * @throws \InvalidArgumentException Formato incompleto ou corrompido — sinal de que o
	 *                                    armazenamento subjacente guardou algo que não veio
	 *                                    daqui, e não deve ser tratado como registro válido.
	 */
	public static function fromArray( array $data ): self {
		foreach ( array( 'code', 'mode', 'emitted_at' ) as $requiredKey ) {
			if ( ! isset( $data[ $requiredKey ] ) || ! is_string( $data[ $requiredKey ] ) ) {
				throw new \InvalidArgumentException( "AuthenticityRecord::fromArray: campo '{$requiredKey}' ausente ou inválido." );
			}
		}

		$emittedAt = DateTimeImmutable::createFromFormat( DATE_ATOM, $data['emitted_at'] );

		if ( false === $emittedAt ) {
			throw new \InvalidArgumentException( "AuthenticityRecord::fromArray: 'emitted_at' não é uma data ATOM válida." );
		}

		$fileHash = null;

		if ( array_key_exists( 'file_hash', $data ) ) {
			if ( ! is_string( $data['file_hash'] ) ) {
				throw new \InvalidArgumentException( "AuthenticityRecord::fromArray: campo 'file_hash' inválido." );
			}

			$fileHash = $data['file_hash'];
		}

		$sourceReference = self::optionalString( $data, 'source_ref' );
		$reasonDetail    = self::optionalString( $data, 'reason_detail' );
		$modeHistory     = array();

		if ( array_key_exists( 'mode_history', $data ) ) {
			if ( ! is_array( $data['mode_history'] ) ) {
				throw new \InvalidArgumentException( "AuthenticityRecord::fromArray: campo 'mode_history' inválido." );
			}

			$modeHistory = $data['mode_history'];
		}

		return new self( $data['code'], $data['mode'], $emittedAt, $fileHash, $sourceReference, $reasonDetail, $modeHistory );
	}

	/**
	 * @param array<string, mixed> $data
	 *
	 * @throws \InvalidArgumentException Campo presente que não é texto.
	 */
	private static function optionalString( array $data, string $key ): ?string {
		if ( ! array_key_exists( $key, $data ) ) {
			return null;
		}

		if ( ! is_string( $data[ $key ] ) ) {
			throw new \InvalidArgumentException( "AuthenticityRecord::fromArray: campo '{$key}' inválido." );
		}

		return $data[ $key ];
	}
}
