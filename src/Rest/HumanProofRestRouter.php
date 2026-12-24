<?php
declare(strict_types=1);

namespace V3R\Core\Rest;

use V3R\Core\Frontend\AssetLocator;
use V3R\Core\HumanProof\HumanProof;
use V3R\Core\HumanProof\HumanProofException;

/**
 * Rota pública do desafio contra robô e guarda do handler do formulário, sob o
 * namespace REST do próprio plugin:
 * `GET <namespace>/prova-humana/desafio?finalidade=...`.
 *
 * Sem sessão, sem cookie e sem cache. As recusas saem como na V3RLib
 * (`{ codigo, erro }`), e não no formato de `WP_Error`, para o mesmo cliente de
 * tela servir aos dois servidores.
 */
final class HumanProofRestRouter {

	private const ROUTE = '/prova-humana/desafio';

	private const SCRIPT = 'js/human-proof.js';

	/** @var HumanProof */
	private $humanProof;

	/** @var non-falsy-string */
	private $namespaceName;

	/** @var string[] */
	private $purposes;

	/**
	 * @param HumanProof $humanProof
	 * @param string     $namespaceName Namespace REST do plugin (ex.: `v3rhelp/v1`).
	 * @param string[]   $purposes      Finalidades aceitas (ex.: `v3rhelp-chamado`).
	 *
	 * @throws \InvalidArgumentException Namespace vazio, lista vazia ou finalidade fora do formato.
	 */
	public function __construct( HumanProof $humanProof, string $namespaceName, array $purposes ) {
		$namespaceName = trim( $namespaceName, '/' );

		if ( '' === $namespaceName || '0' === $namespaceName || array() === $purposes ) {
			throw new \InvalidArgumentException( 'Informe o namespace REST do plugin e ao menos uma finalidade.' );
		}

		foreach ( $purposes as $purpose ) {
			if ( ! HumanProof::isValidPurpose( $purpose ) ) {
				throw new \InvalidArgumentException( 'finalidade da prova humana inválida: ' . $purpose );
			}
		}

		$this->humanProof    = $humanProof;
		$this->namespaceName = $namespaceName;
		$this->purposes      = array_values( $purposes );
	}

	public function register(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespaceName,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_challenge' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 */
	public function get_challenge( $request ): \WP_REST_Response {
		$purpose = $request->get_param( 'finalidade' );

		if ( ! is_string( $purpose ) || ! in_array( $purpose, $this->purposes, true ) ) {
			$response = new \WP_REST_Response(
				array(
					'codigo' => 'finalidade_invalida',
					'erro'   => 'Finalidade desconhecida.',
				),
				400
			);
		} else {
			try {
				$response = new \WP_REST_Response( $this->humanProof->issueChallenge( $purpose ), 200 );
			} catch ( \Throwable $failure ) {
				$response = self::refusalResponse( $failure );
			}
		}

		$response->header( 'Access-Control-Allow-Origin', '*' );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Guarda do handler REST do formulário. Devolve a resposta de recusa (422
	 * ou 503), que o handler retorna sem executar a ação, ou null quando pode
	 * seguir. Chame UMA vez por envio: a prova é gasta aqui.
	 *
	 * @param \WP_REST_Request $request
	 * @param string           $purpose Uma das finalidades do registrador.
	 *
	 * @throws \InvalidArgumentException Finalidade que este registrador não emite.
	 */
	public function refuse( $request, string $purpose ): ?\WP_REST_Response {
		$this->assertPurpose( $purpose );

		$proof = $request->get_header( HumanProof::HEADER );

		if ( ! is_string( $proof ) || '' === $proof ) {
			// Só o corpo: prova na URL ficaria em log de acesso.
			$json  = $request->get_json_params();
			$body  = is_array( $json ) && array() !== $json ? $json : $request->get_body_params();
			$proof = $body[ HumanProof::FIELD ] ?? null;
		}

		try {
			$this->humanProof->verify( $proof, $purpose );
		} catch ( \Throwable $failure ) {
			return self::refusalResponse( $failure );
		}

		return null;
	}

	/**
	 * Endereço da rota do desafio, para o cliente de tela.
	 */
	public function challengeUrl(): string {
		return rest_url( $this->namespaceName . self::ROUTE );
	}

	/**
	 * Marcação a colocar DENTRO de um `<form>` renderizado em PHP. Precisa do
	 * script de `enqueueScript()`.
	 */
	public function formField( string $purpose ): string {
		$this->assertPurpose( $purpose );

		return sprintf(
			'<div class="v3r-prova-humana" data-v3r-prova-humana data-finalidade="%1$s" data-desafio-url="%2$s">'
			. '<p role="status" aria-live="polite"></p>'
			. '<button type="button" hidden>Tentar de novo</button>'
			. '<input type="hidden" name="%3$s" value="">'
			. '<noscript><p>Ative o JavaScript para enviar este formulário.</p></noscript>'
			. '</div>',
			esc_attr( $purpose ),
			esc_url( $this->challengeUrl() ),
			esc_attr( HumanProof::FIELD )
		);
	}

	public function enqueueScript( string $handle, ?AssetLocator $assets = null ): void {
		( $assets ?? new AssetLocator() )->enqueueScript( $handle, self::SCRIPT );
	}

	private function assertPurpose( string $purpose ): void {
		if ( ! in_array( $purpose, $this->purposes, true ) ) {
			throw new \InvalidArgumentException( 'finalidade não declarada no registrador: ' . $purpose );
		}
	}

	private static function refusalResponse( \Throwable $failure ): \WP_REST_Response {
		$refusal = $failure instanceof HumanProofException ? $failure : HumanProofException::unavailable();

		return new \WP_REST_Response( $refusal->toBody(), $refusal->getStatus() );
	}
}
