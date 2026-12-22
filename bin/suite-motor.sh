#!/usr/bin/env bash
# ==============================================================================
# Script: suite-motor.sh
# Versão: 1.12.1
# Data: 2026-12-21
# Objetivo: Motor genérico de suíte em pedaços, com pausa e retomada
#           (v3rtech-scripts#161). Carregado com `source` pelo suite-completa.sh
#           do projeto, que define só a LISTA de pedaços.
# Origem: implementação de referência do Katatu (V3RTECH-DF/Katatu#410,
#         projeto/bin/suite-motor.sh em 71e119d6), validada na suíte completa
#         da 1.25.0. Generalizado: pasta temporária e nome na fila por projeto;
#         log dentro da árvore recusado (sujaria a árvore e impediria retomar).
# Autor: V3RTECH Tecnologia, Consultoria e Inovação
# Website: https://v3rtech.com.br/
# ==============================================================================
# Cópia IDÊNTICA em cada projeto: não se edita no projeto. Correção aqui, no
# modelo (v3rtech-scripts/resources/projeto-modelo/bin-modelo/), e se propaga.
#
# GUIA de adoção, atualização, uso, parâmetros e problemas comuns:
#   v3rtech-scripts/resources/projeto-modelo/GUIA-SUITE.md
# Este cabeçalho guarda o detalhe técnico e o porquê de cada regra.
#
# Uso no suite-completa.sh do projeto:
#   source "$(dirname "${BASH_SOURCE[0]}")/suite-motor.sh"
#   motor_args "$@"     # --pausar, --retomar/RETOMAR=1, <pasta> [log]; faz cd na pasta; define PASTA, LOG, RETOMAR
#   ...verificações e ambiente do projeto...
#   motor_iniciar       # estado, retomada, marcador; zera ou acrescenta ao log
#   [VAR=valor ...] pedaco <nome> <perfil-da-fila> <comando...>
#   fatias_paralelas <prefixo> <n> <paralelismo> <funcao>
#       <funcao> i n roda a fatia i de n (chama na_fila <perfil> <comando...> por
#       dentro, podendo exportar variáveis por fatia; $MOTOR_TMP é pasta própria).
#   testes_alterados <nome> <perfil> <padrão> <comando...>
#       só na retomada que aproveitou etapas por diff só em testes (abaixo): roda
#       <comando> seguido dos arquivos de teste alterados que casam com <padrão>.
#   aceites_afetados <nome> <perfil> <comando...>    (só na faixa 2) comando + testes do
#       SUITE_MAPA_ACEITE; código fora desse mapa (ou mapa vazio): comando sem arquivos (todos)
#   testes_afetados <nome> <perfil> <comando...>     (só na faixa 2) o comando escolhe os testes.
#       Evite vitest --changed (troca de versão no package.json vale como "tudo mudou") e
#       vitest related (ajudante que importa o app inteiro puxa quase todos): use o mapa.
#   e2e_afetados <nome> <perfil> <comando...>        (só na faixa 2) comando + specs do mapa
#   fluxos_criticos <perfil> <comando...>            (só na faixa 2) E2E curto, nunca aproveitado
#   pedaco_por_arquivo <nome> <perfil> <padrões> <comando...>
#       pedaço com retomada por arquivo (abaixo); <padrões>: os arquivos de teste dele
#   motor_finalizar     # junta o .resumo, diz a rodada (completa/parcial), sai 1 se algo falhou
#
# Paralelismo por pedaço: sem prefixo, a fila decide (entrega FILA_TESTES_PROCESSOS
# conforme o perfil e a máquina). Para forçar, prefixe o pedaço:
#   FILA_TESTES_PROCESSOS=1 pedaco tempo banco pnpm test:tempo    # sempre em série
# `processos [padrão]` dá o número a usar como paralelismo das fatias.
#
# Perfis da fila: unitario, banco, navegador, banco-navegador (teste de banco que abre navegador) e
# pesado (tipos, lint e build; v3r-ia#128, motor 1.12.1). Etapa pesado não é de teste: não se
# conta. fila-testes antiga, sem o perfil: a etapa sai vermelha com "FILA ANTIGA: ...".
#
# Variáveis: FILA_POR_ETAPA=1 liga a fila (fila-testes --nome $FILA_NOME --perfil
# <perfil> por pedaço); FILA_NOME (nome do projeto na fila e nas pastas suite-<nome>; padrão: o
# FILA_NOME= de bin/config.sh ao lado do suite-completa.sh, senão a pasta do repositório principal,
# mesmo numa worktree, e, quando ela se chama Code, a pasta acima dela: o container do projeto);
# FILA_TESTES_PROCESSOS; FILA_MAX; SUITE_TMP (temporários da rodada; padrão ${TMPDIR:-/tmp}/suite-<nome>);
# SUITE_ESTADO (pasta do log padrão, que guarda o estado da retomada; padrão
# ${XDG_STATE_HOME:-$HOME/.local/state}/suite-<nome>, fora do /tmp: um reinício
# ou falta de luz apaga o /tmp e o --retomar recomeçaria do zero, v3rtech-scripts#173).
# Log em /tmp, /dev/shm, /run (SUITE_DIRS_VOLATEIS) ou em tmpfs/ramfs: o motor avisa no início.
# A pasta da rodada só existe enquanto há retomada pendente (v3r-ia#118): o log padrão
# fica numa pasta própria (SUITE_ESTADO/rodada-<data>-XXXX/). A rodada da versão (completa
# ou parcial) verde fica GUARDADA: é a prova que o --conferir-publicacao confere
# (v3rtech-scripts#195, motor 1.11.2; antes a completa verde era apagada e o publicador
# a recusava). O script de publicação do projeto a apaga depois de publicar, com
# `--descartar <log>`, que também descarta uma rodada vermelha. A checagem e a prova de
# migração verdes, que não valem para publicar, são apagadas no fim. SUITE_DESCARTAR_VERDE=1
# apaga também a completa verde (quem não publica pelo motor); log passado à mão: só os
# arquivos da rodada (o log e os <log>.*), nunca a pasta. SUITE_MANTER_VERDE=1 guarda tudo.
#
# Arquivos: <log>.estado (uma linha "nome código commit" por pedaço CONCLUÍDO),
# <log>.pausar (marcador), <log>.resumo ("nome: código"), <log>.tempos,
# <log>.medidas, <log>.lentos e <log>.arquivos/ (1.5.0, abaixo), <log>.testes e
# <log>.fora-do-mapa (1.12.0, abaixo),
# <log>.rodada (uma linha: "completa", "completa (correção só em testes)" ou "parcial ...").
#
# Pausa: `<script> --pausar <log>` cria o marcador, conferido antes de cada pedaço
# e de cada fatia; o pedaço em curso termina e a suíte sai com 3 ("pausada;
# retome com ..."). Matar a suíte ou faltar luz também vale como pausa: só entra
# no estado o que terminou, e o pedaço interrompido roda de novo.
# Retomada: pula o pedaço que deu 0 no mesmo commit (git rev-parse HEAD) com a
# árvore limpa; commit diferente, árvore suja ou sem estado recomeça do zero, com
# aviso de uma linha. Acrescenta "=== retomada <data>" ao log e apaga o marcador.
#
# Correção só em testes (v3rtech-scripts#162): com SUITE_PADROES_TESTE declarado
# pelo projeto (padrões separados por espaço, ex.: "tests/* *.test.* *.spec.*";
# * casa também "/"), commit novo NÃO recomeça quando o diff desde cada commit do
# estado só ALTERA arquivos que casam com os padrões. As etapas verdes continuam
# valendo; rodam as que falharam e as etapas testes_alterados do projeto, com os
# arquivos modificados (assim roda também o teste corrigido de etapa já verde).
# Teste novo roda junto dos alterados e teste apagado não conta (1.3.2); qualquer
# arquivo fora dos padrões recomeça do zero.
#
# Arquivos que não afetam a suíte (v3rtech-scripts#164): SUITE_PADROES_IGNORAR
# (ex.: "CHANGELOG.md docs/* projeto/docs/*") não contam no diff da retomada;
# commit só com eles aproveita tudo e a rodada segue "completa". A base comum
# prevalece. Não ponha ali pasta servida pelo app que tenha teste (ex.: manual).
#
# Código alterado, localizado — faixa 2 (v3rtech-scripts#163), só com SUITE_FAIXA2=1:
# o diff pode tocar código do app fora de SUITE_PADROES_BASE (a base comum:
# migração, lockfile, configuração de build e teste, autenticação, módulos que
# todo o app importa; casar ali recomeça do zero, é a faixa 3). Continuam valendo
# só as etapas verdes cujo nome casa com SUITE_APROVEITA_FAIXA2 (ex.: "aceite-*
# e2e-*"); as demais (tipos, lint, unidade, build) rodam de novo, inteiras. Rodam
# também aceites_afetados (testes do SUITE_MAPA_ACEITE, mesma forma; código fora
# dele roda todos), testes_afetados, e2e_afetados (specs do SUITE_MAPA_E2E, "padrão=spec
# spec;padrão=spec": código fora do mapa recomeça do zero) e fluxos_criticos.
# A rodada sai "parcial (faixa 2)" em <log>.rodada e no resumo; vale como a
# reduzida da §5 só se nenhuma etapa unitario ou pesado (tipos, lint, build) foi aproveitada, os fluxos
# críticos passaram neste commit e todo teste alterado rodou. Fechamento de
# épico e versão com banco, rota, acesso ou biblioteca exigem a rodada inteira:
# SUITE_EXIGIR_COMPLETA=1 recusa a faixa 2 e sai 1 se a rodada não for completa.
#
# Suíte dirigida (v3r-ia#122, motor 1.8.0), só com SUITE_FAIXA2=1 e decisão do Bruno de 10/12:
# - A faixa 2 roda TODOS os E2E: etapas de SUITE_ETAPAS_E2E (padrão "e2e-*") nunca
#   são aproveitadas de commit anterior, e e2e_afetados não roda nada à parte.
# - Trava: sem SUITE_MAPA_E2E (o mapa de áreas), código conta como base comum e a
#   rodada recomeça inteira; código fora do mapa também.
# - `<pasta> [log] --dirigida <ref>`: rodada nova dirigida pelo diff <ref>..HEAD (ex.: a
#   tag da versão anterior). Classifica como a faixa 2; se couber, dispensa as etapas de
#   SUITE_APROVEITA_FAIXA2 (os aceites inteiros, nunca E2E) e roda o resto inteiro, mais
#   os afetados; se não couber, roda a suíte inteira, com o motivo.
# - Migração localizada: com SUITE_MIGRACAO_DEPENDENTES (o gancho do projeto), migração
#   no diff (SUITE_PADROES_MIGRACAO) não é base comum. O gancho recebe os arquivos de
#   migração, aplica-os num banco de teste e grava em SUITE_SAIDA_GANCHO (arquivo que o
#   motor passa; #181: sob a fila o stdout não chega aqui), um por linha, os objetos que eles
#   tocam com a cadeia de dependentes lida do CATÁLOGO do banco (visões, funções,
#   gatilhos e políticas que os leem), nunca só do texto do SQL; ou "TUDO: <motivo>"
#   (papel, privilégio padrão, esquema, extensão). Permissão com dono (RLS, política,
#   GRANT ou SECURITY DEFINER de um objeto; decisão do Bruno, 11/12) entra como o objeto.
#   Saída diferente de 0, "TUDO", cadeia vazia, objeto fora de SUITE_MAPA_OBJETOS
#   ("glob-do-objeto=testes;...", ex.: "tabela:public.vinculo*=tests/aceite/vinculo.ts";
#   cada lista de testes é uma área), objeto de SUITE_OBJETOS_BASE ou mais de
#   SUITE_MIGRACAO_MAX_AREAS (padrão 3) áreas: suíte inteira. Os testes dos objetos
#   entram em aceites_afetados; as etapas de SUITE_ETAPAS_MIGRACAO (padrão "instalacao*
#   migracoes* base-antiga* guardas-*": instalação do zero, migrações, atualização de base
#   antiga e guardas de permissão; o mesmo padrão de SUITE_PROVA_MIGRACAO, #187) nunca
#   são aproveitadas. Referência para PostgreSQL: suite-dependentes-pg.sh.
# - <log>.rodada traz, depois da primeira linha, "base <sha>", "commit <sha>" e, com
#   migração, "migracoes ..." e "objetos ...". A rodada parcial só vale como reduzida
#   se também rodaram neste commit todos os E2E e, com migração, as etapas de migração.
# - `--conferir-publicacao <log> [<pasta>]`: o script de publicação do projeto chama
#   antes de publicar. Sai 0 só se a rodada está verde, cobre o HEAD (depois dela, só
#   arquivos de SUITE_PADROES_IGNORAR ou troca de versão no manifesto) e é completa ou
#   parcial que vale como reduzida; com SUITE_EXIGIR_COMPLETA=1 (fechamento de épico),
#   só completa.
#
# Falha guardada (v3rtech-scripts#177, motor 1.9.0): cada etapa (e cada fatia) recebe
# SUITE_ARTEFATOS, pasta própria em <log>.artefatos/<etapa>, para onde o projeto aponta
# a saída do executor (Playwright: outputDir: process.env.SUITE_ARTEFATOS ?? "test-results",
# com contexto do erro, traces e capturas). Etapa verde: a pasta é apagada. Vermelha:
# fica, e a saída completa da etapa (mensagem e pilha) vai a <log>.falhas/<etapa>.log;
# o resumo aponta as duas para cada etapa vermelha.
#
# Prova de migração (v3rtech-scripts#178, motor 1.9.0): `<pasta> [log] --prova-migracao <ref>`
# roda só as etapas de SUITE_PROVA_MIGRACAO (padrões de nome: instalação do zero,
# atualização de base antiga, guardas de SECURITY DEFINER, GRANT e RLS) e, em
# aceites_afetados, os testes ligados pelo catálogo aos objetos que as migrações do diff
# <ref>..HEAD alcançam (como na migração localizada). Se a cadeia exige tudo (TUDO, muitas
# áreas, sem gancho, erro), roda todos os aceites e avisa que a versão vai exigir a suíte
# inteira. Diff sem migração: nada a provar, sai 0. Exige árvore limpa. A rodada sai
# "prova de migração ..." e não vale para publicar. Retomável no mesmo commit.
#
# Checagem rápida (v3rtech-scripts#179, motor 1.10.0): `<pasta> [log] --checagem <ref>` roda só
# o que o diff <ref>..HEAD alcança: testes alterados, aceites e E2E afetados pelos mapas,
# a prova de migração (etapas de SUITE_PROVA_MIGRACAO e testes dos objetos, só se há
# migração) e os fluxos críticos; para na primeira falha (depois de repetir o teste uma
# vez, abaixo). Não vale para publicar. `--com-checagem <ref>` (ou SUITE_CHECAGEM_ANTES=<ref>)
# roda a checagem antes de uma rodada completa nova, em <log>.checagem/; vermelha, a
# completa não começa (sai 1).
#
# Teste instável (v3rtech-scripts#180, motor 1.10.0): no fim da rodada, para cada etapa
# vermelha, o motor lê em <log>.falhas/<etapa>.log os testes que falharam (linhas de
# SUITE_PADRAO_FALHA com caminho *.test.* ou *.spec.*, com :linha quando houver) e roda
# cada um de novo UMA vez, com o comando de SUITE_REPETIR ("padrão-da-etapa=perfil
# comando...;...", ex.: "e2e-*=navegador pnpm test:e2e"). Todos passaram: a etapa fica
# verde e os testes saem "instável" no resumo, em <log>.instaveis e no <log>.rodada
# ("instavel <etapa> <teste>"). Algum falhou de novo, nenhum identificado, mais de
# SUITE_REPETIR_MAX (padrão 10) ou etapa fora do mapa: segue vermelha. Uma repetição por
# etapa e commit, sem mudar tempo-limite. A lista sai para a sessão abrir a issue; com
# SUITE_ISSUES_REPO=dono/repo (e gh autenticado), o motor a abre, sem duplicar. O mesmo
# teste instável na rodada anterior (histórico em $SUITE_ESTADO/instaveis.hist) vira
# "reincidente <teste>" no <log>.rodada, e o --conferir-publicacao recusa.
#
# Antecipar (v3rtech-scripts#194, motor 1.11.0): no fim de cada rodada completa (não na
# prova nem na checagem), os testes das etapas que falharam (as de <log>.falhas/,
# também as que passaram ao repetir) vão para $SUITE_ESTADO/falhas.hist ("etapa
# teste"); rodada sem falha apaga o arquivo. Numa rodada NOVA (sem --retomar), com
# SUITE_REPETIR configurado e SUITE_ANTECIPAR diferente de 0, esses testes rodam antes
# de tudo, cada um pelo comando de SUITE_REPETIR da etapa dele (no máximo
# SUITE_REPETIR_MAX), e o log e a saída dizem em uma linha quantos e por quê. Falhou,
# repete uma vez (instável não para a rodada); falhou de novo: a rodada para ali (sai 1),
# salvo SUITE_ANTECIPAR_PARA=0, que só avisa e segue. Sem histórico, a ordem é a de
# sempre. A ordem das etapas e a --retomar não mudam. Testes novos, alterados e
# afetados primeiro: --com-checagem. Teste lento não é antecipado de propósito: com a
# máquina folgada, o que falha por tempo sob carga passaria e esconderia a falha.
#
# Saída ao vivo (v3rtech-scripts#168, motor 1.11.0): com FILA_POR_ETAPA=1, o motor
# passa FILA_TESTES_AO_VIVO=1 à fila-testes (FILA_TESTES_AO_VIVO=0 volta ao antigo):
# a saída da etapa chega ao log da suíte na hora, e não só a cauda no fim. Assim a
# "FALHA EM ANDAMENTO", os testes lentos e a lista do que falhou valem também sob a
# fila. A fila ao vivo não repete a cauda na falha, então o aviso não duplica.
#
# Etapa sem teste executado (v3rtech-scripts#206, motor 1.12.0): etapa que termina com 0
# sem executar nenhum teste sai VERMELHA ("VAZIA: <etapa> ..."). O motor conta pela saída da
# etapa ou, se ela não basta, pelo log que a fila aponta: vitest, Playwright, PHPUnit/paratest,
# pytest, unittest, node --test e o "pnpm -r run" que não achou script nenhum. Teste pulado
# não conta como executado. Com vários executores na etapa, basta um ter executado.
# - SUITE_ETAPAS_SEM_TESTE (padrão "tipos* lint* build* typecheck*"): etapas que não são de
#   teste; não se contam (nem as de perfil pesado). Declarar substitui o padrão.
# - SUITE_ETAPAS_VAZIAS (padrões de nome; vazio por padrão): etapas vazias de propósito (todos
#   os testes pulados, por exemplo); ficam verdes e o resumo as lista.
# - Não deu para contar (executor desconhecido, saída em branco, log da fila apagado): o resumo
#   avisa, sem reprovar e sem afirmar que a etapa rodou teste.
# - Não reprovam, só aparecem no resumo: testes_alterados, testes_afetados, aceites_afetados e
#   e2e_afetados com lista (nenhum teste afetado); retomada por arquivo em que os demais já
#   passaram; e fatia vazia (fatias_paralelas ou --shard) quando outra fatia do mesmo prefixo
#   executou teste ou não se contou. Todas as fatias vazias: vermelhas.
# - <log>.testes: "etapa commit contagem situação" por etapa concluída.
#
# Código fora do mapa (v3rtech-scripts#206, motor 1.12.0): com SUITE_MAPA_E2E declarado, a
# rodada começa listando os arquivos do repositório que a faixa 2 trataria como código fora do
# mapa (fazem a suíte inteira rodar): nem no mapa, nem base comum, ignorados ou teste. Entram
# os ainda não versionados. Só avisa. Lista completa em <log>.fora-do-mapa; documento, imagem
# e afins são só contados. SUITE_AVISO_MAPA=0 desliga.
#
# Acompanhamento (v3rtech-scripts#165, motor 1.5.0), nada disso reprova a suíte:
# - Falha em andamento (ligada; SUITE_FALHA_EM_ANDAMENTO=0 desliga): na PRIMEIRA
#   linha de falha de cada etapa, o log e a saída da suíte ganham na hora
#   "FALHA EM ANDAMENTO: <etapa> <linha do teste>", enquanto a etapa continua.
#   Linha de falha: SUITE_PADRAO_FALHA (ERE; padrão: × do vitest, ✘ do Playwright,
#   "Test timed out" e "Hook timed out"). Vale também para as fatias paralelas.
# - Testes lentos (SUITE_LENTO_MS, padrão 15000; 0 desliga): o resumo final lista
#   os testes de 15 s ou mais (como no Katatu#439), o maior tempo de cada um
#   em todas as rodadas do log, o mais lento primeiro; lista em <log>.lentos. Lê as
#   linhas por teste do executor: vitest --reporter=verbose ("... > teste 16250ms")
#   e Playwright list ("... › teste (16.3s)").
# - Orçamento por etapa: SUITE_ORCAMENTO_TEMPO=<segundos> e/ou
#   SUITE_ORCAMENTO_MEMORIA=<MB> na frente do pedaço (ou de fatias_paralelas, e
#   vale para cada fatia). Estouro vira "ALERTA: ..." antes do resumo. A memória
#   é a soma do RSS da árvore de processos da etapa, amostrada a cada
#   SUITE_AMOSTRA_S (padrão 1) segundos, só quando há orçamento de memória.
#   Medidas em <log>.medidas ("nome segundos pico-MB orçamento-s orçamento-MB").
# - Retomada por arquivo (pedaco_por_arquivo): o executor grava em
#   $SUITE_ARQUIVOS_OK cada arquivo de teste que passou, assim que ele termina
#   (vitest: o relator suite-relator-vitest.mjs do modelo). Na retomada, a etapa
#   recebe só os arquivos de <padrões> (git ls-files) que ainda não passaram. Os
#   que passaram valem no mesmo commit e, com commit novo, pelas regras das
#   faixas: faixa 1 aproveita (menos os testes alterados), faixa 2 só se o nome
#   casa com SUITE_APROVEITA_FAIXA2, faixa 3 recomeça. Sem arquivo pendente (a
#   etapa falhou fora dos arquivos), roda inteira. Não use com --shard: a lista
#   pendente sairia de todas as fatias. Guardados em <log>.arquivos/.
#
# Códigos de saída: 0 tudo verde; 1 algum pedaço falhou; 2 uso errado; 3 pausada.
# ⚠ A fila-testes também sai com 3 quando falta o navegador do Playwright, antes
# de rodar: a mensagem ("pausada; retome com" × o que falta) distingue os dois.
# ==============================================================================
CODIGO_PAUSA=3
SEM_AFETADO="nenhum teste afetado executado; confira se a lista cabe no comando"
SCRIPT_DO_PROJETO="${BASH_SOURCE[1]:-$0}"

motor_args() {
  if [ "${1:-}" = "--descartar" ]; then
    [ -n "${2:-}" ] || { echo "uso: $SCRIPT_DO_PROJETO --descartar <arquivo-de-log ou pasta rodada-*>" >&2; exit 2; }
    LOG="$2"; case "$LOG" in /*) ;; *) LOG="$(pwd)/$LOG" ;; esac
    # #197: só log de rodada (tem <log>.estado, .rodada ou .pausar ao lado) ou pasta de rodada (tem o marcador .suite-rodada); o resto é recusado.
    if [ -d "$LOG" ] && [ ! -L "$LOG" ]; then
      [ -e "$LOG/.suite-rodada" ] || { echo "recusado: $2 é uma pasta e não é de rodada da suíte (sem .suite-rodada); passe o arquivo de log" >&2; exit 2; }
      rm -rf -- "$LOG"; echo "rodada descartada: pasta apagada ($LOG)"; exit 0
    fi
    if [ ! -e "$LOG" ] && [ ! -L "$LOG" ] && [ ! -e "$LOG.estado" ]; then echo "nada a descartar: $LOG não existe"; exit 0; fi
    if [ -L "$LOG" ] || { [ -e "$LOG" ] && [ ! -f "$LOG" ]; }; then echo "recusado: $2 não é um arquivo de log comum" >&2; exit 2; fi
    if [ ! -e "$LOG.estado" ] && [ ! -e "$LOG.rodada" ] && [ ! -e "$LOG.pausar" ] && [ ! -e "$(dirname "$LOG")/.suite-rodada" ]; then
      echo "recusado: $2 não é log de rodada da suíte (sem $2.estado nem .rodada); nada apagado" >&2; exit 2
    fi
    echo "rodada descartada: $(_descartar_rodada)"; exit 0
  fi
  if [ "${1:-}" = "--conferir-publicacao" ]; then
    [ -n "${2:-}" ] || { echo "uso: $SCRIPT_DO_PROJETO --conferir-publicacao <arquivo-de-log> [<pasta-do-codigo> [<versão-anterior>]]" >&2; exit 2; }
    # Confere depois das variáveis do projeto (motor_iniciar), que dizem o que é ignorável.
    MODO_CONFERIR=1; LOG="$2"; VERSAO_ANTERIOR="${4:-}"; case "$LOG" in /*) ;; *) LOG="$(pwd)/$LOG" ;; esac
    cd "${3:-.}" || exit 2
    PASTA="$(pwd)"; RETOMAR=0; return 0
  fi
  if [ "${1:-}" = "--pausar" ]; then
    [ -n "${2:-}" ] || { echo "uso: $SCRIPT_DO_PROJETO --pausar <arquivo-de-log>" >&2; exit 2; }
    : >"$2.pausar"; echo "pausa pedida: a suíte para antes do próximo pedaço (marcador $2.pausar)"; exit 0
  fi
  RETOMAR="${RETOMAR:-0}"; DIRIGIDA_REF=""; PROVA_REF=""; CHECAGEM_REF=""; COM_CHECAGEM_REF=""
  local ARGS=() a raiz origem prox=""
  origem="$(pwd)"
  SCRIPT_ABS="$(cd "$(dirname "$SCRIPT_DO_PROJETO")" && pwd)/$(basename "$SCRIPT_DO_PROJETO")"
  for a in "$@"; do
    if [ "$prox" = dirigida ]; then DIRIGIDA_REF="$a"; prox=""; continue; fi
    if [ "$prox" = prova ]; then PROVA_REF="$a"; prox=""; continue; fi
    if [ "$prox" = checagem ]; then CHECAGEM_REF="$a"; prox=""; continue; fi
    if [ "$prox" = com-checagem ]; then COM_CHECAGEM_REF="$a"; prox=""; continue; fi
    case "$a" in
      --retomar) RETOMAR=1 ;; --dirigida) prox=dirigida ;; --prova-migracao) prox=prova ;;
      --checagem) prox=checagem ;; --com-checagem) prox="com-checagem" ;; *) ARGS+=("$a") ;;
    esac
  done
  [ -n "$prox" ] && [ "${prox#*checagem}" != "$prox" ] && { echo "ERRO: --$prox exige a referência (ex.: a tag da versão anterior)" >&2; exit 2; }
  if [ -n "$CHECAGEM_REF" ] && { [ -n "$DIRIGIDA_REF" ] || [ -n "$PROVA_REF" ] || [ "$RETOMAR" = 1 ]; }; then
    echo "ERRO: --checagem não se combina com --dirigida, --prova-migracao nem --retomar" >&2; exit 2
  fi
  [ "$prox" = dirigida ] && { echo "ERRO: --dirigida exige a referência (ex.: a tag da versão anterior)" >&2; exit 2; }
  [ "$prox" = prova ] && { echo "ERRO: --prova-migracao exige a referência (ex.: a branch principal ou a tag da versão anterior)" >&2; exit 2; }
  if [ -n "${PROVA_REF:-}" ] && [ -n "$DIRIGIDA_REF" ]; then
    echo "ERRO: --prova-migracao e --dirigida não se combinam" >&2; exit 2
  fi
  if [ -n "$DIRIGIDA_REF" ] && [ "$RETOMAR" = 1 ]; then
    echo "ERRO: --dirigida começa uma rodada nova; não combina com --retomar" >&2; exit 2
  fi
  PASTA="${ARGS[0]:-}"
  if [ -z "$PASTA" ]; then
    echo "uso: $SCRIPT_DO_PROJETO <pasta-do-codigo> [arquivo-de-log] [--retomar] | --pausar <arquivo-de-log>" >&2; exit 2
  fi
  cd "$PASTA" || exit 2
  PASTA="$(pwd)"
  raiz="$(git rev-parse --show-toplevel 2>/dev/null || echo "$PASTA")"
  FILA_NOME="${FILA_NOME:-$(_nome_projeto "$raiz")}"
  SUITE_TMP="${SUITE_TMP:-${TMPDIR:-/tmp}/suite-$FILA_NOME}"
  mkdir -p "$SUITE_TMP"
  SUITE_ESTADO="${SUITE_ESTADO:-${XDG_STATE_HOME:-$HOME/.local/state}/suite-$FILA_NOME}"
  if [ "$RETOMAR" = 1 ] && [ -z "${ARGS[1]:-}" ]; then
    echo "ERRO: --retomar exige o arquivo de log da rodada a retomar" >&2; exit 2
  fi
  if [ -z "${ARGS[1]:-}" ]; then
    # Pasta própria por rodada, com marcador: é ela que se apaga quando a rodada termina verde.
    local dir
    if ! mkdir -p "$SUITE_ESTADO" || ! dir="$(mktemp -d "$SUITE_ESTADO/rodada-$(date +%Y%m%d-%H%M)-XXXX")"; then
      echo "ERRO: não consegui criar a pasta da rodada em $SUITE_ESTADO" >&2; exit 2
    fi
    : >"$dir/.suite-rodada"
    ARGS[1]="$dir/suite-$FILA_NOME.log"
  fi
  LOG="${ARGS[1]}"
  case "$LOG" in /*) ;; *) LOG="$origem/$LOG" ;; esac
  # Log dentro da árvore deixa o git sujo e a retomada recomeçaria sempre.
  case "$LOG" in
    "$raiz"/*) echo "ERRO: o log ($LOG) fica dentro do repositório; use uma pasta fora dele (padrão: $SUITE_ESTADO)" >&2; exit 2 ;;
  esac
}

# _nome_projeto <raiz>: FILA_NOME= de bin/config.sh do projeto (lido, nunca executado: ele carrega credenciais);
# senão a pasta do repositório principal (igual em todas as worktrees) ou, se ela for Code, a do container acima.
_nome_projeto() {
  local raiz="$1" cfg nome comum
  cfg="$(dirname "$SCRIPT_DO_PROJETO")/config.sh"
  if [ -r "$cfg" ]; then
    nome="$(sed -n 's/^[[:space:]]*\(export[[:space:]]\+\)\?FILA_NOME=["'"'"']\?\([A-Za-z0-9._-]\+\)["'"'"']\?[[:space:]]*$/\2/p' "$cfg" | tail -1)"
    [ -n "$nome" ] && { echo "$nome"; return; }
  fi
  comum="$(git -C "$raiz" rev-parse --path-format=absolute --git-common-dir 2>/dev/null)"
  [ "$(basename "$comum")" = .git ] && raiz="$(dirname "$comum")"
  case "$(basename "$raiz")" in Code | code) basename "$(dirname "$raiz")" ;; *) basename "$raiz" ;; esac
}

motor_iniciar() {
  ESTADO="$LOG.estado"; PAUSA="$LOG.pausar"
  if [ "${MODO_CONFERIR:-0}" = 1 ]; then _conferir_publicacao; exit $?; fi
  # Identidade do código: o commit atual com a árvore limpa. Árvore suja nunca é retomável (o código mudou sem commit).
  COMMIT="$(git rev-parse HEAD 2>/dev/null || echo sem-git)"
  COMMITS_ACEITOS="$COMMIT"; ALTERADOS=(); ALTERADOS_CODIGO=(); APROVEITO=""; FAIXA=0
  SUITE_BASE_COMMIT=""; UNIDADE_APROVEITADA=(); PESADA_APROVEITADA=(); declare -gA COBERTOS=()
  DIRIGIDA=0; DIRIGIDA_SHA=""; MIGRACOES=(); OBJETOS=(); TESTES_OBJETOS=(); CLASSIFICAR_DESDE=""
  SUJA=0; [ -n "$(git status --porcelain 2>/dev/null)" ] && SUJA=1
  _avisar_fora_do_mapa  # antes de tudo o que gasta tempo (checagem, gancho de migração, testes)
  PROVA=0; PROVA_TUDO=""; CHECAGEM=0
  # Prova de migração retomada: vale só no mesmo commit, com a árvore limpa; senão a prova recomeça.
  if [ "$RETOMAR" = 1 ] && [ -s "$LOG.prova" ]; then
    PROVA_REF="$(head -1 "$LOG.prova")"
    if [ "$SUJA" = 1 ] || ! awk -v c="$COMMIT" '$3 != c {exit 1}' "$ESTADO"; then
      echo "retomar: o código mudou desde o início da prova de migração; recomeçando a prova"; RETOMAR=0
    fi
  fi
  if [ "$RETOMAR" = 1 ]; then
    if [ ! -s "$ESTADO" ]; then echo "retomar: sem estado anterior em $ESTADO; recomeçando do zero"; RETOMAR=0
    elif [ "$SUJA" = 1 ]; then echo "retomar: árvore com alterações não commitadas; recomeçando do zero"; RETOMAR=0
    elif ! awk -v c="$COMMIT" '$3 != c {exit 1}' "$ESTADO"; then
      if _classificar; then
        # Commit mais antigo do estado: base para os testes afetados (ex.: vitest --changed "$SUITE_BASE_COMMIT").
        export SUITE_BASE_COMMIT; SUITE_BASE_COMMIT="$(awk 'NR == 1 {print $3}' "$ESTADO")"
        if [ "$FAIXA" = 1 ] && [ "${#ALTERADOS[@]}" -eq 0 ]; then
          APROVEITO="retomar: aproveitadas $(_n_aproveitadas) etapas: diff só em arquivos que não afetam a suíte ($IGNORADOS arquivo(s))"
        elif [ "$FAIXA" = 1 ]; then
          APROVEITO="retomar: aproveitadas $(_n_aproveitadas) etapas: diff só em testes (${#ALTERADOS[@]} arquivo(s))"
        else
          APROVEITO="retomar: faixa 2: aproveitadas $(_n_aproveitadas) etapas de ${SUITE_APROVEITA_FAIXA2:-(nenhuma)}; código alterado em ${#ALTERADOS_CODIGO[@]} arquivo(s), testes em ${#ALTERADOS[@]}; rodam as demais etapas, os afetados e os fluxos críticos"
        fi
      else
        echo "retomar: $MOTIVO; recomeçando do zero"; RETOMAR=0; FAIXA=0
        ALTERADOS=(); ALTERADOS_CODIGO=(); COMMITS_ACEITOS="$COMMIT"
      fi
    fi
  fi
  # Rodada dirigida: pedida agora (--dirigida) ou retomada (a referência fica em <log>.dirigida).
  if [ "$RETOMAR" = 1 ] && [ -s "$LOG.dirigida" ]; then
    local aceitos="$COMMITS_ACEITOS" aprov="$APROVEITO"
    DIRIGIDA_REF="$(head -1 "$LOG.dirigida")"
    if _aplicar_dirigida "$DIRIGIDA_REF"; then
      COMMITS_ACEITOS="$aceitos"; [ -n "$aprov" ] && APROVEITO="$aprov; $APROVEITO"
    else
      echo "retomar: a rodada dirigida desde $DIRIGIDA_REF não cabe mais ($MOTIVO); recomeçando do zero, inteira"
      RETOMAR=0; _sem_dirigida; COMMITS_ACEITOS="$COMMIT"; DIRIGIDA_REF=""; rm -f "$LOG.dirigida"
    fi
  elif [ -n "${DIRIGIDA_REF:-}" ] && [ "$RETOMAR" = 0 ]; then
    if ! _aplicar_dirigida "$DIRIGIDA_REF"; then echo "dirigida: $MOTIVO; rodando a suíte inteira"; _sem_dirigida; fi
  fi
  if [ -n "${PROVA_REF:-}" ]; then _iniciar_prova; fi
  if [ -n "${CHECAGEM_REF:-}" ]; then _iniciar_checagem; fi
  # Checagem antes de uma rodada completa nova: vermelha, a completa não começa.
  # SUITE_CHECAGEM_ANTES pode vir do ambiente ou do suite-completa.sh do projeto (lido aqui, depois dele).
  COM_CHECAGEM_REF="${COM_CHECAGEM_REF:-${SUITE_CHECAGEM_ANTES:-}}"
  [ "$COM_CHECAGEM_REF" = 0 ] && COM_CHECAGEM_REF=""  # 0 também desliga (#195)
  if [ -n "${COM_CHECAGEM_REF:-}" ] && [ "$RETOMAR" = 0 ] && [ "$CHECAGEM" = 0 ] && [ "$PROVA" = 0 ]; then _checagem_antes; fi
  [ "$SUJA" = 1 ] && COMMIT="$COMMIT+sujo"
  PREFIXO_GIT="$(git rev-parse --show-prefix 2>/dev/null)"
  # Saída da suíte guardada num descritor: o vigia de falhas escreve nela de dentro da etapa, cuja saída vai ao log.
  exec {MOTOR_SAIDA}>&1
  if [ "$RETOMAR" = 1 ]; then
    rm -f "$PAUSA"; echo "=== retomada $(date '+%Y-%m-%d %H:%M:%S')" >>"$LOG"
    if [ -n "$APROVEITO" ]; then echo "$APROVEITO"; echo "$APROVEITO" >>"$LOG"; fi
  else
    : >"$LOG"; : >"$ESTADO"; : >"$LOG.tempos"; : >"$LOG.medidas"; : >"$LOG.testes"
    rm -f "$PAUSA" "$LOG.lentos" "$LOG.dirigida" "$LOG.prova" "$LOG.instaveis" "$LOG.repetidas"; rm -rf "$LOG.arquivos" "$LOG.artefatos" "$LOG.falhas"
    [ "$DIRIGIDA" = 1 ] && echo "$DIRIGIDA_REF" >"$LOG.dirigida"
    [ "$PROVA" = 1 ] && echo "$PROVA_REF" >"$LOG.prova"
  fi
  : >"$LOG.resumo"
  if { [ "$DIRIGIDA" = 1 ] || [ "$PROVA" = 1 ] || [ "$CHECAGEM" = 1 ]; } && [ "$RETOMAR" = 0 ]; then echo "$APROVEITO"; echo "$APROVEITO" >>"$LOG"; fi
  [ -z "$AVISO_MAPA" ] || printf '%s\n' "$AVISO_MAPA" >>"$LOG"
  _avisar_log_volatil
  _antecipar
}

# _avisar_fora_do_mapa: com o mapa de áreas (SUITE_MAPA_E2E), lista na saída os arquivos que _classificar trataria como
# código fora dele, e guarda o texto em AVISO_MAPA (vai ao log depois que ele é zerado) e a lista em <log>.fora-do-mapa.
_avisar_fora_do_mapa() {
  local entrada p f raiz outros=0; local -a entradas=() globs=() fora=() pads=() lista=(); local -A exatos=() vistos=()
  AVISO_MAPA=""; rm -f "$LOG.fora-do-mapa"
  [ "${SUITE_AVISO_MAPA:-1}" != 0 ] && [[ ${SUITE_MAPA_E2E:-} == *=* ]] || return 0
  raiz="$(git rev-parse --show-toplevel 2>/dev/null)" || return 0
  # Mesma leitura de _casa_lista e _specs_do_mapa, para a lista dizer o que a classificação faria.
  for p in "${SUITE_PADROES_BASE:-}" "${SUITE_PADROES_IGNORAR:-}" "${SUITE_PADROES_TESTE:-}" \
    "${SUITE_MIGRACAO_DEPENDENTES:+${SUITE_PADROES_MIGRACAO:-}}"; do
    read -r -a lista <<<"$p"; pads+=("${lista[@]}")
  done
  IFS=';' read -r -a entradas <<<"$SUITE_MAPA_E2E"
  for entrada in "${entradas[@]}"; do
    [[ $entrada == *=* ]] || continue
    p="${entrada%%=*}"; pads+=("${p#"${p%%[![:space:]]*}"}")
  done
  # Nome sem curinga vai a uma tabela, para o mapa grande não custar um casamento por arquivo × padrão.
  for p in "${pads[@]}"; do
    [ -n "$p" ] && [ -z "${vistos[$p]:-}" ] || continue
    vistos["$p"]=1
    if [[ $p == *[][*?\\\(]* ]]; then globs+=("$p"); else exatos["$p"]=1; fi
  done
  while IFS= read -r -d '' f; do
    [ -z "${exatos[$f]:-}" ] || continue
    # shellcheck disable=SC2053  # o padrão é glob de propósito
    for p in "${globs[@]}"; do [[ $f == $p ]] && continue 2; done
    if _casa_lista "*.md *.txt *.pdf *.html *.svg *.png *.jpg *.jpeg *.gif *.webp *.ico *.woff *.woff2 *.diff *.patch *.csv *.log LICENSE* */LICENSE* .gitignore */.gitignore *.gitkeep .gitattributes .editorconfig .dockerignore" "$f"; then
      outros=$((outros + 1))
    else fora+=("$f"); fi
  done < <(git -C "$raiz" ls-files -z --cached --others --exclude-standard 2>/dev/null)
  [ "${#fora[@]}" -gt 0 ] || return 0
  printf '%s\n' "${fora[@]}" >"$LOG.fora-do-mapa"
  AVISO_MAPA="AVISO: ${#fora[@]} arquivo(s) de código fora do mapa de áreas (não reprova): mudança neles faz rodar a suíte inteira. Ponha cada um na área dele (SUITE_MAPA_E2E) ou declare em SUITE_PADROES_BASE ou SUITE_PADROES_IGNORAR:
$(printf '  %s\n' "${fora[@]:0:20}")"
  [ "${#fora[@]}" -le 20 ] || AVISO_MAPA="$AVISO_MAPA
  ... e mais $((${#fora[@]} - 20)) (lista completa em $LOG.fora-do-mapa)"
  [ "$outros" = 0 ] || AVISO_MAPA="$AVISO_MAPA
AVISO: também fora do mapa, sem listar: $outros arquivo(s) que não são código (documento, imagem); cabem em SUITE_PADROES_IGNORAR."
  printf '%s\n' "$AVISO_MAPA"
}

# _aplicar_dirigida <ref>: classifica o diff <ref>..HEAD como a faixa 2. Cabendo, DIRIGIDA=1, SUITE_BASE_COMMIT=<ref> e
# APROVEITO descreve a rodada; senão status 1 com MOTIVO (a suíte roda inteira).
_aplicar_dirigida() {
  local ref
  MOTIVO=""
  if [ "${SUITE_FAIXA2:-0}" != 1 ]; then MOTIVO="SUITE_FAIXA2=1 é exigida"; return 1; fi
  if [ "$SUJA" = 1 ]; then MOTIVO="árvore com alterações não commitadas"; return 1; fi
  if ! ref="$(git rev-parse --verify -q "$1^{commit}")"; then MOTIVO="referência $1 não encontrada"; return 1; fi
  CLASSIFICAR_DESDE="$ref"
  if ! _classificar; then CLASSIFICAR_DESDE=""; MOTIVO="${MOTIVO#o commit mudou e }"; return 1; fi
  CLASSIFICAR_DESDE=""
  if [ "$FAIXA" != 2 ]; then MOTIVO="o diff desde $1 não toca código nem migração"; return 1; fi
  DIRIGIDA=1; DIRIGIDA_SHA="$ref"; export SUITE_BASE_COMMIT="$ref"
  APROVEITO="dirigida: desde $1; código alterado em ${#ALTERADOS_CODIGO[@]} arquivo(s), migração em ${#MIGRACOES[@]}"
  [ "${#MIGRACOES[@]}" -gt 0 ] && APROVEITO="$APROVEITO (${#OBJETOS[@]} objeto(s) na cadeia, ${#TESTES_OBJETOS[@]} teste(s))"
  # Só o que de fato fica de fora (#185): E2E e etapas de migração rodam sempre, mesmo declarados aproveitáveis.
  local t; local -a disp=() aprov=()
  read -r -a aprov <<<"${SUITE_APROVEITA_FAIXA2:-}"
  for t in "${aprov[@]}"; do
    _casa_lista "${SUITE_ETAPAS_E2E-e2e-*} ${SUITE_ETAPAS_MIGRACAO-instalacao* migracoes* base-antiga* guardas-*}" "$t" || disp+=("$t")
  done
  APROVEITO="$APROVEITO; dispensadas as etapas de ${disp[*]:-(nenhuma)}; rodam as demais, os afetados e todos os E2E"
}
# _iniciar_prova: prova de migração desde $PROVA_REF. Preenche MIGRACOES, OBJETOS, TESTES_OBJETOS e PROVA_TUDO (motivo de
# a versão exigir a suíte inteira). Sem migração no diff, sai 0 sem rodar nada.
_iniciar_prova() {
  local ref st f; local -a outras=()
  if [ -z "${SUITE_PROVA_MIGRACAO// /}" ]; then
    echo "ERRO: --prova-migracao exige SUITE_PROVA_MIGRACAO (nomes das etapas: instalação do zero, base antiga, guardas)" >&2; exit 2
  fi
  [ "$SUJA" = 0 ] || { echo "ERRO: prova de migração com alterações não commitadas; commite antes" >&2; exit 2; }
  ref="$(git rev-parse --verify -q "$PROVA_REF^{commit}")" \
    || { echo "ERRO: --prova-migracao: referência $PROVA_REF não encontrada" >&2; exit 2; }
  PROVA=1; FAIXA=2; ALTERADOS=(); ALTERADOS_CODIGO=(); MIGRACOES=()
  while IFS= read -r -d '' st && IFS= read -r -d '' f; do
    _casa_lista "${SUITE_PADROES_MIGRACAO:-}" "$f" || continue
    case "$st" in A | M) MIGRACOES+=("$f") ;; *) outras+=("$f ($st)") ;; esac
  done < <(git diff -z --name-status --no-renames "$ref" HEAD)
  if [ "${#MIGRACOES[@]}" -eq 0 ] && [ "${#outras[@]}" -eq 0 ]; then
    echo "prova de migração: o diff desde $PROVA_REF não tem migração; nada a provar"
    [ "$RETOMAR" = 1 ] || _descartar_rodada >/dev/null
    exit 0
  fi
  if [ "${#outras[@]}" -gt 0 ]; then PROVA_TUDO="migração apagada ou renomeada: ${outras[0]}"
  elif [ -z "${SUITE_MIGRACAO_DEPENDENTES:-}" ]; then PROVA_TUDO="sem SUITE_MIGRACAO_DEPENDENTES, a cadeia de dependentes não é lida do banco"
  elif ! _cadeia_migracao; then PROVA_TUDO="${MOTIVO#o commit mudou e }"; OBJETOS=(); TESTES_OBJETOS=()
  fi
  export SUITE_BASE_COMMIT="$ref"
  APROVEITO="prova de migração desde $PROVA_REF: ${#MIGRACOES[@]} migração(ões); rodam as etapas de $SUITE_PROVA_MIGRACAO"
  if [ -n "$PROVA_TUDO" ]; then APROVEITO="$APROVEITO e todos os aceites ($PROVA_TUDO)"
  else APROVEITO="$APROVEITO e ${#TESTES_OBJETOS[@]} teste(s) ligados a ${#OBJETOS[@]} objeto(s) da cadeia"; fi
}
# _fora_da_prova <nome>: na prova de migração, a etapa não é das declaradas (aceites_afetados entra sempre).
# Na checagem, as etapas comuns só rodam se há migração e são da prova; os afetados e os críticos rodam sempre.
_fora_da_prova() {
  [ "${_NA_PROVA:-0}" = 1 ] && return 1
  if [ "${PROVA:-0}" = 1 ]; then ! _casa_lista "${SUITE_PROVA_MIGRACAO:-}" "$1"; return; fi
  if [ "${CHECAGEM:-0}" = 1 ]; then [ "${#MIGRACOES[@]}" -eq 0 ] || ! _casa_lista "${SUITE_PROVA_MIGRACAO:-}" "$1"; return; fi
  return 1
}
_recorte() { if [ "${CHECAGEM:-0}" = 1 ]; then echo "checagem"; else echo "prova de migração"; fi; }

# _iniciar_checagem: checagem rápida desde $CHECAGEM_REF. Classifica o diff em testes alterados, código e migrações, e
# monta a cadeia das migrações como a prova (PROVA_TUDO quando ela exige tudo).
_iniciar_checagem() {
  local ref st f; local -a outras=()
  [ "$SUJA" = 0 ] || { echo "ERRO: checagem com alterações não commitadas; commite antes" >&2; exit 2; }
  ref="$(git rev-parse --verify -q "$CHECAGEM_REF^{commit}")" \
    || { echo "ERRO: --checagem: referência $CHECAGEM_REF não encontrada" >&2; exit 2; }
  CHECAGEM=1; FAIXA=2; ALTERADOS=(); ALTERADOS_CODIGO=(); MIGRACOES=()
  while IFS= read -r -d '' st && IFS= read -r -d '' f; do
    if [ "$st" = M ] && motor_so_versao "$ref" "$f"; then continue; fi
    if _casa_lista "${SUITE_PADROES_IGNORAR:-}" "$f" && ! _casa_lista "${SUITE_PADROES_BASE:-}" "$f"; then continue; fi
    if _casa_lista "${SUITE_PADROES_MIGRACAO:-}" "$f"; then
      case "$st" in A | M) MIGRACOES+=("$f") ;; *) outras+=("$f ($st)") ;; esac
    elif _casa_teste "$f"; then [ "$st" = D ] || ALTERADOS+=("$f")
    else ALTERADOS_CODIGO+=("$f")
    fi
  done < <(git diff -z --name-status --no-renames "$ref" HEAD)
  if [ "${#outras[@]}" -gt 0 ]; then PROVA_TUDO="migração apagada ou renomeada: ${outras[0]}"
  elif [ "${#MIGRACOES[@]}" -gt 0 ] && [ -z "${SUITE_MIGRACAO_DEPENDENTES:-}" ]; then
    PROVA_TUDO="sem SUITE_MIGRACAO_DEPENDENTES, a cadeia de dependentes não é lida do banco"
  elif [ "${#MIGRACOES[@]}" -gt 0 ] && ! _cadeia_migracao; then PROVA_TUDO="${MOTIVO#o commit mudou e }"; OBJETOS=(); TESTES_OBJETOS=()
  fi
  export SUITE_BASE_COMMIT="$ref"
  APROVEITO="checagem desde $CHECAGEM_REF: código em ${#ALTERADOS_CODIGO[@]} arquivo(s), testes em ${#ALTERADOS[@]}, migração em ${#MIGRACOES[@]}"
  APROVEITO="$APROVEITO; rodam os afetados"
  [ "${#MIGRACOES[@]}" -gt 0 ] && APROVEITO="$APROVEITO, a prova de migração (${SUITE_PROVA_MIGRACAO:-sem etapas declaradas})"
  APROVEITO="$APROVEITO e os fluxos críticos; para na primeira falha"
}
# _checagem_antes: roda a checagem (o próprio script do projeto, com --checagem) antes da completa; vermelha, sai 1.
_checagem_antes() {
  local dir="$LOG.checagem" rc
  mkdir -p "$dir"
  echo "checagem antes da completa, desde $COM_CHECAGEM_REF (log: $dir/suite.log)"
  SUITE_CHECAGEM_ANTES="" SUITE_AVISO_MAPA=0 bash "$SCRIPT_ABS" "$PASTA" "$dir/suite.log" --checagem "$COM_CHECAGEM_REF"; rc=$?
  if [ "$rc" != 0 ]; then
    echo "FALHOU: a checagem saiu com $rc; a suíte completa não começou (log: $dir/suite.log)"; exit 1
  fi
  rmdir "$dir" 2>/dev/null
  return 0
}

# _sem_dirigida: volta à rodada inteira.
_sem_dirigida() { DIRIGIDA=0; FAIXA=0; ALTERADOS=(); ALTERADOS_CODIGO=(); MIGRACOES=(); OBJETOS=(); TESTES_OBJETOS=(); }

# _log_volatil: diz onde o log some num reinício (/tmp, /dev/shm, /run ou sistema de arquivos tmpfs/ramfs); status 1 se em disco.
_log_volatil() {
  local dir d tipo; local -a dirs
  dir="$(cd "$(dirname "$LOG")" 2>/dev/null && pwd -P)" || return 1
  read -r -a dirs <<<"${SUITE_DIRS_VOLATEIS:-/tmp /dev/shm /run}"
  for d in "${dirs[@]}"; do
    case "$dir/" in "${d%/}"/*) echo "$d"; return 0 ;; esac
  done
  tipo="$(stat -f -c %T "$dir" 2>/dev/null)"
  case "$tipo" in tmpfs | ramfs) echo "$tipo"; return 0 ;; esac
  return 1
}
# Aviso no início da rodada, na saída e no log: o estado da retomada vive ao lado do log.
_avisar_log_volatil() {
  local onde msg
  onde="$(_log_volatil)" || return 0
  msg="AVISO: o log está em $onde ($LOG): um reinício ou falta de luz apaga o estado e o --retomar recomeça do zero. Use o padrão ($SUITE_ESTADO) ou outra pasta em disco."
  echo "$msg"; echo "$msg" >>"$LOG"
}

# _casa_lista "<padrões separados por espaço>" <texto>: casa com algum? (glob; * casa "/")
_casa_lista() {
  local p; local -a pads
  read -r -a pads <<<"$1"
  # shellcheck disable=SC2053  # o padrão é glob de propósito
  for p in "${pads[@]}"; do [[ $2 == $p ]] && return 0; done
  return 1
}
_casa_teste() { _casa_lista "${SUITE_PADROES_TESTE:-}" "$1"; }

# _specs_do_mapa <arquivo> [<variável do mapa>]: specs do mapa ("padrão=spec spec;padrão=spec"; padrão SUITE_MAPA_E2E)
# para um arquivo; status 1 se nenhuma área casa.
_specs_do_mapa() {
  local entrada padrao achou=1 mapa="${2:-SUITE_MAPA_E2E}"; local -a entradas specs
  IFS=';' read -r -a entradas <<<"${!mapa:-}"
  for entrada in "${entradas[@]}"; do
    [[ $entrada == *=* ]] || continue
    padrao="${entrada%%=*}"; padrao="${padrao#"${padrao%%[![:space:]]*}"}"
    # shellcheck disable=SC2053  # o padrão é glob de propósito
    if [[ $1 == $padrao ]]; then
      achou=0; read -r -a specs <<<"${entrada#*=}"; printf '%s\n' "${specs[@]}"
    fi
  done
  return "$achou"
}

# Manifesto (package.json, composer.json) cujo diff de <commit> até o HEAD só troca a linha "version": a publicação de versão
# o sobe toda vez (bump-version.sh) e isso não muda o que roda; tratado como ignorado, mesmo quando o manifesto está na base comum.
motor_so_versao() {
  case "$2" in *package.json | *composer.json) ;; *) return 1 ;; esac
  local linhas
  linhas="$(git diff -U0 "$1" HEAD -- "$2" | grep -E '^[+-]' | grep -vE '^(\+\+\+|---) ')"
  [ -n "$linhas" ] && ! grep -qvE '^[+-][[:space:]]*"version":[[:space:]]*"[^"]*",?[[:space:]]*$' <<<"$linhas"
}

# Retomada com commit novo: classifica o diff de cada commit do estado até o HEAD.
# Faixa 1: só altera testes. Faixa 2 (SUITE_FAIXA2=1): toca código fora da base comum.
# Qualquer outra coisa (faixa 3): status 1 com MOTIVO. Preenche ALTERADOS, ALTERADOS_CODIGO, COMMITS_ACEITOS, FAIXA.
_classificar() {
  local c st f pt="${SUITE_PADROES_TESTE:-}"; local -A vistos=() codigo=()
  IGNORADOS=0
  MOTIVO="o commit mudou desde a rodada anterior"
  local pi="${SUITE_PADROES_IGNORAR:-}"
  [ -n "${pt// /}" ] || [ -n "${pi// /}" ] || [ "${SUITE_FAIXA2:-0}" = 1 ] || return 1
  local -A migr=()
  while IFS= read -r c; do
    if ! git cat-file -e "$c^{commit}" 2>/dev/null; then
      MOTIVO="o commit mudou e o da rodada anterior não é conferível ($c)"; return 1
    fi
    while IFS= read -r -d '' st && IFS= read -r -d '' f; do
      if [ "$st" = M ] && motor_so_versao "$c" "$f"; then
        IGNORADOS=$((IGNORADOS + 1))
      elif [ -n "${SUITE_MIGRACAO_DEPENDENTES:-}" ] && [ "${SUITE_FAIXA2:-0}" = 1 ] && [ "${SUITE_EXIGIR_COMPLETA:-0}" != 1 ] \
        && _casa_lista "${SUITE_PADROES_MIGRACAO:-}" "$f"; then
        # Migração localizada (v3r-ia#122): nova ou alterada vai ao gancho; apagada não tem cadeia a ler.
        case "$st" in A | M) migr["$f"]=1 ;; *) MOTIVO="o commit mudou e uma migração foi apagada ou renomeada ($st): $f"; return 1 ;; esac
      elif _casa_lista "${SUITE_PADROES_BASE:-}" "$f"; then
        MOTIVO="o commit mudou e o diff toca a base comum: $f"; return 1
      elif _casa_lista "${SUITE_PADROES_IGNORAR:-}" "$f"; then
        IGNORADOS=$((IGNORADOS + 1))
      elif _casa_teste "$f"; then
        # Teste novo (A) roda junto dos alterados; teste apagado (D) não tem o que rodar. Só o que não é A, M nem D recomeça.
        case "$st" in
          M | A) vistos["$f"]=1 ;;
          D) IGNORADOS=$((IGNORADOS + 1)) ;;
          *) MOTIVO="o commit mudou e um teste mudou de forma não prevista ($st): $f"; return 1 ;;
        esac
      elif [ "${SUITE_FAIXA2:-0}" != 1 ]; then
        MOTIVO="o commit mudou e o diff toca arquivo fora dos testes: $f"; return 1
      elif [ "${SUITE_EXIGIR_COMPLETA:-0}" = 1 ]; then
        MOTIVO="o diff toca código ($f) e SUITE_EXIGIR_COMPLETA=1 exige a rodada inteira"; return 1
      elif [ -z "${SUITE_MAPA_E2E:-}" ]; then
        MOTIVO="o diff toca código ($f) e, sem SUITE_MAPA_E2E (mapa de áreas), código conta como base comum"; return 1
      elif ! _specs_do_mapa "$f" >/dev/null; then
        MOTIVO="o diff toca código fora do mapa de E2E: $f"; return 1
      else
        codigo["$f"]=1
      fi
    done < <(git diff -z --name-status --no-renames "$c" HEAD)
    COMMITS_ACEITOS="$COMMITS_ACEITOS $c"
  done < <(if [ -n "${CLASSIFICAR_DESDE:-}" ]; then echo "$CLASSIFICAR_DESDE"; else awk -v h="$COMMIT" '$3 != h {print $3}' "$ESTADO" | sort -u; fi)
  mapfile -t ALTERADOS < <(printf '%s\n' "${!vistos[@]}" | sed '/^$/d' | sort)
  mapfile -t ALTERADOS_CODIGO < <(printf '%s\n' "${!codigo[@]}" | sed '/^$/d' | sort)
  mapfile -t MIGRACOES < <(printf '%s\n' "${!migr[@]}" | sed '/^$/d' | sort)
  if [ "${#MIGRACOES[@]}" -gt 0 ]; then _cadeia_migracao || return 1; fi
  if [ "${#ALTERADOS_CODIGO[@]}" -gt 0 ] || [ "${#MIGRACOES[@]}" -gt 0 ]; then FAIXA=2; else FAIXA=1; fi
}

# _cadeia_migracao: roda o gancho SUITE_MIGRACAO_DEPENDENTES com as migrações do diff (perfil banco) e liga cada objeto
# da cadeia aos testes de SUITE_MAPA_OBJETOS. Preenche OBJETOS e TESTES_OBJETOS; status 1 com MOTIVO quando a suíte
# tem de rodar inteira (na dúvida, tudo).
_cadeia_migracao() {
  local saida obj linha n_areas=0 limite="${SUITE_MIGRACAO_MAX_AREAS:-3}"; local -a cmd; local -A areas=() testes=()
  saida="$LOG.dependentes"
  read -r -a cmd <<<"$SUITE_MIGRACAO_DEPENDENTES"
  # O gancho grava os objetos em SUITE_SAIDA_GANCHO (#181): sob a fila, o stdout da etapa vai para o log dela e o
  # que chega aqui é a linha "OK ..." da fila; e o reuso da fila pularia o gancho, por isso --sem-reuso.
  rm -f "$saida"
  local rc=0
  if [ "${FILA_POR_ETAPA:-0}" = 1 ]; then
    SUITE_SAIDA_GANCHO="$saida" fila-testes --nome "$FILA_NOME" --perfil banco --sem-reuso ${FILA_MAX:+--max "$FILA_MAX"} \
      -- "${cmd[@]}" "${MIGRACOES[@]}" >>"$saida.fila" 2>>"$saida.erros" || rc=$?
  else
    SUITE_SAIDA_GANCHO="$saida" "${cmd[@]}" "${MIGRACOES[@]}" >"$saida.stdout" 2>>"$saida.erros" || rc=$?
    # Gancho antigo, que só imprime: sem a fila, o stdout é a saída dele.
    [ -e "$saida" ] || mv "$saida.stdout" "$saida"
    rm -f "$saida.stdout"
  fi
  if [ "$rc" != 0 ]; then
    MOTIVO="o commit mudou e a cadeia de dependentes da migração não se montou (gancho saiu com erro; ver $saida.erros)"; return 1
  fi
  if [ ! -e "$saida" ]; then
    MOTIVO="o commit mudou e o gancho não gravou os objetos em SUITE_SAIDA_GANCHO (sob a fila, o stdout não chega ao motor)"; return 1
  fi
  linha="$(grep -m1 '^TUDO' "$saida")"
  if [ -n "$linha" ]; then linha="${linha#TUDO:}"; MOTIVO="o commit mudou e a migração exige a suíte inteira: ${linha# }"; return 1; fi
  mapfile -t OBJETOS < <(sed 's/[[:space:]]*$//; s/^[[:space:]]*//' "$saida" | grep -v '^#' | sed '/^$/d' | sort -u)
  if [ "${#OBJETOS[@]}" -eq 0 ]; then MOTIVO="o commit mudou e o gancho não listou nenhum objeto da migração (cadeia vazia)"; return 1; fi
  for obj in "${OBJETOS[@]}"; do
    if _casa_lista "${SUITE_OBJETOS_BASE:-}" "$obj"; then MOTIVO="o commit mudou e a migração toca objeto da base comum: $obj"; return 1; fi
    local entrada padrao achou=0; local -a entradas lista
    IFS=';' read -r -a entradas <<<"${SUITE_MAPA_OBJETOS:-}"
    for entrada in "${entradas[@]}"; do
      [[ $entrada == *=* ]] || continue
      padrao="${entrada%%=*}"; padrao="${padrao#"${padrao%%[![:space:]]*}"}"
      # shellcheck disable=SC2053  # o padrão é glob de propósito
      if [[ $obj == $padrao ]]; then
        # Área = a lista de testes (padrões com a mesma lista são a mesma área).
        achou=1; read -r -a lista <<<"${entrada#*=}"; areas["${lista[*]:-(sem testes)}"]=1
        for linha in "${lista[@]}"; do testes["$linha"]=1; done
      fi
    done
    [ "$achou" = 1 ] || { MOTIVO="o commit mudou e a migração alcança objeto sem teste no mapa de objetos: $obj"; return 1; }
  done
  n_areas="${#areas[@]}"
  if [ "$n_areas" -gt "$limite" ]; then
    MOTIVO="o commit mudou e a migração alcança $n_areas áreas do mapa de objetos (limite $limite): usada por muitas áreas"; return 1
  fi
  mapfile -t TESTES_OBJETOS < <(printf '%s\n' "${!testes[@]}" | sed '/^$/d' | sort)
}

# Quantas etapas do estado serão aproveitadas (pelas regras de ja_verde).
_n_aproveitadas() {
  local nome n=0
  while IFS= read -r nome; do ja_verde "$nome" && n=$((n + 1)); done < <(awk '{print $1}' "$ESTADO" | sort -u)
  echo "$n"
}

# Fila por etapa (v3r-ia#100): com FILA_POR_ETAPA=1 cada pedaço entra na fila sozinho, com o perfil dele.
na_fila() {
  local perfil="$1"; shift
  if [ "${FILA_POR_ETAPA:-0}" = 1 ]; then
    FILA_TESTES_AO_VIVO="${FILA_TESTES_AO_VIVO:-1}" fila-testes --nome "$FILA_NOME" --perfil "$perfil" ${FILA_MAX:+--max "$FILA_MAX"} -- "$@"
    local rc=$?
    [ "$rc" != 64 ] || _avisar_fila_antiga "$perfil"
    return "$rc"
  else
    "$@"
  fi
}
# _avisar_fila_antiga <perfil>: a fila saiu com 64 (uso errado). Se o uso que ela imprime não traz o perfil, diz o motivo na
# etapa (stdout) e na saída da suíte; se traz, o 64 foi do comando e nada se diz (v3r-ia#128).
_avisar_fila_antiga() {
  local uso msg
  uso="$(fila-testes --perfil "$1" </dev/null 2>&1 | grep -m1 '^uso: fila-testes')"
  [ -n "$uso" ] && ! grep -qE "[ |]$1[]|]" <<<"$uso" || return 0
  msg="FILA ANTIGA: a fila-testes desta máquina não conhece o perfil \"$1\"; a etapa não rodou. Atualize a fila-testes ($(command -v fila-testes)) pela V3RIA e use --retomar."
  echo "$msg"; echo "$msg" >&"${MOTOR_SAIDA:-2}"
}
# processos [padrão-sem-fila]: quantos processos usar. Com a fila, o que ela entrega (1 sem); sem ela, FILA_TESTES_PROCESSOS ou o padrão.
processos() { if [ "${FILA_POR_ETAPA:-0}" = 1 ]; then echo "${FILA_TESTES_PROCESSOS:-1}"; else echo "${FILA_TESTES_PROCESSOS:-${1:-1}}"; fi; }
pausada() { [ -e "$PAUSA" ]; }
# O pedaço já passou (0)? Vale a última linha dele: no commit atual, ou num commit aceito pela faixa 1, ou pela
# faixa 2 se o nome casa com SUITE_APROVEITA_FAIXA2.
ja_verde() {
  [ "$RETOMAR" = 1 ] || return 1
  local cod com
  read -r cod com < <(awk -v n="$1" '$1 == n {l = $2 " " $3} END {print l}' "$ESTADO")
  [ "${cod:-}" = 0 ] || return 1
  [ "$com" = "$COMMIT" ] && return 0
  [[ " $COMMITS_ACEITOS " == *" $com "* ]] || return 1
  if [ "$FAIXA" = 2 ]; then
    _casa_lista "${SUITE_APROVEITA_FAIXA2:-}" "$1" || return 1
    # A faixa 2 roda todos os E2E e, com migração, a instalação do zero e as migrações (v3r-ia#122).
    _casa_lista "${SUITE_ETAPAS_E2E-e2e-*}" "$1" && return 1
    [ "${#MIGRACOES[@]}" -gt 0 ] && _casa_lista "${SUITE_ETAPAS_MIGRACAO-instalacao* migracoes* base-antiga* guardas-*}" "$1" && return 1
  fi
  return 0
}
# _dispensada <nome>: na rodada dirigida, as etapas de SUITE_APROVEITA_FAIXA2 (aceites inteiros) não rodam; E2E e
# etapas de migração rodam sempre.
_dispensada() {
  [ "${DIRIGIDA:-0}" = 1 ] && _casa_lista "${SUITE_APROVEITA_FAIXA2:-}" "$1" || return 1
  _casa_lista "${SUITE_ETAPAS_E2E-e2e-*}" "$1" && return 1
  _casa_lista "${SUITE_ETAPAS_MIGRACAO-instalacao* migracoes* base-antiga* guardas-*}" "$1" && return 1
  return 0
}
# _verde_neste_commit <nome>: a última linha do pedaço no estado é 0 no commit atual (vale também fora da retomada).
_verde_neste_commit() { awk -v n="$1" -v c="$COMMIT" '$1 == n {r = ($2 == "0" && $3 == c)} END {exit !r}' "$ESTADO"; }
# Idem, mas só no commit atual (para a etapa de testes alterados, cuja lista muda a cada commit).
ja_verde_aqui() { [ "$RETOMAR" = 1 ] && awk -v n="$1" -v c="$COMMIT" '$1 == n {r = ($2 == "0" && $3 == c)} END {exit !r}' "$ESTADO"; }
registrar() { echo "$1 $2 $COMMIT" >>"$ESTADO"; }
sair_pausada() {
  echo "=== pausada $(date '+%Y-%m-%d %H:%M:%S')" >>"$LOG"
  echo "pausada; retome com: $SCRIPT_DO_PROJETO $PASTA $LOG --retomar"
  exit "$CODIGO_PAUSA"
}

# pedaco <nome> <perfil> <comando...>: pula se já verde, para se pausada, senão roda na fila e registra ao terminar.
pedaco() {
  local nome="$1" perfil="$2"; shift 2
  if _dispensada "$nome"; then echo "=== $nome (dispensada: rodada dirigida)" >>"$LOG"; return 0; fi
  if _fora_da_prova "$nome"; then echo "=== $nome (fora da $(_recorte))" >>"$LOG"; return 0; fi
  if ja_verde "$nome"; then
    if ja_verde_aqui "$nome"; then echo "=== $nome (pulado: verde no mesmo commit)" >>"$LOG"
    else
      echo "=== $nome (pulado: verde em commit anterior aproveitado)" >>"$LOG"
      # Só banco e navegador se aproveitam sem desqualificar a reduzida; unitario, pesado e perfil que surgir, não (v3r-ia#128).
      if [ "$FAIXA" = 2 ]; then
        case "$perfil" in banco | navegador | banco-navegador) ;; unitario) UNIDADE_APROVEITADA+=("$nome") ;; *) PESADA_APROVEITADA+=("$nome") ;; esac
      fi
    fi
    return 0
  fi
  if pausada; then sair_pausada; fi
  _rodar "$nome" "$perfil" "$@"
}
_rodar() {
  local nome="$1" perfil="$2"; shift 2
  local t0=$SECONDS rc nota="" ok=""; local -a pendentes=()
  if [ -n "${_POR_ARQUIVO:-}" ]; then
    mkdir -p "$LOG.arquivos"; ok="$LOG.arquivos/$nome@$COMMIT"
    _pendentes "$nome" "$_POR_ARQUIVO"
  fi
  echo "=== $nome$nota" >>"$LOG"
  local ini; ini="$(stat -c %s "$LOG")"
  _preparar_artefatos "$nome"
  local antes=0; [ -s "$ok" ] && antes="$(wc -l <"$ok")"
  SUITE_ARQUIVOS_OK="$ok" _executar "$nome" na_fila "$perfil" "$@" "${pendentes[@]}" >>"$LOG"; rc=$?
  if [ "$rc" = 0 ] && [ "$perfil" = pesado ]; then echo "$nome $COMMIT - sem-teste" >>"$LOG.testes"
  elif [ "$rc" = 0 ]; then
    local motivo="${_VAZIA_OK:-}" n
    [ "${#pendentes[@]}" -gt 0 ] && motivo="retomada por arquivo: os demais já passaram"
    [[ " $* " == *" --shard"* ]] && motivo="${motivo:-fatia}"
    n="$(tail -c +"$((ini + 1))" "$LOG" | _contar_testes)"
    # O relator da casa grava cada arquivo que passou: prova de execução quando a saída não se conta.
    if [ "$n" = "?" ] && [ -s "$ok" ] && [ "$(wc -l <"$ok")" -gt "$antes" ]; then n=$(($(wc -l <"$ok") - antes)); fi
    _conferir_vazia "$nome" "$n" "$motivo" >>"$LOG" || rc=1
  else echo "$nome $COMMIT - falhou" >>"$LOG.testes"; fi
  registrar "$nome" "$rc"; echo "tempo $nome: $((SECONDS-t0))s" >>"$LOG.tempos"
  _guardar_falha "$nome" "$rc" "$ini"
  [ "$rc" = 0 ] || _parar_na_falha "$nome"
}

# _executar <nome> <comando...>: roda o comando com stdout e stderr passando pelo vigia de falhas (para o stdout), mede o
# tempo e, com SUITE_ORCAMENTO_MEMORIA, o pico de memória; grava a medida em <log>.medidas. Devolve o código do comando.
_executar() {
  local nome="$1"; shift
  local t0=$SECONDS rc pidf="" amostrador="" pico=""
  if [ -n "${SUITE_ORCAMENTO_MEMORIA:-}" ]; then
    pidf="$(mktemp "$SUITE_TMP/etapa-XXXXXX")"
    _amostrar_memoria "$pidf" </dev/null >/dev/null 2>&1 &
    amostrador=$!
  fi
  ( [ -z "$pidf" ] || echo "$BASHPID" >"$pidf"; "$@" ) 2>&1 | _vigia "$nome"
  rc=${PIPESTATUS[0]}
  if [ -n "$amostrador" ]; then
    kill "$amostrador" 2>/dev/null; wait "$amostrador" 2>/dev/null
    pico="$(cat "$pidf.pico" 2>/dev/null)"; rm -f "$pidf" "$pidf.pico"
    [ -n "$pico" ] && pico=$(((pico + 1023) / 1024))
  fi
  echo "$nome $((SECONDS - t0)) ${pico:--} ${SUITE_ORCAMENTO_TEMPO:--} ${SUITE_ORCAMENTO_MEMORIA:--}" >>"$LOG.medidas"
  return "$rc"
}

# _log_da_fila: da saída na entrada, o log que a fila apontou na última linha dela ("...; log: <arquivo>)"); nada, se não há.
_log_da_fila() { sed -n 's/.*log: \([^)]*\)).*/\1/p' | tail -1; }
# _contar_testes: quantos testes a saída (na entrada) mostra EXECUTADOS, somando os executores; "?" quando nenhum resumo
# conhecido aparece nela nem no log que a fila aponta. Formatos conferidos com saídas reais: tests/fixtures/suite-saidas/.
_contar_testes() {
  local saida n arq
  saida="$(cat | tr -d '\000')"
  n="$(_somar_resumos <<<"$saida")"
  if [ "$n" = "?" ]; then
    arq="$(_log_da_fila <<<"$saida")"
    [ -n "$arq" ] && [ -r "$arq" ] && n="$(_somar_resumos <"$arq")"
  fi
  echo "$n"
}
_somar_resumos() {
  LC_ALL=C awk '
    function num(re,   v) { if (!match($0, re)) return 0; v = substr($0, RSTART, RLENGTH); gsub(/[^0-9]/, "", v); return v + 0 }
    { gsub(/\033\[[0-9;]*[A-Za-z]/, ""); sub(/\r$/, "") }
    /^(OK|FALHOU) .*log: / { next }                                        # linha da própria fila
    /^[^ ]+ [^ ]+: / { sub(/^[^ ]+ [^ ]+: /, "") }                         # "pacote script: " do pnpm -r
    # pnpm -r: depois de "Scope:", nenhuma linha quer dizer que nenhum pacote tinha o script (Katatu#171).
    /^Scope: [0-9]+ of [0-9]+ workspace projects/ { escopo = 1; next }
    /[^ \t]/ { escopo = 0 }
    # vitest
    /^ *Tests +no tests$/ || /^No test files found, exiting with code/ { achou = 1; next }
    /^ *Tests +[0-9]+ [a-z].*\([0-9]+\)$/ { achou = 1; n += num("\\([0-9]+\\)$") - num("[0-9]+ skipped") - num("[0-9]+ todo"); next }
    # Playwright
    /^ +[0-9]+ (passed|failed|flaky|skipped|interrupted|did not run)( \([0-9.]+(ms|s|m|h)\))?$/ {
      achou = 1; if ($2 ~ /^(passed|failed|flaky)$/) n += $1; next }
    # PHPUnit e paratest
    /^OK \([0-9]+ tests?, [0-9]+ assertions?\)$/ { achou = 1; n += num("[0-9]+ test"); next }
    /^No tests executed!$/ { achou = 1; next }
    /^Tests: [0-9]+, Assertions: [0-9]+/ { achou = 1; n += num("^Tests: [0-9]+") - num("Skipped: [0-9]+") - num("Incomplete: [0-9]+"); next }
    # pytest
    /^(=+ )?no tests ran in [0-9.]+s/ { achou = 1; next }
    /^(=+ )?[0-9]+ [a-z]+(, [0-9]+ [a-z]+)* in [0-9.]+s/ {
      achou = 1; n += num("[0-9]+ passed") + num("[0-9]+ failed") + num("[0-9]+ xfailed") + num("[0-9]+ xpassed"); next }
    # unittest: "Ran N tests", e os pulados na linha do veredito
    /^Ran [0-9]+ tests? in [0-9.]+s$/ { achou = 1; ran = $2; n += ran; next }
    /^(OK|FAILED) \(.*skipped=[0-9]+/ { if (ran) n -= num("skipped=[0-9]+"); ran = 0; next }
    # node --test
    /^(#|\342\204\271) (pass|fail) [0-9]+$/ { achou = 1; n += $3; next }
    END { if (achou) print n + 0; else if (escopo) print 0; else print "?" }'
}
# _conferir_vazia <etapa> <contagem> <motivo para aceitar a etapa vazia>: anota a contagem em <log>.testes. Status 1, com a
# mensagem no log (stdout) e na saída da suíte, quando a etapa terminou com 0 sem executar teste e nada a justifica (#206).
_conferir_vazia() {
  local nome="$1" n="$2" sit="${3:-}" msg
  _casa_lista "${SUITE_ETAPAS_SEM_TESTE-tipos* lint* build* typecheck*}" "$nome" && return 0
  if [ "$n" = "?" ]; then sit="nao-contada"
  elif [ "$n" -gt 0 ]; then sit="executada"
  elif _casa_lista "${SUITE_ETAPAS_VAZIAS:-}" "$nome"; then sit="declarada em SUITE_ETAPAS_VAZIAS"
  elif [ -z "$sit" ]; then sit="vazia"
  fi
  echo "$nome $COMMIT $n $sit" >>"$LOG.testes"
  [ "$sit" = vazia ] || return 0
  msg="$(_texto_vazia "$nome")"; echo "$msg"; echo "$msg" >&"${MOTOR_SAIDA:-2}"
  return 1
}
_texto_vazia() { echo "VAZIA: $1 terminou com sucesso sem executar nenhum teste; conta como falha. Corrija o comando ou a configuração da etapa; se ela é vazia de propósito, declare o nome em SUITE_ETAPAS_VAZIAS (ou em SUITE_ETAPAS_SEM_TESTE, se não é de teste)."; }
# _ultimas_contagens: a última linha de cada etapa em <log>.testes, na ordem em que apareceram.
_ultimas_contagens() {
  [ -s "$LOG.testes" ] || return 0
  awk '{ l[$1] = $0; if (!($1 in o)) { o[$1] = ++k; nomes[k] = $1 } } END { for (j = 1; j <= k; j++) print l[nomes[j]] }' "$LOG.testes"
}
# _conferir_fatias: fatia vazia só é legítima se outra do mesmo prefixo ("<prefixo>-<n>") executou teste ou não se contou
# (também a verde de rodada anterior ao motor 1.12.0, sem contagem). Todas vazias: ficam vermelhas.
_conferir_fatias() {
  local nome msg
  while IFS= read -r nome; do
    msg="$(_texto_vazia "$nome")"; echo "$msg" >>"$LOG"; echo "$msg"
    echo "$nome $COMMIT 0 vazia" >>"$LOG.testes"; registrar "$nome" 1
    mkdir -p "$LOG.falhas"; echo "$msg" >"$LOG.falhas/$nome.log"
  done < <(awk '
    function prefixo(x) { sub(/-?[0-9]+$/, "", x); return x }
    NR == FNR { n[$1] = $3; s[$1] = $4; next }
    { visto[$1] = 1 }
    END {
      for (x in visto) if (!(x in n) || n[x] != "0") cheio[prefixo(x)] = 1
      for (x in visto) if (s[x] == "fatia" && !(prefixo(x) in cheio)) print x
    }' <(cat "$LOG.testes" 2>/dev/null; echo "- - - -") "$ESTADO" | sort -V)
}
# _avisar_contagem: no resumo, as etapas que não executaram teste e foram aceitas, e as que o motor não soube contar.
_avisar_contagem() {
  local aceitas nao
  aceitas="$(_ultimas_contagens | awk '$3 == "0" && $4 != "vazia" { x = $1; sub(/^[^ ]+ [^ ]+ [^ ]+ /, "")
    if ($0 == "fatia") $0 = "fatia vazia, há outras com teste"; printf "%s%s (%s)", (k++ ? ", " : ""), x, $0 }')"
  nao="$(_ultimas_contagens | awk '$4 == "nao-contada" { printf "%s%s", (k++ ? ", " : ""), $1 }')"
  [ -z "$aceitas" ] || echo "AVISO: sem teste executado, sem reprovar: $aceitas"
  [ -z "$nao" ] || echo "AVISO: não consegui contar os testes destas etapas pela saída; confira se elas rodaram teste: $nao. Etapa que não é de teste: declare em SUITE_ETAPAS_SEM_TESTE."
}

# _parar_na_falha <etapa>: na checagem, a etapa vermelha é repetida uma vez (teste instável) e, se seguir vermelha,
# encerra a checagem (motor_finalizar sai 1). Fora da checagem, nada.
_parar_na_falha() {
  [ "${CHECAGEM:-0}" = 1 ] || return 0
  _repetir_uma_vez "$1" && return 0
  echo "checagem: parou na primeira falha ($1)" | tee -a "$LOG"
  motor_finalizar
}
# _testes_que_falharam <arquivo>: testes das linhas de falha (caminho *.test.*/*.spec.*, com :linha), sem repetição.
_testes_que_falharam() {
  grep -E "${SUITE_PADRAO_FALHA:-$SUITE_PADRAO_FALHA_PADRAO}" "$1" 2>/dev/null \
    | grep -oE '[A-Za-z0-9_./@-]+\.(test|spec)\.[cm]?[jt]sx?(:[0-9]+)?' | sort -u
}
# _repetir_uma_vez <etapa>: roda de novo, uma vez, cada teste que falhou na etapa, pelo comando de SUITE_REPETIR.
# Todos passaram: a etapa fica verde (registrada 0) e os testes vão a <log>.instaveis; status 0. Senão, status 1.
_repetir_uma_vez() {
  local nome="$1" perfil t ok=1; local -a cmd=() testes=()
  grep -qxF "$nome $COMMIT" "$LOG.repetidas" 2>/dev/null && return 1
  _comando_repetir "$nome" || return 1
  perfil="$REP_PERFIL"; cmd=("${REP_CMD[@]}")
  mapfile -t testes < <(_testes_que_falharam "$LOG.falhas/$nome.log")
  [ "${#testes[@]}" -gt 0 ] || { echo "repetir $nome: nenhum teste identificado na falha; segue vermelha" >>"$LOG"; return 1; }
  if [ "${#testes[@]}" -gt "${SUITE_REPETIR_MAX:-10}" ]; then
    echo "repetir $nome: ${#testes[@]} testes falharam (máximo ${SUITE_REPETIR_MAX:-10}); segue vermelha" >>"$LOG"; return 1
  fi
  echo "$nome $COMMIT" >>"$LOG.repetidas"
  export SUITE_ARTEFATOS="$LOG.artefatos/$nome-repetido"; mkdir -p "$SUITE_ARTEFATOS"
  local saida="$LOG.falhas/$nome.repetido.log" arq log_fila
  for t in "${testes[@]}"; do
    echo "=== repetir $nome $t" >>"$LOG"
    _executar "repetir-$nome" na_fila "$perfil" "${cmd[@]}" "$t" >"$saida" || ok=0
    cat "$saida" >>"$LOG"
    [ "$ok" = 1 ] || break
    # Só vale a repetição que de fato rodou o teste (#188): a saída dela, ou o log da fila que ela aponta, cita o
    # arquivo. Comando que sai 0 sem rodar nada (configuração que não inclui o arquivo, passWithNoTests) não prova.
    arq="${t%%:*}"; arq="${arq##*/}"
    log_fila="$(_log_da_fila <"$saida")"
    # O vitest sem arquivo a rodar também o cita ("filter: <arquivo>"): contagem zero não prova (#206).
    if [ "$(_contar_testes <"$saida")" = 0 ]; then
      echo "repetir $nome: a repetição de $t saiu 0 sem executar nenhum teste; segue vermelha" >>"$LOG"; ok=0; break
    fi
    if ! grep -qF -- "$arq" "$saida" && ! { [ -n "$log_fila" ] && grep -qF -- "$arq" "$log_fila" 2>/dev/null; }; then
      echo "repetir $nome: a repetição saiu 0 sem mostrar $t (não rodou o teste?); segue vermelha" >>"$LOG"; ok=0; break
    fi
  done
  rm -f "$saida"
  if [ "$ok" = 0 ]; then echo "repetir $nome: não passou na repetição; segue vermelha" >>"$LOG"; return 1; fi
  rm -rf "$SUITE_ARTEFATOS"
  for t in "${testes[@]}"; do echo "$nome $t" >>"$LOG.instaveis"; done
  echo "repetir $nome: passou na repetição; instável: ${testes[*]}" >>"$LOG"
  registrar "$nome" 0
}
# _comando_repetir <etapa>: o comando de SUITE_REPETIR para a etapa, em REP_PERFIL e REP_CMD; status 1 se não há.
_comando_repetir() {
  local entrada padrao; local -a entradas cmd=()
  IFS=';' read -r -a entradas <<<"${SUITE_REPETIR:-}"
  for entrada in "${entradas[@]}"; do
    [[ $entrada == *=* ]] || continue
    padrao="${entrada%%=*}"; padrao="${padrao#"${padrao%%[![:space:]]*}"}"
    # shellcheck disable=SC2053  # o padrão é glob de propósito
    if [[ $1 == $padrao ]]; then read -r -a cmd <<<"${entrada#*=}"; break; fi
  done
  [ "${#cmd[@]}" -ge 2 ] || return 1
  REP_PERFIL="${cmd[0]}"; REP_CMD=("${cmd[@]:1}")
}
# _registrar_falhas: guarda em $SUITE_ESTADO/falhas.hist os testes das etapas que falharam nesta rodada (#194).
_registrar_falhas() {
  local hist="$SUITE_ESTADO/falhas.hist" f etapa
  [ "${PROVA:-0}" = 0 ] && [ "${CHECAGEM:-0}" = 0 ] || return 0
  mkdir -p "$SUITE_ESTADO" 2>/dev/null || return 0
  for f in "$LOG.falhas/"*.log; do
    [ -f "$f" ] || continue
    case "$f" in *.repetido.log) continue ;; esac
    etapa="${f##*/}"; etapa="${etapa%.log}"
    _testes_que_falharam "$f" | awk -v e="$etapa" -v c="$COMMIT" '{print e, $0, c}'
  done | sort -u >"$hist.novo"
  if [ -s "$hist.novo" ]; then mv "$hist.novo" "$hist"; else rm -f "$hist.novo" "$hist"; fi
}
# _teste_no_commit_atual <arquivo[:linha]> <commit>: o teste guardado no histórico, válido no commit atual (#539 do Katatu).
# A linha só vale se o arquivo não mudou desde o commit da falha; senão (ou sem commit, histórico antigo) vai o arquivo
# inteiro, porque a linha pode ter andado e o Playwright responde "No tests found". Arquivo que sumiu: status 1, sai da lista.
_teste_no_commit_atual() {
  local t="$1" c="${2:-}" arq="${1%%:*}"
  [ -f "$arq" ] || return 1
  if [ "$t" != "$arq" ] && { [ -z "$c" ] || ! git diff --quiet "$c" HEAD -- "$arq" 2>/dev/null; }; then t="$arq"; fi
  printf '%s\n' "$t"
}
# _antecipar: numa rodada nova, roda primeiro os testes que falharam na rodada anterior (#194).
_antecipar() {
  local hist="$SUITE_ESTADO/falhas.hist" etapa t item msg max="${SUITE_REPETIR_MAX:-10}"; local -a lista=()
  [ "${SUITE_ANTECIPAR:-1}" != 0 ] && [ "$RETOMAR" = 0 ] && [ "$PROVA" = 0 ] && [ "$CHECAGEM" = 0 ] || return 0
  [ -s "$hist" ] && [ -n "${SUITE_REPETIR:-}" ] || return 0
  while read -r etapa t c; do
    [ -n "$t" ] && _comando_repetir "$etapa" || continue
    t="$(_teste_no_commit_atual "$t" "$c")" && lista+=("$etapa $t")
  done <"$hist"
  [ "${#lista[@]}" -gt 0 ] || return 0
  [ "${#lista[@]}" -gt "$max" ] && lista=("${lista[@]:0:$max}")
  msg="antecipados: ${#lista[@]} teste(s) que falharam na rodada anterior rodam antes da suíte"
  echo "$msg"; echo "$msg" >>"$LOG"
  for item in "${lista[@]}"; do
    etapa="${item%% *}"; t="${item#* }"; _comando_repetir "$etapa"
    echo "=== antecipar $etapa $t" >>"$LOG"
    _executar "antecipar-$etapa" na_fila "$REP_PERFIL" "${REP_CMD[@]}" "$t" >>"$LOG" && continue
    echo "=== antecipar $etapa $t (repetição)" >>"$LOG"
    _executar "antecipar-$etapa" na_fila "$REP_PERFIL" "${REP_CMD[@]}" "$t" >>"$LOG" && continue
    msg="$t ($etapa) falhou de novo antes da suíte"
    if [ "${SUITE_ANTECIPAR_PARA:-1}" = 0 ]; then echo "AVISO: $msg; seguindo"; echo "AVISO: $msg" >>"$LOG"; continue; fi
    echo "FALHOU: $msg; a rodada parou no início (log: $LOG)"; echo "FALHOU: $msg; rodada parada" >>"$LOG"
    exit 1
  done
}
# _repetir_falhas: no fim da rodada, repete uma vez os testes de cada etapa vermelha.
_repetir_falhas() {
  local nome
  while IFS= read -r nome; do _repetir_uma_vez "$nome" || true; done \
    < <(awk '{r[$1] = $2} END {for (n in r) if (r[n] != "0") print n}' "$ESTADO" | sort)
}
# _instaveis_da_rodada: os testes instáveis desta rodada ("etapa teste"), sem repetição.
_instaveis_da_rodada() { [ -s "$LOG.instaveis" ] && sort -u "$LOG.instaveis"; return 0; }
# _registrar_instaveis: compara os instáveis desta rodada com os da rodada anterior e imprime os que se repetem
# (reincidentes). O histórico ($SUITE_ESTADO/instaveis.hist) guarda só a rodada anterior e esta, e some quando esta não
# tem instável (a sequência se quebra). Retomada da mesma rodada substitui a linha dela. Prova e checagem não entram.
_registrar_instaveis() {
  local hist="$SUITE_ESTADO/instaveis.hist" atuais anterior="" anteriores=""
  [ "${PROVA:-0}" = 0 ] && [ "${CHECAGEM:-0}" = 0 ] || return 0
  atuais="$(_instaveis_da_rodada | awk '{print $2}' | sort -u | paste -sd' ' -)"
  [ -f "$hist" ] && anterior="$(grep -vF -- "$LOG"$'\t' "$hist" | tail -1)"
  if [ -z "$atuais" ]; then rm -f "$hist"; return 0; fi
  mkdir -p "$SUITE_ESTADO" 2>/dev/null || return 0
  { [ -z "$anterior" ] || printf '%s\n' "$anterior"; printf '%s\t%s\n' "$LOG" "$atuais"; } >"$hist.novo" && mv "$hist.novo" "$hist"
  anteriores="${anterior#*$'\t'}"
  [ -n "$anterior" ] && [ -n "$anteriores" ] || return 0
  comm -12 <(tr ' ' '\n' <<<"$atuais" | sort -u) <(tr ' ' '\n' <<<"$anteriores" | sort -u) | sed '/^$/d'
}
# _avisar_instaveis: lista os instáveis para a sessão abrir a issue; com SUITE_ISSUES_REPO, abre (sem duplicar).
_avisar_instaveis() {
  local etapa t titulo
  [ -s "$LOG.instaveis" ] || return 0
  echo "INSTÁVEL: passaram só ao repetir; abra uma issue para cada (regra \"Teste instável\"):"
  while read -r etapa t; do
    echo "  $etapa $t"
    if [ -z "${SUITE_ISSUES_REPO:-}" ] || ! command -v gh >/dev/null; then continue; fi
    titulo="Teste instável: $t"
    if gh issue list -R "$SUITE_ISSUES_REPO" --state open --search "in:title \"$titulo\"" --json title -q '.[].title' 2>/dev/null | grep -qxF "$titulo"; then
      echo "    issue já aberta em $SUITE_ISSUES_REPO"
    elif gh issue create -R "$SUITE_ISSUES_REPO" --title "$titulo" \
         --body "O teste $t falhou na etapa $etapa e passou ao repetir uma vez (commit $COMMIT). Saída da falha: $LOG.falhas/$etapa.log" >/dev/null 2>&1; then
      echo "    issue aberta em $SUITE_ISSUES_REPO"
    else
      echo "    não consegui abrir a issue em $SUITE_ISSUES_REPO; abra à mão"
    fi
  done < <(_instaveis_da_rodada)
}

# _preparar_artefatos <etapa>: pasta própria e vazia para os anexos do executor, exportada em SUITE_ARTEFATOS.
_preparar_artefatos() {
  export SUITE_ARTEFATOS="$LOG.artefatos/$1"
  rm -rf "$SUITE_ARTEFATOS"; rm -f "$LOG.falhas/$1.log"; mkdir -p "$SUITE_ARTEFATOS"
}
# _guardar_falha <etapa> <código> <posição no log | arquivo com a saída>: etapa verde apaga os anexos; vermelha guarda a
# saída completa em <log>.falhas/<etapa>.log (do log a partir da posição, ou do arquivo da fatia) e mantém os anexos.
_guardar_falha() {
  local dir="$LOG.artefatos/$1"
  if [ "$2" = 0 ]; then rm -rf "$dir"; rmdir "$LOG.artefatos" 2>/dev/null; return 0; fi
  [ -n "$(find "$dir" -mindepth 1 -print -quit 2>/dev/null)" ] || rmdir "$dir" 2>/dev/null
  mkdir -p "$LOG.falhas"
  if [ -f "$3" ]; then cp "$3" "$LOG.falhas/$1.log"; else tail -c +"$(($3 + 1))" "$LOG" >"$LOG.falhas/$1.log"; fi
}
# _apontar_falhas "<etapa,etapa>": no resumo, onde estão a saída completa e os anexos de cada etapa vermelha.
_apontar_falhas() {
  local nome; local -a nomes
  IFS=',' read -r -a nomes <<<"$1"
  for nome in "${nomes[@]}"; do
    _ultimas_contagens | grep -q "^$nome [^ ]* 0 vazia$" && echo "  $nome: nenhum teste executado"
    [ -s "$LOG.falhas/$nome.log" ] && echo "  saída completa de $nome: $LOG.falhas/$nome.log"
    [ -d "$LOG.artefatos/$nome" ] && echo "  anexos de $nome: $LOG.artefatos/$nome"
  done
  return 0
}

# _vigia <etapa>: repassa a saída linha a linha (o log segue ao vivo) e, na primeira linha de falha, escreve
# "FALHA EM ANDAMENTO: <etapa> <linha>" no log e na saída da suíte, sem esperar a etapa acabar (Katatu#439).
SUITE_PADRAO_FALHA_PADRAO='^ *(×|✘) |Test timed out|Hook timed out'
_vigia() {
  if [ "${SUITE_FALHA_EM_ANDAMENTO:-1}" = 0 ]; then cat; return; fi
  awk -v etapa="$1" -v arq="$LOG" -v saida="cat >&${MOTOR_SAIDA:-2}" -v pad="${SUITE_PADRAO_FALHA:-$SUITE_PADRAO_FALHA_PADRAO}" '
    { print; fflush() }
    !avisou && $0 ~ pad {
      avisou = 1; t = $0; sub(/^ +/, "", t)
      msg = "FALHA EM ANDAMENTO: " etapa " " substr(t, 1, 300)
      print msg >> arq; close(arq); print msg | saida; close(saida)
    }'
}

# _amostrar_memoria <arquivo-do-pid>: espera o pid da etapa no arquivo e grava em <arquivo>.pico o maior RSS (kB) somado
# da árvore de processos dela, a cada SUITE_AMOSTRA_S segundos, até a etapa acabar (ou o amostrador ser encerrado).
_amostrar_memoria() {
  local raiz="" pico=0 kb
  while [ -z "$raiz" ]; do raiz="$(cat "$1" 2>/dev/null)"; [ -n "$raiz" ] || sleep 0.1; done
  while kill -0 "$raiz" 2>/dev/null; do
    kb="$(ps -e -o pid=,ppid=,rss= | awk -v r="$raiz" '
      { pai[$1] = $2; rss[$1] = $3 }
      END { for (p in pai) { q = p; n = 0; while (q != r && (q in pai) && n++ < 64) q = pai[q]; if (q == r) s += rss[p] } print s + 0 }')"
    if [ "${kb:-0}" -gt "$pico" ]; then pico=$kb; echo "$pico" >"$1.pico"; fi
    sleep "${SUITE_AMOSTRA_S:-1}"
  done
}

# pedaco_por_arquivo <nome> <perfil> <padrões> <comando...>: pedaço com retomada por arquivo. <padrões> (glob separados
# por espaço; * casa "/") dizem quais arquivos de teste (git ls-files) são da etapa. O executor grava em
# $SUITE_ARQUIVOS_OK cada arquivo que passou (caminho absoluto ou relativo à pasta do código), uma linha por arquivo.
pedaco_por_arquivo() {
  local nome="$1" perfil="$2" padroes="$3"; shift 3
  _POR_ARQUIVO="$padroes" pedaco "$nome" "$perfil" "$@"
}

# _pendentes <nome> <padrões>: preenche pendentes e nota (de _rodar) com os arquivos da etapa que ainda não passaram.
# Valem os que passaram no commit atual e, com commit novo, pelas regras das faixas; testes alterados rodam de novo.
_pendentes() {
  local nome="$1" f c p; local -A passou=(); local -a todos=()
  for f in "$LOG.arquivos/$nome@"*; do
    [ -f "$f" ] || continue
    c="${f##*@}"
    if [ "$c" != "$COMMIT" ]; then
      [ "$RETOMAR" = 1 ] && [[ " $COMMITS_ACEITOS " == *" $c "* ]] || continue
      if [ "$FAIXA" = 2 ]; then _casa_lista "${SUITE_APROVEITA_FAIXA2:-}" "$nome" || continue; fi
    fi
    while IFS= read -r p; do
      p="${p#"$PASTA"/}"; [ -n "$p" ] && passou["$p"]=1
    done <"$f"
  done
  for p in "${ALTERADOS[@]}"; do p="${p#"$PREFIXO_GIT"}"; unset 'passou[$p]'; done
  [ "${#passou[@]}" -gt 0 ] || return 0
  while IFS= read -r -d '' p; do _casa_lista "$2" "$p" && todos+=("$p"); done < <(git ls-files -z 2>/dev/null)
  for p in "${todos[@]}"; do [ -n "${passou[$p]:-}" ] || pendentes+=("$p"); done
  if [ "${#pendentes[@]}" -eq 0 ]; then
    nota=" (retomada por arquivo: todos os ${#todos[@]} arquivos já passaram; roda inteira)"
  else
    nota=" (retomada por arquivo: ${#pendentes[@]} de ${#todos[@]} arquivos; os demais já passaram)"
  fi
}

# testes_alterados <nome> <perfil> <padrão> <comando...>: na retomada que aproveitou etapas por diff só em testes,
# roda <comando> seguido dos arquivos alterados que casam com <padrão> (glob; * casa "/"). Sem arquivo, não faz nada.
testes_alterados() {
  local nome="$1" perfil="$2" padrao="$3" f; shift 3
  local -a arqs=()
  # shellcheck disable=SC2053  # o padrão é glob de propósito
  for f in "${ALTERADOS[@]}"; do [[ $f == $padrao ]] && arqs+=("$f"); done
  [ "${#arqs[@]}" -gt 0 ] || return 0
  for f in "${arqs[@]}"; do COBERTOS["$f"]=1; done
  if ja_verde_aqui "$nome"; then echo "=== $nome (pulado: verde no mesmo commit)" >>"$LOG"; return 0; fi
  if pausada; then sair_pausada; fi
  _VAZIA_OK="$SEM_AFETADO" _rodar "$nome" "$perfil" "$@" "${arqs[@]}"
}

# _so_faixa2 <nome> <perfil> <comando...>: roda só na faixa 2; pula se já verde neste commit.
_so_faixa2() {
  local nome="$1" perfil="$2"; shift 2
  [ "$FAIXA" = 2 ] || return 0
  [ "${CHECAGEM:-0}" = 1 ] || ! _fora_da_prova "$nome" || return 0
  if ja_verde_aqui "$nome"; then echo "=== $nome (pulado: verde no mesmo commit)" >>"$LOG"; return 0; fi
  if pausada; then sair_pausada; fi
  _rodar "$nome" "$perfil" "$@"
}
# testes_afetados <nome> <perfil> <comando...>: na faixa 2, os testes afetados pelo código alterado, escolhidos pelo
# comando ($SUITE_BASE_COMMIT é o commit mais antigo do estado). Para aceites, prefira aceites_afetados (Katatu#439).
testes_afetados() { _VAZIA_OK="$SEM_AFETADO" _so_faixa2 "$@"; }
# aceites_afetados <nome> <perfil> <comando...>: na faixa 2, <comando> seguido dos testes do SUITE_MAPA_ACEITE para o
# código alterado. Algum arquivo fora do mapa (ou mapa vazio): <comando> sem arquivos, que roda todos. Área sem teste
# no mapa: nada. O comando pode ser um script do projeto (ex.: separar os testes pesados e rodá-los um por vez).
aceites_afetados() {
  local nome="$1" perfil="$2" f; shift 2
  [ "$FAIXA" = 2 ] || return 0
  if [ "${PROVA:-0}" = 1 ]; then
    if [ -n "$PROVA_TUDO" ]; then
      ja_verde_aqui "$nome" || echo "$nome: a cadeia exige tudo ($PROVA_TUDO); rodam todos os aceites" >>"$LOG"
      _NA_PROVA=1 _so_faixa2 "$nome" "$perfil" "$@"; return
    fi
    [ "${#TESTES_OBJETOS[@]}" -gt 0 ] || return 0
    _VAZIA_OK="$SEM_AFETADO" _NA_PROVA=1 _so_faixa2 "$nome" "$perfil" "$@" "${TESTES_OBJETOS[@]}"; return
  fi
  if [ "${CHECAGEM:-0}" = 1 ] && [ -n "$PROVA_TUDO" ]; then
    ja_verde_aqui "$nome" || echo "$nome: a cadeia da migração exige tudo ($PROVA_TUDO); rodam todos os aceites" >>"$LOG"
    _so_faixa2 "$nome" "$perfil" "$@"; return
  fi
  local -a fora=() testes=()
  for f in "${ALTERADOS_CODIGO[@]}"; do
    _specs_do_mapa "$f" SUITE_MAPA_ACEITE >/dev/null || fora+=("$f")
  done
  if [ "${#fora[@]}" -gt 0 ]; then
    ja_verde_aqui "$nome" || echo "$nome: ${#fora[@]} arquivo(s) fora do mapa de aceite (ex.: ${fora[0]}); rodam todos" >>"$LOG"
    _so_faixa2 "$nome" "$perfil" "$@"; return
  fi
  mapfile -t testes < <({ for f in "${ALTERADOS_CODIGO[@]}"; do _specs_do_mapa "$f" SUITE_MAPA_ACEITE; done
    printf '%s\n' "${TESTES_OBJETOS[@]}"; } | sed '/^$/d' | sort -u)
  [ "${#testes[@]}" -gt 0 ] || return 0
  _VAZIA_OK="$SEM_AFETADO" _so_faixa2 "$nome" "$perfil" "$@" "${testes[@]}"
}
# e2e_afetados <nome> <perfil> <comando...>: na faixa 2, <comando> seguido das specs do SUITE_MAPA_E2E
# para o código alterado. Sem spec no mapa, não faz nada.
# Desde a 1.8.0 (v3r-ia#122) a faixa 2 roda todos os E2E nas etapas deles: e2e_afetados só registra isso no log.
e2e_afetados() {
  [ "$FAIXA" = 2 ] || return 0
  if [ "${CHECAGEM:-0}" = 1 ]; then
    local nome="$1" perfil="$2" f; shift 2; local -a specs=()
    mapfile -t specs < <(for f in "${ALTERADOS_CODIGO[@]}"; do _specs_do_mapa "$f"; done | sed '/^$/d' | sort -u)
    [ "${#specs[@]}" -gt 0 ] || return 0
    _VAZIA_OK="$SEM_AFETADO" _so_faixa2 "$nome" "$perfil" "$@" "${specs[@]}"; return
  fi
  echo "=== $1 (todos os E2E rodam nas etapas deles: ${SUITE_ETAPAS_E2E-e2e-*})" >>"$LOG"
}
# fluxos_criticos <perfil> <comando...>: na faixa 2, E2E curto dos fluxos críticos; nunca aproveitado de commit anterior.
fluxos_criticos() { local perfil="$1"; shift; _so_faixa2 fluxos-criticos "$perfil" "$@"; }

# fatias_paralelas <prefixo> <n> <paralelismo> <funcao>: fatias <prefixo>-1..n, <paralelismo> por vez; cada uma é o
# pedaço <prefixo>-i, registrado ao terminar. A saída de cada fatia vai a um arquivo próprio e entra no log inteira,
# na ordem das fatias. A pausa é conferida antes de lançar cada fatia (as lançadas terminam).
fatias_paralelas() {
  local prefixo="$1" n="$2" par="$3" funcao="$4" i p pausou=0
  [ "$par" -ge 1 ] 2>/dev/null || par=1
  MOTOR_TMP="$(mktemp -d "$SUITE_TMP/fatias-XXXXXX")"
  local -a pids=() fatias=()
  echo "=== $prefixo" >>"$LOG"
  for i in $(seq 1 "$n"); do
    if _dispensada "$prefixo-$i"; then echo "--- fatia $i/$n (dispensada: rodada dirigida)" >>"$LOG"; continue; fi
    if _fora_da_prova "$prefixo-$i"; then echo "--- fatia $i/$n (fora da $(_recorte))" >>"$LOG"; continue; fi
    if ja_verde "$prefixo-$i"; then echo "--- fatia $i/$n (pulada: verde no mesmo commit)" >>"$LOG"; continue; fi
    while [ "${#pids[@]}" -ge "$par" ]; do
      # espera a mais antiga terminar (as fatias têm duração parecida); wait -n não serve: precisa do código de cada pid
      wait "${pids[0]}"
      pids=("${pids[@]:1}")
    done
    if pausada; then pausou=1; break; fi
    ( _preparar_artefatos "$prefixo-$i"
      _executar "$prefixo-$i" "$funcao" "$i" "$n" >"$MOTOR_TMP/fatia-$i.log"; rc=$?
      # Vazia, só se decide com as outras fatias (_conferir_fatias, no fim).
      if [ "$rc" = 0 ]; then _conferir_vazia "$prefixo-$i" "$(_contar_testes <"$MOTOR_TMP/fatia-$i.log")" fatia
      else echo "$prefixo-$i $COMMIT - falhou" >>"$LOG.testes"; fi
      registrar "$prefixo-$i" "$rc"; _guardar_falha "$prefixo-$i" "$rc" "$MOTOR_TMP/fatia-$i.log" ) &
    pids+=("$!"); fatias+=("$i")
  done
  for p in "${pids[@]}"; do wait "$p"; done
  for i in "${fatias[@]}"; do echo "--- fatia $i/$n" >>"$LOG"; cat "$MOTOR_TMP/fatia-$i.log" >>"$LOG"; done
  rm -rf "$MOTOR_TMP"
  if [ "$pausou" = 1 ]; then sair_pausada; fi
  for i in "${fatias[@]}"; do _verde_neste_commit "$prefixo-$i" || _parar_na_falha "$prefixo-$i"; done
}

motor_finalizar() {
  # Teste instável: cada etapa vermelha repete uma vez os testes que falharam (a checagem já repetiu na hora).
  [ "${CHECAGEM:-0}" = 1 ] || _repetir_falhas
  _conferir_fatias
  # .resumo: uma linha "nome: código" por pedaço, com o último resultado de cada um (juntando as rodadas), na ordem de execução.
  awk '{r[$1]=$2; if (!($1 in o)) {o[$1]=++k; nomes[k]=$1}} END {for (j=1; j<=k; j++) print nomes[j] ": " r[nomes[j]]}' "$ESTADO" >"$LOG.resumo"
  echo "log: $LOG"
  _avisar_lentos
  _alertas_orcamento
  cat "$LOG.resumo"
  _avisar_contagem
  _avisar_instaveis
  _rodada >"$LOG.rodada"
  _registrar_falhas
  local reinc
  reinc="$(_registrar_instaveis)"
  if [ -n "$reinc" ]; then
    awk '{print "reincidente " $0}' <<<"$reinc" >>"$LOG.rodada"
    echo "AVISO: instável também na rodada anterior (a publicação recusa): $(paste -sd' ' - <<<"$reinc")"
  fi
  echo "rodada: $(head -1 "$LOG.rodada")"
  # Sai com erro se qualquer pedaço falhou: a fila mostra "OK" só com a suíte inteira verde.
  local falhas
  falhas="$(awk -F': ' '$2 != "0" {print $1}' "$LOG.resumo" | paste -sd, -)"
  if [ -n "$falhas" ]; then
    echo "FALHOU: $falhas"
    awk '/^[[:space:]]+tests\/.*›/ {sub(/^[[:space:]]+/, "  "); print}' "$LOG" | sort -u | head -20
    _apontar_falhas "$falhas"
    exit 1
  fi
  if [ "${SUITE_EXIGIR_COMPLETA:-0}" = 1 ] && grep -q '^parcial' "$LOG.rodada"; then
    echo "FALHOU: rodada parcial; SUITE_EXIGIR_COMPLETA=1 exige a rodada inteira (rode sem --retomar)"
    exit 1
  fi
  if grep -q '^parcial' "$LOG.rodada"; then echo "suíte verde (parcial)"; return 0; fi
  if grep -q '^checagem' "$LOG.rodada"; then
    echo "checagem verde: pode começar a suíte completa"
    [ -n "$PROVA_TUDO" ] && echo "AVISO: a versão vai exigir a suíte inteira: $PROVA_TUDO"
    [ "${SUITE_MANTER_VERDE:-0}" = 1 ] || echo "rodada verde: $(_descartar_rodada)"
    return 0
  fi
  if grep -q '^prova' "$LOG.rodada"; then
    echo "prova de migração verde (não vale para publicar: a publicação exige a rodada da versão)"
    [ -n "$PROVA_TUDO" ] && echo "AVISO: a versão vai exigir a suíte inteira: $PROVA_TUDO"
    [ "${SUITE_MANTER_VERDE:-0}" = 1 ] || echo "rodada verde: $(_descartar_rodada)"
    return 0
  fi
  echo "suíte verde"
  if [ "${SUITE_DESCARTAR_VERDE:-0}" = 1 ] && [ "${SUITE_MANTER_VERDE:-0}" != 1 ]; then
    echo "rodada verde: $(_descartar_rodada)"
  else
    echo "rodada verde guardada para a publicação: $LOG (o publicador a descarta depois; à mão: --descartar)"
  fi
}

# _descartar_rodada: apaga a rodada de $LOG e diz o que apagou. Pasta com o marcador .suite-rodada (a do log padrão):
# a pasta inteira. Log passado à mão: só o log e os arquivos da rodada ao lado dele, nunca a pasta nem outros arquivos.
_descartar_rodada() {
  local dir x
  dir="$(dirname "$LOG")"
  if [ -e "$dir/.suite-rodada" ]; then rm -rf -- "$dir"; echo "pasta apagada ($dir)"; return 0; fi
  for x in "" .estado .pausar .resumo .tempos .medidas .lentos .rodada .dirigida .prova .dependentes .dependentes.erros .instaveis .repetidas .testes .fora-do-mapa; do
    rm -f -- "$LOG$x"
  done
  rm -rf -- "$LOG.arquivos" "$LOG.artefatos" "$LOG.falhas" "$LOG.checagem"
  echo "arquivos apagados ($LOG e $LOG.*)"
}

# _avisar_lentos: testes de SUITE_LENTO_MS ou mais (o maior tempo de cada um em todo o log), o mais lento primeiro,
# em <log>.lentos e num aviso antes do resumo (os 20 primeiros). Não reprova. Generaliza o alarme do Katatu#439.
_avisar_lentos() {
  local limite="${SUITE_LENTO_MS:-15000}" lentos n
  rm -f "$LOG.lentos"
  [ "$limite" -gt 0 ] 2>/dev/null || return 0
  lentos="$(awk -v lim="$limite" '
    /^FALHA EM ANDAMENTO:/ { next }
    / > .* [0-9]+ms$/ && /^ *[^ ]+ / {
      ms = $NF; sub(/ms$/, "", ms); ms += 0
      t = $0; sub(/^ *[^ ]+ +/, "", t); sub(/^\|[^|]*\| +/, "", t); sub(/ [0-9]+ms$/, "", t)
    }
    / › .* \([0-9.]+(ms|s|m)\)$/ && /^ *[^ ]+ / {
      v = $NF; gsub(/[()]/, "", v); u = v; sub(/^[0-9.]+/, "", u); ms = v + 0
      if (u == "s") ms *= 1000; else if (u == "m") ms *= 60000
      t = $0; sub(/^ *[^ ]+ +/, "", t); sub(/^[0-9]+ +/, "", t); sub(/ \([0-9.]+(ms|s|m)\)$/, "", t)
    }
    t != "" { if (ms >= lim && ms > max[t]) max[t] = ms; t = "" }
    END { for (x in max) printf "%d\t%s\n", max[x], x }' "$LOG" | sort -t$'\t' -k1,1nr)"
  [ -n "$lentos" ] || return 0
  n="$(printf '%s\n' "$lentos" | wc -l)"
  printf '%s\n' "$lentos" | awk -F'\t' '{printf "  %5.1f s  %s\n", $1 / 1000, $2}' >"$LOG.lentos"
  echo "AVISO: $n teste(s) acima de $((limite / 1000)) s (não reprova):"
  head -20 "$LOG.lentos"
  [ "$n" -le 20 ] || echo "  ... e mais $((n - 20)) (lista completa em $LOG.lentos)"
}

# _alertas_orcamento: pela última medida de cada etapa (todas as rodadas do log), um ALERTA por orçamento estourado.
_alertas_orcamento() {
  [ -s "$LOG.medidas" ] || return 0
  awk '{ m[$1] = $0; if (!($1 in o)) { o[$1] = ++k; nomes[k] = $1 } }
    END { for (j = 1; j <= k; j++) { split(m[nomes[j]], c, " ")
      if (c[4] != "-" && c[2] + 0 > c[4] + 0) printf "ALERTA: %s passou do orçamento de tempo: %d s (orçamento %d s; não reprova)\n", c[1], c[2], c[4]
      if (c[5] != "-" && c[3] != "-" && c[3] + 0 > c[5] + 0) printf "ALERTA: %s passou do orçamento de memória: %d MB (orçamento %d MB; não reprova)\n", c[1], c[3], c[5] } }' "$LOG.medidas"
}

# Uma linha sobre a rodada: completa ou parcial, e se a parcial vale como a reduzida da §5.
_rodada() {
  local f; local -a falta=() sem=()
  for f in "${ALTERADOS[@]}"; do [ -n "${COBERTOS[$f]:-}" ] || sem+=("$f"); done
  [ "${#sem[@]}" -gt 0 ] && falta+=("testes alterados sem etapa que os rode: ${sem[*]}")
  if [ "${CHECAGEM:-0}" = 1 ]; then
    local cab="checagem desde $CHECAGEM_REF; código em ${#ALTERADOS_CODIGO[@]} arquivo(s), migração em ${#MIGRACOES[@]}"
    if [ -n "$PROVA_TUDO" ]; then echo "$cab; a versão exige a suíte inteira: $PROVA_TUDO"; else echo "$cab"; fi
  elif [ "${PROVA:-0}" = 1 ]; then
    if [ -n "$PROVA_TUDO" ]; then echo "prova de migração desde $PROVA_REF; a versão exige a suíte inteira: $PROVA_TUDO"
    else echo "prova de migração desde $PROVA_REF; ${#OBJETOS[@]} objeto(s) na cadeia, ${#TESTES_OBJETOS[@]} teste(s) ligados"; fi
  else
  case "$FAIXA" in
    0) echo "completa" ;;
    1) if [ "${#ALTERADOS[@]}" -eq 0 ]; then echo "completa"
       elif [ "${#falta[@]}" -eq 0 ]; then echo "completa (correção só em testes)"; else echo "parcial (${falta[*]})"; fi ;;
    2)
      [ "${#UNIDADE_APROVEITADA[@]}" -gt 0 ] && falta+=("etapas unitárias aproveitadas: ${UNIDADE_APROVEITADA[*]}")
      [ "${#PESADA_APROVEITADA[@]}" -gt 0 ] && falta+=("etapas de tipos, lint ou build aproveitadas: ${PESADA_APROVEITADA[*]}")
      _verde_neste_commit fluxos-criticos || falta+=("fluxos críticos não passaram neste commit")
      _todas_verdes_aqui "${SUITE_ETAPAS_E2E-e2e-*}" || falta+=("nem todos os E2E rodaram verdes neste commit")
      if [ "${#MIGRACOES[@]}" -gt 0 ]; then
        _todas_verdes_aqui "${SUITE_ETAPAS_MIGRACAO-instalacao* migracoes* base-antiga* guardas-*}" || falta+=("instalação do zero, migrações, base antiga e guardas não rodaram verdes neste commit")
      fi
      local tipo="faixa 2"; [ "$DIRIGIDA" = 1 ] && tipo="dirigida desde $DIRIGIDA_REF"
      if [ "${#falta[@]}" -eq 0 ]; then echo "parcial ($tipo; vale como reduzida)"
      else local IFS=';'; echo "parcial ($tipo; não vale como reduzida: ${falta[*]})"; fi ;;
  esac
  fi
  echo "base ${SUITE_BASE_COMMIT:-$(awk 'NR == 1 {print $3}' "$ESTADO")}"
  echo "commit $COMMIT"
  [ "$DIRIGIDA" = 1 ] && echo "dirigida $DIRIGIDA_SHA"
  if [ "${#MIGRACOES[@]}" -gt 0 ]; then echo "migracoes ${MIGRACOES[*]}"; echo "objetos ${OBJETOS[*]}"; fi
  _instaveis_da_rodada | sed 's/^/instavel /'
}
# _todas_verdes_aqui "<padrões>": há ao menos uma etapa do estado com nome nos padrões, e todas estão verdes neste commit.
_todas_verdes_aqui() {
  local nome n=0
  [ -n "${1// /}" ] || return 0
  while IFS= read -r nome; do
    _casa_lista "$1" "$nome" || continue
    n=$((n + 1)); _verde_neste_commit "$nome" || return 1
  done < <(awk '{print $1}' "$ESTADO" | sort -u)
  [ "$n" -gt 0 ]
}

# _conferir_publicacao: a rodada de $LOG autoriza publicar o HEAD de $PASTA? Uma linha; status 0 ou 1 (v3r-ia#122).
_conferir_publicacao() {
  local primeira com f st falhas; local -a fora=()
  [ -r "$LOG.rodada" ] && [ -r "$LOG.estado" ] || { echo "ERRO: publicação: sem rodada registrada em $LOG (.rodada e .estado)"; return 1; }
  primeira="$(head -1 "$LOG.rodada")"
  com="$(awk '$1 == "commit" {print $2}' "$LOG.rodada")"
  [ -n "$com" ] || { echo "ERRO: publicação: a rodada não registra o commit (motor anterior a 1.8.0); rode a suíte de novo"; return 1; }
  case "$com" in *+sujo) echo "ERRO: publicação: a rodada rodou com a árvore suja ($com)"; return 1 ;; esac
  local reinc; reinc="$(awk '$1 == "reincidente" {print $2}' "$LOG.rodada" | paste -sd' ' -)"
  [ -z "$reinc" ] || { echo "ERRO: publicação: teste instável em duas rodadas seguidas: $reinc (corrija antes de publicar)"; return 1; }
  falhas="$(awk '{r[$1] = $2} END {for (n in r) if (r[n] != "0") print n}' "$LOG.estado" | sort | paste -sd, -)"
  [ -z "$falhas" ] || { echo "ERRO: publicação: a rodada tem etapas vermelhas: $falhas"; return 1; }
  git cat-file -e "$com^{commit}" 2>/dev/null || { echo "ERRO: publicação: o commit da rodada ($com) não existe neste repositório"; return 1; }
  # Depois da rodada, só o que não afeta a suíte (changelog, documentação, troca de versão no manifesto).
  while IFS= read -r -d '' st && IFS= read -r -d '' f; do
    if [ "$st" = M ] && motor_so_versao "$com" "$f"; then continue; fi
    _casa_lista "${SUITE_PADROES_IGNORAR:-}" "$f" && ! _casa_lista "${SUITE_PADROES_BASE:-}" "$f" && continue
    fora+=("$f")
  done < <(git diff -z --name-status --no-renames "$com" HEAD)
  if [ "${#fora[@]}" -gt 0 ]; then
    echo "ERRO: publicação: o código mudou depois da rodada (${fora[*]:0:5}); rode --retomar ou a suíte de novo"; return 1
  fi
  case "$primeira" in
    completa*) ;;
    parcial*"vale como reduzida)")
      if [ "${SUITE_EXIGIR_COMPLETA:-0}" = 1 ]; then
        echo "ERRO: publicação: SUITE_EXIGIR_COMPLETA=1 (fechamento de épico) exige a suíte inteira; a rodada foi $primeira"; return 1
      fi ;;
    *) echo "ERRO: publicação: a rodada não cobre a versão: $primeira"; return 1 ;;
  esac
  # Rodada dirigida cobre só o diff desde a referência: ela não pode ser posterior à versão publicada antes.
  local dir ant; dir="$(awk '$1 == "dirigida" {print $2}' "$LOG.rodada")"
  if [ -n "$dir" ]; then
    [ -n "$VERSAO_ANTERIOR" ] || { echo "ERRO: publicação: rodada dirigida exige informar a versão anterior (3º argumento)"; return 1; }
    ant="$(git rev-parse --verify -q "$VERSAO_ANTERIOR^{commit}")" \
      || { echo "ERRO: publicação: versão anterior $VERSAO_ANTERIOR não encontrada"; return 1; }
    git merge-base --is-ancestor "$dir" "$ant" \
      || { echo "ERRO: publicação: a rodada dirigida começa depois da versão anterior ($VERSAO_ANTERIOR); o diff da versão não foi todo coberto"; return 1; }
  fi
  echo "publicação: pode publicar; rodada $primeira, verde no commit ${com:0:12}"
}
