<?php
/**
 * Stub mínimo de \WP_REST_Request — parâmetros e headers em memória, só o
 * suficiente para testar Rest\LicenseController sem WordPress carregado.
 */

declare(strict_types=1);

if ( ! class_exists( 'WP_REST_Request' ) ) {

	class WP_REST_Request {

		/** @var array<string, mixed> */
		private $params = array();

		/** @var array<string, string> */
		private $headers = array();

		/**
		 * @param string $key
		 * @param mixed  $value
		 */
		public function set_param( string $key, $value ): void {
			$this->params[ $key ] = $value;
		}

		/**
		 * @return mixed
		 */
		public function get_param( string $key ) {
			return $this->params[ $key ] ?? null;
		}

		public function set_header( string $key, string $value ): void {
			$this->headers[ strtolower( $key ) ] = $value;
		}

		/**
		 * @return string|null
		 */
		public function get_header( string $key ) {
			return $this->headers[ strtolower( $key ) ] ?? null;
		}

		/** @var array<string, mixed>|null */
		private $jsonParams;

		/** @var array<string, mixed> */
		private $bodyParams = array();

		/**
		 * @param array<string, mixed> $params
		 */
		public function set_json_params( array $params ): void {
			$this->jsonParams = $params;
		}

		/**
		 * @return array<string, mixed>|null
		 */
		public function get_json_params() {
			return $this->jsonParams;
		}

		/**
		 * @param array<string, mixed> $params
		 */
		public function set_body_params( array $params ): void {
			$this->bodyParams = $params;
		}

		/**
		 * @return array<string, mixed>
		 */
		public function get_body_params(): array {
			return $this->bodyParams;
		}
	}
}
