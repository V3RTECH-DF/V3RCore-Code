<?php
declare(strict_types=1);

namespace V3R\Core\Updater;

/**
 * Liga a atualização automática do WordPress para o plugin hospedeiro UMA
 * única vez (V3RCore-Code#59), deixando a escolha seguinte com o
 * administrador do site.
 *
 * O padrão do WordPress é "desligada" por plugin, e nem o servidor de
 * licenças oferecendo a versão faz o plugin se atualizar sozinho (o
 * UpdateGate/PUC só OFERECEM a versão). Aqui o plugin é incluído em
 * `auto_update_plugins` na primeira carga com esta biblioteca e uma marca
 * própria por plugin impede a repetição: se o administrador desligar pelo
 * painel, a escolha persiste nas versões seguintes. Deliberadamente NÃO se usa
 * o filtro `auto_update_plugin`, que forçaria o valor e tiraria a escolha do
 * site.
 *
 * Decisões:
 * - Tudo em `site_option`: a lista `auto_update_plugins` do WordPress é
 *   global da rede (o core a lê com get_site_option); a marca a acompanha, para
 *   que um subsite não religue o que o super administrador desligou. Em site
 *   único site_option e option são a mesma coisa.
 * - Se o site desabilitou a atualização automática de plugins por completo
 *   (`wp_is_auto_update_enabled_for_type('plugin')` falso), NADA é gravado,
 *   nem a marca: quando o recurso voltar, o plugin ainda recebe a ligação
 *   inicial, que é a intenção da casa.
 * - Só a entrada deste plugin na lista é tocada; os demais ficam como estão.
 * - Instalação existente: a primeira carga também aplica (quem tinha desligado
 *   antes volta a ligado uma vez — consequência aceita na issue).
 */
final class AutoUpdateOptIn {

	public const LIST_OPTION = 'auto_update_plugins';

	/** @var string */
	private $pluginBasename;

	/** @var string */
	private $productSlug;

	/** @var callable */
	private $getSiteOption;

	/** @var callable */
	private $updateSiteOption;

	/** @var callable */
	private $autoUpdatesEnabled;

	/**
	 * @param string   $pluginBasename     Entrada do plugin na lista (`pasta/arquivo.php`, como plugin_basename()).
	 * @param string   $productSlug        Slug do produto; compõe a marca por plugin.
	 * @param callable $getSiteOption      `function( string $key, $defaultValue )`.
	 * @param callable $updateSiteOption   `function( string $key, $value ): void`.
	 * @param callable $autoUpdatesEnabled `function(): bool` — o site permite atualização automática de plugins (verdadeiro quando permite).
	 */
	public function __construct(
		string $pluginBasename,
		string $productSlug,
		callable $getSiteOption,
		callable $updateSiteOption,
		callable $autoUpdatesEnabled
	) {
		$this->pluginBasename     = $pluginBasename;
		$this->productSlug        = $productSlug;
		$this->getSiteOption      = $getSiteOption;
		$this->updateSiteOption   = $updateSiteOption;
		$this->autoUpdatesEnabled = $autoUpdatesEnabled;
	}

	/**
	 * Nome da opção que marca "já ligamos para este plugin".
	 */
	public static function markKey( string $productSlug ): string {
		return 'v3r_core_autoupdate_optin_' . $productSlug;
	}

	/**
	 * Monta o objeto sobre as funções reais do WordPress; null fora do WordPress.
	 */
	public static function forWordPress( string $pluginFile, string $productSlug ): ?self {
		if ( ! function_exists( 'plugin_basename' ) || ! function_exists( 'get_site_option' ) || ! function_exists( 'update_site_option' ) ) {
			return null;
		}

		return new self(
			plugin_basename( $pluginFile ),
			$productSlug,
			static function ( string $key, $defaultValue ) {
				return get_site_option( $key, $defaultValue );
			},
			static function ( string $key, $value ): void {
				update_site_option( $key, $value );
			},
			static function (): bool {
				// A função vive em wp-admin/includes e pode não estar carregada
				// no front; o filtro abaixo é o que ela mesma consulta.
				if ( function_exists( 'wp_is_auto_update_enabled_for_type' ) ) {
					return (bool) wp_is_auto_update_enabled_for_type( 'plugin' );
				}

				return function_exists( 'apply_filters' ) ? (bool) apply_filters( 'plugins_auto_update_enabled', true ) : true;
			}
		);
	}

	/**
	 * Aplica a ligação inicial, se ainda não foi feita. Barato: depois da
	 * marca, uma leitura de opção e nenhuma gravação.
	 */
	public function apply(): void {
		$markKey = self::markKey( $this->productSlug );

		if ( '' !== (string) call_user_func( $this->getSiteOption, $markKey, '' ) ) {
			return;
		}

		if ( ! (bool) call_user_func( $this->autoUpdatesEnabled ) ) {
			return;
		}

		$list = call_user_func( $this->getSiteOption, self::LIST_OPTION, array() );
		$list = is_array( $list ) ? $list : array();

		if ( ! in_array( $this->pluginBasename, $list, true ) ) {
			$list[] = $this->pluginBasename;
			call_user_func( $this->updateSiteOption, self::LIST_OPTION, array_values( $list ) );
		}

		call_user_func( $this->updateSiteOption, $markKey, '1' );
	}
}
