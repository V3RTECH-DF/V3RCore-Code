# Verificação contra robô para formulário público, sem terceiro

> Porte da prova humana da V3RLib (`packages/servidor/src/prova-humana.ts`,
> `packages/ui/src/VerificacaoHumana.tsx`, `docs/consumo.md` §45, issue 153)
> para a biblioteca PHP (`V3RCore-Code#68`). Ainda sem versão publicada.

## 1. O que é

Para formulário público, sem sessão, que dispara algo caro (um e-mail, uma
linha na fila). O navegador gasta de 1 a 3 segundos num celular comum
resolvendo um desafio; o servidor confere em milissegundos. Nenhum dado do
visitante sai do site, não há chave externa, imagem nem script de terceiro.

Ela encarece o envio em massa; não distingue pessoa de robô. Limite de
tentativas (`Access\AttemptLimiter`) continua valendo onde já existe.

## 2. Peças

| Peça | Papel |
| --- | --- |
| `V3R\Core\HumanProof\HumanProof` | Emite e verifica; `checkSubmission()` para formulário que posta normal; `solve()` para testes. |
| `V3R\Core\Rest\HumanProofRestRouter` | Rota do desafio, guarda `refuse()` do handler REST, marcação e script do formulário PHP. |
| `V3R\Core\HumanProof\WordPressHumanProofStorage` | Segredo e nonces gastos em `wp_options`. |
| `src/Assets/js/human-proof.js` | Cliente sem React para formulário renderizado em PHP. |
| `src/Assets/data/human-proof-vector.json` | Vetor gerado pela V3RLib, aceito pelos testes PHP e JS. |

## 3. Integração

### 3.1. Registrar as rotas

```php
use V3R\Core\HumanProof\HumanProof;
use V3R\Core\Rest\HumanProofRestRouter;

$prova = new HumanProofRestRouter( new HumanProof(), 'meuplugin/v1', array( 'meuplugin-contato' ) );
$prova->register(); // GET /wp-json/meuplugin/v1/prova-humana/desafio?finalidade=meuplugin-contato
```

A finalidade tem de 3 a 41 caracteres (minúsculas, dígitos e hífen). Prefixe
com o slug do plugin: segredo e nonces são da instalação, compartilhados entre
os plugins que embutem a biblioteca.

### 3.2. Guardar o handler REST

```php
public function receber( \WP_REST_Request $request ) {
	$recusa = $this->prova->refuse( $request, 'meuplugin-contato' );
	if ( null !== $recusa ) {
		return $recusa; // 422 ou 503, com { codigo, erro }; a ação não roda.
	}
	// ...
}
```

A prova vale no cabeçalho `X-V3R-Prova-Humana` ou no campo `provaHumana` do
corpo (JSON ou formulário), nunca na URL. É **gasta** nessa chamada: chame uma
vez por envio, e, se o handler recusar o envio por outro motivo, a tela precisa
pedir outra prova.

### 3.3. Formulário PHP (`admin-post.php`, shortcode)

```php
// Na renderização:
$prova->enqueueScript( 'meuplugin-prova' );
echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
// ... campos ...
echo $prova->formField( 'meuplugin-contato' ); // já escapado
echo '<button type="submit">Enviar</button></form>';

// No handler:
$recusa = ( new HumanProof() )->checkSubmission( 'meuplugin-contato' );
if ( null !== $recusa ) {
	wp_die( esc_html( $recusa->getMessage() ), '', array( 'response' => $recusa->getStatus() ) );
}
```

O script liga-se sozinho a cada `[data-v3r-prova-humana]`, mantém os botões de
envio desabilitados até a prova ficar pronta, anuncia o estado em `aria-live`,
oferece "Tentar de novo" na falha e busca outro desafio perto de vencer.

- Envio por AJAX: depois de enviar, dispare no elemento
  `new CustomEvent('v3r-prova-humana:renovar')`.
- Marcação inserida depois do carregamento (popup):
  `V3RCoreHumanProof.attachAll(container)`.
- Cada mudança dispara o evento `v3r-prova-humana` com `detail.prova`.

### 3.4. Tela em React

Use o `VerificacaoHumana` (ou o hook `useProvaHumana`) do `v3r-front`, porte do
componente da V3RLib, na versão que o publicar (conferir no índice de
componentes). Passe ao plugin o endereço da rota:

```tsx
// urlDesafio = $prova->challengeUrl(), entregue pelo PHP à tela
<VerificacaoHumana finalidade="meuplugin-contato" urlDesafio={urlDesafio} aoProva={setProva} />
```

## 4. Protocolo (igual ao da V3RLib)

- Desafio: `{ desafio, dificuldade, expiraEm (ms), algoritmo: "sha256" }`, com
  `desafio = base64url({"v":1,"n","f","d","e"}) . base64url(HMAC-SHA256)`.
- Prova: `"<desafio>:<numero>"`, em que o SHA-256 do texto inteiro começa com
  `dificuldade` bits zerados.
- Finalidade fora da lista: `400 { codigo: "finalidade_invalida" }`.
- `422 { codigo: "prova_humana_invalida" }`: ausente, repetida, vencida, de
  outra finalidade, adulterada ou sem o trabalho feito.
- `503 { codigo: "prova_humana_indisponivel" }`: banco ou segredo fora. A ação
  não roda.
- Validade de 2 minutos.

## 5. Configuração e operação

- **Dificuldade:** 8 a 24, padrão 16. `define( 'V3R_PROVA_HUMANA_DIFICULDADE', 18 );`
  no `wp-config.php`. Fora da faixa, a constante volta ao padrão, com registro
  no log; passada como argumento, lança exceção (erro de programação).
- **Modo de teste:** `define( 'V3R_PROVA_HUMANA_TESTE', 'sim' );` faz a prova
  fixa `HumanProof::TEST_PROOF` ser aceita. Com
  `wp_get_environment_type() === 'production'` (o padrão do WordPress) a
  constante é **ignorada**, com registro no log, e a prova fixa continua
  recusada: uma linha esquecida no wp-config do cliente não derruba o site nem
  abre a porta. Ligar o modo de teste por argumento em produção lança exceção.
  Defina `WP_ENVIRONMENT_TYPE` no ambiente de teste.
- **Segredo:** 32 bytes aleatórios na opção `v3r_human_proof_secret`, sem
  autoload. Se ficar ilegível, a instalação gera outro e os desafios em voo
  apenas vencem.
- **Uso único:** `INSERT IGNORE` direto em `wp_options` (chave única de
  `option_name`), sem cache. `add_option()` não serve: confere pelo cache e
  grava com `ON DUPLICATE KEY UPDATE`. Cada consumo apaga os vencidos.
- **HTTPS obrigatório:** o Web Crypto só existe em contexto seguro (HTTPS ou
  `localhost`). Em site HTTP o cliente mostra a falha e o envio não sai.
- **Cache de página:** a marcação é a mesma para todos e o desafio é buscado à
  parte, com `Cache-Control: no-store`. A rota não pode entrar em cache de REST.

## 6. Quem usava Turnstile ou honeypot

- **Turnstile:** sai o script da Cloudflare, o widget, a chave do site, a chave
  secreta, a chamada a `siteverify` e a tela de configuração delas; entram os
  passos de §3. Revise a política de privacidade: o dado do visitante deixa de
  ir ao terceiro.
- **Honeypot:** o campo-isca pode continuar como primeira barreira, conferido
  **antes** da guarda, ou sair.
- **Passa a valer:** o envio exige JavaScript; a pessoa espera alguns segundos
  se preencher muito rápido; cada envio precisa de prova nova.

## 7. Diferenças para a V3RLib

- O segredo fica sem cifra: o WordPress não tem chave mestra fora do banco
  (ADR-015).
- Modo de teste e dificuldade por constante do `wp-config.php`, não por
  variável de ambiente.
- Sem a interface `VerificadorProvaHumana`: não há adaptador de terceiro.
