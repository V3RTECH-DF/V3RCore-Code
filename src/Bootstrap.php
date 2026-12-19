<?php
declare(strict_types=1);

namespace V3R\Core;

use V3R\Core\Licensing\AdminPage;
use V3R\Core\Licensing\CapabilityGate;
use V3R\Core\Licensing\HttpApiClient;
use V3R\Core\Licensing\LicenseManager;
use V3R\Core\Licensing\LicenseStorage;
use V3R\Core\Licensing\SignatureVerifier;
use V3R\Core\Rest\LicenseController;
use V3R\Core\Rest\LicenseRestRouter;
use V3R\Core\Support\Logger;
use V3R\Core\Updater\UpdateChecker;
use V3R\Core\Updater\UpdateGate;

/**
 * Ponto de entrada único que um plugin consumidor chama para ligar
 * licenciamento e auto-atualização. Decide como as peças internas se
 * conectam; não decide política de licenciamento nem de update — isso é
 * do LicenseManager e do UpdateGate, respectivamente.
 *
 * Ver README.md para o exemplo completo de uso num plugin.
 */
final class Bootstrap {

	/**
	 * Capability padrão exigida pelos endpoints REST internos (fatia 2b,
	 * docs/api-contract.md §8.2) quando o plugin hospedeiro não informar a
	 * própria. Nunca fixamos isso dentro do código dos endpoints — cada
	 * plugin da casa pode ter seu próprio RBAC.
	 */
	public const DEFAULT_CAPABILITY = 'manage_options';

	/** @var string */
	private $productSlug;

	/** @var string */
	private $pluginFile;

	/**
	 * Capability exigida para as operações de leitura dos endpoints REST
	 * internos: `GET .../license` e `POST .../license/refresh`
	 * (docs/api-contract.md §8.2, issue #9). Também usada pela AdminPage
	 * para decidir se a tela existe para o usuário.
	 *
	 * @var string
	 */
	private $readCapability;

	/**
	 * Capability exigida para as operações de gestão dos endpoints REST
	 * internos: `POST .../license/activate` e `POST .../license/deactivate`
	 * (docs/api-contract.md §8.2, issue #9) — as duas mexem no estado da
	 * licença, e `deactivate` libera a cota do domínio no servidor.
	 *
	 * @var string
	 */
	private $manageCapability;

	/** @var LicenseManager */
	private $licenseManager;

	/** @var UpdateGate */
	private $updateGate;

	/** @var UpdateChecker */
	private $updateChecker;

	/** @var LicenseRestRouter */
	private $restRouter;

	/**
	 * Concede as capabilities de licença via `user_has_cap` (V3RCore-Code#12).
	 * Null até `withCapabilityDecider()` ser chamado; `boot()` recusa
	 * seguir enquanto estiver null — ver o docblock de `boot()`.
	 *
	 * @var CapabilityGate|null
	 */
	private $capabilityGate;

	/**
	 * Nome de exibição do produto (V3RCore-Code#11), repassado à AdminPage
	 * padrão para nomear o rótulo do menu e o título da página — "Licença
	 * do V3REvent" em vez de só "Licença". Null até `withProductName()`
	 * ser chamado; `createAdminPage()` cai para o `productSlug` nesse caso
	 * (ver o docblock de `withProductName()` para o porquê de não ser
	 * obrigatório).
	 *
	 * @var string|null
	 */
	private $productName;

	/**
	 * Modo produto gratuito (V3RCore-Code#55). Falso por padrão: o
	 * comportamento é o de sempre. Ligado por `withFreeProduct()`.
	 *
	 * @var bool
	 */
	private $freeProduct = false;

	/**
	 * @param string                    $productSlug      Slug do produto no servidor de licenças (ex.: "v3rlgpd").
	 * @param string                    $pluginFile       Caminho absoluto do arquivo principal do plugin (__FILE__).
	 * @param string                    $apiBaseUrl       URL base do servidor de licenças (v3r-license/v1).
	 * @param string|array<int, string> $publicKey        Chave pública ed25519 do servidor, base64 (não é segredo —
	 *                                                    docs/api-contract.md §4), ou lista de chaves confiáveis —
	 *                                                    principal + reserva (§4.4; V3RCore-Code#53): a resposta vale
	 *                                                    se qualquer uma verificar. String única continua valendo.
	 *                                                    Para somar a chave do wp-config à lista embutida, use
	 *                                                    `SignatureVerifier::mergeKeys()` antes de chamar.
	 * @param string                    $pluginVersion    Versão instalada do plugin hospedeiro (semver), enviada em toda chamada ao servidor.
	 * @param string                    $readCapability   Capability exigida para consultar o estado da licença (GET .../license e
	 *                                                    POST .../license/refresh) — docs/api-contract.md §8.2. Default manage_options.
	 * @param string|null               $manageCapability Capability exigida para ativar/desativar a licença (POST .../license/activate
	 *                                                    e POST .../license/deactivate) — docs/api-contract.md §8.2. Quando omitida
	 *                                                    (null), cai para $readCapability — mesmo comportamento de quem passa uma
	 *                                                    capability só, sem ficar acidentalmente mais permissivo.
	 *
	 * Concessão das duas capabilities (V3RCore-Code#12): não entra aqui —
	 * ver `withCapabilityDecider()`. Chame-o antes de `boot()`, sempre.
	 */
	public function __construct(
		string $productSlug,
		string $pluginFile,
		string $apiBaseUrl,
		$publicKey,
		string $pluginVersion,
		string $readCapability = self::DEFAULT_CAPABILITY,
		?string $manageCapability = null
	) {
		$this->productSlug      = $productSlug;
		$this->pluginFile       = $pluginFile;
		$this->readCapability   = $readCapability;
		$this->manageCapability = $manageCapability ?? $readCapability;
		$this->capabilityGate   = null;
		$this->productName      = null;

		$verifier             = new SignatureVerifier( $publicKey );
		$apiClient            = new HttpApiClient( $apiBaseUrl, null, $verifier );
		$storage              = new LicenseStorage( $productSlug );
		$this->licenseManager = new LicenseManager( $productSlug, $apiClient, $storage, $pluginVersion );
		$this->updateGate     = new UpdateGate();
		$this->updateChecker  = new UpdateChecker( $pluginFile, $productSlug, $this->licenseManager, $this->updateGate );

		$controller       = new LicenseController( $this->licenseManager, $this->updateGate, $this->readCapability, $this->manageCapability );
		$this->restRouter = new LicenseRestRouter( $controller, $productSlug );
	}

	/**
	 * Configura quem decide se um usuário pode ler/gerir a licença
	 * (V3RCore-Code#12) — a biblioteca concede as duas capabilities
	 * sintéticas sozinha a partir daqui, registrando o filtro
	 * `user_has_cap` com a guarda de saída antecipada embutida
	 * (Licensing\CapabilityGate). O plugin não registra mais filtro
	 * nenhum: chama `user_can()`/`current_user_can()` livremente dentro
	 * de `$decider` sem criar recursão — ver o contrato documentado em
	 * `Licensing\CapabilityGate`.
	 *
	 * Método dedicado, e não um 8º parâmetro do construtor: a
	 * biblioteca precisa suportar PHP 7.4 (sem named arguments), e um
	 * parâmetro obrigatório depois de dois opcionais ($readCapability,
	 * $manageCapability) ou vira posicional inconveniente para quem só
	 * quer sobrescrever um dos dois, ou obriga a remover os defaults
	 * dos dois — pior nos dois casos que uma chamada fluente separada.
	 * `boot()` recusa seguir sem isto ter sido chamado (ver seu
	 * docblock): a omissão precisa ser um erro alto e imediato, nunca
	 * um site que silenciosamente não concede a capability.
	 *
	 * @param callable $decider `function( int $userId, string $capability ): bool`.
	 * @return $this Fluente, para encadear com `boot()`.
	 *
	 * @throws \InvalidArgumentException Se a capability de leitura ou a de
	 *                                    gestão for uma capability nativa
	 *                                    do WordPress (ex.: `manage_options`)
	 *                                    — V3RCore-Code#18. Ver o docblock
	 *                                    de `Licensing\CapabilityGate` para
	 *                                    o porquê: essa configuração fecha
	 *                                    um ciclo em `user_has_cap` que
	 *                                    derruba o site inteiro para
	 *                                    usuário logado, e a biblioteca
	 *                                    recusa aceitá-la em vez de deixar
	 *                                    o defeito aparecer depois, em
	 *                                    produção.
	 */
	public function withCapabilityDecider( callable $decider ): self {
		try {
			$this->capabilityGate = new CapabilityGate( $this->readCapability, $this->manageCapability, $decider );
		} catch ( \InvalidArgumentException $e ) {
			// DEFAULT_CAPABILITY é `manage_options`, que a guarda acima
			// recusa — de propósito. Quem não declarou capability própria
			// cai aqui sem nunca ter escrito `manage_options` em lugar
			// nenhum, e a mensagem da guarda, sozinha, mandaria procurar
			// um nome que não está no código do plugin. Diga o que de fato
			// aconteceu: faltou declarar.
			$naoDeclarou = self::DEFAULT_CAPABILITY === $this->readCapability
				&& self::DEFAULT_CAPABILITY === $this->manageCapability;

			$contexto = $naoDeclarou
				? "Bootstrap do plugin '{$this->productSlug}': nenhuma capability-ponte foi "
					. 'declarada, e o padrão da biblioteca não serve como ponte. Passe os nomes '
					. 'próprios ao construtor de Bootstrap. Detalhe: '
				: "Bootstrap do plugin '{$this->productSlug}': ";

			throw new \InvalidArgumentException( $contexto . $e->getMessage(), 0, $e );
		}

		return $this;
	}

	/**
	 * Informa o nome de exibição do produto (V3RCore-Code#11) — ex.:
	 * "V3REvent" —, repassado à AdminPage padrão para nomear o rótulo do
	 * menu e o título da página. Só tem efeito em quem chama
	 * `createAdminPage()`; plugin com aba própria (V3RLGPD, V3REvent) pode
	 * chamar ou não, sem diferença.
	 *
	 * Opcional, com o `productSlug` como fallback (ver
	 * `AdminPage::productDisplayName()`) — deliberado: quem não chamar
	 * continua funcionando exatamente como antes desta issue, sem precisar
	 * mexer em nada. Método fluente, e não um 8º parâmetro do construtor,
	 * pelo mesmo motivo de `withCapabilityDecider()` (ver o docblock dela):
	 * a lista de parâmetros posicionais já está no limite do legível, e a
	 * biblioteca precisa suportar PHP 7.4, sem named arguments.
	 *
	 * @return $this Fluente, para encadear com `boot()`/`createAdminPage()`.
	 */
	public function withProductName( string $productName ): self {
		$this->productName = $productName;

		return $this;
	}

	/**
	 * Liga o MODO PRODUTO GRATUITO (V3RCore-Code#55): o plugin recebe
	 * atualização automática SEM licença — sem chave, sem tela, sem
	 * capability. A consulta a `/update-check` vai sem `license_key` (com
	 * `product_slug`, `site_url`, `plugin_version`) e o servidor registra o
	 * site; só funciona para produto marcado como gratuito no V3RLicense
	 * (produto pago sem chave volta `invalid_key`, tratado como "sem
	 * novidade"). docs/api-contract.md §2.4.1.
	 *
	 * Efeitos, todos opt-in (sem esta chamada nada muda):
	 * - `boot()` NÃO exige `withCapabilityDecider()` e registra só o
	 *   atualizador — nenhuma capability, nenhuma rota REST de licença;
	 * - `createAdminPage()` recusa (não há licença a exibir);
	 * - o modo IGNORA qualquer chave salva: a consulta nunca leva
	 *   `license_key`, mesmo que o site tenha uma ativação antiga, e o
	 *   estado de licença não decide nada. Nunca chama `/activate` nem
	 *   `/validate`;
	 * - `site_url` vazio não gera requisição: o motivo vai ao log.
	 *
	 * Chame antes de `boot()`. Reconstrói o atualizador com o modo ligado.
	 *
	 * @param callable|null $logSink `function( string $level, string $message, array $context ): void`.
	 *                               Padrão: `error_log()` quando existir.
	 * @return $this Fluente.
	 */
	public function withFreeProduct( ?callable $logSink = null ): self {
		$this->freeProduct = true;

		$sink = $logSink ?? static function ( string $level, string $message, array $context ): void {
			if ( function_exists( 'error_log' ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( '[' . $level . '] ' . $message . ' ' . (string) json_encode( $context ) );
			}
		};

		$this->updateChecker = new UpdateChecker(
			$this->pluginFile,
			$this->productSlug,
			$this->licenseManager,
			$this->updateGate,
			true,
			new Logger( $sink )
		);

		return $this;
	}

	public function isFreeProduct(): bool {
		return $this->freeProduct;
	}

	/**
	 * Liga os hooks do WordPress necessários: concessão das capabilities
	 * de licença (Licensing\CapabilityGate, V3RCore-Code#12),
	 * auto-atualização (Updater\UpdateChecker) e os quatro endpoints REST
	 * internos de docs/api-contract.md §8 (Rest\LicenseRestRouter).
	 * Idempotente e seguro de chamar mesmo fora do WordPress (ex.: em
	 * teste) — os três só agem quando reconhecem um WordPress de verdade
	 * por baixo.
	 *
	 * Não inclui a AdminPage: ela é opcional (docs/api-contract.md §8,
	 * critério "um plugin sem SPA própria decide se a registra"). O plugin
	 * hospedeiro que quiser a tela padrão chama
	 * `$bootstrap->createAdminPage()->register()` explicitamente.
	 *
	 * @throws \LogicException Se `withCapabilityDecider()` não foi
	 *                          chamado antes. Deliberadamente um erro
	 *                          alto e imediato (V3RCore-Code#12) — sem a
	 *                          função de decisão a biblioteca não tem
	 *                          como conceder as capabilities de forma
	 *                          segura, e "simplesmente não concede" é
	 *                          exatamente o caminho silencioso que esta
	 *                          issue existe para fechar.
	 */
	public function boot(): void {
		if ( $this->freeProduct ) {
			// Produto gratuito: só o atualizador (withFreeProduct()).
			$this->updateChecker->register();

			return;
		}

		if ( null === $this->capabilityGate ) {
			throw new \LogicException(
				'Bootstrap::boot() chamado sem Bootstrap::withCapabilityDecider() antes. ' .
				'A biblioteca não concede mais as capabilities de licença por conta própria do ' .
				'plugin (V3RCore-Code#12); chame withCapabilityDecider() informando a função de ' .
				'decisão antes de boot().'
			);
		}

		$this->capabilityGate->register();
		$this->updateChecker->register();
		$this->restRouter->register();
	}

	/**
	 * Fábrica da tela administrativa padrão (fatia 2b) — deliberadamente
	 * NÃO chamada por boot(). Plugins sem SPA própria (ex.: V3RProp) chamam
	 * `$bootstrap->createAdminPage()->register()`; plugins que desenham a
	 * própria aba (V3RLGPD, V3REvent) simplesmente nunca chamam isto, e
	 * nenhuma tela é registrada.
	 *
	 * A tela não separa leitura de gestão (mistura estado e botões de
	 * ativar/desativar numa página só, issue #9) — por isso usa
	 * $manageCapability, nunca mais permissiva do que o endpoint que ela
	 * aciona.
	 *
	 * Nome de exibição (V3RCore-Code#11): repassa `$productName` se
	 * `withProductName()` foi chamado antes; senão `null`, e a AdminPage
	 * cai para o `productSlug`.
	 *
	 * @throws \LogicException No modo produto gratuito (`withFreeProduct()`): não há licença a exibir.
	 */
	public function createAdminPage(): AdminPage {
		if ( $this->freeProduct ) {
			throw new \LogicException(
				"Bootstrap do plugin '{$this->productSlug}' está no modo produto gratuito (withFreeProduct()): " .
				'não há licença, logo não há tela de licença.'
			);
		}

		return new AdminPage( $this->licenseManager, $this->updateGate, $this->manageCapability, $this->productName );
	}

	public function getLicenseManager(): LicenseManager {
		return $this->licenseManager;
	}

	public function getUpdateGate(): UpdateGate {
		return $this->updateGate;
	}

	public function getProductSlug(): string {
		return $this->productSlug;
	}

	public function getPluginFile(): string {
		return $this->pluginFile;
	}

	/**
	 * Capability de leitura (GET .../license e POST .../license/refresh) —
	 * docs/api-contract.md §8.2.
	 */
	public function getReadCapability(): string {
		return $this->readCapability;
	}

	/**
	 * Capability de gestão (POST .../license/activate e
	 * POST .../license/deactivate) — docs/api-contract.md §8.2. Igual a
	 * getReadCapability() quando o hospedeiro não informou a própria.
	 */
	public function getManageCapability(): string {
		return $this->manageCapability;
	}

	/**
	 * Alias de compatibilidade com quem consumia a capability única de
	 * antes da issue #9. Devolve a capability de gestão — a mais
	 * restritiva das duas, e a que a AdminPage usa — para nunca reabrir
	 * acidentalmente o acesso que a issue #9 fechou. Prefira
	 * getReadCapability()/getManageCapability() em código novo.
	 */
	public function getCapability(): string {
		return $this->manageCapability;
	}
}
