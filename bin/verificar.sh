#!/usr/bin/env bash
# ==============================================================================
# Script: verificar.sh
# Objetivo: Conferência rápida da biblioteca v3r-core, chamada pelo hook de encerramento quando o
#           código muda (#90, #96). Roda o `composer check` (phpcs, phpstan, phpunit e testes JS)
#           pela fila-testes. Sai 0 se tudo certo; na falha, as últimas linhas dizem o que corrigir.
# Autor: V3RTECH Tecnologia, Consultoria e Inovação
# ==============================================================================
set -uo pipefail
CODE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LOG="$(mktemp -t v3rcore-verificar.XXXXXX)"
trap 'rm -f "$LOG"' EXIT
cd "$CODE_DIR" || exit 1
if command -v fila-testes >/dev/null 2>&1; then
  fila-testes --nome v3rcore -- composer check >"$LOG" 2>&1
else
  composer check >"$LOG" 2>&1
fi
st=$?
if [ "$st" -eq 0 ]; then
  echo "verificar: v3r-core verde (lint, análise, testes PHP e JS)"
else
  grep -E "FAIL|FAILURES|ERROR|Error|✖|not ok|Script .* returned" "$LOG" | tail -40
  tail -8 "$LOG"
fi
exit "$st"
