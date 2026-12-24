<?php
declare(strict_types=1);

namespace V3R\Core\Notification;

/**
 * Canal de e-mail, sobre wp_mail(). O transporte é injetável (mesmo padrão
 * de Licensing\HttpApiClient/Transport\HttpTransportInterface) para permitir
 * testar a lógica de despacho sem WordPress carregado, e para o consumidor
 * trocar o transporte (ex.: SMTP dedicado) sem tocar nesta classe.
 *
 * Suporte a anexo (RIT360 Flow, issue #23): o transporte padrão (`$transport
 * === null`, WpMailTransport) SEMPRE sabe entregar anexo. Um transporte
 * CUSTOMIZADO (injetado pelo consumidor) só é tratado como capaz de anexar
 * quando `$transportSupportsAttachments = true` é passado explicitamente — o
 * padrão é recusar, nunca ignorar o anexo em silêncio. Ver
 * AttachmentCapableInterface. HTML e cabeçalhos (V3RCore-Code#71) seguem a
 * mesma regra, por `$transportSupportsHtml`.
 */
final class EmailChannel implements ChannelInterface, AttachmentCapableInterface {

	public const NAME = 'email';

	/** @var callable */
	private $transport;

	/** @var bool */
	private $attachmentsSupported;

	/** @var bool */
	private $htmlSupported;

	/**
	 * @param callable|null $transport Nulo usa wp_mail(). Recebe (to, subject, body,
	 *   attachmentPaths) e devolve bool (o contrato de wp_mail(): true quando o
	 *   e-mail foi aceito para envio) ou um DispatchResult com o motivo. Com
	 *   `$transportSupportsHtml`, recebe ainda (headers, textBody): quando
	 *   textBody não é nulo, body é HTML e o transporte monta o multipart; o
	 *   Content-Type já vem nos headers.
	 * @param bool          $transportSupportsAttachments Só vale com transporte próprio.
	 * @param bool          $transportSupportsHtml        Idem.
	 */
	public function __construct( ?callable $transport = null, bool $transportSupportsAttachments = false, bool $transportSupportsHtml = false ) {
		$default = null === $transport;

		$this->transport            = $transport ?? new WpMailTransport();
		$this->attachmentsSupported = $default || $transportSupportsAttachments;
		$this->htmlSupported        = $default || $transportSupportsHtml;
	}

	public function name(): string {
		return self::NAME;
	}

	public function supportsAttachments(): bool {
		return $this->attachmentsSupported;
	}

	public function send( Message $message ): DispatchResult {
		if ( self::NAME !== $message->getChannel() ) {
			throw new \InvalidArgumentException(
				"EmailChannel recebeu mensagem destinada ao canal '{$message->getChannel()}', não '" . self::NAME . "'."
			);
		}

		if ( $message->hasAttachments() && ! $this->attachmentsSupported ) {
			return DispatchResult::failed( 'Este canal não sabe entregar anexo, e a mensagem exigia um — envio recusado (nunca enviado sem o arquivo prometido).' );
		}

		$attachmentPaths = array_map(
			static function ( Attachment $attachment ): string {
				return $attachment->getPath();
			},
			$message->getAttachments()
		);

		$html    = $message->getHtmlBody();
		$sender  = $message->getSender();
		$headers = null === $sender ? array() : $sender->headers();

		if ( ( null !== $html || array() !== $headers ) && ! $this->htmlSupported ) {
			return DispatchResult::failed( 'Este canal não sabe entregar HTML nem cabeçalhos, e a mensagem exigia — envio recusado.' );
		}

		$body = $message->getBody();
		$text = null;

		if ( null !== $html ) {
			$text      = '' !== trim( $body ) ? $body : HtmlToText::convert( $html );
			$body      = $html;
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}

		$arguments = array( $message->getRecipient(), $message->getSubject(), $body, $attachmentPaths );
		if ( $this->htmlSupported ) {
			$arguments[] = $headers;
			$arguments[] = $text;
		}

		$accepted = ( $this->transport )( ...$arguments );

		if ( $accepted instanceof DispatchResult ) {
			return $accepted;
		}

		if ( $accepted instanceof \WP_Error ) {
			return DispatchResult::failed( 'O transporte de e-mail falhou: ' . $accepted->get_error_message() );
		}

		if ( ! $accepted ) {
			return DispatchResult::failed( 'O transporte de e-mail recusou ou falhou o envio (wp_mail retornou falso).' );
		}

		return DispatchResult::sent();
	}
}
