<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Signing;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use V3R\Core\Signing\AuthenticityRecord;
use V3R\Core\Signing\AuthenticityRegistry;
use V3R\Core\Signing\AuthenticitySealingException;
use V3R\Core\Signing\SigningMode;
use V3R\Core\Signing\SigningModeReason;
use V3R\Core\Tests\Licensing\Storage\InMemoryKeyValueStore;

/**
 * V3RCore-Code#61, itens 1, 2 e 6: referência do documento de origem, troca
 * de modo mantendo o MESMO código (com histórico) e conferência por arquivo.
 *
 * As chamadas diretas de filesystem são de teste, sem WordPress carregado.
 */
final class AuthenticityModeChangeTest extends TestCase {

	/** @var string[] */
	private $tempFiles = array();

	protected function tearDown(): void {
		foreach ( $this->tempFiles as $file ) {
			if ( is_file( $file ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				unlink( $file );
			}
		}
		$this->tempFiles = array();
		parent::tearDown();
	}

	private function tempFile( string $contents ): string {
		$path = tempnam( sys_get_temp_dir(), 'v3r-core-auth-test-' );
		if ( false === $path ) {
			$this->fail( 'Não foi possível criar arquivo temporário.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $path, $contents );
		$this->tempFiles[] = $path;

		return $path;
	}

	private function found( AuthenticityRegistry $registry, string $code ): AuthenticityRecord {
		$record = $registry->find( $code );
		$this->assertNotNull( $record, 'o código deveria continuar encontrado' );

		return $record;
	}

	private function registry(): AuthenticityRegistry {
		return new AuthenticityRegistry( new InMemoryKeyValueStore(), 'produto' );
	}

	/**
	 * Grupo: item 1.
	 */
	public function testIssueGuardaReferenciaDoDocumentoEDetalheDoMotivo(): void {
		$registry = $this->registry();

		$emitido = $registry->issue( SigningMode::REGISTRO_ELETRONICO, 'proposta:4821', 'certificado_vencido' );
		$lido    = $registry->find( $emitido->code() );

		$this->assertNotNull( $lido );
		$this->assertSame( 'proposta:4821', $lido->sourceReference() );
		$this->assertSame( 'certificado_vencido', $lido->reasonDetail() );
		$this->assertSame( array(), $lido->modeHistory() );
	}

	public function testIssueSemOsNovosCamposContinuaComoAntes(): void {
		$emitido = $this->registry()->issue( SigningMode::CERTIFICADO_DIGITAL );

		$this->assertNull( $emitido->sourceReference() );
		$this->assertNull( $emitido->reasonDetail() );
		$this->assertArrayNotHasKey( 'source_ref', $emitido->toArray(), 'campo opcional não aparece no formato persistido quando ausente' );
		$this->assertArrayNotHasKey( 'mode_history', $emitido->toArray() );
	}

	public function testRegistroAntigoSemOsCamposNovosContinuaSendoLido(): void {
		$antigo = AuthenticityRecord::fromArray(
			array(
				'code'       => 'ABCD-2345-6789-CDEF',
				'mode'       => SigningMode::CERTIFICADO_DIGITAL,
				'emitted_at' => '2026-09-04T12:00:00+00:00',
				'file_hash'  => str_repeat( 'a', 64 ),
			)
		);

		$this->assertNull( $antigo->sourceReference() );
		$this->assertNull( $antigo->reasonDetail() );
		$this->assertSame( array(), $antigo->modeHistory() );
		$this->assertTrue( $antigo->isSealed() );
	}

	public function testReferenciaEDetalheTemTamanhoLimitado(): void {
		$registry = $this->registry();

		$this->expectException( \InvalidArgumentException::class );
		$registry->issue( SigningMode::CERTIFICADO_DIGITAL, str_repeat( 'x', 256 ) );
	}

	public function testFromArrayRecusaCampoNovoComTipoErrado(): void {
		$this->expectException( \InvalidArgumentException::class );
		AuthenticityRecord::fromArray(
			array(
				'code'       => 'ABCD-2345-6789-CDEF',
				'mode'       => SigningMode::CERTIFICADO_DIGITAL,
				'emitted_at' => '2026-09-04T12:00:00+00:00',
				'source_ref' => array( 'nao' => 'string' ),
			)
		);
	}

	public function testVisaoPublicaNaoCarregaReferenciaNemDetalheNemHistorico(): void {
		$registry = $this->registry();
		$emitido  = $registry->issue( SigningMode::CERTIFICADO_DIGITAL, 'proposta:4821', 'detalhe interno' );
		$registry->changeMode( $emitido->code(), SigningMode::REGISTRO_ELETRONICO, SigningModeReason::FALHA_AO_ASSINAR, 'openssl: erro interno' );

		$publico = $this->found( $registry, $emitido->code() )->toPublicArray();

		$this->assertSame( SigningMode::REGISTRO_ELETRONICO, $publico['mode'] );
		$this->assertSame( array( 'code', 'mode', 'emitted_at', 'sealed' ), array_keys( $publico ) );
		$json = (string) json_encode( $publico );
		$this->assertStringNotContainsString( 'proposta:4821', $json );
		$this->assertStringNotContainsString( 'openssl', $json );
		$this->assertStringNotContainsString( 'detalhe interno', $json );
	}

	/**
	 * Grupo: item 2.
	 */
	public function testTrocaDeModoMantemOMesmoCodigoEAConferenciaResponderOModoNovo(): void {
		$registry = $this->registry();
		$arquivo  = $this->tempFile( 'pdf impresso como certificado' );

		$emitido = $registry->issue( SigningMode::CERTIFICADO_DIGITAL, 'proposta:1' );
		$codigo  = $emitido->code();

		$registry->changeMode( $codigo, SigningMode::REGISTRO_ELETRONICO, SigningModeReason::FALHA_AO_ASSINAR, 'tcpdf: senha' );
		$registry->seal( $codigo, $arquivo );

		$verificacao = $registry->verifyFile( $codigo, $arquivo );

		// Lado "não deve": o código NÃO pode voltar "não encontrado".
		$this->assertTrue( $verificacao->wasFound() );
		$this->assertNotNull( $registry->find( $codigo ) );
		$this->assertSame( $codigo, $this->found( $registry, $codigo )->code() );
		// A conferência responde a verdade: o modo atual.
		$registroConferido = $verificacao->record();
		$this->assertNotNull( $registroConferido );
		$this->assertSame( SigningMode::REGISTRO_ELETRONICO, $registroConferido->mode() );
		$this->assertTrue( $verificacao->fileMatches() );
		$this->assertFalse( $verificacao->wasTampered() );
	}

	public function testTrocaGuardaHistoricoDeParaQuandoEMotivo(): void {
		$registry = $this->registry();
		$emitido  = $registry->issue( SigningMode::CERTIFICADO_DIGITAL );
		$quando   = new DateTimeImmutable( '2026-12-19T10:30:00+00:00' );

		$novo = $registry->changeMode( $emitido->code(), SigningMode::REGISTRO_ELETRONICO, SigningModeReason::FALHA_AO_REIMPORTAR, 'FPDI: xref', $quando );

		$historico = $novo->modeHistory();
		$this->assertCount( 1, $historico );
		$this->assertSame( SigningMode::CERTIFICADO_DIGITAL, $historico[0]['from'] );
		$this->assertSame( SigningMode::REGISTRO_ELETRONICO, $historico[0]['to'] );
		$this->assertSame( $quando->format( DATE_ATOM ), $historico[0]['at'] );
		$this->assertSame( SigningModeReason::FALHA_AO_REIMPORTAR, $historico[0]['reason'] );
		$this->assertSame( 'FPDI: xref', $historico[0]['detail'] );
		$this->assertSame( 'FPDI: xref', $novo->reasonDetail(), 'o detalhe corrente acompanha o modo atual' );

		// Persistido: outra leitura enxerga o mesmo.
		$this->assertSame( $historico, $this->found( $registry, $emitido->code() )->modeHistory() );
	}

	public function testTrocaParaOMesmoModoNaoFazNadaENaoGravaHistorico(): void {
		$registry = $this->registry();
		$emitido  = $registry->issue( SigningMode::CERTIFICADO_DIGITAL );

		$mesmo = $registry->changeMode( $emitido->code(), SigningMode::CERTIFICADO_DIGITAL, SigningModeReason::CERTIFICADO_VALIDO );

		$this->assertSame( array(), $mesmo->modeHistory() );
		$this->assertSame( SigningMode::CERTIFICADO_DIGITAL, $mesmo->mode() );
	}

	public function testTrocasSucessivasAcumulamHistoricoEmOrdem(): void {
		$registry = $this->registry();
		$emitido  = $registry->issue( SigningMode::CERTIFICADO_DIGITAL );
		$codigo   = $emitido->code();

		$registry->changeMode( $codigo, SigningMode::REGISTRO_ELETRONICO, SigningModeReason::FALHA_AO_ASSINAR );
		$registry->changeMode( $codigo, SigningMode::CERTIFICADO_DIGITAL, SigningModeReason::CERTIFICADO_VALIDO );

		$historico = $this->found( $registry, $codigo )->modeHistory();
		$this->assertCount( 2, $historico );
		$this->assertSame( SigningMode::REGISTRO_ELETRONICO, $historico[0]['to'] );
		$this->assertSame( SigningMode::CERTIFICADO_DIGITAL, $historico[1]['to'] );
		$this->assertSame( SigningMode::CERTIFICADO_DIGITAL, $this->found( $registry, $codigo )->mode() );
	}

	public function testTrocaDepoisDeSeladoPreservaOResumoDoArquivo(): void {
		$registry = $this->registry();
		$arquivo  = $this->tempFile( 'entregue' );
		$emitido  = $registry->issue( SigningMode::CERTIFICADO_DIGITAL );
		$registry->seal( $emitido->code(), $arquivo );

		$registry->changeMode( $emitido->code(), SigningMode::REGISTRO_ELETRONICO, SigningModeReason::FALHA_AO_ASSINAR );

		$this->assertTrue( $this->found( $registry, $emitido->code() )->isSealed() );
		$this->assertTrue( $registry->verifyFile( $emitido->code(), $arquivo )->fileMatches() );
	}

	public function testTrocaDeCodigoInexistenteFalhaSemGravarNada(): void {
		$store    = new InMemoryKeyValueStore();
		$registry = new AuthenticityRegistry( $store, 'produto' );

		try {
			$registry->changeMode( 'ABCD-2345-6789-CDEF', SigningMode::REGISTRO_ELETRONICO, SigningModeReason::FALHA_AO_ASSINAR );
			$this->fail( 'deveria lançar' );
		} catch ( AuthenticitySealingException $e ) {
			$this->assertSame( AuthenticitySealingException::CODIGO_INEXISTENTE, $e->getErrorCode() );
		}

		$this->assertNull( $registry->find( 'ABCD-2345-6789-CDEF' ) );
	}

	public function testTrocaRecusaModoEMotivoDesconhecidosSemAlterarORegistro(): void {
		$registry = $this->registry();
		$emitido  = $registry->issue( SigningMode::CERTIFICADO_DIGITAL );

		foreach ( array( array( 'inventado', SigningModeReason::FALHA_AO_ASSINAR ), array( SigningMode::REGISTRO_ELETRONICO, 'motivo_inventado' ) ) as $args ) {
			try {
				$registry->changeMode( $emitido->code(), $args[0], $args[1] );
				$this->fail( 'deveria recusar' );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}

		$depois = $this->found( $registry, $emitido->code() );
		$this->assertSame( SigningMode::CERTIFICADO_DIGITAL, $depois->mode() );
		$this->assertSame( array(), $depois->modeHistory() );
	}

	public function testHistoricoCorrompidoNoArmazenamentoEhRecusadoNaLeitura(): void {
		$this->expectException( \InvalidArgumentException::class );
		AuthenticityRecord::fromArray(
			array(
				'code'         => 'ABCD-2345-6789-CDEF',
				'mode'         => SigningMode::CERTIFICADO_DIGITAL,
				'emitted_at'   => '2026-09-04T12:00:00+00:00',
				'mode_history' => array( array( 'from' => 'certificado_digital' ) ),
			)
		);
	}

	/**
	 * Grupo: item 6.
	 */
	public function testVerifyFileArquivoComUmUnicoByteAlteradoEAdulterado(): void {
		$registry = $this->registry();
		$arquivo  = $this->tempFile( 'AAAAAAAAAA' );
		$emitido  = $registry->issue( SigningMode::CERTIFICADO_DIGITAL );
		$registry->seal( $emitido->code(), $arquivo );

		$outro = $this->tempFile( 'AAAAAAAAAB' ); // Mesmo tamanho, um byte diferente.

		$ok  = $registry->verifyFile( $emitido->code(), $arquivo );
		$bad = $registry->verifyFile( $emitido->code(), $outro );

		$this->assertTrue( $ok->fileMatches() );
		$this->assertFalse( $ok->wasTampered() );
		$this->assertTrue( $bad->wasFound(), 'adulterado ainda é um código EXISTENTE' );
		$this->assertTrue( $bad->wasTampered() );
		$this->assertFalse( $bad->fileMatches() );
	}

	public function testVerifyFileComArquivoDeOutroDocumentoSeladoNaoConfere(): void {
		$registry = $this->registry();
		$a        = $this->tempFile( 'documento A' );
		$b        = $this->tempFile( 'documento B' );
		$ra       = $registry->issue( SigningMode::CERTIFICADO_DIGITAL );
		$rb       = $registry->issue( SigningMode::CERTIFICADO_DIGITAL );
		$registry->seal( $ra->code(), $a );
		$registry->seal( $rb->code(), $b );

		$this->assertTrue( $registry->verifyFile( $ra->code(), $a )->fileMatches() );
		$this->assertTrue( $registry->verifyFile( $rb->code(), $b )->fileMatches() );
		$this->assertTrue( $registry->verifyFile( $ra->code(), $b )->wasTampered(), 'o arquivo do documento B não é o do A' );
	}

	public function testVerifyFileCodigoDesconhecidoRespondeIgualComOuSemArquivoReal(): void {
		$registry = $this->registry();
		$real     = $this->tempFile( 'qualquer' );

		$com = $registry->verifyFile( 'ABCD-2345-6789-CDEF', $real );
		$sem = $registry->verifyFile( 'ABCD-2345-6789-CDEF', '/nao/existe.pdf' );

		$this->assertSame( array( $com->wasFound(), $com->wasTampered(), $com->fileMatches(), $com->isAwaitingSeal() ), array( $sem->wasFound(), $sem->wasTampered(), $sem->fileMatches(), $sem->isAwaitingSeal() ) );
	}
}
