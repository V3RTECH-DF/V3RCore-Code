<?php
declare(strict_types=1);

namespace V3R\Core\Tests\HumanProof\Support;

/**
 * `$wpdb` em memória, só com o que o armazenamento da prova usa. Reproduz o
 * que importa do MySQL: `option_name` é chave única SEM distinguir caixa, e
 * só `INSERT IGNORE` devolve 0 na repetição. Qualquer outro comando é erro.
 */
final class FakeWpdb {

	/** @var string */
	public $options = 'wp_options';

	/** @var string */
	public $last_error = '';

	/** @var array<string, string> Nome (minúsculo) => valor. */
	public $rows = array();

	/** @var bool Banco fora do ar. */
	public $fail = false;

	/**
	 * Guarda o SQL e os valores como vieram, sem montar o texto.
	 *
	 * @param string $sql
	 * @param mixed  ...$args
	 */
	public function prepare( string $sql, ...$args ): string {
		return (string) json_encode( array( $sql, $args ) );
	}

	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	public function get_var( string $query ): ?string {
		$this->last_error = '';

		if ( $this->fail ) {
			$this->last_error = 'banco fora';

			return null;
		}

		list( , $args ) = json_decode( $query, true );

		return $this->rows[ strtolower( $args[0] ) ] ?? null;
	}

	/**
	 * @return int|false
	 *
	 * @throws \LogicException SQL que o armazenamento não deveria emitir.
	 */
	public function query( string $query ) {
		if ( $this->fail ) {
			return false;
		}

		list( $sql, $args ) = json_decode( $query, true );

		if ( 0 === strpos( $sql, 'INSERT IGNORE INTO wp_options ' ) ) {
			$name = strtolower( $args[0] );

			if ( isset( $this->rows[ $name ] ) ) {
				return 0;
			}

			$this->rows[ $name ] = $args[1];

			return 1;
		}

		if ( 0 === strpos( $sql, 'UPDATE wp_options ' ) ) {
			list( $value, $name, $expected ) = $args;

			if ( ( $this->rows[ $name ] ?? null ) !== $expected ) {
				return 0;
			}

			$this->rows[ $name ] = $value;

			return 1;
		}

		if ( 0 === strpos( $sql, 'DELETE FROM wp_options ' ) ) {
			list( $like, $before ) = $args;

			$prefix  = stripslashes( substr( $like, 0, -1 ) );
			$deleted = 0;

			foreach ( $this->rows as $name => $value ) {
				if ( 0 === strpos( $name, $prefix ) && (int) $value < $before ) {
					unset( $this->rows[ $name ] );
					++$deleted;
				}
			}

			return $deleted;
		}

		throw new \LogicException( 'SQL não previsto no teste: ' . $sql );
	}
}
