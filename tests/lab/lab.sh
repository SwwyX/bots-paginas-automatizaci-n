#!/usr/bin/env bash
# Taller de pruebas. Uso:
#   lab.sh bd                          levanta MariaDB
#   lab.sh sitio NOMBRE PUERTO [woo]   WordPress nuevo desde cero (borra solo el sitio de prueba NOMBRE)
#   lab.sh servir NOMBRE PUERTO        sirve el sitio en 127.0.0.1
# LAB = carpeta de trabajo; $LAB/zips debe tener wordpress.zip y, para tiendas, woocommerce.zip
set -euo pipefail
RAIZ="$(cd "$(dirname "$0")/../.." && pwd)"
LAB="${LAB:-$RAIZ/.lab}"; mkdir -p "$LAB"
SOCK="$LAB/bd.sock"
sql(){ mariadb --socket="$SOCK" -uroot "$@"; }
case "${1:-}" in
bd)
  if sql -e 'select 1' >/dev/null 2>&1; then echo "BD arriba"; exit 0; fi
  [ -d "$LAB/bd/mysql" ] || mariadb-install-db --user=root --datadir="$LAB/bd" --auth-root-authentication-method=normal >/dev/null
  nohup mariadbd --no-defaults --user=root --datadir="$LAB/bd" --socket="$SOCK" --port=33077 --bind-address=127.0.0.1 \
    --pid-file="$LAB/bd.pid" --innodb-flush-log-at-trx-commit=2 >"$LAB/bd.log" 2>&1 &
  for _ in $(seq 60); do sql -e 'select 1' >/dev/null 2>&1 && { echo "BD arriba"; exit 0; }; sleep .25; done
  echo "La BD no partió"; tail "$LAB/bd.log"; exit 1;;
sitio)
  N="$2"; P="$3"; [[ "$N" =~ ^[a-z0-9]+$ ]] || { echo "nombre inválido"; exit 1; }
  D="$LAB/sitios/$N"; rm -rf "$D"; mkdir -p "$LAB/sitios"
  T="$(mktemp -d "$LAB/tmp.XXXX")"; unzip -q "$LAB/zips/wordpress.zip" -d "$T"
  if [ -d "$T/wordpress" ]; then mv "$T/wordpress" "$D"; rmdir "$T"; else mv "$T" "$D"; fi
  chmod 755 "$D"
  sql -e "DROP DATABASE IF EXISTS lab_$N; CREATE DATABASE lab_$N CHARACTER SET utf8mb4"
  cat > "$D/wp-config.php" <<PHP
<?php
define('DB_NAME','lab_$N'); define('DB_USER','root'); define('DB_PASSWORD',''); define('DB_HOST','localhost:$SOCK');
define('DB_CHARSET','utf8mb4'); define('DB_COLLATE','');
foreach (['AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT'] as \$k) define(\$k, 'lab-$N-'.\$k);
\$table_prefix='wp_';
define('WP_DEBUG',true); define('WP_DEBUG_DISPLAY',false); define('WP_DEBUG_LOG',__DIR__.'/debug.log');
define('DISABLE_WP_CRON',true); define('WP_HTTP_BLOCK_EXTERNAL',true); define('AUTOMATIC_UPDATER_DISABLED',true);
define('WP_ENVIRONMENT_TYPE','local');
if (!defined('ABSPATH')) define('ABSPATH',__DIR__.'/');
require_once ABSPATH.'wp-settings.php';
PHP
  [ "${4:-}" = woo ] && unzip -q "$LAB/zips/woocommerce.zip" -d "$D/wp-content/plugins"
  php "$RAIZ/tests/lab/instalar.php" "$D" "http://127.0.0.1:$P" "$N" ;;
servir)
  PHP_CLI_SERVER_WORKERS=4 nohup php -S "127.0.0.1:$3" -t "$LAB/sitios/$2" "$RAIZ/tests/lab/router.php" >"$LAB/web-$2.log" 2>&1 &
  echo $! > "$LAB/web-$2.pid"
  for _ in $(seq 40); do curl -s -o /dev/null "127.0.0.1:$3/wp-login.php" && exit 0; sleep .25; done; exit 1;;
*) sed -n 2,7p "$0"; exit 1;;
esac
