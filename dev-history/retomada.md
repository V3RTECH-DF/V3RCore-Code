# Retomada — V3RCore

> **Antes de usar este arquivo:** use a skill `retomar` para atualizar todos os repositórios do projeto pelo GitHub e releia este arquivo. Sem a skill, atualize por avanço simples, sem apagar nem enviar sobra local; se não conseguir conferir, avise antes de editar.

_Escrito ao encerrar a sessão de 19/12/2026 (máquina Baird)._

## Onde você está

A família de peças compartilhadas dos plugins WordPress da casa:
- `Code/` — biblioteca PHP `v3rtech/v3r-core` (repo `V3RTECH-DF/V3RCore-Code`), embutida por Strauss em cada plugin; docs e gestão moram aqui.
- `Front/` — pacote de tela `@v3rtech/v3r-front` (repo público `V3RTECH-DF/V3RFront-Code`).
- `/mnt/trabalho/Projetos/V3RTECH/v3r-release` — receita única de publicação dos plugins (repo público `V3RTECH-DF/v3r-release`).

Commit, push e **publicação de versão** autorizados sem pedir, depois de testes verdes (decisão do Bruno, 19/12). Isso não inclui deploy em site de produção. O índice `Code/docs/componentes-da-familia.md` é atualizado na mesma entrega de qualquer capacidade nova.

## Estado atual

Publicadas em 19/12/2026, todas com testes verdes e a suíte completa verde:
- **v3r-core 0.28.0**: lista de chaves de licença (principal + reserva), ambiente de teste na tela de licença, versão instalada no `/validate`, atualização automática ligada uma vez, assinatura com troca de modo mantendo o código, endereços antigos sem 403, matriz de papéis vazia respeitada, aviso de tela repetida.
- **v3r-front 0.9.0**: `buildRestUrl`, subcaminho `/pure`, `cascadeFix` por entrada, fonte Exo 2 como arquivo (o build com `base: '/'` falha de propósito).
- **v3r-core 0.29.0** (mesmo dia, depois): `attachSourceReference()` para migrar vínculo de assinatura antigo (#64, pedido do V3RProp#119).
- **v3r-core 0.30.0**: chaves de produção do servidor de licenças (principal + reserva) em `ServerKeys::PRODUCTION` (#65). V3RHelp, V3RProp e V3RMural ainda embutem a chave perdida em 21/10 e dependem da linha do wp-config até adotarem. A troca de assinatura no servidor (V3RLicense#71) só depois que os plugins publicarem com a 0.30.0.
- **Pacote de tela por `.tgz` do release** (V3RFront-Code#3): instalar por https com `allow-remote=root`; por git o npm recusa troca de tag e, no npm 12, instala sem o `dist`. A publicação (`sync-all.sh -f`) anexa o `.tgz` sozinha quando o HEAD é a tag.
- **v3r-release 0.2.0**: receita de empacotar + conferência, etapa do robô para o GitHub, aviso de falha por issue. É a primeira versão etiquetada. **0.2.1**: item 10 aceita biblioteca sem namespace prefixada por `classmap_prefix` (v3r-release#2), setup-node v6 com cache opcional. Publicar a v3r-release: o modelo da casa não sobe o arquivo VERSION (sem tipo texto puro); escrever VERSION, exemplo e changelog à mão e usar `projeto/bin/publicar.sh --sem-subir-versao`.

Pronto e **validado ao vivo** no WordPress local: #50 (endereços antigos), #59 (atualização automática), #49 (página pública na cor da marca).
Pronto e **não validado**: o envio real ao servidor de licenças pela ação da v3r-release, que só rodou em ensaio. A primeira publicação real de cada produto precisa ser acompanhada.
**Nenhum produto adotou ainda** as três versões: cada um tem issue de adoção aberta.

## O que a última sessão fez

Executou o plano da rodada de dezembro (V3RCore-Code#63, fechada), com 18 issues da biblioteca e 2 do pacote fechadas. Montou do zero o WordPress local da Baird com 7 plugins e 3 usuários de teste. Abriu issues de adoção nos produtos:
- **0.28.0 + 0.9.0:** V3RProp#116, V3RLGPD#130, V3RHelp#130, V3REvent#208, GEAssociados#211, RIT360-Premiado#221, RIT360-Solidario#84, V3RAnalytics#14, V3RLicense#107, V3RMural#10.
- **Receita de publicação:** V3REvent#209, V3RLGPD#131, V3RHelp#131, V3RProp#117, GEAssociados#212, RIT360-Premiado#222, RIT360-Solidario#85, V3RAnalytics#15, V3RLicense#108.

Criou a suíte completa da casa (`Code/bin/suite-completa.sh`) e o mapa (`Code/docs/mapa-implementacao.html`). A sessão do V3RProp no outro computador já começou a adoção e devolveu a #62 e a #64.

## Decisões, com o motivo

- **Chave do wp-config soma-se à lista** de chaves de licença, em vez de substituí-la. Uma chave antiga num wp-config não deve cortar a chave reserva.
- **Build do pacote de tela com `base: '/'` falha, não só avisa.** Um aviso de build passa despercebido, e a fonte trocaria em silêncio no site.
- **Assinatura que falha depois de impressa troca o modo do mesmo código** para "sem certificado", com histórico. Decisão do Bruno: o código já impresso no PDF continua encontrado.
- **v3r-release envia ao servidor de licenças antes de criar o release do GitHub.** Assim "último release = última tag" significa que a esteira inteira passou.
- **#16 (PDF) segue adiada** por decisão do Bruno: metade do catálogo já existe.
- **Chave do cofre do certificado no banco (V3RProp):** aceita pelo Bruno depois do contraponto e registrada na ADR-015. Uma cópia do banco decifra a senha do A1.

## Premissas que caíram

- **"A v3r-release tinha a 0.1.0 publicada":** nunca houve tag. Nenhum produto conseguia apontar para ela até a 0.2.0.
- **"Os arquivos de configuração montados no dev-wp existiam":** eram pastas vazias criadas pelo Docker, e por isso o e-mail não chegava. Foram recriados em `/mnt/trabalho/Docker/common_config_files/`.
- **`git push` direto funciona:** não funciona sem credencial. Use `sync-all.sh`, ou `source Code/bin/config.sh` mais `git -c credential.helper='!gh auth git-credential' push`.

## Issues pendentes, por prioridade

| # | Descrição curta | Por que está nesta posição |
|---|---|---|
| 14 | Publicação padronizada nos plugins | fecha quando os 9 produtos adotarem a v3r-release; é o que mais reduz o risco de pacote quebrado chegar a cliente |
| 58 | V3REvent e GE publicarem com a biblioteca ≥ 0.27.1 | depende dos produtos (V3REvent#206, GEAssociados#209) |
| 62 | Fonte de chave do cofre que dispense o wp-config sem ficar no banco | Bruno decidiu manter como está (19/12); candidata só se um segundo produto precisar |
| 37 | Atributos comuns de bloco (título, descrição, nível, classe) | candidata sem segundo consumidor (procurado em 19/12) |
| 31 | Vocabulário de recusa do V3RSigner | candidata sem segundo consumidor (só o Flow fala com o serviço) |
| 16 | Catálogo de PDF | adiada por decisão do Bruno |

O que mais pesou: o que protege o cliente final (publicação) vem antes das candidatas.

## Ambiente

- **Limpo nesta sessão:** as 5 worktrees e as branches locais dos agentes (todas já integradas e no GitHub), mais 1 pasta temporária. As branches `rodada-dez/*` continuam no GitHub, já integradas.
- **Ficou ligado, de propósito:** os containers do WordPress de desenvolvimento (`dev-wp`, `dev-wp-db`, `dev-wp-cron`, `dev-wp-mailpit`), em http://localhost:3080 com o Mailpit em http://localhost:3081. O banco foi atualizado para o WordPress 7.2. Os 7 plugins estão instalados pelos pacotes publicados, com os usuários `dev-claude` (administrador), `claude-operador` (customer) e `claude-assinante` (subscriber). Linha de comando do WordPress: `/mnt/trabalho/Docker/Wordpress/wp.sh`.
- **Agentes e subsessões:** todos terminados.

## Próximo passo

Acompanhar a adoção pelo V3RProp (V3RProp#116 e #117), que já começou no outro computador. Ele já está na 1.47.0 (0.28.0); falta subir para a 0.29.0, migrar as opções antigas e trocar o pacote de tela para o `.tgz` (V3RProp#119).

## Comandos úteis

- `fila-testes --nome v3rcore -- composer check` (em `Code/`): lint, análise, testes PHP e JS.
- `Code/bin/suite-completa.sh /mnt/trabalho/Projetos/V3RTECH/V3RCore/Code`: suíte completa, com os 7 pedaços, incluindo o Front.
- `Code/bin/bump-version.sh <versão>`, depois commit, tag anotada e `./sync-all.sh -c --yes` e `./sync-all.sh -t --yes`: publicar a biblioteca.
- No `Front/`: `npm version <v> --no-git-tag-version --ignore-scripts`, depois CHANGELOG, commit, tag anotada e `./sync-all.sh -f --yes`. Para o `npm ci` nesta máquina: `npm ci --ignore-scripts && npm install --no-save --ignore-scripts @rolldown/binding-linux-x64-gnu@1.2.7`.
- `projeto/bin/publicar.sh --sem-subir-versao` (no v3r-release): publicar depois de subir `VERSION`, as declarações de exemplo e o changelog.
- `Code/bin/medir-acesso.sh <produto> <pasta>`: sonda de acesso por perfil no WordPress local.
