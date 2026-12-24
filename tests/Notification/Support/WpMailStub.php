<?php
/**
 * Stub de wp_mail(): cada teste define o comportamento em
 * $GLOBALS['v3r_core_test_wp_mail'] (recebe os cinco argumentos).
 */

declare(strict_types=1);

if ( ! function_exists( 'wp_mail' ) ) {
	/**
	 * @param string|string[] $to
	 * @param string          $subject
	 * @param string          $message
	 * @param string|string[] $headers
	 * @param string|string[] $attachments
	 */
	function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ): bool {
		$handler = $GLOBALS['v3r_core_test_wp_mail'] ?? null;

		return null !== $handler && (bool) $handler( $to, $subject, $message, $headers, $attachments );
	}
}
