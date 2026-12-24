<?php
declare(strict_types=1);

namespace V3R\Core\Brasil;

use InvalidArgumentException;

/**
 * Valor em reais digitado ou enviado por formulário ("R$ 1.234,56") para
 * centavos.
 *
 * CÓPIA FIEL, em PHP, de `parseMoedaBRL` de `@v3rtech-df/brasil` 0.195.0
 * (V3RLib, `packages/brasil/src/index.ts`). O servidor precisa da mesma regra
 * porque formulário clássico envia o texto do campo, com o espaço não
 * separável depois do "R$". Vetor comum com a tela em
 * `src/Assets/data/brasil-cases.json`.
 */
final class Moeda {

	/** `Number.MAX_SAFE_INTEGER`: acima disso a tela já não representa o valor. */
	private const MAXIMO_CENTAVOS = 9007199254740991;

	/**
	 * Estrito: vírgula com exatamente 2 casas, ponto de milhar opcional, "R$"
	 * opcional. Sem sinal: valor negativo é recusado.
	 *
	 * @throws InvalidArgumentException Entrada vazia, fora do formato ou grande demais.
	 */
	public static function parse( string $entrada ): int {
		$espacos = '[' . Telefone::ESPACOS . ']';
		$limpo   = preg_replace( array( '/^R\$' . $espacos . '*/iu', '/^' . $espacos . '+|' . $espacos . '+$/Du' ), '', $entrada );

		// `null` é UTF-8 quebrado.
		if ( null === $limpo || 1 !== preg_match( '/^(?:[0-9]{1,3}(?:\.[0-9]{3})*|[0-9]+),[0-9]{2}$/D', $limpo ) ) {
			throw new InvalidArgumentException( 'Valor monetário fora do padrão brasileiro (ex.: 1.234,56).' );
		}

		$centavos = ltrim( str_replace( array( '.', ',' ), '', $limpo ), '0' );
		$maximo   = (string) min( self::MAXIMO_CENTAVOS, PHP_INT_MAX );

		// Comparado como texto: o `(int)` de um número grande demais satura sem avisar.
		if ( strlen( $centavos ) > strlen( $maximo ) || ( strlen( $centavos ) === strlen( $maximo ) && strcmp( $centavos, $maximo ) > 0 ) ) {
			throw new InvalidArgumentException( 'Valor monetário acima do limite.' );
		}

		return (int) $centavos;
	}
}
