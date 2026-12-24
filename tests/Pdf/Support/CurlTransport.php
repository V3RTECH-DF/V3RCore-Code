<?php
declare(strict_types=1);

namespace V3R\Core\Tests\Pdf\Support;

/** Substituto de wp_remote_post sobre cURL, para falar com um Gotenberg de verdade. */
final class CurlTransport {

	/**
	 * @param string              $url  Endereço.
	 * @param array<string,mixed> $args Mesmos argumentos de wp_remote_post.
	 *
	 * @return array{response:array{code:int},body:string}
	 */
	public static function post( string $url, array $args ): array {
		$headers = array();

		foreach ( $args['headers'] as $name => $value ) {
			$headers[] = "{$name}: {$value}";
		}

		// phpcs:disable WordPress.WP.AlternativeFunctions -- só em teste, sem WordPress.
		$curl = curl_init( $url );
		curl_setopt_array(
			$curl,
			array(
				CURLOPT_POST           => true,
				CURLOPT_POSTFIELDS     => $args['body'],
				CURLOPT_HTTPHEADER     => $headers,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => $args['timeout'],
				CURLOPT_FOLLOWLOCATION => false,
			)
		);
		$body = curl_exec( $curl );
		$code = (int) curl_getinfo( $curl, CURLINFO_HTTP_CODE );
		// phpcs:enable

		return array(
			'response' => array( 'code' => $code ),
			'body'     => (string) $body,
		);
	}
}
