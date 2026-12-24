<?php
declare(strict_types=1);

namespace V3R\Core\Signing;

/**
 * O vocabulário de recusa do V3RSigner (V3RCore-Code#31, trazido do RIT360
 * Flow #87): os códigos que o serviço devolve ao lado da mensagem em
 * português (`{"erro": …, "codigo": …}`), declarados na especificação OpenAPI
 * dele (V3RTECH-DF/V3RSigner-Code#15). Valor e significado andam juntos.
 *
 * Decidir lendo a frase quebra em silêncio no dia em que o serviço reescreve
 * a mensagem. Decida pelo código; mostre a mensagem.
 *
 * ⚠️ **Dois 409 que não podem ser confundidos.** `carimbo_nao_configurado`
 * manda parar de tentar (a instância não tem autoridade de tempo);
 * `carimbo_ja_presente` é SUCESSO disfarçado de erro: o documento já tem o
 * carimbo que se queria aplicar, e o item deve ser encerrado. Foi defeito
 * real no Flow: fila que decidia errado com cara de certo.
 *
 * ⚠️ **Uma distinção que não existe, de propósito:** arquivo corrompido e
 * senha errada dão os dois `certificado_invalido`, para o serviço não virar
 * ferramenta de adivinhar senha. `CertificateInspector` confere a senha
 * localmente antes de a requisição sair; então esse código vindo do serviço
 * quer dizer outra coisa (validade pelo relógio dele, cadeia não
 * reconhecida), e por isso ganha motivo próprio em `signingReason()`.
 *
 * Classe pura: só texto, sem transporte e sem WordPress.
 */
final class SignerServiceErrorCode {

	public const TLS_OBRIGATORIO                = 'tls_obrigatorio';
	public const AUTENTICACAO_INVALIDA          = 'autenticacao_invalida';
	public const SERVICO_SEM_CONFIGURACAO       = 'servico_sem_configuracao';
	public const REQUISICAO_MULTIPART_INVALIDA  = 'requisicao_multipart_invalida';
	public const PDF_INVALIDO                   = 'pdf_invalido';
	public const CERTIFICADO_INVALIDO           = 'certificado_invalido';
	public const CERTIFICADO_EXPIRADO           = 'certificado_expirado';
	public const PDF_EXCEDE_TAMANHO_MAXIMO      = 'pdf_excede_tamanho_maximo';
	public const FALHA_NA_ASSINATURA            = 'falha_na_assinatura';
	public const CARIMBO_NAO_CONFIGURADO        = 'carimbo_nao_configurado';
	public const CARIMBO_JA_PRESENTE            = 'carimbo_ja_presente';
	public const DOCUMENTO_NAO_ASSINADO_POR_NOS = 'documento_nao_assinado_por_nos';
	public const FALHA_AO_CARIMBAR              = 'falha_ao_carimbar';

	/** Motivo a gravar quando o serviço recusa um certificado que passou na conferência local (31 caracteres). */
	public const REASON_CERTIFICADO_RECUSADO = 'certificado_recusado_no_servico';

	/** Motivo genérico, e o padrão de tudo o que não tem tratamento próprio. */
	public const REASON_FALHA_NA_ASSINATURA = 'falha_na_assinatura';

	/**
	 * Recusas que tentar de novo não resolve: dependem de alguém mexer na
	 * instalação, no certificado ou no documento.
	 */
	private const STOP_RETRYING = array(
		self::TLS_OBRIGATORIO,
		self::AUTENTICACAO_INVALIDA,
		self::SERVICO_SEM_CONFIGURACAO,
		self::REQUISICAO_MULTIPART_INVALIDA,
		self::PDF_INVALIDO,
		self::CERTIFICADO_INVALIDO,
		self::CERTIFICADO_EXPIRADO,
		self::PDF_EXCEDE_TAMANHO_MAXIMO,
		self::CARIMBO_NAO_CONFIGURADO,
		self::DOCUMENTO_NAO_ASSINADO_POR_NOS,
	);

	/**
	 * Forma de um código vindo do outro lado, conhecido ou não: ASCII curto em
	 * snake_case, inócuo em log e em auditoria. `\z`, e não `$`, para não
	 * aceitar uma quebra de linha no fim.
	 */
	private const SHAPE = '/^[a-z0-9_]{1,64}\z/';

	/** @return array<int,string> Os códigos conhecidos. A lista do serviço pode crescer. */
	public static function all(): array {
		return array(
			self::TLS_OBRIGATORIO,
			self::AUTENTICACAO_INVALIDA,
			self::SERVICO_SEM_CONFIGURACAO,
			self::REQUISICAO_MULTIPART_INVALIDA,
			self::PDF_INVALIDO,
			self::CERTIFICADO_INVALIDO,
			self::CERTIFICADO_EXPIRADO,
			self::PDF_EXCEDE_TAMANHO_MAXIMO,
			self::FALHA_NA_ASSINATURA,
			self::CARIMBO_NAO_CONFIGURADO,
			self::CARIMBO_JA_PRESENTE,
			self::DOCUMENTO_NAO_ASSINADO_POR_NOS,
			self::FALHA_AO_CARIMBAR,
		);
	}

	/**
	 * Tem a forma de um código. Código novo do serviço é esperado e deve ser
	 * preservado; o que não passa daqui não é código nenhum.
	 */
	public static function isAcceptable( ?string $code ): bool {
		return null !== $code && 1 === preg_match( self::SHAPE, $code );
	}

	public static function isKnown( ?string $code ): bool {
		return null !== $code && in_array( $code, self::all(), true );
	}

	/** O documento já tem o carimbo que se queria aplicar: encerre o item como resolvido. */
	public static function isSuccessInDisguise( ?string $code ): bool {
		return self::CARIMBO_JA_PRESENTE === $code;
	}

	/**
	 * Tentar de novo não adianta. Código ausente ou desconhecido não para a
	 * fila: sem saber, vale o comportamento de sempre.
	 */
	public static function stopsRetrying( ?string $code ): bool {
		return null !== $code && in_array( $code, self::STOP_RETRYING, true );
	}

	/** O serviço recusou o certificado (que já tinha passado na conferência local). */
	public static function isCertificateRefused( ?string $code ): bool {
		return self::CERTIFICADO_INVALIDO === $code;
	}

	/**
	 * Motivo a gravar e mostrar: ponto único da tradução, para histórico,
	 * conferência pública e registro não divergirem. Cabe em VARCHAR(32).
	 */
	public static function signingReason( ?string $code ): string {
		return self::isCertificateRefused( $code ) ? self::REASON_CERTIFICADO_RECUSADO : self::REASON_FALHA_NA_ASSINATURA;
	}
}
