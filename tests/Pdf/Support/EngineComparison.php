<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Pdf\Support;

/**
 * A "diferença aceitável" entre os motores, em código (docs/pdf.md, seção 7):
 * mesmo número de páginas, mesmo tamanho de folha, as mesmas palavras nas mesmas
 * quantidades e a mesma declaração de PDF/A. Leiaute, quebra de linha, métrica
 * de fonte e em que página cada linha cai podem variar.
 */
final class EngineComparison {

	/**
	 * @return array<int,string> Diferenças inaceitáveis; vazio quando os dois equivalem.
	 */
	public static function differences( string $first, string $second ): array {
		$a     = new PdfInspector( $first );
		$b     = new PdfInspector( $second );
		$found = array();

		if ( count( $a->pages() ) !== count( $b->pages() ) ) {
			$found[] = 'páginas: ' . count( $a->pages() ) . ' × ' . count( $b->pages() );
		}

		$sizeA = self::size( $a );
		$sizeB = self::size( $b );

		if ( abs( $sizeA[0] - $sizeB[0] ) > 3 || abs( $sizeA[1] - $sizeB[1] ) > 3 ) {
			$found[] = 'folha: ' . implode( '×', $sizeA ) . ' × ' . implode( '×', $sizeB ) . ' pt';
		}

		$wordsA = self::words( $a->text() );
		$wordsB = self::words( $b->text() );

		foreach ( array_keys( $wordsA + $wordsB ) as $word ) {
			$countA = $wordsA[ $word ] ?? 0;
			$countB = $wordsB[ $word ] ?? 0;

			if ( $countA !== $countB ) {
				$found[] = "palavra '{$word}': {$countA} × {$countB}";
			}
		}

		if ( $a->declaresPdfA1b() !== $b->declaresPdfA1b() ) {
			$found[] = 'só um dos dois declara PDF/A-1b';
		}

		return $found;
	}

	/** @return array{0:float,1:float} */
	private static function size( PdfInspector $pdf ): array {
		preg_match( '~([\d.]+) x ([\d.]+)~', $pdf->info( 'Page size' ), $found );

		return array( (float) ( $found[1] ?? 0 ), (float) ( $found[2] ?? 0 ) );
	}

	/** @return array<string,int> */
	private static function words( string $text ): array {
		// Ligadura é escolha de fonte, não de conteúdo.
		$text = strtr(
			$text,
			array(
				'ﬀ' => 'ff',
				'ﬁ' => 'fi',
				'ﬂ' => 'fl',
				'ﬃ' => 'ffi',
				'ﬄ' => 'ffl',
			)
		);

		return array_count_values( (array) preg_split( '~\s+~u', $text, -1, PREG_SPLIT_NO_EMPTY ) );
	}
}
