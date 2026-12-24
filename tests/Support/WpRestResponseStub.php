<?php
/**
 * Stub mínimo de \WP_REST_Response — corpo, status e cabeçalhos.
 */

declare(strict_types=1);

if ( ! class_exists( 'WP_REST_Response' ) ) {

	class WP_REST_Response {

		/** @var mixed */
		private $data;

		/** @var int */
		private $status;

		/** @var array<string, string> */
		private $headers = array();

		/**
		 * @param mixed $data
		 */
		public function __construct( $data = null, int $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}

		/**
		 * @return mixed
		 */
		public function get_data() {
			return $this->data;
		}

		public function get_status(): int {
			return $this->status;
		}

		public function header( string $key, string $value ): void {
			$this->headers[ $key ] = $value;
		}

		/**
		 * @return array<string, string>
		 */
		public function get_headers(): array {
			return $this->headers;
		}
	}
}
