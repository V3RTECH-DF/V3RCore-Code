<?php
declare(strict_types=1);

namespace V3R\Core\Brasil;

/**
 * Telefone brasileiro — normalização, validação e formatação. Quem valida é o
 * servidor; a tela (`@v3rtech/v3r-front/campos`) só ajuda a digitar.
 *
 * CÓPIA FIEL, em PHP, de `digitosDoTelefone`, `formatarTelefone` e
 * `validarTelefone` de `@v3rtech-df/brasil` 0.195.0 (V3RLib,
 * `packages/brasil/src/index.ts`, issues 392 e 441 de lá). As duas metades são
 * exercitadas pelo mesmo vetor, `src/Assets/data/brasil-cases.json`.
 *
 * Mesma API de `Documents\Cpf`. Classe pura, sem WordPress. Não confere se o
 * número existe.
 */
final class Telefone {

	/** O que o `\s` do JavaScript casa: é o que mantém servidor e tela de acordo. */
	public const ESPACOS = '\t\n\x0B\x0C\r \x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';

	private const MAXIMO_DIGITOS = 11;

	/** DDDs em uso no Brasil (Anatel). */
	private const DDDS = array( 11, 12, 13, 14, 15, 16, 17, 18, 19, 21, 22, 24, 27, 28, 31, 32, 33, 34, 35, 37, 38, 41, 42, 43, 44, 45, 46, 47, 48, 49, 51, 53, 54, 55, 61, 62, 63, 64, 65, 66, 67, 68, 69, 71, 73, 74, 75, 77, 79, 81, 82, 83, 84, 85, 86, 87, 88, 89, 91, 92, 93, 94, 95, 96, 97, 98, 99 );

	/**
	 * Só os dígitos, sem o zero da operadora e sem o +55, no máximo 11. É o
	 * que se grava — **depois** de `isValid()` sobre o texto recebido: letra
	 * some e excesso é cortado aqui.
	 */
	public static function normalize( string $raw ): string {
		return substr( self::semPrefixo( $raw ), 0, self::MAXIMO_DIGITOS );
	}

	/**
	 * Celular: 11 dígitos com 9 depois do DDD. Fixo: 10 dígitos começando de 2
	 * a 5. Aceita máscara, espaços e +55 (ou 055); letras, outros símbolos e
	 * dígitos a mais invalidam.
	 */
	public static function isValid( string $raw ): bool {
		// Também recusa UTF-8 quebrado: o `preg_match` devolve `false`.
		if ( 1 !== preg_match( '/^[0-9()+.\-' . self::ESPACOS . ']*$/Du', $raw ) ) {
			return false;
		}

		$digitos = self::semPrefixo( $raw );
		$tamanho = strlen( $digitos );

		if ( 10 !== $tamanho && 11 !== $tamanho ) {
			return false;
		}

		if ( ! in_array( (int) substr( $digitos, 0, 2 ), self::DDDS, true ) ) {
			return false;
		}

		return 11 === $tamanho ? '9' === $digitos[2] : 1 === preg_match( '/^[2-5]$/', $digitos[2] );
	}

	/**
	 * "(61) 98765-4321" ou "(61) 3456-7890"; com menos dígitos, o começo do
	 * formato; sem dígito nenhum, texto vazio.
	 */
	public static function format( string $raw ): string {
		$d       = self::normalize( $raw );
		$tamanho = strlen( $d );

		if ( 0 === $tamanho ) {
			return '';
		}

		if ( $tamanho <= 2 ) {
			return '(' . $d;
		}

		$ddd = '(' . substr( $d, 0, 2 ) . ') ';

		if ( $tamanho <= 6 ) {
			return $ddd . substr( $d, 2 );
		}

		$meio = 11 === $tamanho ? 7 : 6;

		return $ddd . substr( $d, 2, $meio - 2 ) . '-' . substr( $d, $meio );
	}

	private static function semPrefixo( string $raw ): string {
		$d = ltrim( (string) preg_replace( '/[^0-9]/', '', $raw ), '0' );

		// DDD nunca começa com 0; o 55 só é código do país quando sobra número demais (55 também é DDD).
		if ( strlen( $d ) > self::MAXIMO_DIGITOS && 0 === strpos( $d, '55' ) ) {
			$d = ltrim( substr( $d, 2 ), '0' );
		}

		return $d;
	}
}
