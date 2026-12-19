<?php
declare(strict_types=1);

namespace V3R\Core\Signing;

/**
 * Por que SigningModeResolver chegou naquele modo — importa tanto quanto o
 * modo em si (issue #27): é o que a tela mostra e o que explica ao
 * administrador por que a assinatura não saiu como ele esperava (ex.:
 * certificado cadastrado, mas vencido — não é a mesma situação de "nunca
 * cadastrou nada", mesmo que as duas caiam no mesmo modo degradado).
 */
final class SigningModeReason {

	/**
	 * Nenhum arquivo de certificado cadastrado.
	 */
	public const SEM_CERTIFICADO = 'sem_certificado';

	/**
	 * Há arquivo de certificado, mas a validade dele é desconhecida.
	 * Deliberadamente tratado como degradado, nunca como "certificado
	 * bom" — sem saber a validade não há como confirmar que ele ainda
	 * vale (issue #27: "sem data de validade conhecida, o resultado é o
	 * modo degradado — conservador, nunca o contrário").
	 */
	public const SEM_VALIDADE_CONHECIDA = 'sem_validade_conhecida';

	/**
	 * Há arquivo e validade conhecida, mas a validade já passou.
	 */
	public const CERTIFICADO_VENCIDO = 'certificado_vencido';

	/**
	 * O certificado estava bom, mas a ASSINATURA falhou na hora de aplicá-lo
	 * ao documento (ex.: o assinador lançou `SigningException`). Distinto de
	 * SEM_VALIDADE_CONHECIDA, que quer dizer "não deu para confirmar o
	 * certificado": aqui o certificado foi confirmado e o problema veio
	 * depois (V3RCore-Code#61). O detalhe fino da falha é do plugin e vai
	 * em `AuthenticityRecord::reasonDetail()`.
	 */
	public const FALHA_AO_ASSINAR = 'falha_ao_assinar';

	/**
	 * O certificado estava bom, mas o PDF não pôde ser REIMPORTADO para
	 * receber a assinatura (ex.: arquivo que o leitor de PDF do assinador
	 * não abre) — a assinatura nem chegou a ser tentada (V3RCore-Code#61).
	 */
	public const FALHA_AO_REIMPORTAR = 'falha_ao_reimportar';

	/**
	 * Há arquivo de certificado com validade conhecida e futura — o único
	 * motivo que leva ao modo SigningMode::CERTIFICADO_DIGITAL.
	 */
	public const CERTIFICADO_VALIDO = 'certificado_valido';

	/**
	 * @return string[]
	 */
	public static function all(): array {
		return array(
			self::SEM_CERTIFICADO,
			self::SEM_VALIDADE_CONHECIDA,
			self::CERTIFICADO_VENCIDO,
			self::FALHA_AO_ASSINAR,
			self::FALHA_AO_REIMPORTAR,
			self::CERTIFICADO_VALIDO,
		);
	}

	public static function isValid( string $reason ): bool {
		return in_array( $reason, self::all(), true );
	}

	private function __construct() {
		// Classe estática — não instanciável.
	}
}
