<?php
/**
 * Stub de `_doing_it_wrong()` — só registra as chamadas, sem emitir aviso,
 * para testar o aviso de slug de tela repetido entre plugins
 * (`Admin\Nav\Registry`, V3RCore-Code#38) sem WordPress carregado. No
 * WordPress real a função emite um aviso de desenvolvedor (só visível com
 * `WP_DEBUG`), nunca um erro em produção.
 *
 * Cada chamada vira `array( 'function' => ..., 'message' => ..., 'version' => ... )`
 * em `$GLOBALS['v3r_core_test_doing_it_wrong']`; o teste que olha para ela
 * zera a lista no `setUp()`.
 */

declare(strict_types=1);

if ( ! function_exists( '_doing_it_wrong' ) ) {
	$GLOBALS['v3r_core_test_doing_it_wrong'] = array();

	function _doing_it_wrong( string $function_name, string $message, string $version ): void {
		$GLOBALS['v3r_core_test_doing_it_wrong'][] = array(
			'function' => $function_name,
			'message'  => $message,
			'version'  => $version,
		);
	}
}
