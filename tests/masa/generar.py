"""Inventa una tienda enorme y calcula aparte lo que el plugin debería responder. Uso: generar.py CARPETA PEDIDOS PRODUCTOS SEMILLA"""
import sys, random, json, time, collections
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo
D, NP, NPR, S = sys.argv[1], int(sys.argv[2]), int(sys.argv[3]), int(sys.argv[4])
R = random.Random(S); TZ = ZoneInfo('America/Santiago'); ahora = int(time.time()) - 120
OI, PI = 1_000_000, 100_000; H = datetime.now(TZ); hoy = H.replace(hour=0, minute=0, second=0, microsecond=0)
ts = lambda d: int(d.timestamp()); dia = lambda n: datetime(*(hoy.date() + timedelta(n)).timetuple()[:3], tzinfo=TZ)
g = lambda t: datetime.fromtimestamp(t, timezone.utc).strftime('%Y-%m-%d %H:%M:%S'); mes = hoy.replace(day=1); antes = (mes - timedelta(days=1)).replace(day=1)
P = {'hoy': (ts(hoy), None), 'ayer': (ts(dia(-1)), ts(hoy)), 'semana': (ts(dia(-hoy.weekday())), None), 'mes': (ts(mes), None), 'mes_pasado': (ts(antes), ts(mes)), 'd30': (ts(dia(-29)), None)}
F = {k: open(f'{D}/{k}.tsv', 'w') for k in ('posts', 'postmeta', 'lookup', 'orders', 'oper', 'items', 'itemmeta')}
w = lambda k, *v: F[k].write('\t'.join('\\N' if x is None else str(x) for x in v) + '\n')
cosas = ['Taza', 'Molinillo', 'Cafetera', 'Filtro', 'Tetera', 'Bolsa', 'Jarro', 'Balanza', 'Termo', 'Cuchara']; col = ['azul', 'roja', 'verde', 'negra', 'blanca']; prod = []
for j in range(NPR):
    i = PI + j; n = f'{cosas[j % 10]} {col[R.randrange(5)]} modelo {j}'; pr = R.randrange(990, 199990, 10); st = R.choice([0, 1, 2, 3, 4, 10, 50, 500]); ss = 'instock' if st else 'outofstock'; prod.append((i, n, pr, st))
    w('posts', i, 1, *['2024-01-01 00:00:00'] * 4, n, f'Descripción {j}', '', 'publish', 'closed', 'closed', f'm{j}', 'product', '', '', '')
    for k, v in dict(_price=pr, _regular_price=pr, _stock=st, _stock_status=ss, _manage_stock='yes', _backorders='no', _sku=f'SKU{j}').items(): w('postmeta', i, k, v)
    w('lookup', i, f'SKU{j}', 0, 0, pr, pr, 0, st, ss, 0, 0, 0)
E = {k: collections.defaultdict(lambda: [0, 0]) for k in P}; T = {k: [0, 0] for k in P}; est = collections.Counter(); it = 5_000_000; dev = 0
for j in range(NP):
    o = OI + j * 2; c = ahora - int(R.random() ** 1.6 * 730 * 86400); s = R.choices(['wc-completed', 'wc-processing', 'wc-on-hold', 'wc-cancelled', 'wc-pending', 'wc-failed', 'wc-refunded'], [70, 12, 5, 5, 4, 3, 1])[0]
    via = R.choices(['checkout', 'store-api', 'admin', 'webpos'], [50, 35, 5, 10])[0]; pago = R.choice(['bacs', 'webpay', 'cod', 'flow']); mon = 'USD' if R.random() < .005 else 'CLP'
    vend = s in ('wc-completed', 'wc-processing'); pg = min(ahora, c + R.choice([0, 60, 3600, 86400, 3 * 86400])) if vend or s == 'wc-refunded' else None; est[s] += 1
    ls = []; tot = 0
    for p in R.sample(prod, R.choice([1, 1, 2, 3, 5])):
        q = R.choice([1, 1, 1, 2, 3, 12]); it += 1; ls.append([it, p, q, p[2] * q]); tot += p[2] * q
        w('items', it, p[1], 'line_item', o)
        for k, v in dict(_product_id=p[0], _variation_id=0, _qty=q, _line_total=p[2] * q, _line_tax=0, _line_subtotal=p[2] * q, _line_subtotal_tax=0).items(): w('itemmeta', it, k, v)
    w('orders', o, s, mon, 'shop_order', 0, tot, 0, f'c{j}@ejemplo.test', g(c), g(c), 0, pago, pago, '', '', ''); w('oper', o, via, g(pg) if pg else None)
    m = 0; menos = {}
    if vend and R.random() < .03:
        l = R.choice(ls); q = R.randint(1, l[2]); m = q * l[1][2]; menos[l[0]] = (q, m); r = o + 1; it += 1; dev += 1
        w('orders', r, 'wc-completed', mon, 'shop_order_refund', 0, -m, 0, '', g(ahora), g(ahora), o, '', '', '', '', ''); w('oper', r, '', None); w('items', it, l[1][1], 'line_item', r)
        for k, v in dict(_product_id=l[1][0], _variation_id=0, _qty=-q, _line_total=-m, _line_tax=0, _line_subtotal=-m, _line_subtotal_tax=0, _refunded_item_id=l[0]).items(): w('itemmeta', it, k, v)
    if vend and mon == 'CLP':
        t = c if pago == 'cod' or via == 'admin' else pg
        for k, (a, b) in P.items():
            if t >= a and (b is None or t < b):
                T[k][0] += 1; T[k][1] += tot - m
                for i, p, q, v in ls:
                    dq, dm = menos.get(i, (0, 0))
                    if q - dq > 0: E[k][p[1]][0] += q - dq; E[k][p[1]][1] += v - dm
for f in F.values(): f.close()
json.dump({'rangos': P, 'ventas': T, 'productos': {k: dict(v) for k, v in E.items()}, 'estados': est, 'devoluciones': dev, 'agotados': sum(p[3] == 0 for p in prod), 'muestra': [list(p) for p in R.sample(prod, 300)]}, open(f'{D}/esperado.json', 'w'))
print(json.dumps({'ventas': T, 'estados': est, 'devoluciones': dev}))
