#!/usr/bin/env bash
# Corre todo en paralelo: cada grupo en su propio WordPress nuevo. Uso: LAB=carpeta tests/todo.sh [grupo...]
set -uo pipefail
cd "$(dirname "$0")/.."; export LAB="${LAB:-$PWD/.lab}"; L=tests/lab/lab.sh; $L bd || exit 1
GRUPOS=("$@"); [ $# -gt 0 ] || GRUPOS=($(ls tests/casos/*.php | xargs -n1 basename | sed 's/\.php$//'))
uno(){ local g=$1 p=$2 n="t${1//_/}${SUF:-}"; local d="$LAB/sitios/$n" woo=woo; [[ " nucleo agenda " = *" $g "* ]] && woo=
  { $L sitio "$n" "$p" $woo && cp -r "${PLUGIN:-plugin/lynoiz-bots}" "$d/wp-content/plugins/" && mkdir -p "$d/wp-content/mu-plugins" && cp tests/lab/mu-lab.php "$d/wp-content/mu-plugins/"; } >"$LAB/$n.log" 2>&1 || { cat "$LAB/$n.log"; return 1; }
  export PUERTO_SMTP=$((p+1000)) BUZON="$LAB/buzon-$n" URL_SITIO="http://127.0.0.1:$p"; rm -rf "$BUZON"
  local extra=; case $g in respaldo) extra=updraftplus;; caja) extra=woocommerce-pos;; esac
  [ -z "$extra" ] || unzip -q "$LAB/zips/$extra.zip" -d "$d/wp-content/plugins"
  python3 tests/lab/correo_falso.py $PUERTO_SMTP "$BUZON" & local s=$!; $L servir "$n" "$p"
  { [ -z "$woo" ] || php tests/lab/tienda.php "$d"; [ -z "$extra" ] || php tests/lab/activar.php "$d" "$extra/$extra.php"; } >>"$LAB/$n.log" 2>&1; timeout 280 php tests/correr.php "$d" "$g" >>"$LAB/$n.log" 2>&1; local r=$?
  kill $s; pkill -P "$(cat "$LAB/web-$n.pid")"; kill "$(cat "$LAB/web-$n.pid")"; grep -E 'FALLA|✓|✗|^segundos|^[a-z_]+: |Fatal|rror' "$LAB/$n.log"
  if grep lynoiz-bots "$d/debug.log" 2>/dev/null | head -3; then echo "  FALLA: errores de PHP en $g"; r=1; fi; return $r; }
P=${PUERTO:-8300}; IDS=(); # «escala» mide segundos: corre sola al final para no competir con las demás.
SOLA=; for g in "${GRUPOS[@]}"; do [ "$g" = escala ] && { SOLA=1; continue; }; uno "$g" $P 2>/dev/null & IDS+=($!); P=$((P+1)); done
MAL=0; for i in "${IDS[@]}"; do wait "$i" || MAL=1; done; [ -z "$SOLA" ] || uno escala $P 2>/dev/null || MAL=1; [ $MAL = 0 ] && echo "TODO PASÓ" || echo "HAY FALLAS"; exit $MAL
