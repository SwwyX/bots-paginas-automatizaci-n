#!/usr/bin/env bash
# Instala el zip desde el panel en tres WordPress nuevos a la vez: Express, Pyme y Tienda. Uso: LAB=carpeta tests/instalacion.sh
set -uo pipefail; cd "$(dirname "$0")/.."; export LAB="${LAB:-$PWD/.lab}"; L=tests/lab/lab.sh; $L bd || exit 1; ./empaquetar.sh
uno(){ local n=$1 p=$2 woo=${3:-}; local d="$LAB/sitios/i$n"; export BUZON="$LAB/buzon-i$n" PUERTO_SMTP=$((p+1000)); rm -rf "$BUZON"
  { $L sitio "i$n" "$p" $woo && mkdir -p "$d/wp-content/mu-plugins" && cp tests/lab/mu-lab.php "$d/wp-content/mu-plugins/"; [ -z "$woo" ] || SIN_BOTS=1 php tests/lab/tienda.php "$d"; } >"$LAB/i$n.log" 2>&1
  python3 tests/lab/correo_falso.py $PUERTO_SMTP "$BUZON" & local s=$!; $L servir "i$n" "$p"
  timeout 170 node tests/instalacion.js "$n" "http://127.0.0.1:$p" "$d" >>"$LAB/i$n.log" 2>&1; kill $s; pkill -P "$(cat "$LAB/web-i$n.pid")"; kill "$(cat "$LAB/web-i$n.pid")"; tail -1 "$LAB/i$n.log" >"$LAB/i$n.json"; }
uno express 8500 & a=$!; uno pyme 8501 & b=$!; uno tienda 8502 woo & c=$!; wait $a $b $c
python3 -I - "$LAB" <<'P'
import json,sys,datetime
F={}; mal=0
for n in ('express','pyme','tienda'):
    try: cs=json.load(open(f"{sys.argv[1]}/i{n}.json"))
    except Exception: cs=[["corre", open(f"{sys.argv[1]}/i{n}.log").read()[-600:]]]
    F[f"Instalación desde cero: {n}"]=[{"caso":c,"ok":not e,"error":e} for c,e in cs]
    m=[(c,e) for c,e in cs if e]; mal+=len(m); print("✗" if m else "✓", n, f"{len(cs)-len(m)}/{len(cs)}"); [print("  FALLA",c,"→",e) for c,e in m]
json.dump({"tipo":"simulado","fecha":datetime.datetime.now(datetime.timezone.utc).isoformat(),"funciones":F},open("tests/resultados/instalacion.json","w"),ensure_ascii=False,indent=1)
sys.exit(1 if mal else 0)
P
