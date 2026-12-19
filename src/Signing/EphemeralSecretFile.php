<?php
declare(strict_types=1);

namespace V3R\Core\Signing;

/**
 * Entrega segura de material sensível em arquivo, para quando o assinador
 * exigir isso (issue #27, corrigindo V3RProp#62 — "a chave privada é
 * escrita em pasta pública durante a assinatura").
 *
 * Quatro garantias:
 *
 * 1. Local NÃO servido pela web: por padrão sys_get_temp_dir(), nunca uma
 *    pasta dentro do webroot (uploads, etc.) — quem instancia pode passar
 *    outro diretório, mas a responsabilidade de garantir que ele também
 *    não é servido é de quem escolhe. Quando o tmp do sistema falha (já
 *    falhou em hospedagem com restrição de caminho, V3RProp#62), `write()`
 *    aceita uma pasta de RESERVA privada, criada e protegida contra
 *    listagem e acesso web, e uma lista de pastas proibidas (V3RCore-Code#61).
 * 2. Permissão restrita: chmod 0600 logo após escrever.
 * 3. Nome imprevisível: sufixo de random_bytes(), não sequencial nem
 *    derivado de nada público (nunca o nome do documento, por exemplo).
 * 4. Remoção garantida no encerramento do processo — não só no caminho
 *    feliz: dispose() explícito, e register_shutdown_function() para
 *    cobrir exceção não tratada/erro fatal/exit() no meio do
 *    processamento (write() registra o callback antes de devolver a
 *    instância). __destruct() é uma segunda rede, para o caso raro de uma
 *    instância nunca passar pelo caminho de write() — na prática, como o
 *    próprio callback de shutdown mantém uma referência à instância, o
 *    objeto normalmente só é destruído no fim do processo mesmo, junto
 *    com a shutdown function; não conte com __destruct() disparando
 *    antes disso. NENHUM dos dois cobre o processo morto por sinal não
 *    capturável (kill -9, OOM killer) — para esse caso existe
 *    sweepOrphans(), que o hospedeiro roda periodicamente (ex.: cron) para
 *    remover sobras mais velhas que um limiar.
 */
final class EphemeralSecretFile {

	private const PREFIX = 'v3r-core-signing-';

	/** @var string */
	private $path;

	/** @var bool */
	private $disposed = false;

	private function __construct( string $path ) {
		$this->path = $path;
	}

	/**
	 * Escreve $contents num arquivo novo, imprevisível, com permissão
	 * restrita, e agenda a remoção garantida.
	 *
	 * Camadas, nesta ordem (V3RCore-Code#61, replicando a classe
	 * V3RProp_Secret_Temp, V3RProp#62 — o tmp do sistema já falhou em
	 * hospedagem com restrição de caminho):
	 *
	 * 1. `$directory`, ou o temporário do sistema (nunca servido pela web);
	 * 2. `$fallbackDirectory`, pasta PRIVADA do plugin, só usada se a camada 1
	 *    não funcionar. É criada se preciso e protegida contra listagem e
	 *    acesso web (`.htaccess` negando tudo + `index.php` vazio, sem
	 *    sobrescrever o que já existir). Informe uma pasta própria do plugin
	 *    (ex.: dentro de uploads) — nunca uma pasta compartilhada.
	 *
	 * Cada camada só é aceita se a escrita e a releitura devolverem
	 * exatamente o conteúdo; a que falhar é descartada e a próxima é tentada.
	 * Sem nenhuma camada funcional, lança exceção — nunca grava em lugar
	 * proibido nem com nome previsível.
	 *
	 * @param string      $contents             O material sensível (bytes do certificado, chave, etc.).
	 * @param string|null $directory            Diretório da camada 1. Default: sys_get_temp_dir().
	 * @param string|null $fallbackDirectory    Pasta privada da camada 2 (opcional; sem ela só há a camada 1).
	 * @param string[]    $forbiddenDirectories Pastas (públicas) onde NUNCA gravar, nem por caminho equivalente
	 *                                          (link simbólico); camada que cair dentro de uma delas é ignorada.
	 * @param string|null $publicBaseDirectory  Base servida pela web (ex.: uploads). O temporário do sistema
	 *                                          DEFAULT é ignorado se estiver dentro dela; um `$directory`
	 *                                          explícito é responsabilidade de quem o escolhe.
	 *
	 * @throws \RuntimeException Nenhuma camada conseguiu gravar o arquivo.
	 */
	public static function write(
		string $contents,
		?string $directory = null,
		?string $fallbackDirectory = null,
		array $forbiddenDirectories = array(),
		?string $publicBaseDirectory = null
	): self {
		$candidates = self::candidates( $directory, $fallbackDirectory, $publicBaseDirectory, null );

		foreach ( $candidates as $candidate ) {
			$dir = $candidate['dir'];

			foreach ( $forbiddenDirectories as $forbidden ) {
				if ( self::isInside( $dir, $forbidden ) ) {
					continue 2;
				}
			}

			// Só a pasta de reserva recebe a proteção; o temporário do
			// sistema não é tocado além do arquivo.
			if ( $candidate['fallback'] && ! self::protectDirectory( $dir ) ) {
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- classe roda fora do WordPress.
			if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
				continue;
			}

			try {
				$name = self::PREFIX . bin2hex( random_bytes( 16 ) );
			} catch ( \Exception $e ) {
				// Sem fonte de aleatoriedade, nome previsível é pior que falhar.
				throw new \RuntimeException( 'EphemeralSecretFile: sem fonte de aleatoriedade para o nome do arquivo.', 0, $e );
			}

			$path = $dir . DIRECTORY_SEPARATOR . $name . '.tmp';

			// umask restritivo: o arquivo nasce 0600, sem janela com permissão maior.
			$oldUmask = umask( 0077 );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- classe roda também fora do WordPress; 'x' falha em vez de abrir arquivo existente/link plantado.
			$handle = @fopen( $path, 'xb' );
			umask( $oldUmask );

			if ( false === $handle ) {
				continue;
			}

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- idem.
			$written = @fwrite( $handle, $contents );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- idem.
			fclose( $handle );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- idem.
			@chmod( $path, 0600 );

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- releitura: só aceita a camada se devolver exatamente o conteúdo.
			if ( strlen( $contents ) !== $written || @file_get_contents( $path ) !== $contents ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- idem.
				@unlink( $path );
				continue;
			}

			$instance = new self( $path );

			// Cobre exceção não tratada, erro fatal do PHP e exit() no meio do
			// processamento — tudo que ainda passa pelo ciclo normal de
			// shutdown do PHP. NÃO cobre kill -9/OOM killer (ver sweepOrphans()).
			register_shutdown_function(
				static function () use ( $instance ): void {
					$instance->dispose();
				}
			);

			return $instance;
		}

		throw new \RuntimeException( 'EphemeralSecretFile: nenhum diretório seguro aceitou o arquivo (temporário do sistema e pasta de reserva indisponíveis ou proibidos).' );
	}

	/**
	 * Diretórios candidatos, na ordem das camadas (a mesma regra que
	 * `write()` aplica). Exposto para teste e diagnóstico.
	 *
	 * @param string|null $directory           Diretório da camada 1 (null = temporário do sistema).
	 * @param string|null $fallbackDirectory   Pasta privada da camada 2.
	 * @param string|null $publicBaseDirectory Base servida pela web (exclui o temporário default se estiver dentro).
	 * @param string|null $systemTmp           Temporário do sistema (injetável em teste). Default: sys_get_temp_dir().
	 * @return string[]
	 */
	public static function candidateDirectories(
		?string $directory,
		?string $fallbackDirectory,
		?string $publicBaseDirectory,
		?string $systemTmp = null
	): array {
		return array_map(
			static function ( array $candidate ): string {
				return $candidate['dir'];
			},
			self::candidates( $directory, $fallbackDirectory, $publicBaseDirectory, $systemTmp )
		);
	}

	/**
	 * @return array<int, array{dir: string, fallback: bool}>
	 */
	private static function candidates( ?string $directory, ?string $fallbackDirectory, ?string $publicBaseDirectory, ?string $systemTmp ): array {
		$candidates = array();
		$primary    = $directory ?? ( $systemTmp ?? sys_get_temp_dir() );
		$primary    = rtrim( $primary, '/\\' );

		// O temporário do sistema só entra se não estiver dentro da área servida pela web.
		$inPublicArea = null === $directory && null !== $publicBaseDirectory && '' !== $publicBaseDirectory
			&& self::isInside( $primary, $publicBaseDirectory );

		if ( '' !== $primary && ! $inPublicArea ) {
			$candidates[] = array(
				'dir'      => $primary,
				'fallback' => false,
			);
		}

		if ( null !== $fallbackDirectory && '' !== rtrim( $fallbackDirectory, '/\\' ) ) {
			$candidates[] = array(
				'dir'      => rtrim( $fallbackDirectory, '/\\' ),
				'fallback' => true,
			);
		}

		return $candidates;
	}

	/** Nega acesso web nas duas gerações do Apache (ver `protectDirectory()`). */
	private const HTACCESS = "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n";

	/**
	 * Protege a pasta de reserva contra listagem e acesso web: `.htaccess`
	 * negando tudo + `index.php` vazio — o mesmo par de arquivos da pasta do
	 * certificado no V3RProp, com a regra escrita para Apache 2.4
	 * (`Require all denied`) e 2.2 (`Deny from all`): só `Deny from all` não
	 * protege no 2.4 sem `mod_access_compat`, e aqui mora material de chave
	 * privada. Idempotente; nunca sobrescreve o que já existe.
	 */
	private static function protectDirectory( string $dir ): bool {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- classe roda fora do WordPress.
		if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) {
			return false;
		}

		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- idem.
			file_put_contents( $dir . '/.htaccess', self::HTACCESS );
		}

		if ( ! file_exists( $dir . '/index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- idem.
			file_put_contents( $dir . '/index.php', "<?php // Silence is golden\n" );
		}

		return true;
	}

	/**
	 * O caminho está dentro (ou é) a pasta $dir? Compara a forma textual e a
	 * resolvida (links simbólicos), para não escapar por um caminho
	 * "equivalente"; "/a/cache-outro" não está dentro de "/a/cache".
	 */
	private static function isInside( string $path, string $dir ): bool {
		$formsPath = array( rtrim( $path, '/\\' ) );
		$formsDir  = array( rtrim( $dir, '/\\' ) );
		$realPath  = realpath( $path );
		$realDir   = realpath( $dir );

		if ( false !== $realPath ) {
			$formsPath[] = rtrim( $realPath, '/\\' );
		}

		if ( false !== $realDir ) {
			$formsDir[] = rtrim( $realDir, '/\\' );
		}

		foreach ( $formsPath as $p ) {
			foreach ( $formsDir as $d ) {
				if ( '' !== $d && ( $p === $d || 0 === strpos( $p . '/', $d . '/' ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	public function path(): string {
		return $this->path;
	}

	/**
	 * Remove o arquivo agora. Idempotente — chamar mais de uma vez (ex.:
	 * explicitamente e depois via shutdown function) não é erro.
	 */
	public function dispose(): void {
		if ( $this->disposed ) {
			return;
		}

		if ( is_file( $this->path ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- classe roda fora do WordPress; arquivo pode já ter sido removido por outra via (dispose() chamado mais de uma vez em ordens diferentes) — a garantia é "não sobrar arquivo", não "unlink nunca falha".
			@unlink( $this->path );
		}

		$this->disposed = true;
	}

	/**
	 * Segunda rede de segurança — ver o item 4 do docblock da classe: na
	 * via normal (write()), a shutdown function registrada já mantém uma
	 * referência à instância, então este destructor tende a rodar junto
	 * dela, no fim do processo. Cobre o caso de uma instância ser
	 * descartada sem nunca ter passado pelo caminho usual.
	 */
	public function __destruct() {
		$this->dispose();
	}

	/**
	 * Varre $directory à procura de sobras — arquivos com o prefixo desta
	 * classe, mais velhos que $maxAgeSeconds — e remove. Cobre o único
	 * caso que dispose()/destruct()/shutdown function não cobrem: processo
	 * morto por sinal não capturável, sem rodar nenhum código de
	 * encerramento. O hospedeiro chama isto periodicamente (ex.: um cron
	 * do WordPress).
	 *
	 * @return int Quantidade de arquivos removidos.
	 */
	public static function sweepOrphans( ?string $directory = null, int $maxAgeSeconds = 3600 ): int {
		$directory  = rtrim( $directory ?? sys_get_temp_dir(), '/\\' );
		$pattern    = $directory . DIRECTORY_SEPARATOR . self::PREFIX . '*';
		$candidates = glob( $pattern );

		if ( false === $candidates ) {
			return 0;
		}

		$removed = 0;
		$now     = time();

		foreach ( $candidates as $file ) {
			$mtime = is_file( $file ) && ! is_link( $file ) ? filemtime( $file ) : false;

			if ( false !== $mtime && ( $now - $mtime ) >= $maxAgeSeconds ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- classe roda fora do WordPress; varredura best-effort, arquivo pode já ter sumido entre o glob() e aqui.
				if ( @unlink( $file ) ) {
					++$removed;
				}
			}
		}

		return $removed;
	}
}
