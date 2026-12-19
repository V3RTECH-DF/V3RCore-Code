<?php
declare(strict_types=1);

namespace V3R\Core\Admin\Nav;

use V3R\Core\Version;

/**
 * Acumula telas e grupos declarados por qualquer parte do plugin, em
 * qualquer ordem — sem lista central (docs/navegacao-do-painel.md §2).
 * `add()`/`addGroup()` são chamados quantas vezes for preciso, de módulos
 * diferentes, e a ordem de chamada não importa para o resultado final: a
 * árvore (TreeBuilder) ordena por `Group::order()` e pela ordem de
 * inserção dentro de cada grupo.
 *
 * Duas partes do plugin declarando telas com a mesma chave de grupo
 * produzem um grupo só, porque o agrupamento nasce da chave (string) que
 * cada `Screen::group()` carrega — não existe uma segunda fonte de
 * verdade para "quais telas pertencem ao grupo X". `addGroup()` é só o
 * metadado (rótulo, ordem); chamá-lo mais de uma vez para a mesma chave é
 * tolerado — a última chamada é a que vale, mesmo critério usado pelo
 * resto da biblioteca para configuração acumulativa sem lista central.
 *
 * ## Slug repetido entre plugins vira aviso (V3RCore-Code#38)
 *
 * O slug de uma tela vira `admin.php?page=<slug>`, e esse espaço de nomes é
 * **global do WordPress**: dois plugins com o mesmo slug colidem sem erro —
 * a página de um responde no lugar da do outro, e a capability sintética
 * (`NavCapabilityGate`) é respondida pelos dois. A regra da família é que
 * **todo slug de tela começa com o slug do produto** (`v3rlgpd-ropa`, nunca
 * `ropa`); esta classe não a impõe nem reescreve o slug (mudaria o endereço
 * de quem já adotou), mas **avisa o desenvolvedor** quando uma segunda
 * origem declara um slug já declarado por outra.
 *
 * Cada plugin embute a própria cópia prefixada da biblioteca, com o próprio
 * estado estático — um mapa em propriedade estática não enxergaria o outro
 * plugin. O registro de quem declarou o quê vive, por isso, numa global do
 * PHP de nome fixo e não prefixado (`SCREEN_OWNERS_KEY`), exatamente o
 * padrão do anúncio de `MenuOrder` (`GLOBAL_KEY`): o valor igual em todas as
 * cópias é o mecanismo. O aviso é `_doing_it_wrong()` — o canal de
 * "uso incorreto da API" do WordPress, visível só com `WP_DEBUG` e nunca um
 * erro em produção — e nomeia o slug e as duas origens.
 *
 * **Quem é "o plugin":** o nome passado ao construtor (recomendado: o slug do
 * produto). Sem nome, deduz-se do arquivo que chamou `new Registry()` — a
 * pasta do plugin em `wp-content/plugins/<pasta>/`, ou `mu-plugins`. Dois
 * `Registry` com a mesma origem **não** são dois plugins: repetir o slug
 * dentro da mesma origem não avisa (a declaração é acumulativa).
 */
final class Registry {

	/**
	 * Chave da global compartilhada entre as cópias prefixadas da biblioteca:
	 * `slug => [ origem, origem, ... ]`. **Nunca prefixar** — o valor igual
	 * em todas as cópias é o mecanismo (mesma lógica de
	 * `MenuOrder::GLOBAL_KEY`). Forma desconhecida é ignorada, nunca erro.
	 */
	public const SCREEN_OWNERS_KEY = 'v3r_nav_screen_owners';

	/** @var string */
	private $owner;

	/** @var Screen[] */
	private $screens = array();

	/** @var array<string, Group> */
	private $groups = array();

	/**
	 * @param string|null $owner Quem declara — o slug do produto (ex.:
	 *                           `v3rlgpd`). Opcional e retrocompatível: sem
	 *                           ele, deduz-se do arquivo chamador (docblock
	 *                           da classe). Só serve para nomear o aviso de
	 *                           slug repetido; não muda nenhum comportamento.
	 */
	public function __construct( ?string $owner = null ) {
		$owner = null === $owner ? '' : trim( $owner );

		if ( '' === $owner ) {
			// Frame 0 de um construtor = o ponto em que `new Registry()` foi chamado.
			$caller = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- só lê o arquivo chamador para nomear o aviso de desenvolvedor.
			$owner  = self::ownerFromFile( (string) ( $caller[0]['file'] ?? '' ) );
		}

		$this->owner = $owner;
	}

	/** Quem declara estas telas (nome passado ou deduzido) — o rótulo usado no aviso de slug repetido. */
	public function owner(): string {
		return $this->owner;
	}

	/**
	 * A pasta do plugin (`.../plugins/<pasta>/...` ou `.../mu-plugins/<pasta>/...`)
	 * ou, fora delas, o nome do arquivo.
	 */
	public static function ownerFromFile( string $file ): string {
		$normalized = str_replace( '\\', '/', $file );

		if ( 1 === preg_match( '#/(?:mu-)?plugins/([^/]+)/#', $normalized, $match ) ) {
			return $match[1];
		}

		$name = basename( $normalized );

		return '' === $name ? 'origem desconhecida' : $name;
	}

	public function add( Screen $screen ): void {
		$this->screens[] = $screen;
		$this->claimSlug( $screen->slug() );
	}

	/**
	 * Registra, na global compartilhada, que esta origem declarou `$slug`, e
	 * avisa se outra origem já o tinha declarado (docblock da classe).
	 */
	private function claimSlug( string $slug ): void {
		$all = $GLOBALS[ self::SCREEN_OWNERS_KEY ] ?? array();

		if ( ! is_array( $all ) ) {
			$all = array();
		}

		$owners = isset( $all[ $slug ] ) && is_array( $all[ $slug ] ) ? array_values( array_filter( $all[ $slug ], 'is_string' ) ) : array();

		if ( in_array( $this->owner, $owners, true ) ) {
			return;
		}

		if ( array() !== $owners && function_exists( '_doing_it_wrong' ) ) {
			$quoted = array_map(
				static function ( string $owner ): string {
					return '"' . $owner . '"';
				},
				array_merge( $owners, array( $this->owner ) )
			);

			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- aviso de desenvolvedor: _doing_it_wrong() escapa a mensagem ao exibi-la (e só exibe com WP_DEBUG); o conteúdo é o slug e o nome do plugin, declarados em código, nunca entrada de usuário.
			_doing_it_wrong(
				__CLASS__ . '::add',
				sprintf(
					'O identificador de tela "%1$s" foi declarado por mais de um plugin: %2$s. ' .
					'Ele vira admin.php?page=%1$s, espaço global compartilhado por todos os plugins: ' .
					'o último a registrar vence e a tela do outro some sem erro. ' .
					'Prefixe o slug de toda tela com o slug do produto (ex.: "%3$s-%1$s"). ' .
					'Ver docs/navegacao-do-painel.md.',
					$slug,
					implode( ', ', $quoted ),
					$this->owner
				),
				Version::CURRENT
			);
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		$owners[]                           = $this->owner;
		$all[ $slug ]                       = $owners;
		$GLOBALS[ self::SCREEN_OWNERS_KEY ] = $all;
	}

	/**
	 * Zera o registro compartilhado de origens — só para uso em teste, mesma
	 * saída explícita de `MenuOrder::resetForTests()`.
	 */
	public static function resetSharedOwnersForTests(): void {
		$GLOBALS[ self::SCREEN_OWNERS_KEY ] = array();
	}

	public function addGroup( Group $group ): void {
		$this->groups[ $group->key() ] = $group;
	}

	/**
	 * Todas as telas, na ordem em que foram declaradas.
	 *
	 * @return Screen[]
	 */
	public function screens(): array {
		return $this->screens;
	}

	public function findScreen( string $slug ): ?Screen {
		foreach ( $this->screens as $screen ) {
			if ( $screen->slug() === $slug ) {
				return $screen;
			}
		}

		return null;
	}

	public function findGroup( string $key ): ?Group {
		return $this->groups[ $key ] ?? null;
	}
}
