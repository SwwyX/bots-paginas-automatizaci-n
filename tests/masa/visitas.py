"""Muchos clientes preguntando a la vez. Uso: visitas.py CARPETA URL CLIENTES PREGUNTAS_POR_CLIENTE. Revisa precio y stock de cada respuesta."""
import sys, json, time, random, threading, http.client, urllib.parse
D, B, C, N = sys.argv[1], urllib.parse.urlparse(sys.argv[2]), int(sys.argv[3]), int(sys.argv[4]); m = json.load(open(f'{D}/esperado.json'))['muestra']; T = []; mal = []
def cliente(c):
    R = random.Random(c)
    for _ in range(N):
        i, nom, pr, st = R.choice(m); t = time.time()
        try:
            h = http.client.HTTPConnection(B.hostname, B.port, timeout=60); h.request('POST', '/wp-json/lyb/v1/bot', json.dumps({'mensaje': f'precio {nom}'}), {'Content-Type': 'application/json', 'X-Forwarded-For': f'8.{c // 250}.{c % 250}.9'}); r = h.getresponse(); x = r.read().decode(); s = time.time() - t
            p = next((q for q in json.loads(x).get('productos', []) if q['nombre'] == nom), None); T.append(s)
            if not p or '$' + f'{pr:,}'.replace(',', '.') not in json.dumps(p, ensure_ascii=False) or ('gotado' in json.dumps(p)) != (st == 0): mal.append(f'{nom}: {r.status} {x[:150]}')
        except Exception as e: mal.append(repr(e)[:150])
t0 = time.time(); H = [threading.Thread(target=cliente, args=(c,)) for c in range(C)]; [h.start() for h in H]; [h.join() for h in H]; T.sort()
print(f'{C} clientes a la vez, {C*N} preguntas, {len(mal)} malas, {len(T)/(time.time()-t0):.1f} por segundo, normal {T[len(T)//2]:.2f} s, 95% bajo {T[int(len(T)*.95)]:.2f} s, peor {T[-1]:.2f} s'); [print('  ', x) for x in mal[:5]]
