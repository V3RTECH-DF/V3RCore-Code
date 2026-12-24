<?php
declare(strict_types=1);

namespace V3R\Core\Notification;

/**
 * Gera a alternativa em texto de um e-mail HTML: mantém parágrafos, listas,
 * endereço dos links e texto das imagens.
 */
final class HtmlToText {

	public static function convert( string $html ): string {
		$text = (string) preg_replace( '#<(head|style|script|title)\b[^>]*>.*?</\1\s*>|<!--.*?-->#is', '', $html );
		$text = (string) preg_replace( '#\s+#', ' ', $text );

		$text = (string) preg_replace_callback(
			'#<a\b[^>]*?\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a\s*>#i',
			static function ( array $m ): string {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- a lib roda sem WordPress; style/script já saíram.
				$label   = trim( strip_tags( $m[3] ) );
				$url     = trim( $m[2] );
				$address = (string) preg_replace( '#^(mailto|tel):#i', '', $url );

				if ( '' === $url || '#' === $url[0] || $label === $url || $label === $address ) {
					return $m[3];
				}

				return '' === $label ? $address : "{$m[3]} ({$address})";
			},
			$text
		);

		$text = (string) preg_replace( '#<img\b[^>]*?\balt\s*=\s*(["\'])(.*?)\1[^>]*>#i', ' $2 ', $text );
		$text = (string) preg_replace( '#<li\b[^>]*>#i', "\n- ", $text );
		$text = (string) preg_replace( '#<(p|h[1-6]|table)\b[^>]*>#i', "\n\n", $text );
		$text = (string) preg_replace( '#<br\s*/?>|<(ul|ol|div)\b[^>]*>|</(tr|ul|ol|div)\s*>#i', "\n", $text );
		$text = (string) preg_replace( '#</(p|h[1-6]|table)\s*>#i', "\n\n", $text );
		$text = (string) preg_replace( '#</t[dh]\s*>#i', ' ', $text );

		// Tags saem antes de decodificar: `&lt;b&gt;` digitado por alguém continua texto.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- idem.
		$text = html_entity_decode( strip_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\xC2\xA0", ' ', $text );
		$text = (string) preg_replace( '#[ \t]+#', ' ', $text );
		$text = (string) preg_replace( '# ?\n ?#', "\n", $text );
		$text = (string) preg_replace( '#\n{3,}#', "\n\n", $text );

		return trim( $text );
	}
}
