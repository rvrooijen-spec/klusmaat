#!/usr/bin/env bash
# Zet een echte WordPress met MariaDB op, met het thema en alle Klusmaat-plugins, en start een testserver.
# Gebruik: bash wordpress/tests/site/opzetten.sh <map>   (bijvoorbeeld /tmp/km-test)
# Daarna: python3 wordpress/tests/site/controle.py      (doorloopt alle pagina's)
# Andere WordPress-versie: KM_WPVERSIE=6.9.1. Houd de standaard gelijk aan de echte site.
# Nodig: php, mariadb-server, git, curl. Draait als root in een wegwerpomgeving (zoals de bouwomgeving van Claude).
set -euo pipefail

DOEL="${1:?Geef een map op}"
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
POORT="${KM_POORT:-8099}"
DB="${KM_DB:-wp}"
mkdir -p "$DOEL"
cd "$DOEL"

service mariadb start >/dev/null 2>&1 || (mysqld_safe >/dev/null 2>&1 &)
sleep 3
mysql -uroot -e "CREATE DATABASE IF NOT EXISTS $DB CHARACTER SET utf8mb4; CREATE USER IF NOT EXISTS 'wp'@'localhost' IDENTIFIED BY 'wp'; GRANT ALL ON $DB.* TO 'wp'@'localhost'; FLUSH PRIVILEGES;"

[ -d wp ] || git -c advice.detachedHead=false clone -q --depth 1 --branch "${KM_WPVERSIE:-7.2}" https://github.com/WordPress/WordPress.git wp
[ -f wp-cli.phar ] || curl -sSL -o wp-cli.phar https://github.com/wp-cli/wp-cli/releases/download/v2.11.0/wp-cli-2.11.0.phar
W="php $DOEL/wp-cli.phar --allow-root --path=$DOEL/wp"

if [ ! -f wp/wp-config.php ]; then
  $W config create --dbname=$DB --dbuser=wp --dbpass=wp --dbhost=localhost --skip-check --extra-php <<'PHP'
define('WP_DEBUG', true); define('WP_DEBUG_LOG', true); define('WP_DEBUG_DISPLAY', false);
define('WP_ENVIRONMENT_TYPE', 'local');
PHP
  $W core install --url="http://localhost:$POORT" --title=Klusmaat --admin_user=beheer --admin_password=beheer --admin_email=beheer@example.com --skip-email
  $W option update home "http://localhost:$POORT"
  $W option update siteurl "http://localhost:$POORT"
  $W rewrite structure '/%postname%/'
fi

for p in "$REPO"/plugins/*; do ln -sfn "$p" "wp/wp-content/plugins/$(basename "$p")"; done
ln -sfn "$REPO/themes/klusmaat-theme" wp/wp-content/themes/klusmaat-theme
$W theme activate klusmaat-theme
# Kern eerst; de rest hangt ervan af.
for p in klusmaat-core klusmaat-mail klusmaat-lokaal klusmaat-delen klusmaat-blog klusmaat-hulp klusmaat-winkel klusmaat-ai klusmaat-vindbaar klusmaat-chat klusmaat-fotos klusmaat-profiel klusmaat-beoordelingen klusmaat-meldingen klusmaat-klantkaart klusmaat-gesprekken klusmaat-spotlight klusmaat-regels klusmaat-push klusmaat-updates; do
  [ -d "wp/wp-content/plugins/$p" ] && $W plugin activate "$p"
done
# Met KM_RANKMATH=1 ook Rank Math, zoals op de echte site gepland (de registratie overgeslagen, zoals de wizard doet).
if [ "${KM_RANKMATH:-0}" = "1" ]; then
  if [ ! -d wp/wp-content/plugins/seo-by-rank-math ]; then
    curl -sSL -o rankmath.zip https://downloads.wordpress.org/plugin/seo-by-rank-math.latest-stable.zip
    (cd wp/wp-content/plugins && unzip -q -o ../../../rankmath.zip)
  fi
  $W option update rank_math_registration_skip 1
  $W plugin activate seo-by-rank-math
fi
$W rewrite flush

# Meer werkers: de site bezoekt soms zichzelf.
PHP_CLI_SERVER_WORKERS=6 KM_WP="$DOEL/wp" nohup php -S "localhost:$POORT" -t "$DOEL/wp" "$REPO/tests/site/router.php" >"$DOEL/server.log" 2>&1 &
sleep 2
echo "Klaar: http://localhost:$POORT  (beheer / beheer). PHP-meldingen: $DOEL/wp/wp-content/debug.log"
