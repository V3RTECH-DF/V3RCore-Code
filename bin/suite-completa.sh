#!/usr/bin/env bash
# ==============================================================================
# Script: suite-completa.sh
# Versão: 1.12.1
# Data: 2026-12-22
# Objetivo: Suíte completa do projeto em pedaços, sem parar na primeira falha,
#           com pausa e retomada (v3rtech-scripts#161). Este arquivo só define a
#           LISTA de pedaços; o motor (estado, retomada, pausa, resumo) é o
#           motor central da casa (suite-casa), sem cópia aqui.
# Autor: V3RTECH Tecnologia, Consultoria e Inovação
# Website: https://v3rtech.com.br/
# ==============================================================================
# GUIA (como configurar, parâmetros, problemas comuns):
#   v3rtech-scripts/resources/projeto-modelo/GUIA-SUITE.md
#
# Uso:
#   bin/suite-completa.sh <raiz-do-codigo> [arquivo-de-log]
#   bin/suite-completa.sh --pausar <arquivo-de-log>            # para ANTES do próximo pedaço; sai com 3
#   bin/suite-completa.sh <raiz> <arquivo-de-log> --retomar    # (ou RETOMAR=1) continua com o MESMO log
#   bin/suite-completa.sh --descartar <arquivo-de-log>         # apaga a rodada (a publicação chama depois de publicar)
#   bin/suite-completa.sh <raiz> [log] --dirigida <tag-anterior> # rodada dirigida pelo diff da versão (v3r-ia#122)
#   bin/suite-completa.sh --conferir-publicacao <log> <raiz> <tag-anterior>  # a publicação chama ANTES de publicar
#   bin/suite-completa.sh <raiz> [log] --prova-migracao <ref>   # a sessão da área roda antes de entregar migração
#
# Com FILA_POR_ETAPA=1 cada pedaço entra sozinho na fila-testes, com o perfil
# dele (unitario|banco|navegador|banco-navegador|pesado), e não se prende vaga entre pedaços. Com 0,
# os pedaços rodam direto. O log padrão fica fora do repositório e fora do /tmp
# (${XDG_STATE_HOME:-~/.local/state}/suite-<projeto>/), porque o estado da
# retomada vive ao lado dele e um reinício limpa o /tmp; log passado em /tmp ou
# tmpfs gera aviso. O resumo final é "nome: código" por pedaço. A pasta da
# rodada completa e verde é apagada depois do resumo (SUITE_DESCARTAR_VERDE=1,
# porque a publicação deste repositório não passa pelo motor); vermelha ou
# parcial fica até ser retomada ou descartada (--descartar).
# Saída: 0 tudo verde; 1 algum pedaço falhou (lista os nomes); 3 pausada.
#
# Corrigiu só testes depois da rodada? Commite e use --retomar: com
# SUITE_PADROES_TESTE declarado abaixo, as etapas verdes continuam valendo e
# rodam as que falharam e as de testes alterados (v3rtech-scripts#162).
# Mudou código localizado? Com SUITE_FAIXA2=1, o --retomar aproveita as etapas
# de aceite e E2E verdes e roda as demais, os afetados e os fluxos críticos; a
# rodada sai "parcial" (v3rtech-scripts#163).
# Suíte dirigida (motor 1.8.0, v3r-ia#122): a faixa 2 roda todos os E2E e exige
# o mapa de áreas (sem ele, ou código fora dele, recomeça inteira). Correção
# durante a rodada que não toca migração, lockfile nem base comum vale para
# publicar. Migração no diff, com o gancho SUITE_MIGRACAO_DEPENDENTES (ex.:
# bin/suite-dependentes-pg.sh), roda só os testes dos objetos que ela alcança
# pelo catálogo do banco, mais instalação do zero, migrações e todos os E2E;
# papel, privilégio padrão, esquema, extensão, função de muitas áreas ou cadeia
# que não se monta: a inteira (RLS, GRANT e SECURITY DEFINER de um objeto entram
# como o objeto, com as guardas-* sempre rodando). O script de publicação chama --conferir-publicacao antes de publicar.
# Fechamento de épico: SUITE_EXIGIR_COMPLETA=1 (rodada inteira).
# Prova de migração (motor 1.9.0, #178): --prova-migracao <ref> roda só as
# etapas de SUITE_PROVA_MIGRACAO e os testes ligados aos objetos da migração;
# não vale para publicar.
# Falha guardada (motor 1.9.0, #177): cada etapa recebe SUITE_ARTEFATOS (pasta
# ao lado do log); aponte a saída do executor para ela (Playwright:
# outputDir: process.env.SUITE_ARTEFATOS ?? "test-results"). Etapa vermelha
# guarda a saída completa em <log>.falhas/ e os anexos; o resumo aponta onde.
#
# Acompanhamento (v3rtech-scripts#165, motor 1.5.0), sem reprovar a suíte:
# - Na primeira falha de cada etapa, o log ganha na hora "FALHA EM ANDAMENTO:
#   <etapa> <teste>": acompanhe com tail -f no log e aja sem esperar o fim.
# - O resumo lista os testes de 15 s ou mais (SUITE_LENTO_MS); para isso o
#   executor precisa imprimir o tempo de cada teste (vitest --reporter=verbose,
#   Playwright list).
# - Orçamento por etapa: SUITE_ORCAMENTO_TEMPO=<s> SUITE_ORCAMENTO_MEMORIA=<MB>
#   na frente do pedaço; estouro vira ALERTA no resumo.
# - pedaco_por_arquivo: a retomada roda só os arquivos que ainda não passaram
#   (vitest com o relator bin/suite-relator-vitest.mjs). Sem --shard.
# ==============================================================================
set -uo pipefail

# Enquanto 1, este arquivo é o modelo e se recusa a rodar: troque a lista de
# pedaços abaixo pela deste projeto e apague a linha.

# Cada pedaço entra na fila-testes com o perfil dele; 0 roda direto.
export FILA_POR_ETAPA="${FILA_POR_ETAPA:-1}"
# Motor central da suíte (v3rtech-scripts#209). "1" é a versão maior; para travar uma: SUITE_MOTOR="1.14.0 motivo".
SUITE_MOTOR="1"
SUITE_ARQUIVO="${BASH_SOURCE[0]}"
# shellcheck disable=SC1090
MOTOR_DA_SUITE="$(suite-casa motor "$SUITE_MOTOR" "$@")" && source "$MOTOR_DA_SUITE" || {
  echo "ERRO: sem o motor central da suíte, nada rodou. O comando suite-casa fica na pasta utils/ da cópia publicada do v3rtech-scripts, que tem de estar no PATH." >&2; exit 2; }
motor_args "$@"
if [ "${SUITE_MODELO:-0}" = 1 ]; then
  echo "ERRO: bin/suite-completa.sh ainda é o modelo da casa: defina os pedaços deste projeto e apague SUITE_MODELO=1" >&2
  exit 2
fi
# Ambiente do projeto, sem imprimir (o .envrc é carregado, nunca lido para a saída).
# shellcheck disable=SC1091  # .envrc do projeto, quando existe
if [ -f .envrc ]; then set -a; source .envrc; set +a; fi
# Arquivos que são só teste (separados por espaço; * casa "/"). Vazio desliga o
# reaproveitamento por diff só em testes. Não inclua configuração de teste,
# fixture compartilhada nem helper usado pelo produto.
SUITE_PADROES_TESTE="${SUITE_PADROES_TESTE:-tests/* *.test.* *.spec.*}"
# Arquivos que não afetam a suíte: commit só com eles não faz recomeçar. NÃO
# inclua pasta servida pelo app que tenha teste (ex.: manual lido pelo app),
# nem documento que algum teste lê: docs/* só serve se nenhum teste abre docs/
# (confira com: grep -rl 'docs/' tests/); senão, liste os arquivos um a um.
SUITE_PADROES_IGNORAR="${SUITE_PADROES_IGNORAR:-CHANGELOG.md README.md docs/* projeto/docs/* projeto/dev-history/* projeto/retomada.md}"
# Faixa 2 (código localizado): desligada até o projeto conferir as três listas.
SUITE_FAIXA2="${SUITE_FAIXA2:-0}"
# Base comum: tocar aqui recomeça do zero. Acrescente autenticação, autorização
# e os módulos que todo o app importa, nos caminhos DESTE projeto.
# Monorepo (#175): packages/* NÃO entra no padrão, senão toda mudança vira base
# comum e nenhum pacote vira área própria da faixa 2. Declare como base só os
# pacotes que todo o app importa (ex.: packages/comum/* packages/tipos/*) e
# ponha os demais nos mapas como áreas.
SUITE_PADROES_BASE="${SUITE_PADROES_BASE:-*migrations/* *migracoes/* supabase/* *.sql pnpm-lock.yaml package-lock.json yarn.lock package.json composer.json composer.lock *.config.* tsconfig* .github/* *auth/* *autenticacao/* *autorizacao/* src/lib/* src/shared/*}"
# Etapas que a faixa 2 pode aproveitar (nunca as de perfil unitario ou pesado: tipos, lint e build).
SUITE_APROVEITA_FAIXA2="${SUITE_APROVEITA_FAIXA2:-aceite-* e2e-*}"
# Mapa área → specs E2E ("padrão=spec spec;padrão=spec"); código fora do mapa recomeça do zero.
SUITE_MAPA_E2E="${SUITE_MAPA_E2E:-}"
# Mapa área → testes de aceite, mesma forma e de preferência as mesmas áreas do
# de E2E. Código fora dele roda todos os aceites. Mapa grande pode ser montado
# por função (ver projeto/bin/suite-completa.sh do Katatu, #439).
SUITE_MAPA_ACEITE="${SUITE_MAPA_ACEITE:-}"
# Etapas de E2E (rodam todas na faixa 2, nunca aproveitadas) e de instalação do
# zero, migrações, base antiga e guardas (rodam sempre que o diff tem migração;
# mesmo padrão de SUITE_PROVA_MIGRACAO, #187). Use estes prefixos
# nos nomes dos pedaços, ou ajuste os padrões.
SUITE_ETAPAS_E2E="${SUITE_ETAPAS_E2E-e2e-*}"
SUITE_ETAPAS_MIGRACAO="${SUITE_ETAPAS_MIGRACAO-instalacao* migracoes* base-antiga* guardas-*}"
# Migração localizada (desligada sem o gancho): arquivos de migração, o gancho
# que lê a cadeia de dependentes do banco (SUITE_PG_URL: banco de teste
# descartável no estado anterior às migrações) e o mapa objeto → testes de
# aceite/banco ("tabela:public.vinculo*=tests/aceite/vinculo.test.ts;..."; cada
# padrão é uma área). Objeto fora do mapa, de SUITE_OBJETOS_BASE (ex.: a função
# de nome que todo o app usa) ou mais de SUITE_MIGRACAO_MAX_AREAS áreas: inteira.
# O padrão supõe PASTAS de migração (#189). Migração em arquivo solto precisa ser
# declarada, senão --prova-migracao e --checagem dizem "nada a provar"; ex.:
#   SUITE_PADROES_MIGRACAO="packages/servidor/src/migracoes*.ts"
# Gancho para PostgreSQL: bin/suite-dependentes-pg.sh, com SUITE_PG_URL já no
# estado anterior; ou bin/suite-banco-anterior.sh (#183), que cria um banco
# descartável no cluster de SUITE_PG_URL, aplica as migrações de
# SUITE_PG_MIGRACOES menos as do diff, chama o gancho e apaga o banco. Migração
# só de dados (INSERT/UPDATE/DELETE, bloco DO) entra pelas tabelas que ela
# mexeu (#186); a tabela de controle do executor de migrações fica de fora
# (SUITE_PG_IGNORAR_TABELAS acrescenta outras).
# Sem SUITE_MIGRACAO_DEPENDENTES (ex.: migração que não é .sql, #176), a migração
# não é localizada: a rodada recomeça inteira, e --checagem e --prova-migracao
# rodam TODOS os aceites. Projeto em que quase toda versão tem migração ganha
# pouco com SUITE_CHECAGEM_ANTES enquanto não tiver o gancho.
SUITE_PADROES_MIGRACAO="${SUITE_PADROES_MIGRACAO:-*migrations/* *migracoes/*}"
SUITE_MIGRACAO_DEPENDENTES="${SUITE_MIGRACAO_DEPENDENTES:-}"
SUITE_MAPA_OBJETOS="${SUITE_MAPA_OBJETOS:-}"
SUITE_OBJETOS_BASE="${SUITE_OBJETOS_BASE:-}"
SUITE_MIGRACAO_MAX_AREAS="${SUITE_MIGRACAO_MAX_AREAS:-3}"
# Prova de migração: nomes das etapas que toda migração exige (instalação do
# zero, atualização de base antiga, guardas de SECURITY DEFINER, GRANT e RLS).
SUITE_PROVA_MIGRACAO="${SUITE_PROVA_MIGRACAO:-instalacao* migracoes* base-antiga* guardas-*}"
# Teste instável (motor 1.10.0): comando que roda UM teste que falhou de novo, uma
# vez, por padrão de etapa ("padrão=perfil comando...;..."; o teste vai no fim, com
# :linha quando o executor informa). Vazio: não repete. SUITE_ISSUES_REPO=dono/repo
# abre a issue do instável (sem ele, o resumo lista para a sessão abrir).
SUITE_REPETIR="${SUITE_REPETIR:-}"
# Antecipar (#194): numa rodada nova, os testes que falharam na rodada anterior
# rodam PRIMEIRO, cada um pelo comando de SUITE_REPETIR da etapa dele. Falhou
# de novo (duas vezes seguidas): a rodada para no início, sem gastar a suíte.
# SUITE_ANTECIPAR=0 desliga; SUITE_ANTECIPAR_PARA=0 só avisa e segue. Testes
# novos, alterados e afetados primeiro: --com-checagem (SUITE_CHECAGEM_ANTES).
SUITE_ANTECIPAR="${SUITE_ANTECIPAR:-1}"
# Ex.: SUITE_REPETIR="unidade=unitario pnpm vitest run;aceite-*=banco pnpm test:aceite;e2e-*=navegador pnpm test:e2e"
# O comando precisa de fato rodar o arquivo passado: a repetição só vale se a saída
# dele (ou o log da fila) citar o teste (#188). Configuração que não inclui o
# arquivo, ou passWithNoTests, sai 0 sem rodar e deixa a etapa vermelha.
# Checagem antes de toda rodada completa nova (ex.: a última tag): vazio ou 0 desliga (#195).
SUITE_CHECAGEM_ANTES="${SUITE_CHECAGEM_ANTES:-}"
# O Front é outro repositório e tem etapas aqui: mudou lá, a rodada não vale mais.
SUITE_REPOS_VIZINHOS="${SUITE_REPOS_VIZINHOS:-../Front}"
# Etapa que termina bem sem executar teste sai vermelha (motor 1.12.0). As de perfil
# pesado não se contam; outra que não seja de teste entra em SUITE_ETAPAS_SEM_TESTE.
SUITE_ETAPAS_SEM_TESTE="${SUITE_ETAPAS_SEM_TESTE-tipos* lint* build* typecheck*}"
# Quem publica aqui é o sync-tag.sh, que não confere nem descarta a rodada: a verde
# se apaga sozinha. Para guardar o log e a contagem: SUITE_DESCARTAR_VERDE=0.
SUITE_DESCARTAR_VERDE="${SUITE_DESCARTAR_VERDE:-1}"
motor_iniciar

# V3RCore: biblioteca PHP (Code/) e pacote de tela (Front/, repositório irmão).
# Sem banco, sem navegador: a prova ao vivo no WordPress é a sonda (bin/medir-acesso.sh).
pedaco lint pesado composer lint
pedaco tipos pesado composer analyse
pedaco unidade unitario composer test
pedaco js unitario composer test:js
FRONT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../Front" 2>/dev/null && pwd)"
if [ -n "$FRONT" ]; then
  pedaco front-testes unitario npm --prefix "$FRONT" test
  pedaco front-tipos pesado npm --prefix "$FRONT" run typecheck
  pedaco front-build pesado npm --prefix "$FRONT" run build
fi
motor_finalizar
