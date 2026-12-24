<?php
declare(strict_types=1);

namespace V3R\Core\HumanProof;

/**
 * Verificação contra robô para formulário público sem sessão, sem serviço de
 * terceiro. Porte fiel de `packages/servidor/src/prova-humana.ts` da V3RLib
 * (issue 153): o formato do desafio, da prova e das recusas é o mesmo, para o
 * cliente de tela servir aos dois.
 *
 * - O servidor emite um desafio assinado por HMAC-SHA256 com o segredo da
 *   própria instalação. Nada é gravado na emissão.
 * - O navegador acha um número tal que SHA-256("<desafio>:<numero>") comece
 *   com `dificuldade` bits zerados.
 * - `verify()` confere assinatura, finalidade, validade e trabalho e só então
 *   gasta o nonce: cada prova vale uma vez. Banco ou segredo fora do ar:
 *   recusa (falha fechada).
 *
 * O segredo é gerado aqui (`random_bytes`), nunca derivado de salt do
 * WordPress nem de outro valor que terceiro controle.
 */
final class HumanProof {

	public const DIFFICULTY_DEFAULT = 16;

	public const DIFFICULTY_MIN = 8;

	public const DIFFICULTY_MAX = 24;

	public const TTL_SECONDS = 120;

	/** Cabeçalho em que o formulário manda a prova. */
	public const HEADER = 'X-V3R-Prova-Humana';

	/** Campo do corpo (JSON ou formulário) em que a prova também vale. */
	public const FIELD = 'provaHumana';

	/** Prova fixa, aceita só no modo de teste. */
	public const TEST_PROOF = 'prova-humana-de-teste';

	/** Constante do wp-config.php: dificuldade da instalação (8 a 24). */
	public const DIFFICULTY_CONSTANT = 'V3R_PROVA_HUMANA_DIFICULDADE';

	/** Constante do wp-config.php: `'sim'` liga o modo de teste. */
	public const TEST_CONSTANT = 'V3R_PROVA_HUMANA_TESTE';

	private const PURPOSE_PATTERN = '/^[a-z][a-z0-9-]{2,40}$/D';

	private const MAX_PROOF_LENGTH = 1024;

	/** @var HumanProofStorageInterface */
	private $storage;

	/** @var int */
	private $difficulty;

	/** @var int */
	private $ttlMs;

	/** @var bool */
	private $testMode;

	/** @var callable():int */
	private $clock;

	/** @var string|null */
	private $secret;

	/**
	 * @param HumanProofStorageInterface|null $storage    Padrão: o banco do WordPress.
	 * @param int|null                        $difficulty Padrão: a constante da instalação ou 16.
	 * @param int                             $ttlSeconds Validade do desafio (30 a 300).
	 * @param bool|null                       $testMode   Padrão: a constante de teste.
	 * @param (callable():int)|null           $clock      Só para teste: relógio em milissegundos.
	 *
	 * Argumento explícito inválido é erro de programação e lança. Já a configuração
	 * vinda das constantes do wp-config nunca derruba o site do cliente: o modo de
	 * teste ligado em produção é IGNORADO (a prova fixa continua recusada) e a
	 * dificuldade fora da faixa volta ao padrão, os dois com registro no log.
	 *
	 * @throws \InvalidArgumentException Dificuldade passada fora de 8 a 24.
	 * @throws \LogicException Modo de teste passado como argumento em produção.
	 */
	public function __construct(
		?HumanProofStorageInterface $storage = null,
		?int $difficulty = null,
		int $ttlSeconds = self::TTL_SECONDS,
		?bool $testMode = null,
		?callable $clock = null
	) {
		if ( null === $testMode ) {
			$testMode = defined( self::TEST_CONSTANT ) && 'sim' === constant( self::TEST_CONSTANT );
			if ( $testMode && self::isProduction() ) {
				// Do wp-config: não derruba o site; a prova fixa segue recusada.
				error_log( 'v3r-core: V3R_PROVA_HUMANA_TESTE ignorada em produção; a prova contra robô segue valendo de verdade.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				$testMode = false;
			}
		} elseif ( $testMode && self::isProduction() ) {
			throw new \LogicException( 'O modo de teste da prova contra robô não pode ser ligado em produção: aceitaria uma prova fixa.' );
		}

		if ( null === $difficulty ) {
			$configured = defined( self::DIFFICULTY_CONSTANT ) ? constant( self::DIFFICULTY_CONSTANT ) : self::DIFFICULTY_DEFAULT;
			$difficulty = is_numeric( $configured ) && (string) (int) $configured === (string) $configured ? (int) $configured : 0;
			if ( $difficulty < self::DIFFICULTY_MIN || $difficulty > self::DIFFICULTY_MAX ) {
				error_log( 'v3r-core: V3R_PROVA_HUMANA_DIFICULDADE fora de 8 a 24; usando o padrão.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				$difficulty = self::DIFFICULTY_DEFAULT;
			}
		}

		if ( $difficulty < self::DIFFICULTY_MIN || $difficulty > self::DIFFICULTY_MAX ) {
			throw new \InvalidArgumentException( 'A dificuldade da prova humana deve ser um inteiro de 8 a 24 bits.' );
		}

		$this->storage    = $storage ?? new WordPressHumanProofStorage();
		$this->difficulty = $difficulty;
		$this->ttlMs      = min( 300, max( 30, $ttlSeconds ) ) * 1000;
		$this->testMode   = $testMode;
		$this->clock      = $clock ?? static function (): int {
			return (int) round( microtime( true ) * 1000 );
		};
	}

	public function getDifficulty(): int {
		return $this->difficulty;
	}

	public static function isValidPurpose( string $purpose ): bool {
		return 1 === preg_match( self::PURPOSE_PATTERN, $purpose );
	}

	/**
	 * @return array{desafio: string, dificuldade: int, expiraEm: int, algoritmo: string}
	 *
	 * @throws \InvalidArgumentException Finalidade fora do formato. Sem segredo ou banco,
	 *                                   sai HumanProofException (503).
	 */
	public function issueChallenge( string $purpose ): array {
		if ( ! self::isValidPurpose( $purpose ) ) {
			throw new \InvalidArgumentException( 'finalidade da prova humana inválida (minúsculas, dígitos e hífen, 3 a 41 caracteres).' );
		}

		$secret    = $this->secret();
		$expiresAt = ( $this->clock )() + $this->ttlMs;
		$payload   = self::base64UrlEncode(
			(string) json_encode(
				array(
					'v' => 1,
					'n' => self::base64UrlEncode( random_bytes( 16 ) ),
					'f' => $purpose,
					'd' => $this->difficulty,
					'e' => $expiresAt,
				)
			)
		);

		return array(
			'desafio'     => $payload . '.' . self::base64UrlEncode( self::sign( $secret, $payload ) ),
			'dificuldade' => $this->difficulty,
			'expiraEm'    => $expiresAt,
			'algoritmo'   => 'sha256',
		);
	}

	/**
	 * Volta sem erro quando a prova vale (e a gasta).
	 *
	 * @param mixed  $proof   O que chegou do formulário.
	 * @param string $purpose Finalidade da ação protegida.
	 *
	 * @throws HumanProofException 422 (prova não vale) ou 503 (indisponível).
	 */
	public function verify( $proof, string $purpose ): void {
		if ( $this->testMode && self::TEST_PROOF === $proof ) {
			return;
		}

		if ( ! is_string( $proof ) || '' === $proof || strlen( $proof ) > self::MAX_PROOF_LENGTH ) {
			throw HumanProofException::invalid();
		}

		$cut = strrpos( $proof, ':' );

		if ( false === $cut || 0 === $cut ) {
			throw HumanProofException::invalid();
		}

		$token    = substr( $proof, 0, $cut );
		$solution = substr( $proof, $cut + 1 );
		$parts    = explode( '.', $token );

		if ( 1 !== preg_match( '/^\d{1,12}$/D', $solution ) || 2 !== count( $parts ) || '' === $parts[0] || '' === $parts[1] ) {
			throw HumanProofException::invalid();
		}

		list( $payload, $signature ) = $parts;

		if ( ! hash_equals( self::sign( $this->secret(), $payload ), self::base64UrlDecode( $signature ) ) ) {
			throw HumanProofException::invalid();
		}

		$data = json_decode( self::base64UrlDecode( $payload ), true );

		if ( ! is_array( $data )
			|| 1 !== ( $data['v'] ?? null )
			|| ! is_string( $data['n'] ?? null )
			|| ( $data['f'] ?? null ) !== $purpose
			|| ! is_int( $data['d'] ?? null )
			|| ! is_int( $data['e'] ?? null )
		) {
			throw HumanProofException::invalid();
		}

		if ( $data['d'] < $this->difficulty || $data['e'] <= ( $this->clock )() ) {
			throw HumanProofException::invalid();
		}

		if ( self::leadingZeroBits( hash( 'sha256', $token . ':' . $solution, true ) ) < $data['d'] ) {
			throw HumanProofException::invalid();
		}

		try {
			$fresh = $this->storage->consumeNonce( $data['n'], (int) ceil( $data['e'] / 1000 ) );
		} catch ( \Throwable $failure ) {
			throw HumanProofException::unavailable();
		}

		if ( ! $fresh ) {
			throw HumanProofException::invalid();
		}
	}

	/**
	 * Para formulário que posta normal (`admin-post.php`, shortcode): lê a
	 * prova do cabeçalho ou do campo `provaHumana` e devolve a recusa, ou
	 * null quando pode seguir. Chame UMA vez por envio, antes da ação: a prova
	 * é gasta aqui.
	 *
	 * @param string                    $purpose
	 * @param array<string, mixed>|null $post    Padrão: `$_POST`.
	 * @param array<string, mixed>|null $server  Padrão: `$_SERVER`.
	 */
	public function checkSubmission( string $purpose, ?array $post = null, ?array $server = null ): ?HumanProofException {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- formulário público sem sessão: a prova assinada é o que se confere.
		$post   = $post ?? $_POST;
		$server = $server ?? $_SERVER;

		$proof = $server['HTTP_X_V3R_PROVA_HUMANA'] ?? '';

		if ( ! is_string( $proof ) || '' === $proof ) {
			$proof = $post[ self::FIELD ] ?? '';
		}

		// A prova só tem base64url, ponto, dois-pontos e dígitos: as barras que o
		// WordPress acrescenta só existem em valor que já seria recusado.
		try {
			$this->verify( $proof, $purpose );
		} catch ( HumanProofException $refusal ) {
			return $refusal;
		} catch ( \Throwable $failure ) {
			return HumanProofException::unavailable();
		}

		return null;
	}

	/**
	 * Resolve um desafio fora do navegador (testes do plugin consumidor).
	 *
	 * @throws \RuntimeException Nenhum número serve.
	 */
	public static function solve( string $challenge, int $difficulty ): string {
		for ( $number = 0; $number < 4294967296; $number++ ) {
			if ( self::leadingZeroBits( hash( 'sha256', $challenge . ':' . $number, true ) ) >= $difficulty ) {
				return $challenge . ':' . $number;
			}
		}

		throw new \RuntimeException( 'desafio sem solução' );
	}

	/**
	 * Quantos bits zerados no começo do hash binário.
	 */
	public static function leadingZeroBits( string $hash ): int {
		$bits   = 0;
		$length = strlen( $hash );

		for ( $i = 0; $i < $length; $i++ ) {
			$byte = ord( $hash[ $i ] );

			if ( 0 === $byte ) {
				$bits += 8;
				continue;
			}

			for ( $mask = 0x80; 0 === ( $byte & $mask ); $mask >>= 1 ) {
				++$bits;
			}

			break;
		}

		return $bits;
	}

	private function secret(): string {
		if ( null !== $this->secret ) {
			return $this->secret;
		}

		try {
			for ( $attempt = 0; $attempt < 3; $attempt++ ) {
				$stored = $this->storage->getSecret() ?? $this->storage->createSecret( self::newSecret() );
				$secret = self::openSecret( $stored );

				if ( null === $secret ) {
					// Ilegível: gera outro; os desafios em voo só vencem.
					$replacement = self::newSecret();

					if ( $this->storage->replaceSecret( $stored, $replacement ) ) {
						$secret = self::openSecret( $replacement );
					}
				}

				if ( null !== $secret ) {
					$this->secret = $secret;

					return $secret;
				}
			}
		} catch ( \Throwable $failure ) {
			throw HumanProofException::unavailable();
		}

		throw HumanProofException::unavailable();
	}

	private static function newSecret(): string {
		return base64_encode( random_bytes( 32 ) );
	}

	private static function openSecret( string $stored ): ?string {
		$secret = base64_decode( $stored, true );

		return false !== $secret && 32 === strlen( $secret ) ? $secret : null;
	}

	private static function sign( string $secret, string $payload ): string {
		return hash_hmac( 'sha256', $payload, $secret, true );
	}

	private static function base64UrlEncode( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}

	private static function base64UrlDecode( string $text ): string {
		return (string) base64_decode( strtr( $text, '-_', '+/' ) );
	}

	private static function isProduction(): bool {
		// Sem a função não há como saber o ambiente: vale como produção.
		return ! function_exists( 'wp_get_environment_type' ) || 'production' === wp_get_environment_type();
	}
}
