#!/usr/bin/env bash
# Prépare le fichier à téléverser sur Hostinger (hébergement mutualisé, sans SSH).
#
#   bash scripts/preparer-hostinger.sh [domaine]        (par défaut : yeelenfleurdelys.com)
#
# Produit deploiement/<domaine>.zip qui contient deux dossiers, à extraire dans
# domains/<domaine>/ du Gestionnaire de fichiers :
#   laravel/       l'application (avec vendor/ et un .env de production à compléter)
#   public_html/   les fichiers publics (styles compilés, icônes, index.php adapté)
# Option --maj : prépare une mise à jour (sans .env, pour ne pas écraser celui du serveur).
set -euo pipefail

MAJ=0
DOMAINE=yeelenfleurdelys.com
for a in "$@"; do
  case "$a" in
    --maj) MAJ=1 ;;
    *) DOMAINE="$a" ;;
  esac
done

RACINE="$(cd "$(dirname "$0")/.." && pwd)"
BACKEND="$RACINE/backend"
SORTIE="$RACINE/deploiement"
TRAVAIL="$(mktemp -d)"
trap 'rm -rf "$TRAVAIL"' EXIT

echo "1/5 Compilation des styles et scripts…"
(cd "$BACKEND" && npm run build >/dev/null)

echo "2/5 Copie de l'application…"
mkdir -p "$TRAVAIL/laravel" "$TRAVAIL/public_html"
rsync -a "$BACKEND/" "$TRAVAIL/laravel/" \
  --exclude /node_modules --exclude /vendor --exclude /public --exclude /tests \
  --exclude .env --exclude '.env.*' --exclude .git --exclude .cursor --exclude .claude \
  --exclude /.phpunit.result.cache --exclude /.dockerignore --exclude /.htaccess \
  --exclude /monitor \
  --exclude 'storage/logs/*' --exclude 'storage/framework/cache/*' \
  --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/views/*' \
  --exclude 'storage/framework/testing' \
  --exclude 'storage/app/private/*' --exclude 'storage/app/public/*' \
  --exclude 'storage/app/backups' --exclude 'storage/app/ops-screenshots' \
  --exclude 'bootstrap/cache/*.php'
# Dossiers nécessaires mais vides (le serveur y écrit).
for d in storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views \
         storage/app/private storage/app/public bootstrap/cache; do
  mkdir -p "$TRAVAIL/laravel/$d"
done
# Un « .htaccess » qui refuse tout accès direct au dossier de l'application, par précaution.
printf 'Require all denied\n' > "$TRAVAIL/laravel/.htaccess"

echo "3/5 Bibliothèques PHP (sans les outils de développement)…"
(cd "$TRAVAIL/laravel" && composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts >/dev/null 2>&1)
(cd "$TRAVAIL/laravel" && php artisan package:discover --ansi >/dev/null 2>&1 || true)
rm -f "$TRAVAIL/laravel/bootstrap/cache/config.php" "$TRAVAIL/laravel/bootstrap/cache/routes-v7.php"

echo "4/5 Fichiers publics…"
rsync -a "$BACKEND/public/" "$TRAVAIL/public_html/" --exclude storage --exclude hot
# index.php : l'application est dans ../laravel et non plus dans le dossier parent.
sed -i '' "s#__DIR__.'/../storage#__DIR__.'/../laravel/storage#; s#__DIR__.'/../vendor#__DIR__.'/../laravel/vendor#; s#__DIR__.'/../bootstrap#__DIR__.'/../laravel/bootstrap#" "$TRAVAIL/public_html/index.php"
grep -q "../laravel/bootstrap/app.php" "$TRAVAIL/public_html/index.php" || { echo "index.php non adapté"; exit 1; }

if [ "$MAJ" = 0 ]; then
  CLE="base64:$(openssl rand -base64 32)"
  sed -e "s#^APP_KEY=.*#APP_KEY=$CLE#" \
      -e "s#^APP_URL=.*#APP_URL=https://$DOMAINE#" \
      -e "s#^FRONTEND_URL=.*#FRONTEND_URL=https://$DOMAINE#" \
      -e "s#^LOG_LEVEL=.*#LOG_LEVEL=warning#" \
      -e "s#^DB_HOST=.*#DB_HOST=localhost#" \
      -e "s#^DB_DATABASE=.*#DB_DATABASE=A_REMPLIR#" \
      -e "s#^DB_USERNAME=.*#DB_USERNAME=A_REMPLIR#" \
      -e "s#^DB_PASSWORD=.*#DB_PASSWORD=A_REMPLIR#" \
      -e "s#^SANCTUM_STATEFUL_DOMAINS=.*#SANCTUM_STATEFUL_DOMAINS=$DOMAINE,www.$DOMAINE#" \
      -e "s#^CORS_ALLOWED_ORIGINS=.*#CORS_ALLOWED_ORIGINS=https://$DOMAINE,https://www.$DOMAINE#" \
      -e "s#^MAIL_HOST=.*#MAIL_HOST=smtp.hostinger.com#" \
      -e "s#^MAIL_PORT=.*#MAIL_PORT=465#" \
      -e "s#^MAIL_SCHEME=.*#MAIL_SCHEME=smtps#" \
      -e "s#^MAIL_USERNAME=.*#MAIL_USERNAME=reservations@$DOMAINE#" \
      -e "s#^MAIL_PASSWORD=.*#MAIL_PASSWORD=A_REMPLIR#" \
      -e "s#^MAIL_FROM_ADDRESS=.*#MAIL_FROM_ADDRESS=\"reservations@$DOMAINE\"#" \
      "$BACKEND/.env.example" > "$TRAVAIL/laravel/.env"
  printf '\n# Compte administrateur créé à la première installation\nADMIN_EMAIL=A_REMPLIR\n' >> "$TRAVAIL/laravel/.env"
fi

echo "5/5 Création du fichier zip…"
mkdir -p "$SORTIE"
NOM="$DOMAINE.zip"; [ "$MAJ" = 1 ] && NOM="$DOMAINE-maj.zip"
rm -f "$SORTIE/$NOM"
(cd "$TRAVAIL" && zip -qr -X "$SORTIE/$NOM" laravel public_html)
echo "Prêt : $SORTIE/$NOM ($(du -h "$SORTIE/$NOM" | cut -f1))"
