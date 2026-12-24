<?php
declare(strict_types=1);

namespace V3R\Core\Audit;

/**
 * Registro de auditoria de um plugin (docs/auditoria.md). Só grava e lê: não há
 * edição nem exclusão; a retenção é do AuditRetention.
 */
final class AuditLog {

	private const EXPORT_BATCH = 500;

	private const MAX_PER_PAGE = 200;

	/** @var \wpdb */
	private $db;

	/** @var AuditCatalog */
	private $catalog;

	/** @var AuditSchema */
	private $schema;

	/** @var AuditRetention */
	private $retention;

	/** @var string */
	private $hook;

	/** @var callable|null */
	private $ipResolver;

	/**
	 * @param string        $name             Nome da tabela sem o prefixo do site (ex.: "meuplugin_auditoria").
	 * @param AuditCatalog  $catalog          Ações que o plugin audita.
	 * @param int|null      $rowRetentionDays Prazo de guarda das linhas. Nulo (padrão): nunca apaga.
	 * @param callable|null $ipResolver       `fn(): ?string` para instalação atrás de proxy. Padrão: REMOTE_ADDR.
	 * @param object|null   $db               Um `wpdb`. Padrão: o `$wpdb` global.
	 * @param callable|null $dbDelta          Substitui o `dbDelta` do WordPress (testes).
	 *
	 * @throws \LogicException Sem `$wpdb`.
	 */
	public function __construct( string $name, AuditCatalog $catalog, ?int $rowRetentionDays = null, ?callable $ipResolver = null, $db = null, ?callable $dbDelta = null ) {
		$db = $db ?? ( $GLOBALS['wpdb'] ?? null );

		if ( ! is_object( $db ) ) {
			throw new \LogicException( 'AuditLog precisa do $wpdb do WordPress.' );
		}

		/** @var \wpdb $db */
		$this->db         = $db;
		$this->catalog    = $catalog;
		$this->ipResolver = $ipResolver;
		$this->schema     = new AuditSchema( $db, $name, $dbDelta );
		$this->retention  = new AuditRetention( $db, $this->schema->table(), $rowRetentionDays );
		$this->hook       = 'v3r_audit_retention_' . $name;
	}

	/** Chame em `plugins_loaded`: cria a tabela e agenda a retenção diária. */
	public function register(): void {
		add_action( $this->hook, array( $this, 'runScheduledRetention' ) );

		if ( did_action( 'init' ) ) {
			$this->boot();

			return;
		}

		add_action( 'init', array( $this, 'boot' ) );
	}

	public function boot(): void {
		$this->schema->maybeInstall();

		if ( ! wp_next_scheduled( $this->hook ) ) {
			wp_schedule_event( time(), 'daily', $this->hook );
		}
	}

	/** Para a desativação do plugin. */
	public function unschedule(): void {
		wp_clear_scheduled_hook( $this->hook );
	}

	public function runScheduledRetention(): void {
		try {
			$result = $this->retention->run();
		} catch ( AuditException $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( $this->hook . ': ' . $e->getMessage() );

			return;
		}

		if ( $result['pending'] ) {
			wp_schedule_single_event( time() + 60, $this->hook );
		}
	}

	public function catalog(): AuditCatalog {
		return $this->catalog;
	}

	public function tableName(): string {
		return $this->schema->table();
	}

	/**
	 * Grava uma linha na conexão corrente: dentro de uma transação aberta pelo
	 * plugin no mesmo `$wpdb`, entra e sai junto com ela.
	 *
	 * @return int Id da linha.
	 *
	 * @throws \InvalidArgumentException Ação fora do catálogo ou campo longo demais.
	 * @throws AuditException            Falha do banco.
	 */
	public function record( AuditEvent $event ): int {
		$action = $event->action();

		if ( ! $this->catalog->has( $action ) ) {
			throw new \InvalidArgumentException( "Ação fora do catálogo de auditoria: '{$action}'." );
		}

		$objectId = $event->objectId();

		if ( mb_strlen( $event->objectType() ) > 100 || ( null !== $objectId && mb_strlen( $objectId ) > 191 ) ) {
			throw new \InvalidArgumentException( 'Tipo (até 100) ou id (até 191) do objeto longo demais.' );
		}

		$actor = $event->actor();
		$label = $actor->label();
		$proof = $this->catalog->isProof( $action );

		$ok = $this->db->insert(
			$this->schema->table(),
			array(
				'occurred_at'     => gmdate( 'Y-m-d H:i:s' ),
				'actor_type'      => $actor->type(),
				'actor_id'        => $actor->id(),
				'actor_label'     => null === $label ? null : mb_substr( $label, 0, 190 ),
				'organization_id' => $event->organizationId(),
				'action'          => $action,
				'object_type'     => $event->objectType(),
				'object_id'       => $objectId,
				'before_state'    => $this->encode( $event->before() ),
				'after_state'     => $this->encode( $event->after() ),
				'ip'              => $proof ? $this->clientIp() : null,
				'user_agent'      => $proof ? $this->userAgent() : null,
			),
			array( '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $ok ) {
			throw new AuditException( "Não foi possível gravar a auditoria da ação '{$action}'." );
		}

		return (int) $this->db->insert_id;
	}

	/**
	 * Consulta paginada, mais recentes primeiro. Não confere permissão nem
	 * separa organizações sozinha: isso é da rota do plugin.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, page: int, perPage: int, totalPages: int}
	 */
	public function page( ?AuditFilter $filter = null, int $page = 1, int $perPage = 25 ): array {
		$page    = max( 1, $page );
		$perPage = max( 1, min( self::MAX_PER_PAGE, $perPage ) );
		$clauses = null === $filter ? array() : $filter->clauses();
		$total   = $this->count( $clauses );
		$rows    = $this->select( $clauses, $perPage, ( $page - 1 ) * $perPage );

		return array(
			'items'      => array_map( array( $this, 'present' ), $rows ),
			'total'      => $total,
			'page'       => $page,
			'perPage'    => $perPage,
			'totalPages' => (int) ceil( $total / $perPage ),
		);
	}

	/**
	 * Escreve o CSV (UTF-8 com BOM, ";") no stream. O export é registrado
	 * ANTES de sair qualquer linha; se o registro falhar, nada é escrito.
	 * O próprio registro não aparece no arquivo. Falha do banco ou da escrita
	 * lança AuditException.
	 *
	 * @param resource $stream Stream aberto para escrita (ex.: php://output).
	 *
	 * @return int Linhas de dados exportadas.
	 *
	 * @throws \InvalidArgumentException Sem stream.
	 */
	public function exportCsv( $stream, AuditActor $actor, ?AuditFilter $filter = null ): int {
		if ( ! is_resource( $stream ) ) {
			throw new \InvalidArgumentException( 'exportCsv precisa de um stream aberto.' );
		}

		$filter    = $filter ?? new AuditFilter();
		$clauses   = $filter->clauses();
		$clauses[] = array( 'id <= %d', $this->lastId() );
		$total     = $this->count( $clauses );

		$this->record(
			AuditEvent::of( AuditCatalog::EXPORTED, $actor )
				->on( 'audit_log' )
				->organization( $filter->organizationId() )
				->changes(
					null,
					array(
						'filters' => $filter->describe(),
						'rows'    => $total,
					)
				)
		);

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- stream de quem chama, não arquivo do site.
		fwrite( $stream, "\xEF\xBB\xBF" );
		$this->writeLine( $stream, array( 'Data/hora (UTC)', 'Tipo de ator', 'Id do ator', 'Ator', 'Organização', 'Ação', 'Tipo do objeto', 'Id do objeto', 'Antes', 'Depois', 'IP', 'Navegador' ) );

		$written = 0;
		$cursor  = array();

		do {
			$rows = $this->select( array_merge( $clauses, $cursor ), self::EXPORT_BATCH, 0 );

			foreach ( $rows as $row ) {
				$this->writeLine(
					$stream,
					array( $row['occurred_at'], $row['actor_type'], $row['actor_id'], $row['actor_label'], $row['organization_id'], $row['action'], $row['object_type'], $row['object_id'], $row['before_state'], $row['after_state'], $row['ip'], $row['user_agent'] )
				);
				++$written;
			}

			$fetched = count( $rows );

			if ( $fetched > 0 ) {
				$last   = $rows[ $fetched - 1 ];
				$cursor = array(
					// Três valores numa cláusula: ver where().
					array( '( occurred_at < %s OR ( occurred_at = %s AND id < %d ) )', array( $last['occurred_at'], $last['occurred_at'], (int) $last['id'] ) ),
				);
			}
		} while ( self::EXPORT_BATCH === $fetched );

		return $written;
	}

	/**
	 * @param array<int, array{0: string, 1: mixed}> $clauses
	 *
	 * @return array{0: string, 1: array<int, mixed>} WHERE e valores, na ordem.
	 */
	private function where( array $clauses ): array {
		$sql    = array( '1 = 1' );
		$values = array();

		foreach ( $clauses as $clause ) {
			$sql[]  = $clause[0];
			$values = array_merge( $values, (array) $clause[1] );
		}

		return array( implode( ' AND ', $sql ), $values );
	}

	/**
	 * @param array<int, array{0: string, 1: mixed}> $clauses Filtros.
	 *
	 * @throws AuditException Falha do banco.
	 */
	private function count( array $clauses ): int {
		list( $where, $values ) = $this->where( $clauses );

		$sql = "SELECT COUNT(*) FROM {$this->schema->table()} WHERE {$where}";

		if ( array() !== $values ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			// @phpstan-ignore-next-line argument.type (tabela e cláusulas são da biblioteca; os valores vão pelos marcadores)
			$sql = (string) $this->db->prepare( $sql, $values );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$count = $this->db->get_var( $sql );

		$this->assertRead();

		return (int) $count;
	}

	/**
	 * @param array<int, array{0: string, 1: mixed}> $clauses
	 *
	 * @return array<int, array<string, string|null>>
	 *
	 * @throws AuditException Falha do banco.
	 */
	private function select( array $clauses, int $limit, int $offset ): array {
		list( $where, $values ) = $this->where( $clauses );

		$sql = "SELECT * FROM {$this->schema->table()} WHERE {$where} ORDER BY occurred_at DESC, id DESC LIMIT %d OFFSET %d";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		// @phpstan-ignore-next-line argument.type (tabela e cláusulas são da biblioteca; os valores vão pelos marcadores)
		$rows = $this->db->get_results( (string) $this->db->prepare( $sql, array_merge( $values, array( $limit, $offset ) ) ), ARRAY_A );

		$this->assertRead();

		/** @var array<int, array<string, string|null>> $rows */
		return (array) $rows;
	}

	/** @throws AuditException Falha do banco. */
	private function lastId(): int {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$id = $this->db->get_var( "SELECT MAX(id) FROM {$this->schema->table()}" );

		$this->assertRead();

		return (int) $id;
	}

	/**
	 * Falha de leitura não pode parecer "não há registros".
	 *
	 * @throws AuditException Se a última consulta falhou.
	 */
	private function assertRead(): void {
		if ( '' !== $this->db->last_error ) {
			throw new AuditException( 'Falha ao consultar a auditoria.' );
		}
	}

	/**
	 * @param array<string, string|null> $row
	 *
	 * @return array<string, mixed>
	 */
	private function present( array $row ): array {
		$action = (string) $row['action'];
		$labels = $this->catalog->labels();

		return array(
			'id'             => (int) $row['id'],
			'occurredAt'     => str_replace( ' ', 'T', (string) $row['occurred_at'] ) . 'Z',
			'actorType'      => (string) $row['actor_type'],
			'actorId'        => null === $row['actor_id'] ? null : (int) $row['actor_id'],
			'actorLabel'     => $row['actor_label'],
			'organizationId' => null === $row['organization_id'] ? null : (int) $row['organization_id'],
			'action'         => $action,
			'actionLabel'    => $labels[ $action ] ?? $action,
			'objectType'     => (string) $row['object_type'],
			'objectId'       => $row['object_id'],
			'before'         => null === $row['before_state'] ? null : json_decode( $row['before_state'], true ),
			'after'          => null === $row['after_state'] ? null : json_decode( $row['after_state'], true ),
			'ip'             => $row['ip'],
			'userAgent'      => $row['user_agent'],
		);
	}

	/**
	 * @param array<mixed>|null $state Antes ou depois.
	 *
	 * @throws AuditException Estado que não vira JSON.
	 */
	private function encode( ?array $state ): ?string {
		if ( null === $state ) {
			return null;
		}

		$json = json_encode( $state, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );

		if ( false === $json ) {
			throw new AuditException( 'O antes/depois da auditoria não pôde virar JSON.' );
		}

		return $json;
	}

	private function clientIp(): ?string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validado por FILTER_VALIDATE_IP.
		$ip = null !== $this->ipResolver ? ( $this->ipResolver )() : ( $_SERVER['REMOTE_ADDR'] ?? null );

		return is_string( $ip ) && false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : null;
	}

	private function userAgent(): ?string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- controles removidos e cortado; escapar é de quem exibe.
		$agent = $_SERVER['HTTP_USER_AGENT'] ?? null;

		if ( ! is_string( $agent ) ) {
			return null;
		}

		// O WordPress acrescenta barras em $_SERVER.
		$agent = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', stripslashes( $agent ) );

		// UTF-8 inválido faria o wpdb recusar a linha inteira, e com ela a ação.
		$agent = (string) mb_convert_encoding( $agent, 'UTF-8', 'UTF-8' );

		return '' === $agent ? null : mb_substr( $agent, 0, 500 );
	}

	/**
	 * Célula que começa como fórmula ganha apóstrofo: o navegador e o rótulo
	 * vêm de quem usa o site, e o arquivo abre em planilha.
	 *
	 * @param resource                $stream
	 * @param array<int, string|null> $cells
	 *
	 * @throws AuditException Falha de escrita.
	 */
	private function writeLine( $stream, array $cells ): void {
		$safe = array_map(
			static function ( $cell ): string {
				$cell = (string) $cell;

				return 1 === preg_match( '/^[=+\-@\t\r]/', $cell ) ? "'" . $cell : $cell;
			},
			$cells
		);

		if ( false === fputcsv( $stream, $safe, ';', '"', '' ) ) {
			throw new AuditException( 'Falha ao escrever o CSV da auditoria.' );
		}
	}
}
