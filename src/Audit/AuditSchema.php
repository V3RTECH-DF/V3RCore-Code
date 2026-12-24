<?php
declare(strict_types=1);

namespace V3R\Core\Audit;

/**
 * Tabela de auditoria de um plugin: `{prefixo do site}{nome dado pelo plugin}`,
 * criada e atualizada por `dbDelta`, com a versão do esquema numa option.
 */
final class AuditSchema {

	public const VERSION = '1';

	public const COLUMNS = array( 'id', 'occurred_at', 'actor_type', 'actor_id', 'actor_label', 'organization_id', 'action', 'object_type', 'object_id', 'before_state', 'after_state', 'ip', 'user_agent' );

	/** @var \wpdb */
	private $db;

	/** @var string */
	private $name;

	/** @var callable|null */
	private $dbDelta;

	/**
	 * @param \wpdb         $db      Banco do WordPress.
	 * @param string        $name    Nome da tabela sem o prefixo.
	 * @param callable|null $dbDelta Substitui o `dbDelta` (testes).
	 *
	 * @throws \InvalidArgumentException Nome fora do formato.
	 */
	public function __construct( $db, string $name, ?callable $dbDelta = null ) {
		if ( 1 !== preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $name ) ) {
			throw new \InvalidArgumentException( "Nome de tabela de auditoria inválido: '{$name}'." );
		}

		$this->db      = $db;
		$this->name    = $name;
		$this->dbDelta = $dbDelta;
	}

	public function table(): string {
		return $this->db->prefix . $this->name;
	}

	public function versionOption(): string {
		return 'v3r_audit_schema_' . $this->name;
	}

	/**
	 * Cria ou atualiza quando a versão gravada difere. Não chame dentro de uma
	 * transação: o DDL do MySQL a encerra.
	 *
	 * @return bool Falso quando a tabela não ficou utilizável (tenta de novo na próxima).
	 */
	public function maybeInstall(): bool {
		if ( self::VERSION === get_option( $this->versionOption() ) ) {
			return true;
		}

		$this->runDbDelta( $this->createSql() );

		$columns = implode( ', ', self::COLUMNS );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->db->get_results( "SELECT {$columns} FROM {$this->table()} LIMIT 1" );

		if ( '' !== $this->db->last_error ) {
			return false;
		}

		update_option( $this->versionOption(), self::VERSION );

		return true;
	}

	public function createSql(): string {
		$charset = $this->db->get_charset_collate();

		// Formato exigido pelo dbDelta: uma coluna por linha, dois espaços em PRIMARY KEY.
		return "CREATE TABLE {$this->table()} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
occurred_at datetime NOT NULL,
actor_type varchar(10) NOT NULL,
actor_id bigint(20) unsigned DEFAULT NULL,
actor_label varchar(190) DEFAULT NULL,
organization_id bigint(20) unsigned DEFAULT NULL,
action varchar(100) NOT NULL,
object_type varchar(100) NOT NULL DEFAULT '',
object_id varchar(191) DEFAULT NULL,
before_state longtext DEFAULT NULL,
after_state longtext DEFAULT NULL,
ip varchar(45) DEFAULT NULL,
user_agent varchar(500) DEFAULT NULL,
PRIMARY KEY  (id),
KEY occurred_at (occurred_at),
KEY object (object_type,object_id),
KEY actor (actor_type,actor_id),
KEY organization (organization_id,occurred_at),
KEY action (action,occurred_at)
) ENGINE=InnoDB {$charset};";
	}

	private function runDbDelta( string $sql ): void {
		if ( null !== $this->dbDelta ) {
			( $this->dbDelta )( $sql );

			return;
		}

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		dbDelta( $sql );
	}
}
