<?php
declare(strict_types=1);

namespace V3R\Core\Pdf;

/** Gotenberg configurado por site: o nosso, ou o do próprio cliente. */
final class GotenbergConfig {

	/** @var string */
	private $url;

	/** @var string */
	private $user;

	/** @var string */
	private $password;

	/** @var int */
	private $timeout;

	/**
	 * $allowInsecureAuth aceita mandar a credencial por http para fora da
	 * própria máquina (rede interna).
	 *
	 * @throws \InvalidArgumentException Endereço inválido ou credencial exposta.
	 */
	public function __construct( string $url, string $user = '', string $password = '', int $timeout = 30, bool $allowInsecureAuth = false ) {
		$url    = rtrim( trim( $url ), '/' );
		$parts  = parse_url( $url );
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parts['host'] ?? '' ) );

		if ( ( 'http' !== $scheme && 'https' !== $scheme ) || '' === $host ) {
			throw new \InvalidArgumentException( 'Gotenberg: o endereço precisa ser http(s) com servidor.' );
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			throw new \InvalidArgumentException( 'Gotenberg: o endereço não leva credencial, consulta nem âncora; usuário e senha têm campo próprio.' );
		}

		$loopback = in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true );

		if ( 'http' === $scheme && ( '' !== $user || '' !== $password ) && ! $loopback && ! $allowInsecureAuth ) {
			throw new \InvalidArgumentException( 'Gotenberg: com usuário e senha, o endereço precisa ser https.' );
		}

		$this->url      = $url;
		$this->user     = $user;
		$this->password = $password;
		$this->timeout  = max( 1, $timeout );
	}

	/**
	 * Lê a configuração guardada pelo plugin (chaves url, user, password,
	 * timeout, allowInsecureAuth). Sem endereço, o site não usa Gotenberg: devolve null.
	 *
	 * @param array<string,mixed> $settings
	 */
	public static function fromArray( array $settings ): ?self {
		$url = trim( (string) ( $settings['url'] ?? '' ) );

		if ( '' === $url ) {
			return null;
		}

		return new self(
			$url,
			(string) ( $settings['user'] ?? '' ),
			(string) ( $settings['password'] ?? '' ),
			(int) ( $settings['timeout'] ?? 30 ),
			// O que vem de opção salva pode ser texto: 'false' não libera.
			filter_var( $settings['allowInsecureAuth'] ?? false, FILTER_VALIDATE_BOOLEAN )
		);
	}

	public function url(): string {
		return $this->url;
	}

	public function timeout(): int {
		return $this->timeout;
	}

	/** Valor do cabeçalho Authorization, ou null sem credencial. */
	public function authorization(): ?string {
		if ( '' === $this->user && '' === $this->password ) {
			return null;
		}

		return 'Basic ' . base64_encode( $this->user . ':' . $this->password );
	}
}
