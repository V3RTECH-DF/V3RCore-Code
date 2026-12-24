# Retomada — V3RCore

> **Antes de usar este arquivo:** use a skill `retomar` para atualizar todos os repositórios do projeto pelo GitHub e releia este arquivo. Sem a skill, atualize por avanço simples, sem apagar nem enviar sobra local; se não conseguir conferir, avise antes de editar.

_Escrito ao encerrar a sessão de 19/12/2026 (máquina Baird)._

## Onde você está

A família de peças compartilhadas dos plugins WordPress da casa:
- `Code/` — biblioteca PHP `v3rtech/v3r-core` (repo `V3RTECH-DF/V3RCore-Code`), embutida por Strauss em cada plugin; docs e gestão moram aqui.
- `Front/` — pacote de tela `@v3rtech/v3r-front` (repo público `V3RTECH-DF/V3RFront-Code`).
- `/mnt/trabalho/Projetos/V3RTECH/v3r-release` — receita única de publicação dos plugins (repo público `V3RTECH-DF/v3r-release`).

Commit, push e **publicação de versão** autorizados sem pedir, depois de testes verdes (decisão do Bruno, 19/12). Isso não inclui deploy em site de produção. O índice `Code/docs/componentes-da-familia.md` é atualizado na mesma entrega de qualquer capacidade nova ou consumidor novo.

A sessão do V3RLicense nesta máquina se chama **"V3RLicense: Coordenação"** e recebe mensagem direta (SendMessage). O V3RProp roda em outro computador: para ele, o Bruno copia um prompt.

## Estado atual

> **Atualização de 24/12/2026, fim do dia.** Esta é a fotografia corrente e prevalece sobre o texto abaixo.
> - **v3r-core 0.36.0** foi publicada; em 24/12 saíram da 0.30.1 até a 0.36.0:
>   - 0.30.1: chaves de licença corrigidas;
>   - 0.31.0: verificação contra robô;
>   - 0.32.0: telefone e valor em reais;
>   - 0.33.0: ação em lote e notificação em HTML;
>   - 0.34.0: registro de auditoria (IP só em ação de prova, anulado em 180 dias);
>   - 0.35.0 e 0.36.0: PDF da família (ADR-019), com mPDF local e Gotenberg opcional.
> - **v3r-front 0.12.0** foi publicada: CEP (0.10.0), verificação contra robô (0.11.0) e campos de reais e telefone com aviso ao sair (0.12.0).
> - **v3r-core 0.36.1** (segurança, #75: texto de terceiro com `@import` ou dentro de atributo fazia a mPDF ler arquivo do servidor). **PDF em produção, na 0.36.1:** Solidário 2.30.2, V3REvent 1.95.1 e Premiado 2.34.1, enviados ao site v3rtech pelo `deploy.sh` de cada plugin. Os pacotes ficaram entre 4 e 7 MB.
> - **Na fila:** o V3RProp, com a 1.58.0 já na 0.30.1 e o CEP, migra o contrato para a fachada de PDF (V3RProp#65 e #101). O GE Associados fica de fora, porque desenha por coordenada.
> - **Decisões do Bruno em 24/12:** PDF com motor local e Gotenberg opcional, começando pelo Solidário; auditoria com IP só como prova, por 180 dias, sem edição; folha A4 no Gotenberg do Premiado. Autorizou esta sessão a publicar e enviar para produção os plugins que coordena (memória `autorizacao-publicar`).
> - **Pendentes:**
>   - veraPDF;
>   - `serif` sem aspas cai na DejaVu Serif Condensed;
>   - V3REvent#211, #212 e #213 (lote, moldura do certificado, credencial com nome longo), anteriores à migração;
>   - a adoção da auditoria e do lote pelos plugins, que depende de cada um declarar suas ações de prova.

Versões correntes, todas publicadas em 19/12/2026 com testes verdes:
- **v3r-core 0.30.0**: inclui a 0.28.0 (lista de chaves de licença, ambiente de teste, versão no `/validate`, atualização automática ligada uma vez, troca de modo da assinatura mantendo o código, entre outras) e a 0.29.0 (`attachSourceReference`, #64). A 0.30.0 traz `ServerKeys::PRODUCTION`, a principal (kid `77cc7a4ead7c92d5`) e a reserva (kid `7cd5a7f7f5ae5306`), para os plugins não copiarem chave (#65).
- **v3r-front 0.9.1**: `buildRestUrl` aceita consulta escrita no caminho, nos dois tipos de link permanente (V3RFront-Code#4), e o `.tgz` do release sai sem o script `prepare`. A 0.9.0 tinha trazido o subcaminho `/pure`, o `cascadeFix` por entrada e a fonte Exo 2 como arquivo. Instalação só pelo `.tgz` do release, com `allow-remote=root` (V3RFront-Code#3).
- **v3r-release 0.2.1**: o item 10 aceita biblioteca sem namespace prefixada por `classmap_prefix` (TCPDF, Parsedown; v3r-release#2), e a action usa `setup-node@v6`, com a entrada `node-cache-dependency-path`.

Adoção:
- **V3RProp**: core 0.30.0 em produção (1.49.0). Publica pela receita única desde a 1.49.1, com pacote equivalente ao anterior. Front 0.9.1 adotado e validado ao vivo, sai no próximo bloco (V3RProp#124).
- **V3RLicense**: front 0.9.1 publicado na v0.54.0, em produção desde 19/12 16:02 (V3RLicense#114, fechada).
- **Demais** (V3RLGPD, V3RHelp, V3REvent, GE Associados, Premiado, Solidário, V3RAnalytics e V3RMural): issue "Adotar v3r-core 0.30.0 e v3r-front 0.9.1" aberta e atualizada. Receita de publicação: 8 issues abertas.
- ⚠️ **Corrigido em 24/12:** a v3r-core 0.30.0 saiu com as chaves invertidas. A chave perdida em 21/10 é a 77cc… (`D8TBa8…`), e a que o servidor assina é a 1071… (`90nn9x…`). A 0.30.1 corrige. O V3RHelp e o V3RMural, que embutem a 1071…, estavam certos. O V3RProp 1.49.0, na 0.30.0, só valida onde o wp-config tem a linha da chave: precisa republicar na 0.30.1.

O índice já lista o V3RLicense na 0.9.1; o V3RProp entra quando a versão dele sair.

## O que a última sessão fez

Fechou o plano de dezembro (V3RCore-Code#63) e, a pedido do Bruno, também:
- a #64 (0.29.0) e a #65 (0.30.0);
- a V3RFront-Code#3 (`.tgz` no release) e a #4 (0.9.1);
- a v3r-release#2 (0.2.1), que destravou a primeira publicação do V3RProp pela receita.

Abriu a #66 (pasta de reserva × plugins de segurança) e registrou a decisão da #62. Apagou as branches `rodada-dez/*` do GitHub, já integradas.

## Decisões, com o motivo

- **Chave do cofre do certificado fica no banco (#62):** decisão do Bruno, depois do contraponto. Arquivo de chave fora do banco foi recusado porque plugins de segurança (Wordfence, Defender…) conferem os arquivos do WordPress e alertam ou apagam arquivo extra. **Não proponha solução que grave arquivo persistente na instalação.** Registrado na ADR-015.
- **Chaves de licença na biblioteca, não em cada plugin (#65):** a cópia por plugin deixou três com a chave perdida.
- **A chave do wp-config soma-se à lista**, nunca a substitui, para não cortar a reserva.
- **`buildRestUrl` separa a consulta do caminho em vez de recusar:** a recusa só disparava com link permanente simples, ou seja, no site do cliente, nunca no desenvolvimento. A raiz com mais de um `?` continua recusada.
- **Os `.tgz` antigos (0.8.0 e 0.9.0) não são trocados:** mudaria o `integrity` já gravado nos locks dos consumidores.
- **v3r-release, item 10, classe global:** conta só o literal que é o nome da classe (`'Nome'`, `'\Nome'`, `'Nome::x'`), e as árvores de todas as bibliotecas declaradas ficam de fora. Para classe com namespace, nada mudou.
- **#16 (PDF) segue adiada** por decisão do Bruno. A técnica de cabeçalho com logotipos do V3RProp ficou registrada lá como candidata.

## Premissas que caíram

- **"O erro alto no desenvolvimento protege":** no `buildRestUrl`, o erro só disparava com link permanente simples, que o desenvolvedor não usa.
- **"O bump-version da casa sobe qualquer projeto":** ele não tem tipo texto puro. Na v3r-release, o VERSION é escrito à mão.
- **"A chave 1071… é a perdida":** era o contrário (V3RLicense-Code#68). O erro foi para a 0.30.0 e o teste confirmou o erro, porque quem escreveu a verificação escreveu também o teste. Corrigido na 0.30.1.

## Issues pendentes, por prioridade

| # | Descrição curta | Por que está nesta posição |
|---|---|---|
| 58 | V3REvent e GE publicarem com a biblioteca ≥ 0.27.1 (limitador de tentativas não bloqueia sem cache) | protege o cliente final; depende dos dois produtos |
| 14 | Publicação padronizada nos plugins | V3RProp já publica pela receita; faltam 8; é o que mais reduz o risco de pacote quebrado |
| 66 | Conferir a pasta de reserva da assinatura com Wordfence, Defender e outros | dá para fazer aqui: instalar os plugins no dev-wp; o V3RProp não viu aviso em produção |
| 62 | Fonte de chave do cofre sem wp-config e sem banco | decidido manter; aberta só se outro produto precisar |
| 37 | Atributos comuns de bloco | candidata sem segundo consumidor |
| 31 | Vocabulário de recusa do V3RSigner | candidata sem segundo consumidor |
| 16 | Catálogo de PDF | adiada por decisão do Bruno |

O que mais pesou: o que protege o cliente final vem antes das candidatas.

## Ambiente

_Conferido ao encerrar, em 19/12/2026 15:44._

- **Limpo nesta sessão:** nada (as worktrees já tinham saído antes)
- **Ficou ligado ou intacto, e por quê:**
  - branch Code:main — versão principal
  - branch Front:main — versão principal
  - container dev-wp-cron — ambiente de desenvolvimento contínuo (nunca é tocado)
  - container dev-wp — ambiente de desenvolvimento contínuo (nunca é tocado)
  - container dev-wp-db — ambiente de desenvolvimento contínuo (nunca é tocado)
  - container dev-wp-mailpit — ambiente de desenvolvimento contínuo (nunca é tocado)
- **Agentes e subsessões:** nenhum em andamento. A sessão "V3RLicense: Coordenação" é de outra frente e não foi tocada.

O WordPress local fica em http://localhost:3080, com o Mailpit em :3081 e a linha de comando em `/mnt/trabalho/Docker/Wordpress/wp.sh`. Os usuários são `dev-claude` (administrador), `claude-operador` e `claude-assinante`.

## Próximo passo

Quando chegar o retorno de um produto: registre na issue de adoção e, publicada a versão dele, atualize a coluna "quem consome" do índice. Sem retorno, faça a #66 no WordPress local.

## Comandos úteis

- `fila-testes --nome v3rcore -- composer check` (em `Code/`): lint, análise, testes PHP e JS.
- `Code/bin/suite-completa.sh /mnt/trabalho/Projetos/V3RTECH/V3RCore/Code`: suíte completa (motor central da casa, sem cópia aqui), com os 7 pedaços, incluindo o Front. A rodada verde se apaga sozinha; `SUITE_DESCARTAR_VERDE=0` guarda o log e a contagem (869 testes em 22/12). Mudança no Front invalida a rodada, na retomada e na publicação; provado com arquivo solto, falta conferir com commit novo na próxima mudança real de lá.
- Publicar a biblioteca: `Code/bin/bump-version.sh <v>`, depois commit, `git tag -a vX`, `./sync-all.sh -c --yes` e `./sync-all.sh -t --yes`.
- Publicar o pacote de tela (`Front/`): `npm version <v> --no-git-tag-version --ignore-scripts`, depois CHANGELOG, commit, tag anotada e `./sync-all.sh -f --yes`, que anexa o `.tgz` sem `prepare`. Para o `npm ci` nesta máquina: `npm ci --ignore-scripts && npm install --no-save --ignore-scripts @rolldown/binding-linux-x64-gnu@1.2.7`.
- Publicar a v3r-release: escrever VERSION, `examples/release.config.sh` e a entrada do changelog, commitar e rodar `GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=credential.helper GIT_CONFIG_VALUE_0='!gh auth git-credential' projeto/bin/publicar.sh --sem-subir-versao`. Suíte: `tests/run-tests.sh`.
- Push manual: `source Code/bin/config.sh; git -c credential.helper='!gh auth git-credential' push`.
