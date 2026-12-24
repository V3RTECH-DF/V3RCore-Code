<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Brasil;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use V3R\Core\Brasil\Moeda;
use V3R\Core\Brasil\Telefone;

/**
 * O mesmo vetor roda no `@v3rtech/v3r-front` (`src/__tests__/brasil.test.ts`):
 * é o que impede tela e servidor de discordarem.
 */
final class BrasilCasesTest extends TestCase {

	private const CASES_FILE = __DIR__ . '/../../src/Assets/data/brasil-cases.json';

	/**
	 * @return array{telefones: array<int, array<string, mixed>>, moedas: array<int, array<string, mixed>>}
	 */
	private static function spec(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- arquivo local do próprio repositório.
		$raw = file_get_contents( self::CASES_FILE );
		self::assertIsString( $raw, 'Conjunto de casos compartilhado ilegível.' );

		/** @var array{telefones: array<int, array<string, mixed>>, moedas: array<int, array<string, mixed>>} $spec */
		$spec = json_decode( $raw, true );

		return $spec;
	}

	/**
	 * @dataProvider telefones
	 */
	public function testTelefone( string $entrada, bool $valido, string $digitos, string $formatado ): void {
		$this->assertSame( $valido, Telefone::isValid( $entrada ), 'isValid' );
		$this->assertSame( $digitos, Telefone::normalize( $entrada ), 'normalize' );
		$this->assertSame( $formatado, Telefone::format( $entrada ), 'format' );
	}

	/**
	 * @return array<string, array{0: string, 1: bool, 2: string, 3: string}>
	 */
	public function telefones(): array {
		$casos = array();

		foreach ( self::spec()['telefones'] as $c ) {
			$casos[ $c['nome'] ] = array( $c['entrada'], $c['valido'], $c['digitos'], $c['formatado'] );
		}

		return $casos;
	}

	/**
	 * @dataProvider moedas
	 */
	public function testMoeda( string $entrada, ?int $centavos ): void {
		if ( null === $centavos ) {
			$this->expectException( InvalidArgumentException::class );
		}

		$this->assertSame( $centavos, Moeda::parse( $entrada ) );
	}

	/**
	 * @return array<string, array{0: string, 1: int|null}>
	 */
	public function moedas(): array {
		$casos = array();

		foreach ( self::spec()['moedas'] as $c ) {
			$casos[ $c['nome'] ] = array( $c['entrada'], $c['centavos'] );
		}

		return $casos;
	}

	/** JSON não carrega byte inválido: o caso de UTF-8 quebrado fica só aqui. */
	public function testUtf8QuebradoEhRecusado(): void {
		$this->assertFalse( Telefone::isValid( "61987654321\xC3" ) );

		$this->expectException( InvalidArgumentException::class );
		Moeda::parse( "1,00\xC3" );
	}

	/** O pacote de front leva cópia do vetor. Só há o que comparar com os dois repositórios lado a lado. */
	public function testCopiaDoVetorNoFrontEhIdentica(): void {
		$copia = __DIR__ . '/../../../Front/src/__tests__/brasil-cases.json';

		if ( ! file_exists( $copia ) ) {
			$this->markTestSkipped( 'Repositório do front ausente.' );
		}

		$this->assertFileEquals( self::CASES_FILE, $copia );
	}
}
