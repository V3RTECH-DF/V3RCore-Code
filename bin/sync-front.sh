#!/usr/bin/env bash
# sync-front.sh — envia o repositório do PACOTE DE FRONT da família (Front/).
#
#   bin/sync-front.sh                 # commita tudo e empurra
#   bin/sync-front.sh -m "mensagem"   # mensagem de commit personalizada
#   bin/sync-front.sh --yes           # sem perguntar
#
# É repositório SEPARADO do Code/ de propósito, por dois motivos mecânicos:
# o gerenciador de pacotes do JavaScript instala a raiz de um repositório, não
# uma subpasta — então o pacote precisa SER a raiz para cada plugin declarar a
# dependência apontando direto para o GitHub; e os dois versionam em ritmos
# diferentes, o que num repositório só tornaria a numeração ambígua.
#
# Mesmo motor do sync-code.sh: o git-safe.sh nunca descarta nada e roda a
# validação ANTES de juntar na principal.
set -euo pipefail
BIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "$BIN_DIR/config.sh"

COMMIT_MSG="chore: sincroniza pacote de front $(date '+%Y-%m-%d')"
[ "${1:-}" = "-m" ] && COMMIT_MSG="${2:?mensagem faltando}"
for a in "$@"; do case "$a" in --yes|-y) export RIT_YES=1 ;; esac; done

exigir_token

[ -d "$FRONT_DIR/.git" ] || {
  echo "${C_ERR:-}✗ $FRONT_DIR não é um repositório.${C_OFF:-} Clone $FRONT_REPO ali." >&2
  exit 1
}

source "$BIN_DIR/git-safe.sh"

# A validação roda ANTES de juntar na principal. Só existe quando as
# dependências já foram instaladas — em máquina sem node_modules, o passo é
# pulado em vez de reprovar o envio por uma ferramenta ausente.
VALIDACAO=""
[ -d "$FRONT_DIR/node_modules" ] && VALIDACAO="npm test && npm run build"

git_safe_sync "$FRONT_DIR" "Pacote de front" "$COMMIT_MSG" "$VALIDACAO" || exit 1
echo "${C_OK:-}✓${C_OFF:-} Pacote de front sincronizado → $FRONT_REPO"

# A tag vai junto, e aqui isso NÃO é atalho preguiçoso: cada plugin declara a
# dependência fixando uma tag (sem ela, o build de cada máquina pega um estado
# diferente da branch principal). Código publicado sem a tag correspondente não
# é alcançável por consumidor nenhum — separar os dois passos, como se faz no
# Code/, só produziria pacote publicado que ninguém consegue instalar.
# Quem confirma continua sendo o git-safe; nada é publicado em silêncio.
git_safe_publish_tag "$FRONT_DIR" "Tag do pacote de front" || exit 1

# Pacote pronto anexado à versão (V3RFront-Code#3). O npm recusa, por padrão,
# instalar dependência de git (EALLOWGIT, inclusive na troca de tag) e, no npm
# 12, não roda o build de instalação — o pacote baixado por git chega sem o
# dist. O .tgz anexado ao release já traz o dist e instala por https com
# `allow-remote=root`. Só roda quando o HEAD é exatamente uma tag de versão e o
# release dela ainda não tem o .tgz: reenviar não duplica nada.
TAG_ATUAL="$(git -C "$FRONT_DIR" describe --tags --exact-match HEAD 2>/dev/null || true)"
if [[ "$TAG_ATUAL" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  VERSAO="${TAG_ATUAL#v}"
  TGZ="v3rtech-v3r-front-$VERSAO.tgz"
  if ! gh release view "$TAG_ATUAL" -R "$FRONT_REPO" --json assets --jq '.assets[].name' 2>/dev/null | grep -x "$TGZ" >/dev/null; then
    [ -d "$FRONT_DIR/node_modules" ] || { echo "${C_ERR:-}✗ Sem node_modules em $FRONT_DIR: rode npm ci antes de anexar o pacote ao release.${C_OFF:-}" >&2; exit 1; }
    DESTINO="$(mktemp -d)"
    trap 'rm -rf "$DESTINO"' EXIT
    # O tarball vai SEM o script "prepare": o pacote já sai construído, e o npm
    # avisa no consumidor quando um tarball declara script de instalação não
    # aprovado (retorno do V3RProp, V3RFront-Code#3). O package.json do
    # repositório mantém o prepare para quem ainda instala por git.
    mkdir "$DESTINO/stage"
    ( cd "$FRONT_DIR" && npm run build >/dev/null ) \
      && node -e '
        const fs = require("fs"), path = require("path");
        const [src, dst] = process.argv.slice(1);
        const pkg = JSON.parse(fs.readFileSync(path.join(src, "package.json"), "utf8"));
        if (pkg.scripts) delete pkg.scripts.prepare;
        fs.writeFileSync(path.join(dst, "package.json"), JSON.stringify(pkg, null, 2) + "\n");
        for (const f of pkg.files || []) fs.cpSync(path.join(src, f), path.join(dst, f), { recursive: true });
      ' "$FRONT_DIR" "$DESTINO/stage" \
      && ( cd "$DESTINO/stage" && npm pack --ignore-scripts --pack-destination "$DESTINO" >/dev/null ) \
      || { echo "${C_ERR:-}✗ Falhou o build ou o empacotamento do $TGZ.${C_OFF:-}" >&2; exit 1; }
    if tar xzOf "$DESTINO/$TGZ" package/package.json | grep '"prepare"' >/dev/null; then
      echo "${C_ERR:-}✗ $TGZ ainda declara o script prepare: não anexado.${C_OFF:-}" >&2; exit 1
    fi
    tar tzf "$DESTINO/$TGZ" | grep -x 'package/dist/v3r-front.css' >/dev/null \
      || { echo "${C_ERR:-}✗ $TGZ sem o dist: não anexado.${C_OFF:-}" >&2; exit 1; }
    if gh release view "$TAG_ATUAL" -R "$FRONT_REPO" >/dev/null 2>&1; then
      gh release upload "$TAG_ATUAL" "$DESTINO/$TGZ" -R "$FRONT_REPO" >/dev/null
    else
      gh release create "$TAG_ATUAL" "$DESTINO/$TGZ" -R "$FRONT_REPO" --verify-tag --title "$TAG_ATUAL" \
        --notes "Instalar por https, sem git: \"@v3rtech/v3r-front\": \"https://github.com/$FRONT_REPO/releases/download/$TAG_ATUAL/$TGZ\" (com allow-remote=root no .npmrc). Novidades: CHANGELOG.md." >/dev/null
    fi
    echo "${C_OK:-}✓${C_OFF:-} $TGZ anexado ao release $TAG_ATUAL"
  fi
fi
