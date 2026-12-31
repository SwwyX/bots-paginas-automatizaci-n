#!/usr/bin/env bash
# Repite las medidas con 1, 2 y 4 núcleos, para imitar hostings distintos. Uso: LAB=carpeta tests/masa/potencia.sh NOMBRE PUERTO [núcleos...]. Correr solo, sin otras pruebas.
set -uo pipefail; cd "$(dirname "$0")/../.."; N=$1; U="http://127.0.0.1:$2"; shift 2; W=$(cat "$LAB/web-$N.pid")
fijar(){ local x; for x in "$(cat "$LAB/bd.pid")" "$W" $(pgrep -P "$W"); do taskset -acp "$1" "$x" >/dev/null; done; }
trap 'fijar 0-$(($(nproc)-1))' EXIT
for c in "${@:-1 2 4}"; do for n in $c; do fijar "0-$((n-1))"; echo "== $n núcleo(s)"; python3 -I tests/masa/preguntar.py "$LAB/$N" "$U" 60 | tail -4; for k in 5 20 50; do python3 -I tests/masa/visitas.py "$LAB/$N" "$U" $k 4; done; done; done
