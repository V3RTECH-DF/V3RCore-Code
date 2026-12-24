<?php
declare(strict_types=1);

namespace V3R\Core\Notification;

use InvalidArgumentException;

/**
 * Remetente e Reply-To opcionais de um e-mail. Recusa endereço inválido e
 * quebra de linha (injeção de cabeçalho) na construção: se o valor vem de
 * cadastro que o cliente edita, valide antes ou trate a exceção.
 */
final class EmailSender {

	/** @var string|null */
	private $fromEmail;

	/** @var string|null */
	private $fromName;

	/** @var string|null */
	private $replyTo;

	/**
	 * @throws InvalidArgumentException Endereço inválido, quebra de linha, ou nome sem endereço.
	 */
	public function __construct( ?string $fromEmail = null, ?string $fromName = null, ?string $replyTo = null ) {
		foreach ( array( $fromEmail, $replyTo ) as $address ) {
			if ( null !== $address && false === filter_var( $address, FILTER_VALIDATE_EMAIL ) ) {
				throw new InvalidArgumentException( 'Endereço de remetente ou Reply-To inválido.' );
			}
		}

		if ( null !== $fromName ) {
			if ( 1 === preg_match( '/[\r\n\0]/', $fromName ) || null === $fromEmail ) {
				throw new InvalidArgumentException( 'Nome de remetente inválido ou sem endereço.' );
			}
			$fromName = trim( str_replace( array( '"', '<', '>', '\\' ), '', $fromName ) );
		}

		$this->fromEmail = $fromEmail;
		$this->fromName  = $fromName;
		$this->replyTo   = $replyTo;
	}

	/**
	 * Linhas de cabeçalho no formato de wp_mail().
	 *
	 * @return list<string>
	 */
	public function headers(): array {
		$headers = array();

		if ( null !== $this->fromEmail ) {
			$headers[] = null === $this->fromName || '' === $this->fromName
				? "From: {$this->fromEmail}"
				: "From: \"{$this->fromName}\" <{$this->fromEmail}>";
		}

		if ( null !== $this->replyTo ) {
			$headers[] = "Reply-To: {$this->replyTo}";
		}

		return $headers;
	}
}
