<?php
declare(strict_types=1);

namespace V3R\Core\Notification;

use Throwable;

/**
 * Transporte padrão do EmailChannel, sobre wp_mail(): monta o multipart e lê o
 * desfecho daquele envio (retorno e `wp_mail_failed`). Os ganchos são presos
 * antes e soltos logo depois, para não vazar para o e-mail seguinte.
 */
final class WpMailTransport {

	/**
	 * @param string      $to
	 * @param string      $subject
	 * @param string      $body
	 * @param string[]    $attachmentPaths
	 * @param string[]    $headers
	 * @param string|null $textBody Alternativa em texto; presente só quando $body é HTML.
	 */
	public function __invoke( string $to, string $subject, string $body, array $attachmentPaths = array(), array $headers = array(), ?string $textBody = null ): DispatchResult {
		if ( ! function_exists( 'wp_mail' ) ) {
			return DispatchResult::failed( 'wp_mail() não está disponível.' );
		}

		$error  = null;
		$mailer = null;

		$onFailure = static function ( $failure ) use ( &$error, $to, $subject ): void {
			if ( ! $failure instanceof \WP_Error ) {
				return;
			}
			// Outro e-mail pode falhar dentro deste envio: só vale o erro deste destinatário ou assunto.
			$data = $failure->get_error_data();
			if ( is_array( $data ) && isset( $data['to'], $data['subject'] )
				&& $data['subject'] !== $subject && ! in_array( $to, (array) $data['to'], true )
			) {
				return;
			}
			$error = $failure->get_error_message();
		};

		$setAltBody = static function ( $phpmailer ) use ( &$mailer, $textBody ): void {
			if ( is_object( $phpmailer ) && property_exists( $phpmailer, 'AltBody' ) ) {
				$mailer             = $phpmailer;
				$phpmailer->AltBody = $textBody;
			}
		};

		$hooks = function_exists( 'add_action' );
		if ( $hooks ) {
			add_action( 'wp_mail_failed', $onFailure );
			if ( null !== $textBody ) {
				add_action( 'phpmailer_init', $setAltBody );
			}
		}

		try {
			$accepted = (bool) wp_mail( $to, $subject, $body, $headers, $attachmentPaths );
		} catch ( Throwable $e ) {
			return DispatchResult::failed( self::failure( $e->getMessage() ) );
		} finally {
			if ( $hooks ) {
				remove_action( 'wp_mail_failed', $onFailure );
				remove_action( 'phpmailer_init', $setAltBody );
			}
			// O PHPMailer do WordPress é reaproveitado entre envios.
			if ( is_object( $mailer ) && property_exists( $mailer, 'AltBody' ) ) {
				$mailer->AltBody = '';
			}
		}

		if ( $accepted ) {
			return DispatchResult::sent();
		}

		return DispatchResult::failed(
			null === $error || '' === $error
				? 'O transporte de e-mail recusou ou falhou o envio (wp_mail retornou falso).'
				: self::failure( $error )
		);
	}

	private static function failure( string $message ): string {
		return 'wp_mail falhou: ' . mb_substr( $message, 0, 500 );
	}
}
