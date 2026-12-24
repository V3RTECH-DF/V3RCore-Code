<?php
declare(strict_types=1);

// phpcs:disable Squiz.Commenting.FunctionComment, Squiz.Commenting.FunctionCommentThrowTag, WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- dublê de teste, sem WordPress carregado.

namespace V3R\Core\Tests\Audit\Support;

/**
 * `$wpdb` sobre SQLite em memória (via python3, porque o PHP da casa não traz
 * pdo_sqlite): o WHERE, o UPDATE e o DELETE da biblioteca rodam de verdade.
 * Não substitui a prova em MySQL/MariaDB. Valores voltam como texto ou null,
 * como no wpdb.
 */
final class FakeWpdb {

	/** @var string */
	public $prefix = 'wp_';

	/** @var string */
	public $last_error = '';

	/** @var int */
	public $insert_id = 0;

	/** @var array<int, string> Todo SQL executado. */
	public $log = array();

	/** @var string|null Comando (início do SQL) que deve falhar. */
	public $failOn;

	/** @var resource */
	private $process;

	/** @var array<int, resource> */
	private $pipes = array();

	public function __construct() {
		$process = proc_open(
			array( 'python3', '-I', __DIR__ . '/sqlite-bridge.py' ),
			array( array( 'pipe', 'r' ), array( 'pipe', 'w' ) ),
			$this->pipes
		);

		if ( false === $process ) {
			throw new \RuntimeException( 'python3 é necessário para os testes da auditoria.' );
		}

		$this->process = $process;
	}

	public function __destruct() {
		fclose( $this->pipes[0] );
		fclose( $this->pipes[1] );
		proc_close( $this->process );
	}

	public function get_charset_collate(): string {
		return 'DEFAULT CHARACTER SET utf8mb4';
	}

	/** @param mixed ...$args */
	public function prepare( string $sql, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		if ( preg_match_all( '/%[sd]/', $sql ) !== count( $args ) ) {
			throw new \LogicException( 'prepare() com número de valores diferente dos marcadores: ' . $sql );
		}

		return (string) preg_replace_callback(
			'/%([sd])/',
			function ( array $found ) use ( &$args ): string {
				$value = array_shift( $args );

				return 'd' === $found[1] ? (string) (int) $value : $this->quote( (string) $value );
			},
			$sql
		);
	}

	/**
	 * @param array<string, mixed> $data
	 * @param array<int, string>   $format
	 * @return int|false
	 */
	public function insert( string $table, array $data, array $format ) {
		if ( count( $data ) !== count( $format ) ) {
			throw new \LogicException( 'insert() com formatos a mais ou a menos.' );
		}

		$values = array_map(
			function ( $value ): string {
				return null === $value ? 'NULL' : $this->quote( (string) $value );
			},
			$data
		);
		$answer = $this->run( "INSERT INTO {$table} (" . implode( ', ', array_keys( $data ) ) . ') VALUES (' . implode( ', ', $values ) . ')' );

		if ( '' !== $this->last_error ) {
			return false;
		}

		$this->insert_id = (int) $answer['id'];

		return 1;
	}

	/** @return int|false */
	public function query( string $sql ) {
		$answer = $this->run( $sql );

		return '' !== $this->last_error ? false : (int) $answer['affected'];
	}

	/** @return array<int, array<string, string|null>> */
	public function get_results( string $sql, string $output = 'OBJECT' ): array {
		return array_map(
			static function ( array $row ): array {
				return array_map(
					static function ( $value ): ?string {
						return null === $value ? null : (string) $value;
					},
					$row
				);
			},
			$this->run( $sql )['rows']
		);
	}

	public function get_var( string $sql ): ?string {
		$rows = $this->get_results( $sql );

		return isset( $rows[0] ) ? array_values( $rows[0] )[0] : null;
	}

	/** @return array<int, string|null> */
	public function get_col( string $sql ): array {
		return array_map(
			static function ( array $row ): ?string {
				return array_values( $row )[0];
			},
			$this->get_results( $sql )
		);
	}

	/**
	 * O que o dbDelta faria numa tabela nova, traduzido para SQLite. As colunas
	 * saem do SQL da biblioteca: coluna que faltar lá falta aqui.
	 */
	public function dbDelta( string $sql ): void {
		if ( 1 !== preg_match( '/CREATE TABLE (\S+) \((.*)\) ENGINE/s', $sql, $found ) ) {
			throw new \LogicException( 'CREATE TABLE fora do formato esperado.' );
		}

		/** @var array{0: string, 1: string, 2: string} $found */
		$columns = array();

		foreach ( explode( "\n", trim( $found[2] ) ) as $line ) {
			$line = rtrim( trim( $line ), ',' );

			if ( 1 === preg_match( '/^(PRIMARY )?KEY /', $line ) ) {
				continue;
			}

			$columns[] = 0 === strpos( $line, 'id ' ) ? 'id INTEGER PRIMARY KEY AUTOINCREMENT' : str_replace( ' unsigned', '', $line );
		}

		$this->run( "CREATE TABLE IF NOT EXISTS {$found[1]} (" . implode( ', ', $columns ) . ')' );
	}

	private function quote( string $value ): string {
		return "'" . str_replace( "'", "''", $value ) . "'";
	}

	/** @return array{rows: array<int, array<string, mixed>>, affected: int, id: int, error: string} */
	private function run( string $sql ): array {
		$this->log[] = $sql;

		if ( null !== $this->failOn && 0 === strpos( $sql, $this->failOn ) ) {
			$this->last_error = 'falha simulada';

			return array(
				'rows'     => array(),
				'affected' => 0,
				'id'       => 0,
				'error'    => 'falha simulada',
			);
		}

		fwrite( $this->pipes[0], json_encode( $sql ) . "\n" );
		$answer = json_decode( (string) fgets( $this->pipes[1] ), true );

		if ( ! is_array( $answer ) ) {
			throw new \RuntimeException( 'A ponte SQLite não respondeu.' );
		}

		/** @var array{rows: array<int, array<string, mixed>>, affected: int, id: int, error: string} $answer */
		$this->last_error = $answer['error'];

		return $answer;
	}
}
