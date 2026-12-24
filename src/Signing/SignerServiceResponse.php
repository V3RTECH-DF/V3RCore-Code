<?php
declare(strict_types=1);

namespace V3R\Core\Signing;

/**
 * Regras de contrato sobre a resposta do V3RSigner, separadas do transporte
 * (V3RCore-Code#31). O adaptador HTTP continua no plugin: endereço e âncora
 * TLS são decisão de instalação, e o transporte da biblioteca é só JSON.
 *
 * Uso no adaptador, depois da chamada:
 *
 *     if ( 200 !== $status ) {
 *         throw SignerServiceResponse::refusal( $status, $body );
 *     }
 *     $signed = SignerServiceResponse::signedPdf( $body, $contentType );
 */
final class SignerServiceResponse {

	private const NO_DETAIL = 'sem detalhe no corpo da resposta.';

	/**
	 * Devolve o PDF assinado. Um 200 com corpo vazio, ou que não começa como
	 * PDF, é falha: nunca vira documento assinado de zero byte.
	 *
	 * @throws SigningException Corpo vazio ou que não é PDF.
	 */
	public static function signedPdf( ?string $body, ?string $contentType ): string {
		if ( null === $body || 0 !== strncmp( $body, '%PDF', 4 ) ) {
			$type = null === $contentType ? 'nenhum' : self::tame( $contentType, 80 );

			throw new SigningException(
				SigningException::FALHA_NA_ASSINATURA,
				"O serviço de assinatura respondeu 200, mas o corpo está vazio ou não é um PDF (content-type recebido: {$type})."
			);
		}

		return $body;
	}

	/**
	 * A recusa (status diferente de 200) como exceção, com o `codigo` e o
	 * `erro` do corpo JSON. Corpo sem JSON, sem código ou com código mal
	 * formado: código null e a recusa segue genérica.
	 */
	public static function refusal( int $status, string $body ): SignerRefusalException {
		$decoded = json_decode( $body, true );
		$message = is_array( $decoded ) && isset( $decoded['erro'] ) && is_string( $decoded['erro'] ) ? self::tame( $decoded['erro'], 300 ) : self::NO_DETAIL;
		$code    = is_array( $decoded ) && isset( $decoded['codigo'] ) && is_string( $decoded['codigo'] ) && SignerServiceErrorCode::isAcceptable( $decoded['codigo'] )
			? $decoded['codigo']
			: null;

		return new SignerRefusalException(
			$code,
			"O serviço de assinatura recusou (HTTP {$status})" . ( null !== $code ? " [{$code}]" : '' ) . ' — ' . $message,
			$status,
			$message
		);
	}

	/** Uma linha só e curta: texto vindo de fora vai parar em log. */
	private static function tame( string $text, int $max ): string {
		$line = trim( (string) preg_replace( '~[\x00-\x1F\x7F]+~', ' ', $text ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $line, 0, $max ) : substr( $line, 0, $max );
	}
}
