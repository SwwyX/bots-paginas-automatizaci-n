"""Pregunta por la web a la tienda enorme y compara con esperado.json. Uso: preguntar.py CARPETA [http://127.0.0.1:8800] [tope de segundos]"""
import sys, json, re, time, urllib.request, urllib.parse, http.cookiejar
D, B, TOPE = sys.argv[1], (sys.argv[2:] + ['http://127.0.0.1:8800'])[0], float((sys.argv[3:] + ['20'])[0]); e = json.load(open(f'{D}/esperado.json')); mal = n = 0
op = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def pide(u, datos=None, h={}):
    d = json.dumps(datos).encode() if isinstance(datos, dict) else datos; t = time.time()
    try: r = op.open(urllib.request.Request(B + u, d, h), timeout=180); c, x = r.status, r.read().decode()
    except urllib.error.HTTPError as z: c, x = z.code, z.read().decode()
    return c, x, time.time() - t
pide('/wp-login.php'); pide('/wp-login.php', urllib.parse.urlencode({'log': 'admin', 'pwd': 'clave-de-laboratorio', 'wp-submit': 1, 'testcookie': 1}).encode())
nonce = pide('/wp-admin/admin-ajax.php?action=rest-nonce')[1]; K = {'X-WP-Nonce': nonce, 'Content-Type': 'application/json'}; pl = lambda x: '$' + f'{x:,}'.replace(',', '.')
def rev(q, ok, s, d=''):
    global mal, n; n += 1; bien = ok and s <= TOPE; mal += not bien
    if not bien or '-v' in sys.argv: print('✓' if bien else '✗', q, f'{s:.1f} s', '' if ok else d)
def boton(q): c, x, s = pide(f'/wp-json/lyb/v1/dueno?pregunta={q}', None, K); return (json.loads(x) if c == 200 else {'lineas': [f'HTTP {c} {x[:200]}'], 'filas': []}), s
def escribe(t): c, x, s = pide('/wp-json/lyb/v1/dueno/escribir', {'texto': t}, K); return (json.loads(x) if c == 200 else {'lineas': [f'HTTP {c} {x[:200]}'], 'filas': []}), s
for k, q in {'hoy': 'ventas-hoy', 'semana': 'ventas-semana', 'mes': 'ventas-mes', 'mes_pasado': 'ventas-mes-pasado'}.items():
    r, s = boton(q); p, t = e['ventas'][k]; rev(q, r['lineas'][:1] == [f"Vendiste {pl(t)} en {p} pedidos."], s, f"{r['lineas'][:1]} esperaba {pl(t)} en {p}")
r, s = escribe('cuánto vendí ayer'); p, t = e['ventas']['ayer']; rev('ayer escrito', r['lineas'][:1] == [f"Vendiste {pl(t)} en {p} pedidos."], s, str(r['lineas'][:2]))
r, s = boton('vendido-30'); m = sorted(e['productos']['d30'].items(), key=lambda x: (-x[1][0], -x[1][1]))[:10]
rev('lo más vendido, 30 días', sorted(f['dato'] for f in r['filas']) == sorted(f'{c} vendidos · {pl(v)}' for _, (c, v) in m), s, f"{r['lineas'][:1]} {r['filas'][:3]} esperaba {m[:3]}")
for i, nom, pr, st in e['muestra'][:int(next((a[2:] for a in sys.argv if a.startswith('-m')), 25))]:
    c, x, s = pide('/wp-json/lyb/v1/bot', {'mensaje': f'cuánto vale {nom}'}, {'Content-Type': 'application/json', 'X-Forwarded-For': f'9.{i % 250}.{i // 250 % 250}.7'}); z = json.loads(x); h = next((q for q in z.get('productos', []) if q['nombre'] == nom), None)
    rev(f'cliente: {nom}', bool(h) and pl(pr) in json.dumps(h, ensure_ascii=False) and ('gotado' in json.dumps(h)) == (st == 0), s, str(h) + x[:200])
for q in ('falta', 'poco', 'por-atender', 'dias', 'sin-venta'):
    r, s = boton(q); rev(q, bool(r.get('titulo')) and (q != 'por-atender' or r['lineas'][0] == f"Por preparar: {e['estados']['wc-processing']}. Esperando pago: {e['estados']['wc-on-hold']}."), s, str(r['lineas'][:1]))
print(f'{n - mal}/{n}'); sys.exit(mal > 0)
