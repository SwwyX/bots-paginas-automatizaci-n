#!/usr/bin/env bash
# Comprueba que las pruebas sirven: mete un error a la vez en una copia del plugin. Cada error debe hacer fallar su grupo.
# Uso: LAB=carpeta tests/sabotaje.sh [filtro]
set -uo pipefail; cd "$(dirname "$0")/.."; export LAB="${LAB:-$PWD/.lab}"; tests/lab/lab.sh bd >/dev/null
B=$(mktemp -d "$LAB/sab.XXXX"); N=0; IDS=(); NOMBRES=()
probar(){ local g=$1 f=$2 de=$3 a=$4; N=$((N+1)); local d="$B/$N"; mkdir -p "$d"; cp -r plugin/lynoiz-bots "$d/"
  DE="$de" A="$a" python3 -I - "$d/lynoiz-bots/includes/$f" <<'P' || { echo "✗ no encontré qué cambiar: $f «$de»"; exit 1; }
import os,sys
p=sys.argv[1]; t=open(p).read(); d=os.environ['DE']
if d not in t: sys.exit(1)
open(p,'w').write(t.replace(d,os.environ['A'],1))
P
  SUF="s$N" PUERTO=$((8400+N*3)) PLUGIN="$d/lynoiz-bots" tests/todo.sh "$g" >"$B/$N.txt" 2>&1 & IDS+=($!); NOMBRES+=("$g: «$de» → «$a»")
  [ $((N%4)) = 0 ] && wait "${IDS[@]}" 2>/dev/null; true; }
while IFS='|' read -r g f de a; do [[ -z "$g" || "$g" = \#* || ! "$g$f" =~ ${1:-.} ]] || probar "$g" "$f" "$de" "$a"; done < tests/sabotajes.txt
MAL=0; for i in "${!IDS[@]}"; do if wait "${IDS[$i]}"; then echo "✗ NADIE LO NOTÓ  ${NOMBRES[$i]}"; MAL=1; else c=$(grep -c 'FALLA \[' "$B/$((i+1)).txt"); if [ "$c" -gt 0 ]; then echo "✓ detectado ($c)  ${NOMBRES[$i]}"; else echo "✗ falló sin correr las pruebas  ${NOMBRES[$i]}"; tail -3 "$B/$((i+1)).txt"; MAL=1; fi; fi; done
rm -rf "$B"; exit $MAL
