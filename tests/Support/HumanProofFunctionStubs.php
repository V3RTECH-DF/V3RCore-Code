<?php
/**
 * Stubs de rest_url()/esc_attr()/esc_url(), para a marcação do formulário com
 * verificação contra robô.
 */

declare(strict_types=1);

if ( ! function_exists( 'rest_url' ) ) {
	function rest_url( string $path = '' ): string {
		return 'https://exemplo.test/wp-json/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( string $url ): string {
		return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
	}
}
