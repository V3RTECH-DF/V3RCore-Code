<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Notification;

use PHPUnit\Framework\TestCase;
use V3R\Core\Notification\ChannelRegistry;
use V3R\Core\Notification\DispatchStatus;
use V3R\Core\Notification\EmailChannel;
use V3R\Core\Notification\EmailSender;
use V3R\Core\Notification\Message;
use V3R\Core\Notification\MessageCategory;
use V3R\Core\Notification\NotificationDispatcher;
use V3R\Core\Tests\Notification\Support\ConfigurableRecipientPreference;
use V3R\Core\Tests\Notification\Support\FakePhpMailer;
use V3R\Core\Tests\Notification\Support\InMemorySendLog;

/** O transporte padrão contra um wp_mail() simulado, que dispara os ganchos como o WordPress. */
final class WpMailTransportTest extends TestCase {

	private FakePhpMailer $mailer;

	/** @var array<int, array<string, mixed>> */
	private array $sent = array();

	protected function setUp(): void {
		$this->mailer = new FakePhpMailer();
		unset( $GLOBALS['v3r_core_test_actions']['wp_mail_failed'], $GLOBALS['v3r_core_test_actions']['phpmailer_init'] );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['v3r_core_test_wp_mail'] );
	}

	/**
	 * @param bool        $result
	 * @param \WP_Error[] $failures
	 */
	private function fakeWpMail( bool $result, array $failures = array() ): void {
		$GLOBALS['v3r_core_test_wp_mail'] = function ( $to, $subject, $body, $headers, $attachments ) use ( $result, $failures ): bool {
			foreach ( $GLOBALS['v3r_core_test_actions']['phpmailer_init'] ?? array() as $hook ) {
				$hook( $this->mailer );
			}
			$this->sent[] = array(
				'to'      => $to,
				'body'    => $body,
				'alt'     => $this->mailer->AltBody,
				'headers' => $headers,
			);
			foreach ( $failures as $failure ) {
				foreach ( $GLOBALS['v3r_core_test_actions']['wp_mail_failed'] ?? array() as $hook ) {
					$hook( $failure );
				}
			}

			return $result;
		};
	}

	private function message( string $body, ?string $html = null, ?EmailSender $sender = null ): Message {
		return new Message( 'email', 'a@rit.org.br', 'Assunto', $body, MessageCategory::ESSENTIAL, 'e-' . md5( $body . $html ), array(), $html, $sender );
	}

	private function assertHooksReleased(): void {
		self::assertSame( array(), $GLOBALS['v3r_core_test_actions']['wp_mail_failed'] ?? array() );
		self::assertSame( array(), $GLOBALS['v3r_core_test_actions']['phpmailer_init'] ?? array() );
	}

	public function test_html_goes_out_as_multipart_with_sender_headers_and_nothing_leaks(): void {
		$this->fakeWpMail( true );
		$sender = new EmailSender( 'nao-responda@rit.org.br', 'RIT "360"', 'financeiro@rit.org.br' );

		$result = ( new EmailChannel() )->send( $this->message( 'Versão texto', '<p>Versão <b>HTML</b></p>', $sender ) );

		self::assertSame( DispatchStatus::SENT, $result->getStatus() );
		self::assertSame( '<p>Versão <b>HTML</b></p>', $this->sent[0]['body'] );
		self::assertSame( 'Versão texto', $this->sent[0]['alt'] );
		self::assertSame(
			array(
				'From: "RIT 360" <nao-responda@rit.org.br>',
				'Reply-To: financeiro@rit.org.br',
				'Content-Type: text/html; charset=UTF-8',
			),
			$this->sent[0]['headers']
		);
		self::assertSame( '', $this->mailer->AltBody, 'o texto não pode vazar para o próximo e-mail' );
		$this->assertHooksReleased();
	}

	public function test_text_alternative_is_generated_from_the_html(): void {
		$this->fakeWpMail( true );

		( new EmailChannel() )->send( $this->message( '', '<p>Olá, Ana.</p><p><a href="https://x.org/p?a=1&amp;b=2">Pagar</a></p>' ) );

		self::assertSame( "Olá, Ana.\n\nPagar (https://x.org/p?a=1&b=2)", $this->sent[0]['alt'] );
	}

	public function test_plain_message_stays_plain_text_without_headers(): void {
		$this->fakeWpMail( true );

		( new EmailChannel() )->send( $this->message( 'Só texto' ) );

		self::assertSame( 'Só texto', $this->sent[0]['body'] );
		self::assertSame( '', $this->sent[0]['alt'] );
		self::assertSame( array(), $this->sent[0]['headers'] );
	}

	public function test_wp_mail_failed_reason_reaches_the_dispatcher_and_the_send_log(): void {
		$this->fakeWpMail(
			false,
			array(
				new \WP_Error(
					'wp_mail_failed',
					'SMTP connect() failed.',
					array(
						'to'      => array( 'a@rit.org.br' ),
						'subject' => 'Assunto',
					)
				),
			)
		);
		$log        = new InMemorySendLog();
		$dispatcher = new NotificationDispatcher( new ChannelRegistry( array( new EmailChannel() ) ), $log, new ConfigurableRecipientPreference() );
		$message    = $this->message( 'Corpo', '<p>Corpo</p>' );

		$result = $dispatcher->dispatch( $message );

		$record = $log->get( $message->getDispatchId() );
		self::assertSame( DispatchStatus::FAILED, $result->getStatus() );
		self::assertSame( 'wp_mail falhou: SMTP connect() failed.', $result->getFailureReason() );
		self::assertNotNull( $record );
		self::assertFalse( $record->wasDelivered() );
		self::assertSame( 'wp_mail falhou: SMTP connect() failed.', $record->getFailureReason() );
		self::assertSame( '', $this->mailer->AltBody );
		$this->assertHooksReleased();
	}

	public function test_the_failure_of_another_email_is_not_taken_as_the_reason(): void {
		$this->fakeWpMail(
			false,
			array(
				new \WP_Error(
					'wp_mail_failed',
					'erro alheio',
					array(
						'to'      => array( 'outro@rit.org.br' ),
						'subject' => 'Outro',
					)
				),
			)
		);

		$result = ( new EmailChannel() )->send( $this->message( 'Corpo' ) );

		self::assertStringNotContainsString( 'erro alheio', (string) $result->getFailureReason() );
		self::assertSame( DispatchStatus::FAILED, $result->getStatus() );
	}

	public function test_an_exception_inside_wp_mail_becomes_a_recorded_failure_and_releases_the_hooks(): void {
		$GLOBALS['v3r_core_test_wp_mail'] = static function (): bool {
			throw new \RuntimeException( 'gancho quebrado' );
		};

		$result = ( new EmailChannel() )->send( $this->message( 'Corpo', '<p>x</p>' ) );

		self::assertSame( 'wp_mail falhou: gancho quebrado', $result->getFailureReason() );
		$this->assertHooksReleased();
	}

	public function test_a_legacy_custom_transport_refuses_html_instead_of_sending_tags_as_text(): void {
		$calls   = 0;
		$channel = new EmailChannel(
			static function () use ( &$calls ): bool {
				++$calls;

				return true;
			}
		);

		$html   = $channel->send( $this->message( 't', '<p>x</p>' ) );
		$sender = $channel->send( $this->message( 't', null, new EmailSender( null, null, 'r@rit.org.br' ) ) );

		self::assertSame( DispatchStatus::FAILED, $html->getStatus() );
		self::assertSame( DispatchStatus::FAILED, $sender->getStatus() );
		self::assertSame( 0, $calls );
	}

	public function test_a_custom_transport_that_declares_html_receives_headers_and_text(): void {
		$captured = array();
		$channel  = new EmailChannel(
			static function ( ...$args ) use ( &$captured ): bool {
				$captured = $args;

				return true;
			},
			false,
			true
		);

		$channel->send( $this->message( '', '<p>Oi</p>' ) );

		self::assertSame( array( 'a@rit.org.br', 'Assunto', '<p>Oi</p>', array(), array( 'Content-Type: text/html; charset=UTF-8' ), 'Oi' ), $captured );
	}

	public function test_a_custom_transport_returning_wp_error_is_a_failure(): void {
		$channel = new EmailChannel(
			static function (): \WP_Error {
				return new \WP_Error( 'x', 'API fora' );
			}
		);

		$result = $channel->send( $this->message( 't' ) );

		self::assertSame( DispatchStatus::FAILED, $result->getStatus() );
		self::assertStringContainsString( 'API fora', (string) $result->getFailureReason() );
	}
}
