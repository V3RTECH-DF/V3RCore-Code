<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Signing;

use PHPUnit\Framework\TestCase;
use V3R\Core\Signing\SignerRefusalException;
use V3R\Core\Signing\SignerServiceErrorCode;
use V3R\Core\Signing\SignerServiceResponse;
use V3R\Core\Signing\SigningException;

/**
 * O que o V3RSigner responde, lido sem depender do transporte
 * (V3RCore-Code#31): recusa com o código preservado, e 200 que só vale
 * com um PDF de verdade.
 */
final class SignerServiceResponseTest extends TestCase {

	public function test_signed_pdf_passes_through(): void {
		$this->assertSame( "%PDF-1.7\nassinado", SignerServiceResponse::signedPdf( "%PDF-1.7\nassinado", 'application/pdf' ) );
	}

	/**
	 * 200 sem PDF nunca vira documento assinado de zero byte.
	 *
	 * @dataProvider notAPdf
	 */
	public function test_200_without_a_pdf_is_a_failure( ?string $body, ?string $type, string $expected ): void {
		try {
			SignerServiceResponse::signedPdf( $body, $type );
			$this->fail( 'aceitou corpo que não é PDF' );
		} catch ( SigningException $e ) {
			$this->assertSame( SigningException::FALHA_NA_ASSINATURA, $e->getErrorCode() );
			$this->assertStringContainsString( $expected, $e->getMessage() );
		}
	}

	/** @return array<string,array{0:?string,1:?string,2:string}> */
	public static function notAPdf(): array {
		return array(
			'nulo'           => array( null, null, 'content-type recebido: nenhum' ),
			'vazio'          => array( '', 'application/pdf', 'application/pdf' ),
			'página de erro' => array( '<html>proxy</html>', 'text/html', 'text/html' ),
			'quase PDF'      => array( '%PD', 'application/pdf', 'vazio ou não é um PDF' ),
		);
	}

	/** O tipo declarado vem de fora: não leva quebra de linha nem texto longo para o log. */
	public function test_content_type_in_the_message_is_tamed(): void {
		try {
			SignerServiceResponse::signedPdf( '', "text/html\nassinado: sim" . str_repeat( 'x', 200 ) );
			$this->fail( 'aceitou corpo vazio' );
		} catch ( SigningException $e ) {
			$this->assertStringNotContainsString( "\n", $e->getMessage() );
			$this->assertLessThan( 200, strlen( $e->getMessage() ) );
		}
	}

	public function test_refusal_keeps_code_and_message(): void {
		$refusal = SignerServiceResponse::refusal( 409, '{"erro":"O documento já tem carimbo do tempo.","codigo":"carimbo_ja_presente"}' );

		$this->assertInstanceOf( SigningException::class, $refusal );
		$this->assertSame( SigningException::FALHA_NA_ASSINATURA, $refusal->getErrorCode() );
		$this->assertSame( SignerServiceErrorCode::CARIMBO_JA_PRESENTE, $refusal->serviceErrorCode() );
		$this->assertSame( 409, $refusal->httpStatus() );
		$this->assertSame( 'O documento já tem carimbo do tempo.', $refusal->serviceMessage() );
		$this->assertSame( 'O serviço de assinatura recusou (HTTP 409) [carimbo_ja_presente] — O documento já tem carimbo do tempo.', $refusal->getMessage() );
		$this->assertTrue( SignerServiceErrorCode::isSuccessInDisguise( $refusal->serviceErrorCode() ) );
	}

	/** Contrato antigo (sem código), código mal formado e corpo que não é JSON: o código fica nulo. */
	public function test_refusal_without_a_usable_code(): void {
		$old = SignerServiceResponse::refusal( 422, '{"erro":"PDF inválido."}' );
		$this->assertNull( $old->serviceErrorCode() );
		$this->assertSame( 'O serviço de assinatura recusou (HTTP 422) — PDF inválido.', $old->getMessage() );

		$bad = SignerServiceResponse::refusal( 409, '{"erro":"x","codigo":"carimbo_ja_presente\nok: sim"}' );
		$this->assertNull( $bad->serviceErrorCode() );
		$this->assertFalse( SignerServiceErrorCode::isSuccessInDisguise( $bad->serviceErrorCode() ) );

		$html = SignerServiceResponse::refusal( 502, '<html>Bad Gateway</html>' );
		$this->assertNull( $html->serviceErrorCode() );
		$this->assertSame( 'sem detalhe no corpo da resposta.', $html->serviceMessage() );

		$wrong = SignerServiceResponse::refusal( 409, '{"erro":["lista"],"codigo":7}' );
		$this->assertNull( $wrong->serviceErrorCode() );
		$this->assertSame( 'sem detalhe no corpo da resposta.', $wrong->serviceMessage() );
	}

	public function test_refusal_is_a_signing_exception_for_generic_handlers(): void {
		$this->expectException( SigningException::class );

		throw SignerServiceResponse::refusal( 500, '{"erro":"falhou","codigo":"falha_na_assinatura"}' );
	}

	public function test_exception_built_directly_also_filters_the_code(): void {
		$this->assertNull( ( new SignerRefusalException( 'Não É Código', 'm' ) )->serviceErrorCode() );
		$this->assertSame( 'codigo_novo', ( new SignerRefusalException( 'codigo_novo', 'm' ) )->serviceErrorCode() );
	}
}
