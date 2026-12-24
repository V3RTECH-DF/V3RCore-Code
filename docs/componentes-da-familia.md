# Componentes compartilhados da família

> **Leia esta página antes de construir qualquer coisa.** Ela lista o que já
> existe pronto para os produtos da casa consumirem nos ecossistemas da família.
> O que não estiver aqui é que se constrói.
>
> A família possui duas casas irmãs conforme a plataforma do produto:
> - **Plugins WordPress:** container `V3RCore` (`v3rtech/v3r-core` em `V3RCore/Code` + `@v3rtech/v3r-front` em `V3RCore/Front`);
> - **Aplicações Web e Servidor Standalone (infraestrutura própria):** container **`V3RLib`** (`/mnt/trabalho/Projetos/V3RTECH/V3RLib/Code`, repositório `V3RTECH-DF/V3RLib-Code`). Aplicação ainda mantida no Lovable não integra a V3RLib: a integração só acontece depois de migrar para a infraestrutura da casa, pelos pacotes do registro privado (decisão de 09/11/2026, V3RCore-Code#57).
>
> Atualizada em 19/12/2026.
>
> ⚠️ A coluna **quem consome** é a mais informativa desta página: ela revela
> capacidade com um consumidor só — e capacidade com nenhum.

## Por que ela existe

O envio de documento ao serviço de geração foi reimplementado **três vezes**, de
forma independente e com comportamentos divergentes. Foi isso que fez esta
biblioteca existir. A regra que evita a quarta é simples e vem antes do código:
**consultar o que já existe.**

⚠️ Cada capacidade abaixo tem um catálogo próprio, ao lado do código, com o
detalhe de uso. Esta página é o índice — ela diz **o que existe e quem já usa**,
não como se usa.

## Os dois repositórios

| | O que é | Como chega ao plugin |
| --- | --- | --- |
| **`v3rtech/v3r-core`** | biblioteca **PHP** | Composer, embutida pelo Strauss |
| **`@v3rtech/v3r-front`** | pacote de **tela** (React) e ferramenta de build | gerenciador de pacotes do JavaScript, por **tag fixa** |

**A biblioteca governa, o pacote desenha**, e a fronteira entre os dois é
**dado**: o PHP produz a árvore de navegação, o componente consome uma forma
documentada. Os dois versionam separado.

⚠️ O pacote de front **não** viaja pela biblioteca PHP: no empacotamento dos
plugins a tela é compilada **antes** de a biblioteca ser embutida, e cada plugin
precisa embutir a própria cópia para dois produtos nossos não colidirem no mesmo
WordPress.

## O que a biblioteca PHP oferece

| Capacidade | O que resolve | Desde | Quem consome hoje | Detalhe |
| --- | --- | --- | --- | --- |
| **Licença e atualização** | o plugin valida a licença e se atualiza sozinho. **Modo produto gratuito** (`Bootstrap::withFreeProduct()`): produto marcado como gratuito no V3RLicense se atualiza **sem chave, sem tela e sem capability de licença** (o site é registrado pelo servidor); opt-in, sem o modo nada muda. **Lista de chaves** do servidor (principal + reserva; as de produção prontas em `ServerKeys::PRODUCTION`, `SignatureVerifier::mergeKeys()` soma a chave do wp-config), **ambiente de teste** na tela e na REST `/license` (frase aprovada, sem contador), versão instalada no `/validate`, e **atualização automática do WordPress ligada uma vez** (`Updater\AutoUpdateOptIn`, sem mudar código no plugin) | 0.1.0 (modo gratuito: 0.27.0, `#55`; chaves, ambiente de teste, versão no `/validate` e atualização automática ligada: 0.28.0, `#53` `#54` `#33` `#59`; chaves de produção na biblioteca: 0.30.1, `#65` — a 0.30.0 trazia a chave principal trocada, não use; na 0.30.1: V3RProp 1.58.0) | os 9; modo gratuito: V3RMural (previsto; V3RAnalytics migra depois, hoje com chave pública embutida); lista de chaves: V3RProp (1.49.0, `ServerKeys::PRODUCTION`) | `api-contract.md` §2.4.1 e §4.4, `integracao-em-plugin.md` §7.6, §7.7 e §8.1 |
| **Verificação contra robô** (`HumanProof`, `HumanProofRestRouter`) | formulário público sem sessão só envia com uma prova calculada pelo navegador do visitante, sem serviço de terceiros (substitui Turnstile e campo-armadilha); prova de uso único mesmo com cache; banco fora recusa o envio; script pronto para formulário PHP; exige HTTPS. Cópia fiel da V3RLib §45 | 0.31.0 (`#69`) | nenhum publicado; previstos V3RHelp, V3RProp e V3RLGPD | `verificacao-contra-robo.md` |
| **Documentos** | valida e formata CNPJ e CPF, inclusive o alfanumérico | 0.10.0 | Flow, GE Associados | `documentos-cnpj-cpf.md` |
| **Telefone e valor em reais** (`Brasil\Telefone`, `Brasil\Moeda`) | confere no servidor o telefone com DDD (DDD existente, celular com 9, fixo de 2 a 5, aceita +55 e máscara) e lê "R$ 1.234,56" em centavos; mesmos exemplos do pacote de tela. Cópia fiel da V3RLib | 0.32.0 (`#68`) | nenhum publicado; previstos V3REvent, V3RProp, GE Associados, Solidário e Premiado (moeda), V3RHelp (telefone) | `telefone-e-moeda.md` |
| **Sugestão de e-mail** | corrige o domínio digitado errado enquanto a pessoa escreve | 0.9.0 | V3REvent | `sugestao-de-dominio-de-email.md` |
| **Ativo de front** | distribui script/estilo da biblioteca para a tela do plugin | 0.9.0 | V3REvent | `sugestao-de-dominio-de-email.md` |
| **Acesso por link temporário** | a pessoa entra por um link enviado ao próprio e-mail | 0.8.0 | V3REvent; GE Associados (só o limitador de tentativas) | `acesso-por-link-temporario.md` |
| **Notificação** | despacho de mensagem multi-canal (hoje, e-mail): e-mail em HTML com versão em texto, remetente e resposta opcionais, falha de envio registrada com o motivo, envoltório neutro opcional (logo, cor e rodapé do produto); o marcador ausente no modelo continua literal | primeiras versões; HTML, desfecho e envoltório: 0.33.0 (`#71`) | nenhum dos 7 plugins PHP (conferido em 24/12; o índice citava o Flow, que não tem código nesta família) | `notificacao.md` |
| **Ação em lote** (`BulkRunner`, `BulkResult`) | executa a ação item a item e responde separando concluídos, com ressalva, recusados (com motivo) e falhos (sem detalhe técnico na tela, com log); um erro não para os demais; limite opcional que recusa o lote inteiro em vez de cortar em silêncio; sem fila | 0.33.0 (`#70`) | nenhum publicado; candidatos V3RLGPD, V3RHelp e GE Associados, que já têm a sua | `acoes-em-lote.md` |
| **Registro de auditoria** (`AuditLog`, `AuditCatalog`, `AuditEvent`) | quem fez o quê, em qual item e quando (UTC), com antes e depois, a partir de um catálogo de ações do plugin; IP e navegador só em ação de prova, apagados aos 180 dias sem apagar a linha; sem alteração nem exclusão pela API; consulta com filtros e paginação; exportação CSV registrada | 0.34.0 (`#72`) | nenhum publicado; candidatos V3RLGPD, GE Associados e Premiado (roteiro em `auditoria.md` §5) | `auditoria.md` |
| **PDF** (`PdfService`, `MpdfEngine`, `GotenbergEngine`, `AuthenticPdfIssuer`) | HTML → PDF no próprio site (mPDF, declarada e prefixada pelo plugin); Gotenberg opcional por site, sem troca silenciosa de motor; cabeçalho e rodapé com número de página, PDF/A, QR, código de autenticidade impresso e selado no arquivo final; capa sem cabeçalho e rodapé (`withoutBandsOnFirstPage()`); só imagens das pastas declaradas, e imagem ausente ou corrompida sai em branco com registro no log | 0.35.0 (`#16`, ADR-019); 0.36.0: texto extraível, fonte certa, pacote enxuto (`#73`); 0.36.1: correção de segurança, atualize (`#75`); 0.37.0: capa e imagem corrompida (`#74`) | Solidário 2.30.2, V3REvent 1.95.1 e Premiado 2.34.1 (todos na 0.36.1, publicados e em produção em 24/12); V3RProp 1.61.1 (proposta, contrato, aditivo e distrato; em produção na 0.36.0, com o caso da 0.36.1 barrado pelo próprio plugin: buscador de recursos que não abre arquivo e lista de atributos permitidos; a 0.36.1 vai na 1.62.0; capa e imagem corrompida da 0.37.0 na versão seguinte à dos layouts, V3RProp#155) | `pdf.md` |
| **Assinatura com certificado** | código de autenticidade, leitura do certificado, modo de assinatura; troca de modo mantendo o código, com histórico (`AuthenticityRegistry::changeMode()`), visão pública segura (`toPublicArray()`), referência do documento e detalhe do motivo, motivos de falha ao assinar e ao reimportar, arquivo sigiloso com pasta de reserva protegida; anexar a referência do documento a registro antigo, para migrar vínculo guardado por conta própria (`attachSourceReference()`); vocabulário de recusa do serviço V3RSigner e conferência da resposta (`SignerServiceErrorCode`, `SignerServiceResponse`, `SignerRefusalException`) | 0.11.0 (troca de modo e reserva: 0.28.0, `#61`; anexar referência: 0.29.0, `#64`; recusa do V3RSigner: 0.37.0, `#31`, ainda sem consumidor: o Flow, único usuário do serviço, está arquivado) | Flow; V3RProp (1.47.0 na 0.28.0; anexar referência na 1.48.0) | `assinatura-com-certificado.md` |
| **Navegação do painel** | entrada única no menu, navegação interna, permissão e bloqueio de endereço, posição e contiguidade da família na coluna do painel; aviso ao desenvolvedor quando dois plugins declaram a mesma tela (`new Registry('<slug do produto>')`, opcional) | 0.22.0 (aviso de tela repetida: 0.28.0, `#38`) | **os 9** — Flow, V3RLGPD, V3RHelp (1.33.0), V3REvent (1.87.0), RIT360 Premiado (2.32.0), V3RProp (1.31.0) e RIT360 Solidário (2.28.0) pela camada inteira; GE Associados só declaração e guardas; V3RLicense por escrita direta, sem embutir a biblioteca | `navegacao-do-painel.md` |
| **Endereços antigos** | o endereço salvo de um submenu que deixou de existir continua funcionando — inclusive preservando parâmetros quando o destino é rota interna ou outra página do painel; e inclusive quando o slug antigo não coincide com nenhuma página registrada, caso em que o WordPress recusava com 403 antes de `admin_init` disparar; e quando o slug antigo coincide com uma tela que a pessoa não tem permissão de ver (redireciona no `admin_page_access_denied`) | 0.19.0 (slug de página do painel: 0.23.0; slug não registrado por ninguém: 0.26.0, `#40`; tela sem permissão: 0.28.0, `#50`) | V3RLGPD (1.79.1, com 0.26.0), RIT360 Premiado (2.32.0), V3RProp (1.31.0), RIT360 Solidário (2.28.0) | `navegacao-do-painel.md` §7 |
| **Papéis orientados a dados** | papéis que o cliente edita, e quem pode o quê; matriz esvaziada de propósito não ressuscita os modelos | 0.20.0 (vazio respeitado: 0.28.0, `#45`) | V3RLGPD; GE Associados (motor atrás de marcador de conversão, papel nativo como atribuição) | `papeis-orientados-a-dados.md` |
| **Versão embutida em tempo de execução** | `Version::CURRENT` diz qual versão da biblioteca chegou de fato ao pacote — o guard de prefixação só confere que ela chegou | 0.23.0 (#44) | `v3r-release` (item 20) | `integracao-em-plugin.md` §7.5 |

## O que o pacote de tela oferece

| Peça | O que resolve | Desde | Quem consome hoje |
| --- | --- | --- | --- |
| **Cabeçalho** | logo, título da tela, versão e ações, na régua da família; quebra linha em tela estreita sem apagar o título | 0.1.0 (tela estreita: 0.7.0; título longo sem reticências no celular: 0.7.2) | V3RLGPD, Flow, GE Associados, V3RHelp (1.34.0), V3RProp (1.32.0), V3RLicense (0.35.0), RIT360 Solidário (2.29.0), V3REvent (1.88.0), RIT360 Premiado (2.33.0) |
| **Barra de navegação** | grupos e abas, a partir da árvore que o PHP entrega | 0.1.0 | V3RLGPD, Flow, GE Associados, V3RHelp (1.34.0), V3RProp (1.32.0), V3RLicense (0.35.0), RIT360 Solidário (2.29.0), V3REvent (1.88.0), RIT360 Premiado (2.33.0) |
| **Área de avisos do painel** | põe os avisos do WordPress no lugar certo — abaixo da barra de navegação — com o desenho do wp-admin preservado | 0.1.0 (desenho do aviso: 0.7.0) | V3RLGPD, Flow, GE Associados, V3RHelp (1.34.0), V3RProp (1.32.0), V3RLicense (0.35.0), RIT360 Solidário (2.29.0), V3REvent (1.88.0), RIT360 Premiado (2.33.0) |
| **Guarda de rota** | responde se a pessoa pode abrir uma rota, negando o desconhecido; também pelo subcaminho sem CSS `@v3rtech/v3r-front/pure` | 0.2.0 (subcaminho `/pure`: 0.9.0, V3RFront-Code#1) | V3RLGPD, Flow, V3RHelp, V3REvent (1.87.0), RIT360 Premiado (2.32.0), V3RProp (1.31.0), RIT360 Solidário (2.28.0) |
| **Montagem de chamada REST** (`buildRestUrl`, em `@v3rtech/v3r-front/pure`) | monta a URL da chamada à API do WordPress com parâmetros, certa nos dois tipos de link permanente (o simples dava 404); consulta escrita no caminho é aceita e mesclada; raiz com mais de um `?` é recusada | 0.9.0 (`#42`); consulta no caminho: 0.9.1 (V3RFront-Code#4) | V3RLicense (v0.54.0, na 0.9.1, sem adaptador próprio); previstos os 8 com tela React (GE Associados, V3RLGPD, V3RHelp, V3RProp, V3REvent, Solidário, Premiado; Flow congelado), apagando a cópia própria |
| **Endereço pelo CEP** (`useBuscaCep` e `buscarEnderecoPorCep`, em `@v3rtech/v3r-front/endereco`, sem CSS) | ao completar o CEP, preenche logradouro, bairro, cidade e UF e leva o foco ao número; não troca o que a pessoa digitou sem perguntar (devolve sugestão); não encontrado, demora ou falha só avisam; resposta atrasada é ignorada; só o CEP sai, para o ViaCEP. Busca separada da tela: o plugin usa os próprios campos. Cópia fiel da `@v3rtech-df/brasil` da V3RLib | 0.10.0 (V3RFront-Code#5); CEP de cidade limpa a rua anterior e foco só a partir do CEP: 0.11.0 | V3RProp (1.58.0, na 0.10.0, publicado em 24/12) |
| **Verificação contra robô, lado da tela** (`VerificacaoHumana`, `useProvaHumana`, em `@v3rtech/v3r-front/verificacao`, sem CSS) | resolve o desafio da rota do plugin e entrega a prova no envio; andamento para leitor de tela, "Tentar de novo" pelo teclado, renovação perto de vencer | 0.11.0 (V3RCore-Code#69) | nenhum publicado; par da v3r-core 0.31.0 |
| **Campos de reais e telefone; aviso ao sair sem salvar** (`useCampoMoeda`, `useCampoTelefone`, `useAvisoDeSaida`, em `@v3rtech/v3r-front/campos`, sem CSS; funções também em `/pure`) | máscara sem o cursor pular ao digitar, apagar ou colar, com o valor pronto para gravar; aviso do navegador antes de sair com alteração não salva | 0.12.0 (V3RCore-Code#68) | nenhum publicado; previstos os mesmos da linha de telefone e reais; aviso de saída: V3RLGPD, V3RProp, GE Associados |
| **Correção da cascata** | impede o CSS do painel de derrotar o do plugin, e o do plugin de apagar o componente; devolve checkbox, radio e aviso do wp-admin que o reset ancorado apagava — só dentro do wp-admin, sem impor esse desenho em página pública; e exclui do reset as árvores que o **WordPress** desenha dentro da raiz (editor, botões e modal de mídia), com a lista exportada em `WP_OWNED_TREES` e acrescentável por `cascadeFix('#raiz', { wpOwnedTrees: [...] })`; build com várias entradas e raízes por `cascadeFix({ painel: '#a', publico: '#b' })` (0.9.0, `#47`); a fonte Exo 2 sai como **arquivo** no `dist` do plugin, não mais embutida — exige base relativa no Vite, e base `/` falha o build (0.9.0, `#48`) | 0.6.0 (⚠️ use 0.8.0 — árvores do WordPress preservadas, `#51`; a 0.7.3 é o mínimo: a 0.6.0 apaga checkbox, radio e o desenho do aviso; a 0.7.0 encolhe esses controles e o aviso no celular; a 0.7.1 deixa checkbox e radio ovais dentro de linha flex estreita; a 0.7.0–0.7.2 pintam o checkbox com o azul do wp-admin também fora dele) | V3RLGPD (1.80.0) e V3REvent (1.90.1) **já na 0.8.0**; GE Associados, V3RHelp (1.34.0, painel e embutido), V3RProp (1.32.0), V3RLicense (0.35.0), RIT360 Solidário (2.29.0), RIT360 Premiado (2.33.0) |

Detalhe de todas: `Front/docs/contrato-do-pacote.md`.

## Receitas da família

Padrão de construção que não vive em nenhum dos dois pacotes: o produto escreve o
código, mas a forma é da casa, e errá-la custa caro.

| Receita | O que resolve | Desde | Quem segue hoje | Detalhe |
| --- | --- | --- | --- | --- |
| **Painel no frontend** | marcação de dois nós para embutir o painel de gestão numa página pública do site, sem que a raiz isolada apague o teto de largura que o tema concede | receita documentada em 16/09/2026 (`#52`) | V3REvent (1.89.0) e V3RLGPD (1.79.3), os dois com os dois nós | `painel-no-frontend.md` |
| **Publicação padronizada** (repositório público `V3RTECH-DF/v3r-release`) | receita única que monta o pacote do plugin a partir da declaração do produto (`release.config.sh`) e o confere aberto (20 itens: versão, compilado do front, bibliotecas prefixadas, versão embutida da v3r-core, permissões); etapa do robô para o GitHub que confere, envia ao servidor de licenças e confirma o resumo; e aviso de falha que abre issue no repositório do produto com a tag no título | v3r-release 0.2.0 (19/12/2026, `#41`, `#34`); 0.2.1: biblioteca sem namespace prefixada (TCPDF, Parsedown) sem falso positivo, Node atual com cache do npm (v3r-release#2) | V3REvent (prova com o 1.94.1, sem adotar); V3RProp (1.49.1, primeira publicação pela receita; pacote idêntico ao 1.49.0); demais em issues próprias | `v3r-release/docs/contrato.md` §9–10 |

## Ferramentas de prova

Para plugins WordPress que dependem de WooCommerce e WooCommerce Subscriptions, a casa tem uma base de prova automática que passa pela loja como o cliente, no navegador e nos checkouts clássico e de blocos; a base é genérica, e a suíte de cada plugin mora no repositório do próprio plugin.

| Ferramenta | O que resolve | Desde | Quem consome hoje | Detalhe |
| --- | --- | --- | --- | --- |
| **Loja-prova** (`utils/loja-prova`: `rodar`, `estado`, `limpar`) | roda uma rodada por vez no WordPress de desenvolvimento compartilhado; compra, troca de assinatura pelo link real, recusa do checkout e pagamento de renovação acontecem como o cliente faria; e-mails conferidos no Mailpit; o ambiente volta ao início, conferido por checksum de todas as tabelas, inclusive depois de `kill -9` (`limpar`). Divergência é erro, não aviso; cenário que precisa montar o que a loja não produz declara `porPrograma` com o motivo; `--zip` instala temporariamente outra versão do plugin e devolve a original | 06/12/2026 (V3RLicense `#89`) | V3RLicense (`tests/loja/`, 43 cenários, com provas de gancho desligado e de oito defeitos antigos reintroduzidos que fazem o cenário certo cair) | `v3rtech-scripts/tools/loja-prova/README.md` |

## Aplicações Web e Servidor Standalone — V3RLib

Para aplicações web completas, PWAs e serviços de backend fora do WordPress (em infraestrutura própria; aplicação no Lovable só consome depois de migrar), a casa unifica seus componentes canônicos no monorepo **`V3RLib`** (`/mnt/trabalho/Projetos/V3RTECH/V3RLib/Code`, repositório `V3RTECH-DF/V3RLib-Code`).

A biblioteca foi instituída na issue `V3RTECH-DF/v3r-ia-Code#18` (`feat(arquitetura): varredura multi-projeto e biblioteca canonica de componentes reutilizaveis de aplicacoes`) a partir da varredura comparativa dos produtos maduros da casa (`MiwLab`, `RIT360 Financeiro`, `SocialReport`, `V3RCondo` e `V3RCore`), extraindo implementações provadas para eliminar redundâncias e telas soltas sem navegação comum.

### Pacotes e distribuição

| Pacote / Artefato | O que é | Como chega à aplicação |
| --- | --- | --- |
| **`@v3rtech-df/contratos`** | Schemas universais TypeScript/Zod (entidades, sessões, papéis, auditoria, IA, mensagens e LGPD) | Dependência npm versionada (`package.json`) |
| **`@v3rtech-df/brasil`** | Formatação e validação nacional: CPF, CNPJ comum e alfanumérico, moeda BRL sem salto de cursor, fuso por UF, expurgo de linhas de total e remoção de EXIF/GPS | Dependência npm versionada |
| **`@v3rtech-df/tema`** | Tokens de design (Tailwind CSS v4 + variáveis CSS), paleta oficial, modo claro/escuro/auto e garantia automática de contraste WCAG AA | Dependência npm versionada |
| **`@v3rtech-df/ui`** | Componentes visuais canônicos React (Casca, barra superior sem sininho, modais acessíveis, avisos discretos, tela de login, leitor de manual `/manual`, diálogo de feedback e assistente de IA) | Dependência npm versionada |
| **`@v3rtech-df/servidor`** | Utilitários de backend Node.js / Edge / PostgreSQL (guarda de sessão, isolamento RLS, bootstrap de 1º acesso com 2FA TOTP e conector de feedback direto com GitHub) e a governança: cópias cifradas `.enc` sem chave no servidor com ensaio de restauração, aceite de termos (5 anos) e retenção/expurgo LGPD (as telas correspondentes ficam no `@v3rtech-df/ui`) | Dependência npm versionada |
| **`@v3rtech-df/ia`** | Orquestrador agnóstico de provedores de IA (OpenAI, Anthropic, Gemini, Groq), chaves cifradas, cota da casa vs. BYOK do cliente, teste de latência ao vivo e fallback em cascata | Dependência npm versionada |
| **`@v3rtech-df/mensagens`** | Construtor e disparador multi-canal (E-mail HTML responsivo e Telegram) com identidade dinâmica da organização ativa e fallback para a marca do app | Dependência npm versionada |

### Os 12 blocos canônicos

| Bloco Canônico | O que resolve e cobre | Origem de referência | Pacotes |
| --- | --- | --- | --- |
| **1. Casca da aplicação e navegação** | Menu lateral retrátil no computador (`>= 1024px`) e gaveta no celular (`375px`), guarda global de rotas autenticadas por papel sem piscar nem entrar em loop, limpeza automática de rascunhos e telas de detalhe na troca de organização ativa, rodapé institucional abrindo Termos e Privacidade em modal sem perda de contexto de tela. | `MiwLab` + `V3RCondo` + `RIT360 Financeiro` | `@v3rtech-df/ui`, `@v3rtech-df/tema`, `@v3rtech-df/contratos` |
| **2. Topo, avatar e alternância de tema** | Barra superior (`BarraSuperior`) com seletor de organização ativa, busca rápida de telas, atalho para o assistente de IA, leitor de manual, diálogo de feedback, área administrativa/superadmin, menu do avatar (perfil, 2FA, tema claro/escuro/auto e logout), sem sininho de histórico de notificações (conforme padrão oficial da casa). | `MiwLab` + `RIT360 Financeiro` | `@v3rtech-df/ui`, `@v3rtech-df/tema` |
| **3. Tela de login** | Layout institucional em duas colunas, botão Google OAuth condicional, mensagens orientativas de sessão expirada por inatividade ou outro aparelho, preservação do e-mail digitado no celular após recarga, etapa de 2FA TOTP e validação segura no servidor. | `RIT360 Financeiro` (base) + `V3RCondo` + `MiwLab` | `@v3rtech-df/ui`, `@v3rtech-df/servidor`, `@v3rtech-df/contratos` |
| **4. Primeiro acesso e segurança inicial** | Inauguração segura sem variáveis de ambiente ou por credencial provisória de ambiente (`inicializado = false`), bloqueio imediato com troca obrigatória de credencial provisória e pareamento compulsório de 2FA TOTP com chaves de contingência para superadmin (opcional/configurável para usuários comuns). Proíbe senhas fixas em seeds. | `MiwLab` + `V3RCondo` / `Katatu` | `@v3rtech-df/ui`, `@v3rtech-df/servidor`, `@v3rtech-df/contratos` |
| **5. Feedback direto para GitHub Issues** | Modal global de feedback acionável de qualquer tela com captura automática de rota, aparelho, versão e anexos, além de autorização expressa para depoimentos. O conector no servidor abre diretamente a issue no repositório GitHub (`owner/repo`), mantendo fila invisível temporária no banco caso o GitHub oscile (com expurgo imediato pós-sucesso), guarda jurídica de consentimento LGPD para depoimentos e fallback por e-mail para suporte quando fora da nossa infraestrutura (sem fila interna de triagem nem tela administrativa). | `RIT360 Financeiro` + `V3RCondo` + `MiwLab` (diretiva unificada de 06/11/2026) | `@v3rtech-df/ui`, `@v3rtech-df/servidor` |
| **6. Manual do usuário com fonte única** | Estrutura editorial escrita uma única vez na pasta `Manual/` (Markdown com `_config.yml`) que alimenta tanto a publicação estática no GitHub Pages quanto o leitor navegável integrado na rota `/manual` dentro da casca (sem duplicar `.md` dentro de `Code/`), suporte a zoom em imagens (`zoom-imagem.js/css`), busca textual instantânea e vídeos curtos de apoio. | `SocialReport` / `RIT360 Financeiro` + `MiwLab` + `V3RCondo` | `@v3rtech-df/ui` |
| **7. Provedores de IA com fallback** | Cadastro de chaves de API cifradas sem exibição em tela, separação entre franquia da casa e BYOK do cliente, teste de latência ao vivo, ordenação por prioridade com queda automática em cascata caso o provedor principal falhe ou esgote cota, e filtro de bloqueio de dados pessoais sensíveis antes do envio. | `MiwLab` + `RIT360 Financeiro` + `V3RCondo` | `@v3rtech-df/ia`, `@v3rtech-df/ui`, `@v3rtech-df/servidor` |
| **8. Acesso Google OAuth 2.0** | Painel administrativo para cadastro e cifragem de credenciais, cópia em um clique dos URIs de redirecionamento autorizados, botão de teste de conexão sem sair da sessão, e trava de segurança que impede vincular ou aceitar convite com conta Google cujo e-mail divirja do convite. | `MiwLab` + `SocialReport` + `RIT360 Financeiro` | `@v3rtech-df/ui`, `@v3rtech-df/servidor` |
| **9. Mensagens com identidade visual** | Construtor centralizado de e-mails HTML responsivos e mensagens Telegram com aplicação dinâmica de logotipo, nome e cores da organização ativa (com checagem de contraste WCAG AA e fallback automático para a marca da plataforma), pré-visualização ao vivo, modo de ensaio para auditoria antes de disparos em lote e proteção contra links falsos. | `MiwLab` / `SocialReport` + `RIT360 Financeiro` / `V3RCondo` | `@v3rtech-df/mensagens`, `@v3rtech-df/servidor` |
| **10. Governança, cópias cifradas e LGPD** | Rotina de backup com cifragem ponta a ponta sem chaves no servidor (`.enc`), ensaio de restauração em banco temporário isolado antes da validação, retenção programada de dados com modo simulação e aviso prévio, e gestão de termos de uso com bloqueio de tela até novo aceite e registro auditável por 5 anos. | `MiwLab` + `SocialReport` + `V3RCondo` / `RIT360 Financeiro` | `@v3rtech-df/servidor`, `@v3rtech-df/ui` |
| **11. Avisos discretos e confirmações** | Popups flutuantes discretos no canto inferior direito para notificações rápidas ("Salvo", "Copiado"), que pausam ao passar o mouse e não bloqueiam o conteúdo da tela; modais de confirmação acessíveis para ações destrutivas ou irreversíveis com foco seguro inicial no botão cancelar; e textos explicativos visíveis em botões desabilitados. | `SocialReport` + `RIT360 Financeiro` / `V3RCondo` + `MiwLab` | `@v3rtech-df/ui`, `@v3rtech-df/tema` |
| **12. Assistente virtual com IA** | Painel de atendimento acessível pela barra superior que responde dúvidas operacionais estritamente com base no manual oficial (indicando com clareza quando a informação não consta no manual, sem alucinar), consulta dados respeitando o contexto de permissão do usuário logado, zera o contexto na troca de organização e opera em modo seguro com proposta de preenchimento para confirmação humana. | `RIT360 Financeiro` + `V3RCondo` | `@v3rtech-df/ui`, `@v3rtech-df/ia`, `@v3rtech-df/servidor` |

### Os 7 blocos extras

| Bloco Extra | O que resolve e cobre | Origem de referência | Pacotes |
| --- | --- | --- | --- |
| **1. Multi-tenancy e RLS** | Isolamento multi-organização estrito no banco de dados e APIs via Row-Level Security por tenant, confirmação de vínculo no aceite de convite e limpeza reativa completa de estado de tela ao alternar a organização ativa. | `MiwLab` + `RIT360 Financeiro` + `V3RCondo` | `@v3rtech-df/servidor`, `@v3rtech-df/contratos` |
| **2. Pacote Brasil e limpeza EXIF** | Validação e formatação de CPF e CNPJ (incluindo o formato alfanumérico), moeda brasileira BRL sem saltos de cursor na digitação, manipulação de datas imunes a fusos horários, cálculo automático de fuso por UF, expurgo automático de linhas de totais em planilhas e remoção estrita de metadados GPS/EXIF de fotos enviadas antes da persistência. | `V3RCore` + `RIT360 Financeiro` + `V3RCondo` + `MiwLab` | `@v3rtech-df/brasil` |
| **3. Vocabulário adaptável e contraste WCAG** | Adaptação terminológica dinâmica às preferências e convenções de cada cliente com concordância gramatical em português, além de cálculo dinâmico de contraste de luminância (WCAG 2.1 AA, `>= 4.5:1`) para logomarcas, botões e barras sobre fundos claros e escuros. | `MiwLab` | `@v3rtech-df/tema`, `@v3rtech-df/ui` |
| **4. PWA e Push Notifications VAPID** | Suporte completo a instalação móvel/desktop (Service Worker, manifesto, ícones e splash), indicador discreto de nova versão disponível com recarga suave e disparo de notificações push nativas via protocolo VAPID direto da aplicação, sem dependência de serviços externos proprietários (Firebase). | `V3RCondo` + `RIT360 Financeiro` | `@v3rtech-df/ui`, `@v3rtech-df/servidor` |
| **5. Verificação pública de documentos** | Emissão de comprovantes, certidões e relatórios com QR Code e código alfanumérico de validação pública, com rota pública de conferência de autenticidade acessível sem necessidade de login. | `V3RCondo` + `V3RCore` | `@v3rtech-df/ui`, `@v3rtech-df/servidor` |
| **6. Novidades da versão e tour guiado** | Diálogo ilustrado de apresentação das novidades da versão (alimentado automaticamente pela seção correspondente do manual) e passeio guiado passo a passo pelas principais funcionalidades, acionável a qualquer momento pelo menu de perfil. | `RIT360 Financeiro` | `@v3rtech-df/ui` |
| **7. Guarda de edição e anti-SSRF** | Interceptação e diálogo de confirmação para prevenir perda de alterações em formulários ao navegar ou fechar a aba, e proteção robusta no backend contra ataques SSRF na validação e busca de URLs ou webhooks externos. | `SocialReport` + `MiwLab` | `@v3rtech-df/ui`, `@v3rtech-df/servidor` |

### Peças de tela prontas no `@v3rtech-df/ui`

Antes de desenhar uma tabela, um cartão de indicador, um botão ou um campo de formulário num app web, use estas peças. Já vêm com o design system da casa (contraste nos dois modos, alvo de 44 px, foco visível, textos em português). O uso está no `docs/consumo.md` da V3RLib, na seção indicada.

| Peça | O que resolve | Onde ler |
| --- | --- | --- |
| **`TabelaDados`** | Lista em tabela com ordenação pedida ao servidor, paginação por cursor, seleção por linha e em lote (com a `BarraLote`), estados de carregando, vazio e erro, e cartões no celular. | `consumo.md` §3.3 e §29 |
| **Vagas fixas das ações por linha** (`planejarVagas`, `distribuirNasVagas`; automático na `TabelaDados`) | Cada ação à vista tem posição fixa na lista inteira; a que não se aplica deixa o espaço, e as demais não mudam de lugar. A função pura serve a listas próprias do app. | `consumo.md` (seção das ações por linha, V3RLib 0.135.0) |
| **`CartaoIndicador`** | Número de painel com comparação com a referência quando o negócio permite, e frase no lugar do número quando ainda não há dado (DS-CASA-13 e 14). | `consumo.md` §3.3 |
| **Ícone com cor e lista com chip** (`ChipIcone`, `ListaComIcones`, `iconeItem` na `TabelaDados`, `icone` na `ListaReordenavel`, `corAutomaticaDoChip`) | Ícone num quadradinho de cor suave no menu, nos indicadores e nos itens de lista; sem cor informada, a cor é automática e estável pelo item, com opção monocromática. Parte do padrão leve. | `consumo.md` §3.12 (V3RLib 0.134.0) |
| **`Botao`** | Botão geral da casa, com variantes (primário, secundário, perigo, só ícone), hover com contraste garantido e alvo de 44 px. | `consumo.md` §3.5 |
| **Campos do kit** (`Campo`, `CampoTexto`, `CampoSelecao`, `CampoAreaTexto`, `CampoMarcar`, `CampoCor`, `CampoArquivo`, `CampoImagem`, `SeletorVarios`) | Rótulo visível acima, ajuda e erro ligados ao campo, mensagens em português sem a validação nativa do navegador; cor com normalização de hexadecimal; arquivo e imagem com botão e textos da casa; seleção múltipla com busca, etiquetas e árvore. | `consumo.md` §3.4 (seleção múltipla: issue #110) |
| **Ação longa e lote** (`AvisoDeAndamento`, `SecaoEmEspera`, `useAcaoDemorada`, `textoCarregando` no `Botao` e no `ConfirmDialog`, `textoAndamentoLote` e `chaveDeRetomada` na `TabelaDados`) | O botão diz o que está fazendo; passados 30 s a seção avisa a demora e oferece tentar de novo, seguir à mão ou cancelar, sem bloquear a tela; no lote, "7 de 12" com texto do app e retomada do andamento ao voltar à tela. | `consumo.md` §66 e §66.1 (V3RLib 0.131.0) |

### Especificação técnica e arquitetura

A especificação técnica detalhada de cada módulo, contratos TypeScript/Zod, estratégia de monorepo e o plano de entrega em 3 ondas estão documentados em:
- `/mnt/trabalho/Projetos/V3RTECH/V3RLib/Code/docs/ARCHITECTURE.md` — Arquitetura de pacotes, dependências, matriz de reuso e modelo de governança.
- `/mnt/trabalho/Projetos/V3RTECH/V3RLib/Code/docs/PRD.md` — Requisitos de produto, critérios de aceite dos blocos canônicos e ondas de entrega.

## ⚠️ O que este índice revela, e vale saber antes de decidir

**A maior parte tem um consumidor só.** Foi assim que a assinatura, os
documentos e o link temporário nasceram: um produto precisou, a peça subiu, e
ninguém mais foi atrás.

**E a adoção anda atrás das versões.** Em 19/12/2026, quando saíram a
biblioteca 0.28.0 e o pacote de tela 0.9.0, nenhum plugin estava nelas: na
biblioteca, quatro em `^0.26.0`, quatro em `0.27.1` e o V3RLicense sem versão fixa; no pacote de tela, três
na `0.8.0`, quatro na `0.7.2` e dois na `0.7.1` (conferido nos manifestos de
cada plugin). Estão em produção e funcionando — só não alcançam o que veio
depois; cada um tem issue de adoção aberta.

⚠️ **Adoção validada sozinha não prova convivência.** Cinco defeitos desta
camada só apareceram quando o **segundo** plugin adotou — e um deles fazia um
produto **cancelar a entrada de menu do outro**, coisa que nenhuma quantidade
de teste em um plugin só revelaria. Quem adotar deve medir num site com mais de
um plugin da casa instalado.

## Como consumir

A distribuição é **opt-in**: o plugin declara o que precisa, e quem não usa não
carrega peso. A receita de integração — declaração da dependência, prefixação,
empacotamento e verificação — está em `integracao-em-plugin.md`.

⚠️ **Fixe sempre uma versão.** "A principal andou" não é "a versão saiu": o
consumidor alcança o que está publicado em tag, e é isso que faz o build de cada
máquina produzir a mesma coisa.

⚠️ **O pacote de tela se instala pelo `.tgz` do release, não por git** (v0.8.0 em
diante, V3RFront-Code#3): `"@v3rtech/v3r-front": "https://github.com/V3RTECH-DF/V3RFront-Code/releases/download/vX.Y.Z/v3rtech-v3r-front-X.Y.Z.tgz"`
com `allow-remote=root` no `.npmrc`. Por git, o npm recusa a troca de tag
(`EALLOWGIT`) e, no npm 12, instala o pacote sem o `dist`. Procedimento e
contorno para quem ainda está por git: README do pacote, "Instalação".

## Quando construir em vez de consumir

Quando a capacidade **não está nesta página**. E, nesse caso, a pergunta
seguinte é se ela deveria estar: peça que sirva a mais de um produto nasce aqui,
não no plugin.

⚠️ O critério de corte não é "parece genérico". As promoções que deram certo
subiram o que **não toca a identidade de nenhum produto** e cujo erro tem
consequência séria. A que foi recusada — o serviço de link temporário inteiro —
foi recusada porque os dois consumidores discordavam exatamente no ponto que a
abstração teria de fixar. Ver `acesso-por-link-temporario.md` §2 e o ADR-016.
