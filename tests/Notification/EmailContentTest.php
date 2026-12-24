<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Notification;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use V3R\Core\Notification\EmailLayout;
use V3R\Core\Notification\EmailSender;
use V3R\Core\Notification\HtmlToText;
use V3R\Core\Notification\TemplateRenderer;

final class EmailContentTest extends TestCase {

	public function test_render_html_escapes_values_and_keeps_missing_markers(): void {
		$html = ( new TemplateRenderer() )->renderHtml(
			'<p>{{nome}} {{valor}} {{ausente}}</p>',
			array(
				'nome'  => '<script>"x" & {{valor}}</script>',
				'valor' => '10',
			)
		);

		self::assertSame( '<p>&lt;script&gt;&quot;x&quot; &amp; {{valor}}&lt;/script&gt; 10 {{ausente}}</p>', $html );
	}

	public function test_layout_escapes_every_slot_and_keeps_the_product_content(): void {
		$layout = new EmailLayout( 'A<b>"', 'https://x.org/l.png?a="><i>', '#0f4855', "Linha 1\n<script>" );
		$html   = $layout->wrap( '<p>miolo <b>do produto</b></p>' );

		self::assertStringContainsString( '<p>miolo <b>do produto</b></p>', $html );
		self::assertStringNotContainsString( '<script>', $html );
		self::assertStringNotContainsString( '"><i>', $html );
		self::assertStringNotContainsString( 'A<b>', $html );
		self::assertStringContainsString( "Linha 1<br />\n&lt;script&gt;", $html );
		self::assertStringContainsString( 'width="600"', $html );
	}

	public function test_layout_ignores_unsafe_logo_and_color(): void {
		$layout = new EmailLayout( 'Marca', 'javascript:alert(1)', 'red;} body{' );
		$html   = $layout->wrap( 'x' );

		self::assertStringNotContainsString( 'javascript:', $html );
		self::assertStringNotContainsString( '<img', $html );
		self::assertStringNotContainsString( 'red;', $html );
		self::assertSame( '#333333', $layout->primaryColor() );
		self::assertStringContainsString( '>Marca</td>', $html );
	}

	public function test_text_on_the_primary_color_always_reaches_wcag_aa(): void {
		self::assertSame( '#000000', ( new EmailLayout( '', null, '#ff0' ) )->textColorOnPrimary() );
		self::assertSame( '#ffffff', ( new EmailLayout( '', null, '#0f4855' ) )->textColorOnPrimary() );

		for ( $gray = 0; $gray < 256; $gray++ ) {
			$layout     = new EmailLayout( '', null, sprintf( '#%02x%02x%02x', $gray, $gray, $gray ) );
			$value      = $gray / 255;
			$background = $value <= 0.04045 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
			$contrast   = '#ffffff' === $layout->textColorOnPrimary() ? 1.05 / ( $background + 0.05 ) : ( $background + 0.05 ) / 0.05;
			self::assertGreaterThanOrEqual( 4.5, $contrast, "cinza {$gray}" );
		}
	}

	public function test_html_to_text_keeps_structure_and_does_not_turn_entities_into_tags(): void {
		$text = HtmlToText::convert(
			'<head><style>p{color:red}</style></head><body><h1>Título</h1><ul><li>um</li><li>dois</li></ul>'
			. '<p>&lt;b&gt;literal&lt;/b&gt;<br>fim&nbsp;aqui</p><img alt="Logo X" src="a.png">'
			. '<p><a href="mailto:a@x.org">a@x.org</a></p></body>'
		);

		self::assertSame( "Título\n\n- um\n- dois\n\n<b>literal</b>\nfim aqui\n\nLogo X\n\na@x.org", $text );
	}

	/** @return array<string, array{?string, ?string, ?string}> */
	public function badSenders(): array {
		return array(
			'injeção no endereço' => array( "a@x.org\r\nBcc: b@x.org", null, null ),
			'injeção no reply-to' => array( null, null, "a@x.org\nBcc: b@x.org" ),
			'injeção no nome'     => array( 'a@x.org', "N\r\nBcc: b@x.org", null ),
			'endereço inválido'   => array( 'sem-arroba', null, null ),
			'nome sem endereço'   => array( null, 'Nome', null ),
		);
	}

	/** @dataProvider badSenders */
	public function test_sender_rejects_header_injection( ?string $from, ?string $name, ?string $replyTo ): void {
		$this->expectException( InvalidArgumentException::class );
		new EmailSender( $from, $name, $replyTo );
	}
}
