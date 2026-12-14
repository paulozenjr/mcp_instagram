#!/usr/bin/env bash
# Monta o pacote para subir pelo Gerenciador de Arquivos do cPanel.
# Pensado para hospedagem compartilhada sem terminal, então as bibliotecas (vendor/)
# vão prontas dentro do zip.
#
# Uso: SUBDOMINIO=mcp.seudominio.com.br scripts/empacotar.sh [pasta-de-saida]
# Gera: <saida>/instagram-mcp-pacote.zip com duas pastas:
#   instagram-mcp/         -> o projeto (fica fora da web, na pasta inicial da conta)
#   <SUBDOMINIO>/          -> a raiz pública do subdomínio (use o nome da pasta
#                             que o cPanel criou para o seu subdomínio)
set -euo pipefail

RAIZ="$(cd "$(dirname "$0")/.." && pwd)"
SAIDA="${1:-$RAIZ/dist}"
SUBDOMINIO="${SUBDOMINIO:-mcp.exemplo.com.br}"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

APP="$TMP/instagram-mcp"
PUB="$TMP/$SUBDOMINIO"
mkdir -p "$APP" "$PUB" "$SAIDA"

# 1. Copia o projeto sem o que não vai para o servidor.
tar -C "$RAIZ" -cf - \
  --exclude='./.git' --exclude='./vendor' --exclude='./node_modules' --exclude='./dist' \
  --exclude='./tests' --exclude='./.env' --exclude='./.phpunit.cache' --exclude='./.phpunit.result.cache' \
  --exclude='./storage/*.key' --exclude='./storage/logs/*.log' --exclude='./storage/app/instalado.lock' \
  --exclude='./storage/framework/sessions/[!.]*' --exclude='./storage/framework/views/[!.]*' \
  --exclude='./storage/framework/cache/data/*' --exclude='./storage/app/rascunhos' \
  --exclude='./public/midia/[!.]*' --exclude='./bootstrap/cache/*.php' \
  --exclude='./database/*.sqlite' --exclude='./docs' --exclude='./scripts' --exclude='./phpunit.xml' . \
  | tar -C "$APP" -xf -

# 2. Bibliotecas de produção, resolvidas para PHP 8.2 (config.platform no composer.json).
( cd "$APP" && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress --no-scripts -q )
( cd "$APP" && php artisan package:discover --ansi >/dev/null )
# Se alguma biblioteca veio por git (sem zip disponível), tira o histórico.
find "$APP/vendor" -type d -name .git -prune -exec rm -rf {} +
rm -f "$APP/bootstrap/cache/config.php" "$APP/bootstrap/cache/routes-v7.php"

# 3. Separa a pasta pública: vai para a raiz do subdomínio.
cp -a "$APP/public/." "$PUB/"
rm -rf "$APP/public"

# 4. Sem .env no pacote: na primeira instalação você copia o .env.example para .env.
#    Assim uma atualização extraída por cima nunca apaga o seu .env.
rm -f "$APP/.env"

# 5. Trava extra: nada dentro de instagram-mcp/ é servido pela web.
printf 'Require all denied\nDeny from all\n' > "$APP/.htaccess"

# 6. Confere que nenhum segredo entrou no pacote.
if grep -lE '^(INSTAGRAM_TOKEN|APP_KEY|DB_PASSWORD|INSTALL_KEY)=.+' "$APP/.env.example" \
   || find "$APP" "$PUB" -name '*.key' -not -path '*/vendor/*' | grep -q . ; then
  echo "ERRO: possível segredo no pacote" >&2; exit 1
fi

rm -f "$SAIDA/instagram-mcp-pacote.zip"
( cd "$TMP" && zip -qr -X "$SAIDA/instagram-mcp-pacote.zip" instagram-mcp "$SUBDOMINIO" )
echo "Pacote: $SAIDA/instagram-mcp-pacote.zip ($(du -h "$SAIDA/instagram-mcp-pacote.zip" | cut -f1))"
