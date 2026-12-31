<?php
require __DIR__ . '/comun/tienda.php';
$hoy = new DateTimeImmutable('today', wp_timezone());
$en = function ($items, $cuando, $e = 'processing') use ($pedido) { $o = $pedido($items, $e); $o->set_date_created($cuando); $o->get_date_paid() && $o->set_date_paid($cuando); $o->save(); return $o; };
$cero = function () { global $wpdb; foreach (wc_get_orders(['limit' => -1, 'type' => 'shop_order']) as $o) $o->delete(true); foreach (wc_get_products(['limit' => -1, 'status' => 'any']) as $p) $p->delete(true); $wpdb->query('DELETE FROM ' . LYB_BD::tabla('stock')); LYB_Stock::despachar(); LYB_Pedidos::despachar(); };
$q = function ($p) { $r = LYB_Bot_Dueno::responder($p); return $r; };
$rest = function ($p, $usuario, $metodo = 'GET') { wp_set_current_user($usuario); $r = new WP_REST_Request($metodo, '/lyb/v1/dueno'); $r->set_param('pregunta', $p); $x = rest_do_request($r); wp_set_current_user(0); return $x; };
$rol = function ($r) { static $i = 0; return wp_insert_user(['user_login' => $r . ++$i, 'user_pass' => 'x', 'user_email' => "$r$i@ejemplo.test", 'role' => $r]); };

$F = 'Bot dueño: quién puede ver';
foreach (['administrator' => 200, 'shop_manager' => 200, 'customer' => 403, 'subscriber' => 403, 'editor' => 403, 'author' => 403, 'contributor' => 403] as $r => $c) caso($F, $r, function () use ($rest, $rol, $r, $c) { igual($c, $rest('ventas-hoy', $rol($r))->get_status()); });
caso($F, 'sin sesión', function () use ($rest) { igual(401, $rest('ventas-hoy', 0)->get_status()); });
foreach (['POST', 'PUT', 'DELETE', 'PATCH'] as $m) caso($F, "$m no existe (solo lectura)", function () use ($rest, $m) { igual(404, $rest('ventas-hoy', 1, $m)->get_status()); });
foreach (['', 'borrar-todo', "'; DROP TABLE wp_posts;--", '<script>'] as $p) caso($F, "pregunta desconocida «{$p}»", function () use ($rest, $p) { igual(404, $rest($p, 1)->get_status()); });
caso($F, 'no se guarda en caché', function () use ($rest) { igual('no-store, private', $rest('ventas-hoy', 1)->get_headers()['Cache-Control']); });

$F = 'Bot dueño: no modifica nada';
$cero(); $x = $prod(5); $en([$x => 1], time() - 60); $prod(0); $prod(2);
$foto = function () { global $wpdb; $s = ''; foreach ($wpdb->get_col('SHOW TABLES') as $t) if (!preg_match('/options|actionscheduler/', $t)) $s .= $t . md5(json_encode($wpdb->get_results("SELECT * FROM `$t`"))); return $s; };
foreach (array_keys(LYB_Bot_Dueno::preguntas()) as $p) caso($F, $p, function () use ($p, $q, $foto) { $a = $foto(); $r = $q($p); igual($a, $foto()); cierto($r['titulo'] && $r['lineas'], 'vacía'); });
foreach (['falta', 'poco', 'ventas-mes', 'vendido-7', 'sin-venta'] as $p) caso($F, "$p, 3 veces da lo mismo", function () use ($p, $q) { igual($q($p), $q($p)); igual($q($p), $q($p)); });

$F = 'Bot dueño: qué falta y qué se acaba';
foreach (['falta' => 'No tienes productos agotados.', 'poco' => 'Ningún producto está por acabarse.'] as $p => $t) caso($F, "$p vacío", function () use ($cero, $q, $p, $t) { $cero(); igual([$t], $q($p)['lineas']); igual([], $q($p)['filas']); });
foreach ([[0, 'falta'], [-1, 'falta'], [1, 'poco'], [3, 'poco'], [4, null], [100, null]] as [$s, $d]) caso($F, "stock $s", function () use ($s, $d, $cero, $prod, $q) { $cero(); $prod($s); igual([$d === 'falta' ? 1 : 0, $d === 'poco' ? 1 : 0], [count($q('falta')['filas']), count($q('poco')['filas'])]); });
caso($F, 'muestra cantidad y nombre limpio', function () use ($cero, $prod, $q) { $cero(); $prod(2, ['name' => 'Té & Mate «Ñ»']); $f = $q('poco')['filas'][0]; igual('Té & Mate «Ñ»', $f['texto']); igual('Quedan 2', $f['dato']); cierto(strpos($f['url'], 'post.php') !== false, 'enlace'); });
caso($F, 'al reponer desaparece', function () use ($cero, $prod, $stock, $q) { $cero(); $x = $prod(0); $stock($x, 20); igual([], $q('falta')['filas']); });
caso($F, 'borrador no aparece', function () use ($cero, $prod, $q) { $cero(); $prod(0, ['status' => 'draft']); igual([], $q('falta')['filas']); });
caso($F, 'borrado no aparece', function () use ($cero, $prod, $q) { $cero(); $x = $prod(0); wp_delete_post($x, true); igual([], $q('falta')['filas']); });
caso($F, 'sin control de stock y agotado', function () use ($cero, $prod, $q) { $cero(); $prod(null, ['stock_status' => 'outofstock']); igual(1, count($q('falta')['filas'])); });
caso($F, 'más de 50 lo dice', function () use ($cero, $prod, $q) { $cero(); for ($i = 0; $i < 52; $i++) $prod(0); $r = $q('falta'); igual(50, count($r['filas'])); igual('Más de 50 sin stock.', $r['lineas'][0]); });
caso($F, 'producto variable: muestra la variación', function () use ($cero, $q) { $cero(); $v = new WC_Product_Variable(); $v->set_props(['name' => 'Polera', 'status' => 'publish']); $i = $v->save(); $y = new WC_Product_Variation(); $y->set_props(['parent_id' => $i, 'regular_price' => 1, 'manage_stock' => true, 'stock_quantity' => 0, 'status' => 'publish']); $y->save(); LYB_Stock::despachar(); igual(1, count($q('falta')['filas'])); });
caso($F, 'ambas listas a la vez', function () use ($cero, $prod, $q) { $cero(); foreach ([0, 0, 1, 2, 3, 9] as $s) $prod($s); igual([2, 3], [count($q('falta')['filas']), count($q('poco')['filas'])]); });

$F = 'Bot dueño: ventas y más vendido';
$cero(); $a = $prod(999, ['name' => 'Uno']); $b = $prod(999, ['name' => 'Dos', 'regular_price' => 500]);
$sin = function () { foreach (wc_get_orders(['limit' => -1, 'type' => 'shop_order']) as $o) $o->delete(true); };
$mes = $hoy->modify('first day of this month'); $h = function ($d) { return $d->getTimestamp(); };
foreach (['ventas-hoy', 'ventas-ayer', 'ventas-semana', 'ventas-mes', 'ventas-mes-pasado'] as $p) caso($F, "$p sin ventas", function () use ($p, $q, $sin) { $sin(); $l = $q($p)['lineas']; igual('Vendiste $0 en 0 pedidos.', $l[0]); igual(2, count($l)); cierto(strpos($l[1], 'Contado desde') === 0, $l[1]); });
foreach (['ventas-hoy' => time() - 1, 'ventas-ayer' => $h($hoy->modify('-12 hours')), 'ventas-semana' => time() - 1, 'ventas-mes' => time() - 1, 'ventas-mes-pasado' => $h($mes->modify('-3 days'))] as $p => $t)
    caso($F, "$p con una venta", function () use ($p, $t, $q, $sin, $en, $a) { $sin(); $en([$a => 2], $t); igual('Vendiste $2.000 en 1 pedido.', $q($p)['lineas'][0]); igual('Uno', $q($p)['filas'][0]['texto']); });
caso($F, 'justo a medianoche es de hoy, un segundo antes es de ayer', function () use ($q, $sin, $en, $a, $b, $hoy, $h) { $sin(); $en([$a => 1], $h($hoy)); $en([$b => 1], $h($hoy) - 1); igual('Vendiste $1.000 en 1 pedido.', $q('ventas-hoy')['lineas'][0]); igual('Vendiste $500 en 1 pedido.', $q('ventas-ayer')['lineas'][0]); });
caso($F, 'compara con el período anterior', function () use ($q, $sin, $en, $a, $hoy, $h) { $sin(); $en([$a => 3], $h($hoy->modify('-1 day'))); $en([$a => 2], $h($hoy->modify('-2 days'))); cierto(in_array('50% más que el día anterior ($2.000).', $q('ventas-ayer')['lineas'], true), json_encode($q('ventas-ayer')['lineas'], 256)); });
caso($F, 'cuando baja dice menos', function () use ($q, $sin, $en, $a, $hoy, $h) { $sin(); $en([$a => 1], $h($hoy->modify('-1 day'))); $en([$a => 2], $h($hoy->modify('-2 days'))); cierto(in_array('50% menos que el día anterior ($2.000).', $q('ventas-ayer')['lineas'], true), 'no'); });
caso($F, 'por pagar no se suma', function () use ($q, $sin, $en, $a) { $sin(); $en([$a => 1], time() - 1, 'on-hold'); $l = $q('ventas-hoy')['lineas']; igual('Vendiste $0 en 0 pedidos.', $l[0]); cierto(strpos(implode($l), '1 esperando pago') !== false, 'no lo dice'); });
caso($F, 'más vendido ordena por unidades', function () use ($q, $sin, $en, $a, $b) { $sin(); $en([$a => 2, $b => 5], time() - 1); igual(['Dos', 'Uno'], array_column($q('vendido-7')['filas'], 'texto')); });
caso($F, 'más vendido 7 y 30 días separan bien', function () use ($q, $sin, $en, $a, $b, $hoy, $h) { $sin(); $en([$a => 1], $h($hoy->modify('-6 days'))); $en([$b => 1], $h($hoy->modify('-7 days'))); igual([1, 2], [count($q('vendido-7')['filas']), count($q('vendido-30')['filas'])]); });
caso($F, 'producto borrado sigue en el historial', function () use ($q, $sin, $en, $prod) { $sin(); $x = $prod(9, ['name' => 'Fantasma']); $en([$x => 1], time() - 1); wp_delete_post($x, true); igual('Fantasma', $q('vendido-7')['filas'][0]['texto']); });
caso($F, 'pedidos por atender', function () use ($q, $sin, $en, $a) { $sin(); igual(['No tienes pedidos pendientes.'], $q('por-atender')['lineas']); $en([$a => 1], time() - 5); $en([$a => 1], time() - 4, 'on-hold'); $en([$a => 1], time() - 3, 'completed'); $r = $q('por-atender'); igual('Por preparar: 1. Esperando pago: 1.', $r['lineas'][0]); igual(2, count($r['filas'])); });
caso($F, 'qué no se vende: en una tienda nueva dice que aún no se sabe', function () use ($q, $prod, $cero) { $cero(); foreach (wc_get_products(['limit' => -1]) as $p) { $p->set_date_created(time()); $p->save(); } $prod(9, ['name' => 'Recién']); $r = $q('sin-venta'); igual([], $r['filas']); cierto(strpos(implode($r['lineas']), 'Todavía no se puede saber') !== false, implode($r['lineas'])); });
caso($F, 'qué no se vende: si todo lo antiguo se vendió, lo dice', function () use ($q, $en, $prod, $cero) { $cero(); $v = $prod(9, ['name' => 'Viejo', 'date_created' => time() - 60 * DAY_IN_SECONDS]); $en([$v => 1], time() - 5); $r = $q('sin-venta'); igual([], $r['filas']); cierto(strpos(implode($r['lineas']), 'tuvo ventas') !== false, implode($r['lineas'])); });
caso($F, 'qué no se vende', function () use ($q, $sin, $en, $prod, $cero) { $cero(); $v = $prod(9, ['name' => 'Vendido', 'date_created' => time() - 60 * DAY_IN_SECONDS]); $prod(9, ['name' => 'Quieto', 'date_created' => time() - 60 * DAY_IN_SECONDS]); $prod(9, ['name' => 'Nuevo']); $en([$v => 1], time() - 5); igual(['Quieto'], array_column($q('sin-venta')['filas'], 'texto')); });

$F = 'Bot dueño: números de arriba';
$ahora = function ($u) { wp_set_current_user($u); return rest_do_request(new WP_REST_Request('GET', '/lyb/v1/dueno/ahora')); };
foreach (['shop_manager' => 200, 'customer' => 403, 'editor' => 403] as $r => $c) caso($F, $r, function () use ($ahora, $rol, $r, $c) { igual($c, $ahora($rol($r))->get_status()); });
caso($F, 'sin sesión', function () use ($ahora) { igual(401, $ahora(0)->get_status()); });
caso($F, 'coinciden con cada respuesta', function () use ($ahora, $q) {
    $d = $ahora(1)->get_data();
    cierto(strpos($q('ventas-hoy')['lineas'][0], 'Vendiste ' . $d['ventas-hoy']['dato'] . ' en ' . (int) $d['ventas-hoy']['nota'] . ' ') === 0, $q('ventas-hoy')['lineas'][0]);
    foreach (['falta', 'poco'] as $k) igual((string) count($q($k)['filas']), $d[$k]['dato']);
    $l = $q('por-atender')['lineas'][0];
    cierto(strpos($l, "Por preparar: {$d['por-atender']['dato']}.") === 0 || ($d['por-atender']['dato'] === '0' && $l === 'No tienes pedidos pendientes.'), $l);
});
caso($F, 'toda pregunta aparece una vez en la pantalla', function () { wp_set_current_user(1); ob_start(); LYB_Bot_Dueno::pantalla(); preg_match_all('/<button type="button" data-q="([^"]+)"(?! data-n)/', ob_get_clean(), $m); $a = $m[1]; $b = array_keys(LYB_Bot_Dueno::preguntas()); sort($a); sort($b); igual($b, $a); });
