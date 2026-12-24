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

		$this->assertSame( array( '1071fc47cc219674', '7cd5a7f7f5ae5306' ), $kids );
	}

	public function testConstantesNomeadasBatemComALista(): void {
		$this->assertSame( array( ServerKeys::PRINCIPAL, ServerKeys::RESERVA ), ServerKeys::PRODUCTION );
		$this->assertSame( '1071fc47cc219674', ServerKeys::PRINCIPAL_KID );
		$this->assertSame( '7cd5a7f7f5ae5306', ServerKeys::RESERVA_KID );
	}

	public function testListaNaoTrazAChavePerdidaEmOutubro(): void {
		// 77cc7a4ead7c92d5: a principal anterior, perdida em 21/10/2026. A 0.30.0
		// a trouxe como principal por engano (invertida com a 1071…, que assina hoje).
		$this->assertNotContains( '77cc7a4ead7c92d5', array_map( array( SignatureVerifier::class, 'kidOf' ), ServerKeys::PRODUCTION ) );
	}

	public function testChaveDoWpConfigSomaSeSemDuplicar(): void {
		$extra = '90nn9xQWXQKJdiWZIq81Hs9ESWuuQfyr5o6wUBd1wXI='; // A própria principal, como nos sites de 21/10.

		$this->assertSame( ServerKeys::PRODUCTION, SignatureVerifier::mergeKeys( ServerKeys::PRODUCTION, $extra ) );
		$this->assertCount( 2, SignatureVerifier::mergeKeys( ServerKeys::PRODUCTION, null ) );
	}

	public function testKidsDeclaradosBatemComAsChaves(): void {
		$this->assertSame( ServerKeys::PRINCIPAL_KID, SignatureVerifier::kidOf( ServerKeys::PRINCIPAL ) );
		$this->assertSame( ServerKeys::RESERVA_KID, SignatureVerifier::kidOf( ServerKeys::RESERVA ) );
	}

	public function testVerificadorAceitaALista(): void {
		$verifier = new SignatureVerifier( ServerKeys::PRODUCTION );

		$this->assertInstanceOf( SignatureVerifier::class, $verifier );
	}
}
