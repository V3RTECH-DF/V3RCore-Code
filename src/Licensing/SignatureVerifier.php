<?php
declare(strict_types=1);

namespace V3R\Core\Licensing;

/**
 * Verifica a assinatura ed25519 de uma resposta do servidor de licenças.
 *
 * Decide se o payload recebido foi realmente assinado pela chave privada do
 * servidor — nunca decide se a licença é válida (isso é do LicenseManager).
 * Uma assinatura inválida NUNCA deve ser tratada como "licença válida": o
 * chamador deve tratar o retorno falso como falha de comunicação, entrando
 * no mesmo caminho de erro de um timeout (ver docs/api-contract.md).
 *
 * Serialização canônica: ver canonicalize() — precisa bater byte a byte com
 * o que o servidor assina, documentado em docs/api-contract.md.
 */
class SignatureVerifier {

	private const PUBLIC_KEY_BYTES = 32;

	private const SIGNATURE_BYTES = 64;

	/**
	 * Chaves públicas confiáveis, base64, sem repetição, na ordem recebida.
	 *
	 * @var array<int, string>
	 */
	private $publicKeys;

	/**
	 * @param mixed $publicKeys string|array<int, string>. Chave pública ed25519 embutida no plugin (não é segredo) ou
	 *                                              lista delas — principal + reserva (docs/api-contract.md §4.4).
	 *                                              A resposta vale se QUALQUER uma verificar. String única continua
	 *                                              valendo (retrocompatível). Item inválido é ignorado sem derrubar
	 *                                              os válidos; lista sem nenhuma chave utilizável recusa tudo.
	 *
	 * @throws \InvalidArgumentException Quando o argumento não é string nem lista.
	 */
	public function __construct( $publicKeys ) {
		if ( ! is_string( $publicKeys ) && ! is_array( $publicKeys ) ) {
			throw new \InvalidArgumentException( 'SignatureVerifier: a chave pública deve ser string ou lista de strings.' );
		}

		$this->publicKeys = self::normalizeKeys( $publicKeys );
	}

	/**
	 * Junta a lista embutida no plugin com uma chave extra vinda de fora
	 * (a constante `V3R_LICENSE_PUBLIC_KEY` do wp-config.php): a extra SOMA-SE
	 * à lista, depois das embutidas e sem repetir — nunca a substitui. Assim o
	 * site que ainda tem a linha no wp-config continua aceitando a reserva
	 * embutida (V3RCore-Code#53). Função pura: não lê constante nenhuma.
	 *
	 * @param string|array<int, string> $embedded Chave(s) embutida(s) no build do plugin.
	 * @param string|null               $extra    Chave vinda do wp-config, ou null/vazia quando não há.
	 * @return array<int, string>
	 */
	public static function mergeKeys( $embedded, ?string $extra = null ): array {
		$keys = is_array( $embedded ) ? $embedded : array( $embedded );

		if ( null !== $extra ) {
			$keys[] = $extra;
		}

		return self::normalizeKeys( $keys );
	}

	/**
	 * Identificador (`kid`) de uma chave pública: os 16 primeiros hex do
	 * SHA-256 da chave crua (32 bytes) — o mesmo cálculo que o servidor de
	 * licenças já usa nos tokens de serviço. Null quando a chave não é uma
	 * ed25519 em base64 válida.
	 */
	public static function kidOf( string $publicKeyBase64 ): ?string {
		$raw = self::decodeKey( $publicKeyBase64 );

		return null === $raw ? null : substr( hash( 'sha256', $raw ), 0, 16 );
	}

	/**
	 * O WordPress inclui sodium_compat desde a versão 5.2, então
	 * sodium_crypto_sign_verify_detached() está sempre disponível em
	 * contexto de plugin, mesmo sem a extensão nativa libsodium — mas fora
	 * do WordPress (ex.: neste pacote isolado, em teste) pode não estar.
	 * Verificação defensiva: nunca assume, sempre confere.
	 */
	public function isAvailable(): bool {
		return function_exists( 'sodium_crypto_sign_verify_detached' );
	}

	/**
	 * @param array<string, mixed> $payload         Payload recebido, tal como o servidor o serializou.
	 * @param string               $signatureBase64 Assinatura em base64 (variante original, com padding).
	 * @param string|null          $kid             `kid` do envelope, quando o servidor o enviou. É DICA, não
	 *                                              vínculo: a chave que ele aponta é tentada primeiro, mas as demais
	 *                                              da lista continuam valendo. O `kid` fica fora da parte assinada,
	 *                                              então não pode ampliar o que é aceito — só o que a lista confia
	 *                                              (docs/api-contract.md §4.4).
	 *
	 * @throws \RuntimeException Quando nenhuma implementação de sodium está disponível —
	 *                            este é um impedimento de ambiente, não deve ser confundido
	 *                            com "assinatura inválida".
	 */
	public function verify( array $payload, string $signatureBase64, ?string $kid = null ): bool {
		if ( ! $this->isAvailable() ) {
			throw new \RuntimeException(
				'sodium_crypto_sign_verify_detached indisponível — verifique sodium_compat/libsodium'
			);
		}

		$signature = base64_decode( $signatureBase64, true );

		if ( false === $signature || strlen( $signature ) !== self::SIGNATURE_BYTES ) {
			return false;
		}

		$canonical = $this->canonicalize( $payload );

		foreach ( $this->orderedKeys( $kid ) as $rawKey ) {
			try {
				if ( sodium_crypto_sign_verify_detached( $signature, $canonical, $rawKey ) ) {
					return true;
				}
			} catch ( \Throwable $exception ) {
				// Uma chave que o sodium recusa não derruba as demais da lista.
				continue;
			}
		}

		return false;
	}

	/**
	 * Chaves cruas utilizáveis; a apontada pelo `kid` (se houver e se
	 * conhecida) vai à frente. Chave inválida já foi descartada aqui.
	 *
	 * @return array<int, non-empty-string>
	 */
	private function orderedKeys( ?string $kid ): array {
		$first = array();
		$rest  = array();

		foreach ( $this->publicKeys as $key ) {
			$raw = self::decodeKey( $key );

			if ( null === $raw ) {
				continue;
			}

			if ( null !== $kid && '' !== $kid && self::kidOf( $key ) === $kid ) {
				$first[] = $raw;
			} else {
				$rest[] = $raw;
			}
		}

		return array_merge( $first, $rest );
	}

	/**
	 * @param array<int|string, mixed>|string $keys
	 * @return array<int, string>
	 */
	private static function normalizeKeys( $keys ): array {
		$keys = is_array( $keys ) ? $keys : array( $keys );
		$out  = array();

		foreach ( $keys as $key ) {
			if ( ! is_string( $key ) ) {
				continue;
			}

			$key = trim( $key );

			if ( '' !== $key && ! in_array( $key, $out, true ) ) {
				$out[] = $key;
			}
		}

		return $out;
	}

	/**
	 * Chave crua de 32 bytes, ou null quando não é base64 válido de ed25519.
	 *
	 * @return non-empty-string|null
	 */
	private static function decodeKey( string $keyBase64 ): ?string {
		$raw = base64_decode( $keyBase64, true );

		if ( false === $raw || strlen( $raw ) !== self::PUBLIC_KEY_BYTES ) {
			return null;
		}

		return $raw;
	}

	/**
	 * Serialização canônica do payload, para bater byte a byte com o que o
	 * servidor assinou: chaves ordenadas alfabeticamente em qualquer nível
	 * (recursivo, só para arrays associativos — listas mantêm a ordem
	 * original), JSON compacto (sem espaço), barras e unicode não escapados.
	 *
	 * Esta é a peça onde implementações divergentes do cliente e do servidor
	 * fazem a verificação falhar em produção — qualquer mudança aqui precisa
	 * ser espelhada em docs/api-contract.md e no servidor.
	 *
	 * @param array<string, mixed> $payload
	 */
	public function canonicalize( array $payload ): string {
		$ordered = $this->sortRecursively( $payload );

		$json = json_encode( $ordered, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		return false === $json ? '' : $json;
	}

	/**
	 * @param array<int|string, mixed> $data
	 * @return array<int|string, mixed>
	 */
	private function sortRecursively( array $data ): array {
		$isList = array_keys( $data ) === range( 0, count( $data ) - 1 );

		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$data[ $key ] = $this->sortRecursively( $value );
			}
		}

		if ( ! $isList ) {
			ksort( $data, SORT_STRING );
		}

		return $data;
	}
}
