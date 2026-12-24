<?php
declare(strict_types=1);

namespace V3R\Core\Tests\HumanProof;

use PHPUnit\Framework\TestCase;
use V3R\Core\Frontend\AssetLocator;
use V3R\Core\HumanProof\HumanProof;
use V3R\Core\HumanProof\WordPressHumanProofStorage;
use V3R\Core\Rest\HumanProofRestRouter;
use V3R\Core\Tests\HumanProof\Support\FakeWpdb;

final class HumanProofRestRouterTest extends TestCase {

	/** @var FakeWpdb */
	private $db;

	/** @var HumanProofRestRouter */
	private $router;

	protected function setUp(): void {
		$this->db     = new FakeWpdb();
		$this->router = new HumanProofRestRouter(
			new HumanProof( new WordPressHumanProofStorage( $this->db ), 8, 120, false ),
			'plugin/v1',
			array( 'mural-participar' )
		);
	}

	/**
	 * @param mixed $purpose
	 */
	private function challenge( $purpose ): \WP_REST_Response {
		$request = new \WP_REST_Request();
		$request->set_param( 'finalidade', $purpose );

		return $this->router->get_challenge( $request );
	}

	private function proof(): string {
		$data = $this->challenge( 'mural-participar' )->get_data();

		return HumanProof::solve( $data['desafio'], $data['dificuldade'] );
	}

	public function testChallengeIsPublicAndNeverCached(): void {
		$response = $this->challenge( 'mural-participar' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$this->assertSame( '*', $response->get_headers()['Access-Control-Allow-Origin'] );
	}

	public function testUnknownPurposeIs400(): void {
		foreach ( array( 'outra', null, array( 'mural-participar' ) ) as $purpose ) {
			$response = $this->challenge( $purpose );

			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'finalidade_invalida', $response->get_data()['codigo'] );
		}
	}

	public function testStorageDownIs503OnBothSides(): void {
		$proof          = $this->proof();
		$this->db->fail = true;

		$challenge = $this->challenge( 'mural-participar' );
		$request   = new \WP_REST_Request();
		$request->set_header( HumanProof::HEADER, $proof );
		$refusal = $this->router->refuse( $request, 'mural-participar' );

		// O segredo já carregado permite emitir; o consumo do nonce é que falha.
		$this->assertSame( 200, $challenge->get_status() );
		$this->assertNotNull( $refusal );
		$this->assertSame( 503, $refusal->get_status() );
		$this->assertSame( 'prova_humana_indisponivel', $refusal->get_data()['codigo'] );

		$fresh = new HumanProofRestRouter( new HumanProof( new WordPressHumanProofStorage( $this->db ), 8, 120, false ), 'plugin/v1', array( 'mural-participar' ) );
		$query = new \WP_REST_Request();
		$query->set_param( 'finalidade', 'mural-participar' );
		$this->assertSame( 503, $fresh->get_challenge( $query )->get_status() );
	}

	public function testRefuseAcceptsHeaderJsonAndFormBodyOnce(): void {
		$proof  = $this->proof();
		$header = new \WP_REST_Request();
		$header->set_header( HumanProof::HEADER, $proof );
		$this->assertNull( $this->router->refuse( $header, 'mural-participar' ) );

		$repeated = $this->router->refuse( $header, 'mural-participar' );
		$this->assertNotNull( $repeated );
		$this->assertSame( 422, $repeated->get_status() );
		$this->assertSame( array( 'codigo', 'erro' ), array_keys( $repeated->get_data() ) );
		$this->assertSame( 'prova_humana_invalida', $repeated->get_data()['codigo'] );

		$json = new \WP_REST_Request();
		$json->set_json_params( array( 'provaHumana' => $this->proof() ) );
		$this->assertNull( $this->router->refuse( $json, 'mural-participar' ) );

		$form = new \WP_REST_Request();
		$form->set_body_params( array( 'provaHumana' => $this->proof() ) );
		$this->assertNull( $this->router->refuse( $form, 'mural-participar' ) );
	}

	public function testRefuseWithoutProofOrWithProofOnlyInUrl(): void {
		$empty = new \WP_REST_Request();
		$this->assertNotNull( $this->router->refuse( $empty, 'mural-participar' ) );

		$url = new \WP_REST_Request();
		$url->set_param( 'provaHumana', $this->proof() );
		$this->assertNotNull( $this->router->refuse( $url, 'mural-participar' ) );
	}

	public function testRefuseRejectsUndeclaredPurpose(): void {
		$this->expectException( \InvalidArgumentException::class );
		$this->router->refuse( new \WP_REST_Request(), 'contato' );
	}

	public function testFormFieldAndScript(): void {
		$html = $this->router->formField( 'mural-participar' );

		$this->assertStringContainsString( 'data-finalidade="mural-participar"', $html );
		$this->assertStringContainsString( 'data-desafio-url="https://exemplo.test/wp-json/plugin/v1/prova-humana/desafio"', $html );
		$this->assertStringContainsString( 'name="provaHumana"', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$this->assertStringContainsString( '<button type="button" hidden>Tentar de novo</button>', $html );

		$GLOBALS['v3r_core_test_enqueued_scripts'] = array();
		$this->router->enqueueScript( 'plugin-prova', new AssetLocator( 'https://exemplo.test/assets' ) );

		/** @var array<int, array<string, mixed>> $enqueued */
		$enqueued = $GLOBALS['v3r_core_test_enqueued_scripts'];

		$this->assertSame( 'https://exemplo.test/assets/js/human-proof.js', $enqueued[0]['src'] );
		$this->assertNotNull( $enqueued[0]['version'] );
	}
}
