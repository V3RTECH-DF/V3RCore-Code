# Retomada — V3RCore

> **Antes de usar este arquivo:** use a skill `retomar` para atualizar todos os repositórios do projeto pelo GitHub e releia este arquivo. Sem a skill, atualize por avanço simples, sem apagar nem enviar sobra local; se não conseguir conferir, avise antes de editar.

_Escrito ao encerrar a sessão "V3RCore: Coordenação" de 24 a 25/12/2026._

## Onde você está

A família de peças compartilhadas dos plugins WordPress da casa:
- `Code/` — biblioteca PHP `v3rtech/v3r-core` (repo `V3RTECH-DF/V3RCore-Code`), embutida por Strauss em cada plugin; docs e gestão moram aqui.
- `Front/` — pacote de tela `@v3rtech/v3r-front` (repo público `V3RTECH-DF/V3RFront-Code`).
- `/mnt/trabalho/Projetos/V3RTECH/v3r-release` — receita única de publicação dos plugins (repo público `V3RTECH-DF/v3r-release`).

Commit, push e **publicação de versão** autorizados sem pedir, depois de testes verdes. Esta sessão também foi autorizada (24/12) a publicar e mandar para produção os plugins que coordena (memória `autorizacao-publicar`). O índice `Code/docs/componentes-da-familia.md` é atualizado na mesma entrega de qualquer capacidade nova ou consumidor novo.

Sessões irmãs nesta máquina: **"V3RProp: Coordenação"** e **"V3RLicense: Coordenação"** (mensagem direta).

## Estado atual

- **v3r-core 0.37.0**, **v3r-front 0.12.0**, **v3r-release 0.2.1** — todas publicadas.
- Publicado em 24/12 (pronto e validado por testes): verificação contra robô (0.31.0), reais e telefone (0.32.0), ação em lote e e-mail em HTML (0.33.0), auditoria (0.34.0), PDF com mPDF local e Gotenberg opcional (0.35.0/0.36.0), correção de segurança do PDF (0.36.1), capa sem cabeçalho/rodapé, imagem corrompida em branco e vocabulário de recusa do V3RSigner (0.37.0). Front: CEP, robô, reais/telefone, aviso ao sair sem salvar.
- **PDF em produção:** Solidário 2.30.2, V3REvent 1.95.1 e Premiado 2.34.1 com a 0.36.1; V3RProp 1.63.0 com a 0.37.0 (nove sites, V3RProp#155; 74 PDFs iguais antes e depois). Os outros três sobem para a 0.37.0 quando tiverem versão própria.
- **Pronto e sem uso:** lote, auditoria e e-mail em HTML — cada plugin precisa declarar suas ações de prova.
- **Receita única de publicação (#14): 4 de 9.** V3RProp (desde 1.49.1), e hoje Solidário, V3REvent e Premiado. Nos três de hoje: pacote da última versão remontado igual ao publicado, ensaio na esteira do GitHub aprovado, aviso de falha provado. **A primeira publicação real de cada um sai na próxima versão** — conferir que passa. Faltam V3RLGPD, V3RHelp, GE Associados, V3RAnalytics e V3RLicense.

## O que a última sessão fez

- Fechou #58, #74, #31, #66 e #68 na biblioteca; publicou a 0.37.0.
- Adotou a receita única nos três plugins de PDF (issues RIT360-Solidario-Code#85, V3REvent-Code#209, RIT360-Premiado-Code#222 fechadas) e registrou o andamento na #14.
- Abriu V3RTECH-DF/v3r-release#3 (pacote sem `vendor/` e cópia com exclusões; exemplos de `examples/reais/` desatualizados).
- Apagou as 13 ramificações antigas da biblioteca (todas já contidas na `main`), local e no GitHub.
- Atualizou o mapa de implementação até a 0.37.0.
- Registrou o V3RProp 1.63.0 com a 0.37.0 em produção no índice, no mapa e aqui.
- Conferiu a correção do campo de reais da V3RLib 0.197.0 (issue 554 da V3RLib-Code): o nosso front 0.12.0 já não tinha o defeito (conta os dígitos pela direita). Falta só atualizar o comentário em `Front/src/brasil.ts`, que ainda diz "corrigir também na origem" — na próxima mudança do front, sem versão só para isso.

## Decisões, com o motivo

- **#66 fechada por decisão do Bruno** com cobertura parcial: Defender, Sucuri, AIOS, Solid e WPScan não apagam a pasta de reserva (AIOS só lista); Wordfence, MalCare e Jetpack não conferidos porque exigem conta.
- **V3RProp não adotou a capa sem faixas (`withoutBandsOnFirstPage()`):** apagaria também as faixas próprias da capa dele. A conferência prévia de imagem corrompida que ele fazia saiu: a biblioteca trata.
- **Solidário com contorno na receita** (`bin/release-deps/montar.sh` chamado como "front"): a receita não monta pacote sem `vendor/`; quando a v3r-release#3 sair, volta ao caminho padrão.
- **Adoção da receita sem subir versão do plugin:** só muda a ferramenta de publicação; a primeira tag real vem com a próxima mudança de produto.

## Premissas que caíram

- **"V3RProp em produção sem a correção da 0.36.1 está exposto":** o próprio plugin já barrava o caso (buscador que não abre arquivo e lista de atributos). Sobra só a remoção de marca em passada única, contornável por aninhamento — avisado à sessão dele, está na V3RProp#155.

## Issues pendentes, por prioridade

| # | Descrição curta | Por que está nesta posição |
|---|---|---|
| 14 | Publicação padronizada: faltam V3RLGPD, V3RHelp, GE Associados, V3RAnalytics e V3RLicense | é o que mais reduz o risco de pacote quebrado nos sites dos clientes |
| v3r-release#3 | Receita montar pacote sem `vendor/` e aceitar exclusões; atualizar exemplos | tira o contorno do Solidário |
| 62 | Chave do cofre do certificado sem wp-config e sem banco | decidido manter; aguarda segundo consumidor |
| 37 | Atributos comuns de bloco | candidata sem segundo consumidor |

Fora de issue da biblioteca: veraPDF não rodado; `serif` sem aspas cai na DejaVu Serif Condensed; leitor de SVG da mPDF não auditado; V3REvent#211, #212 e #213 (anteriores à migração). Documentação dos três plugins (`projeto/CLAUDE.md`, `AGENTS.md`, `projeto/bin/README.md`) ainda descreve o `build-zip` antigo.

O que mais pesou: o que protege o site do cliente vem antes das candidatas.

## Ambiente

_Conferido ao encerrar, em 25/12/2026 01:56._

- **Limpo nesta sessão:** nada pelo script. As 13 ramificações antigas já tinham sido apagadas a pedido do Bruno.
- **Ficou ligado ou intacto, e por quê:**
  - branch Code:main — versão principal
  - branch Front:main — versão principal
  - container dev-wp-cron — ambiente de desenvolvimento contínuo (nunca é tocado)
  - container dev-wp — ambiente de desenvolvimento contínuo (nunca é tocado)
  - container dev-wp-db — ambiente de desenvolvimento contínuo (nunca é tocado)
  - container dev-wp-mailpit — ambiente de desenvolvimento contínuo (nunca é tocado)
- **Plugins tocados:** Solidário, Premiado e V3REvent limpos e em dia com o GitHub; branches e tags de ensaio apagadas. O V3REvent tem uma branch local `wip/stash-code-0` que não é desta sessão — não tocada.
- **Agentes e subsessões:** nenhum agente desta sessão em andamento. "V3RProp: Coordenação" e "V3RLicense: Coordenação" são de outras frentes, não tocadas.

O WordPress local fica em http://localhost:3080, com o Mailpit em :3081 e a linha de comando em `/mnt/trabalho/Docker/Wordpress/wp.sh`.

## Próximo passo

Adotar a receita única no próximo produto da #14 (sugestão: V3RLGPD, que já publicou sem changelog pela porta sem guarda), pela prova padrão: `release.config.sh` + guardas próprias; remontar a última versão publicada e comparar; ensaio `dry-run` por workflow temporário em `ensaio/release-dry-run`; aviso de falha com tag `v0.0.0-ensaio-aviso` (apagar tag e branch, fechar a issue aberta pela esteira).

## Comandos úteis

- `fila-testes --nome v3rcore -- composer check` (em `Code/`): lint, análise, testes PHP e JS.
- `Code/bin/suite-completa.sh /mnt/trabalho/Projetos/V3RTECH/V3RCore/Code`: suíte completa, inclusive o Front.
- Publicar a biblioteca: `Code/bin/bump-version.sh <v>`, CHANGELOG e índice, commit, `git tag -a vX -m vX`, depois `source Code/bin/config.sh; git -c credential.helper='!gh auth git-credential' push origin main vX`.
- Publicar o pacote de tela (`Front/`): `npm version <v> --no-git-tag-version --ignore-scripts`, CHANGELOG, commit, tag anotada e `./sync-all.sh -f --yes`.
- Receita única num plugin: `/mnt/trabalho/Projetos/V3RTECH/v3r-release/bin/build-package.sh --tag vX <repo>` e `bin/verify-package.sh --all --expected-version X <zip> <release.config.sh>`.
- Push manual: `source Code/bin/config.sh; git -c credential.helper='!gh auth git-credential' push`.
