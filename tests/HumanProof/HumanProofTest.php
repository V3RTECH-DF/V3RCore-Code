<?php
declare(strict_types=1);

namespace V3R\Core\Tests\HumanProof;

use PHPUnit\Framework\TestCase;
use V3R\Core\HumanProof\HumanProof;
use V3R\Core\HumanProof\HumanProofException;
use V3R\Core\HumanProof\WordPressHumanProofStorage;
use V3R\Core\Tests\HumanProof\Support\FakeWpdb;

final class HumanProofTest extends TestCase {

	private const PURPOSE = 'mural-participar';

	/** @var FakeWpdb */
	private $db;

	protected function setUp(): void {
		$this->db                                  = new FakeWpdb();
		$GLOBALS['v3r_core_test_environment_type'] = 'production';
	}

	protected function tearDown(): void {
		$GLOBALS['v3r_core_test_environment_type'] = 'production';
	}

	/** Cada chamada é uma requisição nova: nada em memória, só o banco. */
	private function service( ?int $now = null, bool $testMode = false, int $difficulty = 8 ): HumanProof {
		$clock = null === $now ? null : static function () use ( $now ): int {
			return $now;
		};

		return new HumanProof( new WordPressHumanProofStorage( $this->db ), $difficulty, 120, $testMode, $clock );
	}

	private function proof( string $purpose = self::PURPOSE, ?int $now = null ): string {
		$challenge = $this->service( $now )->issueChallenge( $purpose );

		return HumanProof::solve( $challenge['desafio'], $challenge['dificuldade'] );
	}

	/**
	 * @param mixed $proof
	 */
	private function refusalStatus( $proof, ?HumanProof $service = null, string $purpose = self::PURPOSE ): int {
		try {
			( $service ?? $this->service() )->verify( $proof, $purpose );
		} catch ( HumanProofException $refusal ) {
			$this->assertSame( 503 === $refusal->getStatus() ? 'prova_humana_indisponivel' : 'prova_humana_invalida', $refusal->getErrorCode() );

			return $refusal->getStatus();
		}

		return 200;
	}

	public function testValidProofWorksOnce(): void {
		$proof = $this->proof();

		$this->assertSame( 200, $this->refusalStatus( $proof ) );
		$this->assertSame( 422, $this->refusalStatus( $proof ), 'repetida' );
	}

	public function testSpentNonceStaysRefusedWithEveryCacheEvicted(): void {
		$proof = $this->proof();
		$this->service()->verify( $proof, self::PURPOSE );

		$GLOBALS['v3r_core_test_options']    = array();
		$GLOBALS['v3r_core_test_transients'] = array();

		$this->assertSame( 422, $this->refusalStatus( $proof ) );
	}

	public function testChallengeFormatFollowsV3RLib(): void {
		$challenge = $this->service( 1800000000000 )->issueChallenge( self::PURPOSE );

		$this->assertSame( array( 'desafio', 'dificuldade', 'expiraEm', 'algoritmo' ), array_keys( $challenge ) );
		$this->assertSame( 1800000120000, $challenge['expiraEm'] );
		$this->assertSame( 'sha256', $challenge['algoritmo'] );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]{43}$/', $challenge['desafio'] );

		$payload = json_decode( (string) base64_decode( strtr( explode( '.', $challenge['desafio'] )[0], '-_', '+/' ) ), true );
		$this->assertSame( array( 'v', 'n', 'f', 'd', 'e' ), array_keys( $payload ) );
		$this->assertSame( 22, strlen( $payload['n'] ) );
	}

	/** Vetor gerado pelo código da V3RLib (não por este). */
	public function testAcceptsProofIssuedAndSolvedByV3RLib(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- arquivo local do pacote.
		$vector = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Assets/data/human-proof-vector.json' ), true );

		$this->db->rows[ WordPressHumanProofStorage::SECRET_OPTION ] = $vector['segredo'];

		$this->assertSame( $vector['prova'], HumanProof::solve( $vector['desafio']['desafio'], $vector['desafio']['dificuldade'] ) );
		$this->assertSame( 200, $this->refusalStatus( $vector['prova'], $this->service( $vector['agora'] ), $vector['finalidade'] ) );
	}

	public function testRefusesExpiredProof(): void {
		$proof = $this->proof( self::PURPOSE, 1800000000000 );

		$this->assertSame( 422, $this->refusalStatus( $proof, $this->service( 1800000120000 ) ) );
		$this->assertSame( 200, $this->refusalStatus( $proof, $this->service( 1800000119999 ) ), 'controle: ainda válida' );
	}

	public function testRefusesOtherPurpose(): void {
		$this->assertSame( 422, $this->refusalStatus( $this->proof( 'contato' ) ) );
	}

	public function testRefusesTamperedPayloadAndSignature(): void {
		list( $payload, $rest ) = explode( '.', $this->proof() );
		$data                   = json_decode( (string) base64_decode( strtr( $payload, '-_', '+/' ) ), true );
		$data['e']             += 3600000;
		$forged                 = rtrim( strtr( base64_encode( (string) json_encode( $data ) ), '+/', '-_' ), '=' );
		$signature              = explode( ':', $rest )[0];

		// Com o trabalho refeito sobre o texto adulterado: só a assinatura recusa.
		$this->assertSame( 422, $this->refusalStatus( HumanProof::solve( $forged . '.' . $signature, 8 ) ) );

		$other = ( 'A' === $signature[0] ? 'B' : 'A' ) . substr( $signature, 1 );
		$this->assertSame( 422, $this->refusalStatus( HumanProof::solve( $payload . '.' . $other, 8 ) ) );
	}

	public function testRefusesInsufficientWorkWithoutSpendingTheNonce(): void {
		$challenge = $this->service()->issueChallenge( self::PURPOSE );

		for ( $number = 0; ; $number++ ) {
			$lazy = $challenge['desafio'] . ':' . $number;

			if ( HumanProof::leadingZeroBits( hash( 'sha256', $lazy, true ) ) < 8 ) {
				break;
			}
		}

		$this->assertSame( 422, $this->refusalStatus( $lazy ) );
		$this->assertSame( 200, $this->refusalStatus( HumanProof::solve( $challenge['desafio'], 8 ) ) );
	}

	public function testRefusesChallengeEasierThanTheInstallationNowRequires(): void {
		$proof = $this->proof();

		$this->assertSame( 422, $this->refusalStatus( $proof, $this->service( null, false, 20 ) ) );
	}

	public function testRefusesMalformedInput(): void {
		$valid = $this->proof();

		foreach ( array( null, '', '   ', 'lixo', ':1', array( $valid ), str_repeat( 'a', 5000 ), $valid . "\n", $valid . 'x' ) as $bad ) {
			$this->assertSame( 422, $this->refusalStatus( $bad ) );
		}
	}

	public function testLeadingZeroBits(): void {
		$this->assertSame( 0, HumanProof::leadingZeroBits( "\x80" ) );
		$this->assertSame( 7, HumanProof::leadingZeroBits( "\x01\x00" ) );
		$this->assertSame( 11, HumanProof::leadingZeroBits( "\x00\x1f" ) );
		$this->assertSame( 16, HumanProof::leadingZeroBits( "\x00\x00" ) );
	}

	public function testSecretIsGeneratedOnceAndRegeneratedWhenUnreadable(): void {
		$proof  = $this->proof();
		$secret = $this->db->rows[ WordPressHumanProofStorage::SECRET_OPTION ];

		$this->assertSame( 32, strlen( (string) base64_decode( $secret, true ) ) );
		$this->service()->issueChallenge( self::PURPOSE );
		$this->assertSame( $secret, $this->db->rows[ WordPressHumanProofStorage::SECRET_OPTION ] );

		$this->db->rows[ WordPressHumanProofStorage::SECRET_OPTION ] = 'estragado';

		$this->assertSame( 422, $this->refusalStatus( $proof ) );
		$this->assertNotSame( 'estragado', $this->db->rows[ WordPressHumanProofStorage::SECRET_OPTION ] );
		$this->assertSame( 200, $this->refusalStatus( $this->proof() ) );
	}

	public function testProofFromAnotherInstallationIsRefused(): void {
		$proof    = $this->proof();
		$this->db = new FakeWpdb();

		$this->assertSame( 422, $this->refusalStatus( $proof ) );
	}

	public function testFailsClosedWhenStorageIsDown(): void {
		$proof   = $this->proof();
		$service = $this->service();
		$service->issueChallenge( self::PURPOSE ); // segredo já carregado: falha só no consumo.
		$this->db->fail = true;

		$this->assertSame( 503, $this->refusalStatus( $proof, $service ), 'consumo do nonce' );
		$this->assertSame( 503, $this->refusalStatus( $proof ), 'leitura do segredo' );

		$this->expectException( HumanProofException::class );
		$this->service()->issueChallenge( self::PURPOSE );
	}

	public function testExpiredNoncesAreCleanedAndLiveOnesKept(): void {
		$this->db->rows[ WordPressHumanProofStorage::NONCE_PREFIX . 'velho' ] = (string) ( time() - 3600 );
		$this->db->rows[ WordPressHumanProofStorage::NONCE_PREFIX . 'vivo' ]  = (string) ( time() + 60 );
		$this->db->rows['outra_opcao']                                        = '1';

		$this->service()->verify( $this->proof(), self::PURPOSE );

		$this->assertArrayNotHasKey( WordPressHumanProofStorage::NONCE_PREFIX . 'velho', $this->db->rows );
		$this->assertArrayHasKey( WordPressHumanProofStorage::NONCE_PREFIX . 'vivo', $this->db->rows );
		$this->assertArrayHasKey( 'outra_opcao', $this->db->rows );
	}

	public function testCheckSubmissionReadsFieldAndHeader(): void {
		$proof = $this->proof();

		$this->assertNull( $this->service()->checkSubmission( self::PURPOSE, array( 'provaHumana' => $proof ), array() ) );

		$again = $this->service()->checkSubmission( self::PURPOSE, array( 'provaHumana' => $proof ), array() );
		$this->assertNotNull( $again );
		$this->assertSame( 422, $again->getStatus() );

		$this->assertNull( $this->service()->checkSubmission( self::PURPOSE, array(), array( 'HTTP_X_V3R_PROVA_HUMANA' => $this->proof() ) ) );
	}

	public function testDifficultyAndPurposeLimits(): void {
		$this->assertSame( 16, ( new HumanProof( new WordPressHumanProofStorage( $this->db ) ) )->getDifficulty() );

		foreach ( array( 7, 25 ) as $difficulty ) {
			try {
				$this->service( null, false, $difficulty );
				$this->fail( 'aceitou dificuldade ' . $difficulty );
			} catch ( \InvalidArgumentException $expected ) {
				$this->addToAssertionCount( 1 );
			}
		}

		foreach ( array( '', 'A', 'x', 'mural participar', "contato\n", str_repeat( 'a', 60 ) ) as $purpose ) {
			try {
				$this->service()->issueChallenge( $purpose );
				$this->fail( 'aceitou finalidade ' . $purpose );
			} catch ( \InvalidArgumentException $expected ) {
				$this->addToAssertionCount( 1 );
			}
		}
	}

	public function testFixedProofOnlyInTestModeOutsideProduction(): void {
		$this->assertSame( 422, $this->refusalStatus( HumanProof::TEST_PROOF ) );

		$GLOBALS['v3r_core_test_environment_type'] = 'local';

		$this->assertSame( 422, $this->refusalStatus( HumanProof::TEST_PROOF ), 'fora de produção, sem ligar' );
		$this->assertSame( 200, $this->refusalStatus( HumanProof::TEST_PROOF, $this->service( null, true ) ) );
		$this->assertSame( 422, $this->refusalStatus( 'outra-coisa', $this->service( null, true ) ) );
	}

	public function testRefusesToEnableTestModeInProduction(): void {
		$this->expectException( \LogicException::class );
		$this->service( null, true );
	}

	/**
	 * Constante esquecida no wp-config de produção não derruba o site e não abre a porta.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function testTestConstantInProductionIsIgnoredNotFatal(): void {
		$log = (string) tempnam( sys_get_temp_dir(), 'v3r-hp-log' );
		ini_set( 'error_log', $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		define( 'V3R_PROVA_HUMANA_TESTE', 'sim' );
		define( 'V3R_PROVA_HUMANA_DIFICULDADE', '99' );
		$service = new HumanProof( new WordPressHumanProofStorage( $this->db ) );
		$logged  = (string) file_get_contents( $log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- log local temporário do próprio teste, não URL remota.
		unlink( $log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- teste sem WordPress carregado; apaga o temporário que criou.

		$this->assertSame( 16, $service->getDifficulty() );
		$this->assertStringContainsString( 'V3R_PROVA_HUMANA_TESTE ignorada em produção', $logged );
		$this->assertStringContainsString( 'V3R_PROVA_HUMANA_DIFICULDADE fora de 8 a 24', $logged );
		$this->expectException( \V3R\Core\HumanProof\HumanProofException::class );
		$service->verify( HumanProof::TEST_PROOF, 'mural-participar' );
	}
}
