<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Licensing;

use PHPUnit\Framework\TestCase;
use V3R\Core\Licensing\ServerKeys;
use V3R\Core\Licensing\SignatureVerifier;

/**
 * V3RCore-Code#65: as chaves públicas de PRODUÇÃO do servidor de licenças,
 * principal e reserva, num lugar só — os plugins apontam para cá em vez de
 * cada um copiar a sua (três ainda embutiam a chave perdida em 21/10/2026).
 */
final class ServerKeysTest extends TestCase {

	public function testProducaoTrazPrincipalDepoisReservaPeloKid(): void {
		$kids = array_map( array( SignatureVerifier::class, 'kidOf' ), ServerKeys::PRODUCTION );

		$this->assertSame( array( '77cc7a4ead7c92d5', '7cd5a7f7f5ae5306' ), $kids );
	}

	public function testConstantesNomeadasBatemComALista(): void {
		$this->assertSame( array( ServerKeys::PRINCIPAL, ServerKeys::RESERVA ), ServerKeys::PRODUCTION );
		$this->assertSame( '77cc7a4ead7c92d5', ServerKeys::PRINCIPAL_KID );
		$this->assertSame( '7cd5a7f7f5ae5306', ServerKeys::RESERVA_KID );
	}

	public function testListaNaoTrazAChavePerdidaEmOutubro(): void {
		// 1071fc47cc219674: a principal anterior, perdida em 21/10/2026.
		$this->assertNotContains( '1071fc47cc219674', array_map( array( SignatureVerifier::class, 'kidOf' ), ServerKeys::PRODUCTION ) );
	}

	public function testChaveDoWpConfigSomaSeSemDuplicar(): void {
		$extra = 'D8TBa8OXz5UzSnCXIndXZ5fKICLBxnJp+0MKaWvbN88='; // A própria principal, como nos sites de 21/10.

		$this->assertSame( ServerKeys::PRODUCTION, SignatureVerifier::mergeKeys( ServerKeys::PRODUCTION, $extra ) );
		$this->assertCount( 2, SignatureVerifier::mergeKeys( ServerKeys::PRODUCTION, null ) );
	}

	public function testVerificadorAceitaALista(): void {
		$verifier = new SignatureVerifier( ServerKeys::PRODUCTION );

		$this->assertInstanceOf( SignatureVerifier::class, $verifier );
	}
}
