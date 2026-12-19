<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Signing;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use V3R\Core\Signing\SigningMode;
use V3R\Core\Signing\SigningModeReason;
use V3R\Core\Signing\SigningModeResolver;

final class SigningModeResolverTest extends TestCase {

	private function now(): DateTimeImmutable {
		return new DateTimeImmutable( '2026-09-04T12:00:00+00:00' );
	}

	public function testSemArquivoDeCertificadoDegrada(): void {
		$decisao = SigningModeResolver::decide( false, null, $this->now() );

		$this->assertSame( SigningMode::REGISTRO_ELETRONICO, $decisao->mode() );
		$this->assertSame( SigningModeReason::SEM_CERTIFICADO, $decisao->reason() );
		$this->assertTrue( $decisao->isDegraded() );
	}

	public function testComArquivoMasSemValidadeConhecidaDegrada(): void {
		$decisao = SigningModeResolver::decide( true, null, $this->now() );

		$this->assertSame( SigningMode::REGISTRO_ELETRONICO, $decisao->mode() );
		$this->assertSame( SigningModeReason::SEM_VALIDADE_CONHECIDA, $decisao->reason() );
	}

	public function testComArquivoEValidadeJaPassadaDegrada(): void {
		$vencido = $this->now()->modify( '-1 day' );

		$decisao = SigningModeResolver::decide( true, $vencido, $this->now() );

		$this->assertSame( SigningMode::REGISTRO_ELETRONICO, $decisao->mode() );
		$this->assertSame( SigningModeReason::CERTIFICADO_VENCIDO, $decisao->reason() );
	}

	public function testValidadeExatamenteAgoraContaComoVencida(): void {
		// Fronteira: "a validade é futura" — igual a agora não é futuro.
		$decisao = SigningModeResolver::decide( true, $this->now(), $this->now() );

		$this->assertSame( SigningMode::REGISTRO_ELETRONICO, $decisao->mode() );
		$this->assertSame( SigningModeReason::CERTIFICADO_VENCIDO, $decisao->reason() );
	}

	public function testComArquivoEValidadeFuturaUsaCertificadoDigital(): void {
		$futuro = $this->now()->modify( '+1 day' );

		$decisao = SigningModeResolver::decide( true, $futuro, $this->now() );

		$this->assertSame( SigningMode::CERTIFICADO_DIGITAL, $decisao->mode() );
		$this->assertSame( SigningModeReason::CERTIFICADO_VALIDO, $decisao->reason() );
		$this->assertFalse( $decisao->isDegraded() );
	}

	/**
	 * V3RCore-Code#61, item 3: certificado bom, mas a assinatura falhou depois.
	 */
	public function testCertificadoBomMasFalhaAoAssinarDegradaComMotivoProprio(): void {
		$decisao = SigningModeResolver::decide( true, new DateTimeImmutable( '2027-01-01T00:00:00+00:00' ), $this->now(), false, true );

		$this->assertSame( SigningMode::REGISTRO_ELETRONICO, $decisao->mode() );
		$this->assertSame( SigningModeReason::FALHA_AO_ASSINAR, $decisao->reason() );
		$this->assertTrue( $decisao->isDegraded() );
	}

	public function testCertificadoBomMasFalhaAoReimportarDegradaComMotivoProprio(): void {
		$decisao = SigningModeResolver::decide( true, new DateTimeImmutable( '2027-01-01T00:00:00+00:00' ), $this->now(), true, false );

		$this->assertSame( SigningMode::REGISTRO_ELETRONICO, $decisao->mode() );
		$this->assertSame( SigningModeReason::FALHA_AO_REIMPORTAR, $decisao->reason() );
	}

	public function testReimportarVemAntesDeAssinarNaPrecedencia(): void {
		// Se o reimport falhou, a assinatura nem chegou a acontecer.
		$decisao = SigningModeResolver::decide( true, new DateTimeImmutable( '2027-01-01T00:00:00+00:00' ), $this->now(), true, true );

		$this->assertSame( SigningModeReason::FALHA_AO_REIMPORTAR, $decisao->reason() );
	}

	public function testMotivoDeCertificadoTemPrecedenciaSobreAsFalhasDeAssinatura(): void {
		// Lado "não deve": sem certificado/vencido a assinatura nem foi tentada;
		// o motivo continua sendo o do certificado, não o da falha.
		$this->assertSame( SigningModeReason::SEM_CERTIFICADO, SigningModeResolver::decide( false, null, $this->now(), true, true )->reason() );
		$this->assertSame( SigningModeReason::SEM_VALIDADE_CONHECIDA, SigningModeResolver::decide( true, null, $this->now(), true, true )->reason() );
		$this->assertSame(
			SigningModeReason::CERTIFICADO_VENCIDO,
			SigningModeResolver::decide( true, new DateTimeImmutable( '2026-01-01T00:00:00+00:00' ), $this->now(), true, true )->reason()
		);
	}

	public function testSemFalhaContinuaCertificadoDigital(): void {
		$decisao = SigningModeResolver::decide( true, new DateTimeImmutable( '2027-01-01T00:00:00+00:00' ), $this->now(), false, false );

		$this->assertSame( SigningMode::CERTIFICADO_DIGITAL, $decisao->mode() );
		$this->assertSame( SigningModeReason::CERTIFICADO_VALIDO, $decisao->reason() );
	}

	public function testOsNovosMotivosSaoValidosEEstaoNoCatalogo(): void {
		$this->assertTrue( SigningModeReason::isValid( SigningModeReason::FALHA_AO_ASSINAR ) );
		$this->assertTrue( SigningModeReason::isValid( SigningModeReason::FALHA_AO_REIMPORTAR ) );
		$this->assertContains( 'falha_ao_assinar', SigningModeReason::all() );
		$this->assertContains( 'falha_ao_reimportar', SigningModeReason::all() );
	}
}
