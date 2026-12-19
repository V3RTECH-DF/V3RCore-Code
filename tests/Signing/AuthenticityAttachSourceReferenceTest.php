<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Signing;

use PHPUnit\Framework\TestCase;
use V3R\Core\Signing\AuthenticityRegistry;
use V3R\Core\Signing\AuthenticitySealingException;
use V3R\Core\Signing\SigningMode;
use V3R\Core\Signing\SigningModeReason;
use V3R\Core\Licensing\Storage\KeyValueStoreInterface;
use V3R\Core\Tests\Licensing\Storage\InMemoryKeyValueStore;

/**
 * V3RCore-Code#64: anexar a referência do documento (e o detalhe do motivo)
 * a um registro emitido antes de o plugin passar a usá-la — migração do
 * vínculo código → documento que o plugin guardava em opção própria.
 */
final class AuthenticityAttachSourceReferenceTest extends TestCase {

	/** @var KeyValueStoreInterface&object{writes: int} */
	private $store;

	/** @var AuthenticityRegistry */
	private $registry;

	protected function setUp(): void {
		parent::setUp();
		// Conta as gravações: "nada muda" se prova por nenhuma escrita.
		$this->store    = new class() implements KeyValueStoreInterface {
			/** @var int */
			public $writes = 0;
			/** @var InMemoryKeyValueStore */
			private $inner;
			public function __construct() {
				$this->inner = new InMemoryKeyValueStore();
			}
			public function get( string $key ) {
				return $this->inner->get( $key );
			}
			public function set( string $key, $value, int $expirationSeconds = 0 ): void {
				++$this->writes;
				$this->inner->set( $key, $value, $expirationSeconds );
			}
			public function delete( string $key ): void {
				++$this->writes;
				$this->inner->delete( $key );
			}
		};
		$this->registry = new AuthenticityRegistry( $this->store, 'produto' );
	}

	public function testRegistroSemReferenciaPassaATerEPersiste(): void {
		$antigo = $this->registry->issue( SigningMode::CERTIFICADO_DIGITAL );

		$devolvido = $this->registry->attachSourceReference( $antigo->code(), 'proposta:4821', 'migrado da opção antiga' );

		$this->assertSame( 'proposta:4821', $devolvido->sourceReference() );
		$this->assertSame( 'migrado da opção antiga', $devolvido->reasonDetail() );

		$relido = $this->registry->find( $antigo->code() );
		$this->assertNotNull( $relido );
		$this->assertSame( 'proposta:4821', $relido->sourceReference() );
		$this->assertSame( 'migrado da opção antiga', $relido->reasonDetail() );
	}

	public function testMesmaReferenciaDeNovoEhIdempotente(): void {
		$antigo = $this->registry->issue( SigningMode::CERTIFICADO_DIGITAL );
		$this->registry->attachSourceReference( $antigo->code(), 'proposta:1', 'primeiro' );
		$antes = $this->store->writes;

		$devolvido = $this->registry->attachSourceReference( $antigo->code(), 'proposta:1' );

		$this->assertSame( 'proposta:1', $devolvido->sourceReference() );
		$this->assertSame( 'primeiro', $devolvido->reasonDetail() );
		$this->assertSame( $antes, $this->store->writes );
	}

	public function testReferenciaDiferenteDaGravadaEhRecusadaENadaMuda(): void {
		$emitido = $this->registry->issue( SigningMode::CERTIFICADO_DIGITAL, 'proposta:1' );
		$antes   = $this->store->writes;

		try {
			$this->registry->attachSourceReference( $emitido->code(), 'proposta:2' );
			$this->fail( 'Trocar referência já gravada deveria ser recusado.' );
		} catch ( AuthenticitySealingException $e ) {
			$this->assertSame( AuthenticitySealingException::REFERENCIA_DIVERGENTE, $e->getErrorCode() );
		}

		$this->assertSame( $antes, $this->store->writes );
		$relido = $this->registry->find( $emitido->code() );
		$this->assertNotNull( $relido );
		$this->assertSame( 'proposta:1', $relido->sourceReference() );
	}

	public function testCodigoInexistenteLancaENaoGrava(): void {
		try {
			$this->registry->attachSourceReference( 'ABCD-EFGH-JKLM-NPQR', 'proposta:1' );
			$this->fail( 'Código inexistente deveria lançar.' );
		} catch ( AuthenticitySealingException $e ) {
			$this->assertSame( AuthenticitySealingException::CODIGO_INEXISTENTE, $e->getErrorCode() );
		}

		$this->assertSame( 0, $this->store->writes );
	}

	public function testDetalheJaGravadoNaoEhSobrescrito(): void {
		$emitido = $this->registry->issue( SigningMode::REGISTRO_ELETRONICO, null, 'detalhe original' );

		$devolvido = $this->registry->attachSourceReference( $emitido->code(), 'proposta:9', 'outro detalhe' );

		$this->assertSame( 'proposta:9', $devolvido->sourceReference() );
		$this->assertSame( 'detalhe original', $devolvido->reasonDetail() );
	}

	public function testNaoMexeEmModoResumoNemHistorico(): void {
		$emitido = $this->registry->issue( SigningMode::CERTIFICADO_DIGITAL );
		$arquivo = tempnam( sys_get_temp_dir(), 'v3r-core-attach-' );
		$this->assertIsString( $arquivo );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $arquivo, 'pdf final' );
		$this->registry->seal( $emitido->code(), $arquivo );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		unlink( $arquivo );
		$trocado = $this->registry->changeMode( $emitido->code(), SigningMode::REGISTRO_ELETRONICO, SigningModeReason::FALHA_AO_ASSINAR, 'falhou' );

		$devolvido = $this->registry->attachSourceReference( $emitido->code(), 'proposta:7' );

		$this->assertSame( $trocado->mode(), $devolvido->mode() );
		$this->assertSame( $trocado->fileHash(), $devolvido->fileHash() );
		$this->assertSame( $trocado->modeHistory(), $devolvido->modeHistory() );
		$this->assertSame( $trocado->emittedAt()->format( DATE_ATOM ), $devolvido->emittedAt()->format( DATE_ATOM ) );
		$this->assertSame( 'falhou', $devolvido->reasonDetail() );
		$this->assertSame( $trocado->toPublicArray(), $devolvido->toPublicArray() );
	}

	public function testReferenciaVaziaOuAcimaDoLimiteEhRecusada(): void {
		$emitido = $this->registry->issue( SigningMode::CERTIFICADO_DIGITAL );

		foreach ( array( '', '   ', str_repeat( 'x', 256 ) ) as $invalida ) {
			try {
				$this->registry->attachSourceReference( $emitido->code(), $invalida );
				$this->fail( 'Referência inválida deveria ser recusada.' );
			} catch ( \InvalidArgumentException $e ) {
				$this->addToAssertionCount( 1 );
			}
		}

		$relido = $this->registry->find( $emitido->code() );
		$this->assertNotNull( $relido );
		$this->assertNull( $relido->sourceReference() );
	}
}
