"""Muchos compradores pagando en el mismo instante. Uso: compras.py CARPETA_DEL_SITIO URL COMPRADORES UNIDADES. Compara pedidos, stock y ventas; falla si se vende de más."""
import sys, json, time, threading, subprocess, http.client, urllib.parse
S, B, C, K = sys.argv[1], urllib.parse.urlparse(sys.argv[2]), int(sys.argv[3]), int(sys.argv[4]); R, T = {}, []
def php(x): return subprocess.run(['php', '-r', f"$_SERVER['HTTP_HOST']='{B.netloc}';$_SERVER['REQUEST_URI']='/';require '{S}/wp-load.php';wp_set_current_user(1);{x}"], capture_output=True, text=True).stdout.strip().split('\n')[-1]
P = int(php(f"$p=new WC_Product_Simple();$p->set_props(['name'=>'Última unidad '.wp_generate_password(5,false),'regular_price'=>3000,'status'=>'publish','manage_stock'=>true,'stock_quantity'=>{K}]);echo \"\\n\".$p->save();"))
A = dict(first_name='Ana', last_name='Prueba', address_1='Calle 1', city='Santiago', state='CL-RM', postcode='8320000', country='CL', phone='+56911112222')
def pide(c, m, u, d=None, h={}):
    x = http.client.HTTPConnection(B.hostname, B.port, timeout=110); x.request(m, u, json.dumps(d) if d else None, {'Content-Type': 'application/json', 'X-Forwarded-For': f'9.{c // 250}.{c % 250}.7', **h}); r = x.getresponse(); return r.status, r.headers, r.read().decode()
carros = threading.Barrier(C)
def compra(c):
    try:
        _, h, _ = pide(c, 'GET', '/wp-json/wc/store/v1/cart'); t = {'Cart-Token': h['cart-token'], 'Nonce': h['nonce']}
        s, _, x = pide(c, 'POST', '/wp-json/wc/store/v1/cart/add-item', {'id': P, 'quantity': 1}, t); carros.wait(100); a = time.time(); d = {**A, 'email': f'c{c}@ejemplo.test'}
        s, _, x = pide(c, 'POST', '/wp-json/wc/store/v1/checkout', {'billing_address': d, 'shipping_address': d, 'payment_method': 'cod'}, t); T.append(time.time() - a); R[c] = (s, x[:160])
    except Exception as e: R[c] = (0, repr(e)[:160]); carros.abort()
H = [threading.Thread(target=compra, args=(c,)) for c in range(C)]; [h.start() for h in H]; [h.join() for h in H]; T.sort()
si = sum(s == 200 for s, _ in R.values()); raro = [x for x in R.values() if x[0] not in (200, 400, 409) and "not_enough_stock" not in x[1]]
v = json.loads(php(f"global $wpdb;wp_cache_flush();$t=0;foreach(wc_get_orders(['limit'=>-1,'orderby'=>'ID','order'=>'DESC','date_created'=>'>'.(time()-3600),'status'=>['processing','completed','on-hold']]) as $o)foreach($o->get_items() as $i)if($i->get_product_id()=={P})$t+=$i->get_quantity();echo \"\\n\".json_encode([$t,(int)wc_get_product({P})->get_stock_quantity()]);"))
ok = si == min(C, K) and v == [min(C, K), max(0, K - C)] and not raro
print('✓' if ok else '✗', f'{C} compradores a la vez, {K} unidades: {si} compras, {v[0]} vendidas, quedan {v[1]}, {len(raro)} respuestas raras. Pago normal {T[len(T)//2]:.1f} s, peor {T[-1]:.1f} s' if T else R); [print('  ', x) for x in raro[:3]]; sys.exit(not ok)
