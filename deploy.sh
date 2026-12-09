#!/bin/bash
# deploy.sh — executa NO SERVIDOR como root (equivalente ao `make deploy`)
#
# Uso:
#   bash /opt/conselhos-app/deploy.sh                    # deploy normal
#   bash /opt/conselhos-app/deploy.sh --seed-permissoes  # também ressincroniza papéis/permissões
#
# Observação: o SuperAdminSeeder NÃO é executado aqui de propósito — ele redefine
# a senha do super admin. Rode-o manualmente apenas na instalação inicial.

set -euo pipefail

APP_DIR="/opt/conselhos-app"
STACK="conselhos-app"
BRANCH="master"
IMAGE="${STACK}:latest"

SEED_PERMISSOES=false
for arg in "$@"; do
  case "$arg" in
    --seed-permissoes) SEED_PERMISSOES=true ;;
    *) echo "Opção desconhecida: $arg"; exit 1 ;;
  esac
done

cd "$APP_DIR"

if [ ! -f .env ]; then
  echo "ERRO: .env não encontrado em $APP_DIR."
  exit 1
fi

echo "▶ Pull (reset hard para evitar conflitos com public/build e afins)..."
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
  echo "AVISO: alterações locais em arquivos versionados serão descartadas:"
  git status --short --untracked-files=no
fi
git fetch origin "$BRANCH"
git reset --hard "origin/$BRANCH"
echo "  → $(git log --oneline -1)"

echo "▶ Build da imagem..."
docker build -f "$APP_DIR/docker/Dockerfile" -t "$IMAGE" "$APP_DIR"

echo "▶ Extrai assets compilados da imagem para o host (volume do Nginx)..."
TMP=$(docker create "$IMAGE")
rm -rf "$APP_DIR/public/build"
docker cp "$TMP:/var/www/html/public/build" "$APP_DIR/public/build"
docker rm "$TMP" >/dev/null

echo "▶ Deploy do stack Swarm..."
docker stack deploy -c "$APP_DIR/docker-compose.prod.yml" "$STACK"

echo "▶ Força rollover dos serviços para usar a nova imagem..."
for svc in app queue scheduler; do
  docker service update --force --quiet "${STACK}_${svc}"
  echo "  → ${STACK}_${svc} atualizado"
done

echo "▶ Aguarda o container app ficar saudável..."
CONTAINER=""
for _ in $(seq 1 60); do
  CONTAINER=$(docker ps -qf "name=${STACK}_app" -f "health=healthy" | head -1)
  [ -n "$CONTAINER" ] && break
  sleep 2
done
if [ -z "$CONTAINER" ]; then
  echo "ERRO: container ${STACK}_app não ficou saudável em 120s."
  docker service ps "${STACK}_app" --no-trunc | head -5
  exit 1
fi

echo "▶ Migrations..."
docker exec "$CONTAINER" php artisan migrate --force

if [ "$SEED_PERMISSOES" = true ]; then
  echo "▶ Ressincronizando papéis e permissões..."
  docker exec "$CONTAINER" php artisan db:seed --class=RolesAndPermissionsSeeder --force
fi

echo "▶ Optimize..."
docker exec "$CONTAINER" php artisan optimize

echo ""
docker service ls --filter "name=${STACK}" --format "  {{.Name}} {{.Replicas}}"
echo "✔ Deploy concluído — https://conselhosmunicipais.app.br"
