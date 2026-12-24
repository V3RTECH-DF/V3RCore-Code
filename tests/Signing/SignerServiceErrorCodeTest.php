<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Signing;

use PHPUnit\Framework\TestCase;
use V3R\Core\Signing\SignerServiceErrorCode;

/**
 * O vocabulário de recusa do V3RSigner (V3RCore-Code#31, trazido do RIT360
 * Flow #87): ler código em vez de frase em português.
 */
final class SignerServiceErrorCodeTest extends TestCase {

	/** Os 13 códigos da especificação do serviço, e nenhum inventado. */
	public function test_catalog_matches_the_service_specification(): void {
		$this->assertSame(
			array(
				'tls_obrigatorio',
				'autenticacao_invalida',
				'servico_sem_configuracao',
				'requisicao_multipart_invalida',
				'pdf_invalido',
				'certificado_invalido',
				'certificado_expirado',
				'pdf_excede_tamanho_maximo',
				'falha_na_assinatura',
				'carimbo_nao_configurado',
				'carimbo_ja_presente',
				'documento_nao_assinado_por_nos',
				'falha_ao_carimbar',
			),
			SignerServiceErrorCode::all()
		);
	}

	/** Os dois 409: o mesmo status, reações opostas. */
	public function test_the_two_409_are_told_apart(): void {
		$this->assertTrue( SignerServiceErrorCode::isSuccessInDisguise( SignerServiceErrorCode::CARIMBO_JA_PRESENTE ) );
		$this->assertFalse( SignerServiceErrorCode::isSuccessInDisguise( SignerServiceErrorCode::CARIMBO_NAO_CONFIGURADO ) );
		$this->assertTrue( SignerServiceErrorCode::stopsRetrying( SignerServiceErrorCode::CARIMBO_NAO_CONFIGURADO ) );
		$this->assertFalse( SignerServiceErrorCode::stopsRetrying( SignerServiceErrorCode::CARIMBO_JA_PRESENTE ) );
	}

	/**
	 * Controle negativo: só um código é sucesso disfarçado.
	 *
	 * @dataProvider codesOtherThanAlreadyStamped
	 */
	public function test_every_other_code_is_a_real_failure( string $code ): void {
		$this->assertFalse( SignerServiceErrorCode::isSuccessInDisguise( $code ) );
	}

	/** @return array<string,array{0:string}> */
	public static function codesOtherThanAlreadyStamped(): array {
		$cases = array();

		foreach ( SignerServiceErrorCode::all() as $code ) {
			if ( SignerServiceErrorCode::CARIMBO_JA_PRESENTE !== $code ) {
				$cases[ $code ] = array( $code );
			}
		}

		return $cases;
	}

	/**
	 * Parar de tentar: o que só muda com alguém mexendo na instalação ou no
	 * documento. O resto (falha momentânea, código novo) pode ser tentado de novo.
	 */
	public function test_which_refusals_stop_retrying(): void {
		$stop = array(
			'tls_obrigatorio',
			'autenticacao_invalida',
			'servico_sem_configuracao',
			'requisicao_multipart_invalida',
			'pdf_invalido',
			'certificado_invalido',
			'certificado_expirado',
			'pdf_excede_tamanho_maximo',
			'carimbo_nao_configurado',
			'documento_nao_assinado_por_nos',
		);

		foreach ( SignerServiceErrorCode::all() as $code ) {
			$this->assertSame( in_array( $code, $stop, true ), SignerServiceErrorCode::stopsRetrying( $code ), $code );
		}

		$this->assertFalse( SignerServiceErrorCode::stopsRetrying( null ) );
		$this->assertFalse( SignerServiceErrorCode::stopsRetrying( 'codigo_novo_do_servico' ) );
	}

	public function test_certificate_refusal_gets_its_own_reason(): void {
		$this->assertTrue( SignerServiceErrorCode::isCertificateRefused( SignerServiceErrorCode::CERTIFICADO_INVALIDO ) );
		$this->assertSame( SignerServiceErrorCode::REASON_CERTIFICADO_RECUSADO, SignerServiceErrorCode::signingReason( SignerServiceErrorCode::CERTIFICADO_INVALIDO ) );
		$this->assertLessThanOrEqual( 32, strlen( SignerServiceErrorCode::REASON_CERTIFICADO_RECUSADO ) );
	}

	/**
	 * Código ausente, desconhecido ou sem tratamento próprio cai no motivo de sempre.
	 *
	 * @dataProvider codesWithoutOwnTreatment
	 */
	public function test_codes_without_own_treatment_fall_back_to_the_generic_reason( ?string $code ): void {
		$this->assertSame( SignerServiceErrorCode::REASON_FALHA_NA_ASSINATURA, SignerServiceErrorCode::signingReason( $code ) );
		$this->assertFalse( SignerServiceErrorCode::isCertificateRefused( $code ) );
	}

	/** @return array<string,array{0:?string}> */
	public static function codesWithoutOwnTreatment(): array {
		return array(
			'ausente'                        => array( null ),
			'desconhecido'                   => array( 'codigo_que_ninguem_conhece' ),
			'carimbo não configurado'        => array( SignerServiceErrorCode::CARIMBO_NAO_CONFIGURADO ),
			'carimbo já presente'            => array( SignerServiceErrorCode::CARIMBO_JA_PRESENTE ),
			'certificado expirado'           => array( SignerServiceErrorCode::CERTIFICADO_EXPIRADO ),
			'documento não assinado por nós' => array( SignerServiceErrorCode::DOCUMENTO_NAO_ASSINADO_POR_NOS ),
		);
	}

	public function test_unknown_but_well_formed_code_is_acceptable(): void {
		$this->assertFalse( SignerServiceErrorCode::isKnown( 'codigo_novo_do_servico' ) );
		$this->assertTrue( SignerServiceErrorCode::isAcceptable( 'codigo_novo_do_servico' ) );
	}

	/**
	 * @dataProvider unacceptableCodes
	 */
	public function test_what_is_not_shaped_like_a_code_is_refused( ?string $value ): void {
		$this->assertFalse( SignerServiceErrorCode::isAcceptable( $value ) );
	}

	/** @return array<string,array{0:?string}> */
	public static function unacceptableCodes(): array {
		return array(
			'nulo'                => array( null ),
			'vazio'               => array( '' ),
			'com quebra de linha' => array( "certificado_invalido\nassinado: sim" ),
			'quebra no fim'       => array( "certificado_invalido\n" ),
			'com espaço'          => array( 'certificado invalido' ),
			'com maiúscula'       => array( 'CERTIFICADO_INVALIDO' ),
			'com acento'          => array( 'certificado_inválido' ),
			'longo demais'        => array( str_repeat( 'a', 65 ) ),
		);
	}

	public function test_every_catalogued_code_is_acceptable_and_known(): void {
		foreach ( SignerServiceErrorCode::all() as $code ) {
			$this->assertTrue( SignerServiceErrorCode::isAcceptable( $code ), $code );
			$this->assertTrue( SignerServiceErrorCode::isKnown( $code ), $code );
		}
	}
}
