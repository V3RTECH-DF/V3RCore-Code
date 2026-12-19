<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Licensing;

use PHPUnit\Framework\TestCase;
use V3R\Core\Licensing\SignatureVerifier;

/**
 * Lista de chaves públicas confiáveis (V3RCore-Code#53): principal + reserva.
 * Os pares são gerados aqui, na hora, só para o teste — nunca chave real.
 */
final class SignatureVerifierTest extends TestCase {

	/** @var array{public: string, secret: non-empty-string} */
	private array $principal;

	/** @var array{public: string, secret: non-empty-string} */
	private array $reserva;

	/** @var array{public: string, secret: non-empty-string} */
	private array $estranha;

	protected function setUp(): void {
		$this->principal = $this->newPair();
		$this->reserva   = $this->newPair();
		$this->estranha  = $this->newPair();
	}

	/**
	 * @return array{public: string, secret: non-empty-string}
	 */
	private function newPair(): array {
		$pair = sodium_crypto_sign_keypair();

		return array(
			'public' => base64_encode( sodium_crypto_sign_publickey( $pair ) ),
			'secret' => sodium_crypto_sign_secretkey( $pair ),
		);
	}

	/**
	 * @param array<string, mixed> $payload
	 * @param non-empty-string     $secret
	 */
	private function sign( array $payload, string $secret ): string {

		$canonical = ( new SignatureVerifier( '' ) )->canonicalize( $payload );

		return base64_encode( sodium_crypto_sign_detached( $canonical, $secret ) );
	}

	private const PAYLOAD = array(
		'status'       => 'active',
		'product_slug' => 'v3rlgpd',
	);

	public function test_single_string_key_still_works(): void {
		$verifier = new SignatureVerifier( $this->principal['public'] );

		self::assertTrue( $verifier->verify( self::PAYLOAD, $this->sign( self::PAYLOAD, $this->principal['secret'] ) ) );
	}

	public function test_response_signed_by_reserve_is_accepted_with_both_keys_and_refused_with_principal_only(): void {
		$signature = $this->sign( self::PAYLOAD, $this->reserva['secret'] );

		$both = new SignatureVerifier( array( $this->principal['public'], $this->reserva['public'] ) );
		$only = new SignatureVerifier( array( $this->principal['public'] ) );

		self::assertTrue( $both->verify( self::PAYLOAD, $signature ) );
		self::assertFalse( $only->verify( self::PAYLOAD, $signature ) );
	}

	public function test_response_signed_by_principal_is_still_accepted_with_both_keys(): void {
		$verifier = new SignatureVerifier( array( $this->principal['public'], $this->reserva['public'] ) );

		self::assertTrue( $verifier->verify( self::PAYLOAD, $this->sign( self::PAYLOAD, $this->principal['secret'] ) ) );
	}

	public function test_response_signed_by_untrusted_key_is_refused_with_both_keys(): void {
		$verifier = new SignatureVerifier( array( $this->principal['public'], $this->reserva['public'] ) );

		self::assertFalse( $verifier->verify( self::PAYLOAD, $this->sign( self::PAYLOAD, $this->estranha['secret'] ) ) );
	}

	public function test_tampered_payload_is_refused_even_with_valid_keys(): void {
		$signature = $this->sign( self::PAYLOAD, $this->reserva['secret'] );
		$verifier  = new SignatureVerifier( array( $this->principal['public'], $this->reserva['public'] ) );

		self::assertFalse(
			$verifier->verify(
				array(
					'status' => 'revoked',
					'product_slug' => 'v3rlgpd',
				),
				$signature
			)
		);
	}

	public function test_invalid_key_in_the_list_does_not_bring_down_the_valid_ones(): void {
		$signature = $this->sign( self::PAYLOAD, $this->reserva['secret'] );
		$verifier  = new SignatureVerifier(
			array(
				'isto-nao-e-base64!!',
				'',
				base64_encode( 'curta' ),
				$this->principal['public'],
				$this->reserva['public'],
			)
		);

		self::assertTrue( $verifier->verify( self::PAYLOAD, $signature ) );
	}

	public function test_empty_list_fails_closed(): void {
		$signature = $this->sign( self::PAYLOAD, $this->principal['secret'] );

		self::assertFalse( ( new SignatureVerifier( array() ) )->verify( self::PAYLOAD, $signature ) );
		self::assertFalse( ( new SignatureVerifier( '' ) )->verify( self::PAYLOAD, $signature ) );
		self::assertFalse( ( new SignatureVerifier( array( '', 'lixo' ) ) )->verify( self::PAYLOAD, $signature ) );
	}

	public function test_malformed_signature_is_refused_without_throwing(): void {
		$verifier = new SignatureVerifier( array( $this->principal['public'], $this->reserva['public'] ) );

		self::assertFalse( $verifier->verify( self::PAYLOAD, base64_encode( random_bytes( 64 ) ) ) );
		self::assertFalse( $verifier->verify( self::PAYLOAD, base64_encode( 'curta' ) ) );
		self::assertFalse( $verifier->verify( self::PAYLOAD, '' ) );
	}

	public function test_non_string_non_array_key_argument_is_rejected_loudly(): void {
		$this->expectException( \InvalidArgumentException::class );

		new SignatureVerifier( 42 );
	}

	public function test_kid_of_is_sixteen_hex_of_sha256_of_the_raw_public_key(): void {
		$raw = (string) base64_decode( $this->principal['public'], true );

		self::assertSame( substr( hash( 'sha256', $raw ), 0, 16 ), SignatureVerifier::kidOf( $this->principal['public'] ) );
		self::assertNull( SignatureVerifier::kidOf( 'isto-nao-e-base64!!' ) );
		self::assertNull( SignatureVerifier::kidOf( base64_encode( 'curta' ) ) );
	}

	public function test_kid_is_a_hint_not_a_binding_it_never_widens_what_is_accepted(): void {
		$signaturePrincipal = $this->sign( self::PAYLOAD, $this->principal['secret'] );
		$signatureEstranha  = $this->sign( self::PAYLOAD, $this->estranha['secret'] );
		$kidPrincipal       = (string) SignatureVerifier::kidOf( $this->principal['public'] );
		$kidReserva         = (string) SignatureVerifier::kidOf( $this->reserva['public'] );
		$verifier           = new SignatureVerifier( array( $this->principal['public'], $this->reserva['public'] ) );

		// kid correto: aceita.
		self::assertTrue( $verifier->verify( self::PAYLOAD, $signaturePrincipal, $kidPrincipal ) );
		// kid desconhecido (ou de outro formato): não derruba quem assina com chave confiável...
		self::assertTrue( $verifier->verify( self::PAYLOAD, $signaturePrincipal, 'ffffffffffffffff' ) );
		// ...mas também nunca faz aceitar o que nenhuma chave da lista assinou, nem com kid de chave confiável.
		self::assertFalse( $verifier->verify( self::PAYLOAD, $signatureEstranha, 'ffffffffffffffff' ) );
		self::assertFalse( $verifier->verify( self::PAYLOAD, $signatureEstranha, $kidReserva ) );
		self::assertFalse( $verifier->verify( self::PAYLOAD, $signatureEstranha, $kidPrincipal ) );
	}

	public function test_known_kid_of_the_reserve_accepts_the_reserve_signature(): void {
		// Com kid conhecido da reserva, a resposta assinada por ela passa — o kid só prioriza;
		// a ordem de tentativa não é observável, o que importa é não recusar.
		$signature = $this->sign( self::PAYLOAD, $this->reserva['secret'] );
		$verifier  = new SignatureVerifier( array( $this->principal['public'], $this->reserva['public'] ) );

		self::assertTrue( $verifier->verify( self::PAYLOAD, $signature, SignatureVerifier::kidOf( $this->reserva['public'] ) ) );
	}

	public function test_merge_keys_adds_extra_key_after_embedded_list_without_duplicating(): void {
		$merged = SignatureVerifier::mergeKeys( array( $this->principal['public'], $this->reserva['public'] ), $this->reserva['public'] );

		self::assertSame( array( $this->principal['public'], $this->reserva['public'] ), $merged );

		$merged = SignatureVerifier::mergeKeys( $this->principal['public'], $this->estranha['public'] );

		self::assertSame( array( $this->principal['public'], $this->estranha['public'] ), $merged );
	}

	public function test_merge_keys_ignores_missing_extra_and_keeps_embedded(): void {
		self::assertSame( array( $this->principal['public'] ), SignatureVerifier::mergeKeys( $this->principal['public'], null ) );
		self::assertSame( array( $this->principal['public'] ), SignatureVerifier::mergeKeys( $this->principal['public'], '' ) );
		self::assertSame( array( $this->principal['public'] ), SignatureVerifier::mergeKeys( array( $this->principal['public'] ), '  ' ) );
	}

	public function test_merged_list_keeps_accepting_the_reserve_for_sites_that_still_have_the_wp_config_line(): void {
		// O caso dos seis sites: wp-config com a chave nova (principal). A reserva embutida continua valendo.
		$merged   = SignatureVerifier::mergeKeys( array( $this->estranha['public'], $this->reserva['public'] ), $this->principal['public'] );
		$verifier = new SignatureVerifier( $merged );

		self::assertTrue( $verifier->verify( self::PAYLOAD, $this->sign( self::PAYLOAD, $this->principal['secret'] ) ) );
		self::assertTrue( $verifier->verify( self::PAYLOAD, $this->sign( self::PAYLOAD, $this->reserva['secret'] ) ) );
	}
}
