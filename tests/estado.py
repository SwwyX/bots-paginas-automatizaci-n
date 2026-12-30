"""Arma docs/ESTADO.md desde los resultados de las pruebas y tests/pendientes.txt."""
import json, pathlib
r = pathlib.Path(__file__).parent; L = ["# Estado de las pruebas", "", "Este archivo lo escribe `python3 tests/estado.py`. No se edita a mano.", "",
 "**Simulado**: corre en un WordPress real dentro del taller, pero sin cuentas de verdad. **Real**: probado con una cuenta o servicio verdadero.", "",
 "| Función | Tipo | Pasó | Falló |", "|---|---|---|---|"]
mal, tot, malos = 0, 0, []
for a in sorted((r / "resultados").glob("*.json")):
    d = json.loads(a.read_text())
    for f, cs in d["funciones"].items():
        m = [c for c in cs if not c["ok"]]; mal += len(m); tot += len(cs); malos += [f"- {f}, «{c['caso']}»: {c['error']}" for c in m]
        L.append(f"| {f} | {d['tipo']} | {len(cs)-len(m)} de {len(cs)} | {len(m)} |")
L += ["", f"Total: {tot-mal} de {tot}.", "", "## Fallas abiertas", ""] + (malos or ["Ninguna."]) + ["", "## Lo que falta", ""] + (r / "pendientes.txt").read_text().splitlines()
(r.parent / "docs/ESTADO.md").write_text("\n".join(L) + "\n"); print(f"{tot-mal}/{tot}")
