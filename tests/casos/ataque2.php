<?php
// Segunda tanda: carga, concurrencia y abuso por la red. El sitio no debe caerse, dar números malos ni dejar basura.
global $wpdb; $U = getenv('URL_SITIO');
update_option('lyb_ajustes', []); ajustar(['nombre' => 'Café Cordillera', 'correo_dueno' => 'd@ejemplo.test', 'whatsapp' => '56911111111', 'bot_cliente' => '1', 'avisame' => '1', 'carro' => '1', 'agenda' => '1', 'resumen' => 'no']);
$nuevo = function ($n, $x = []) { $p = new WC_Product_Simple(); $p->set_props($x + ['name' => $n, 'regular_price' => 5000, 'status' => 'publish', 'manage_stock' => true, 'stock_quantity' => 3]); return $p->save(); };
$ok = $nuevo('Único', ['stock_quantity' => 1, 'sold_individually' => false]);
$libre = function () use ($wpdb) { $wpdb->query('DELETE FROM ' . LYB_BD::tabla('limites')); };
// pedir N veces en paralelo de verdad, con curl_multi
$lluvia = function ($ruta, $cuerpos, $cab = []) use ($U) {
    $m = curl_multi_init(); $hs = [];
    foreach ($cuerpos as $i => $c) { $h = curl_init($U . $ruta); curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($c), CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], is_array($cab[$i] ?? null) ? $cab[$i] : $cab), CURLOPT_TIMEOUT => 30, CURLOPT_PROXY => '']); curl_multi_add_handle($m, $h); $hs[$i] = $h; }
    do { $s = curl_multi_exec($m, $run); curl_multi_select($m); } while ($run && $s == CURLM_OK);
    $r = []; foreach ($hs as $i => $h) { $r[$i] = [curl_getinfo($h, CURLINFO_RESPONSE_CODE), curl_multi_getcontent($h)]; curl_multi_remove_handle($m, $h); } curl_multi_close($m); return $r; };

$F = 'Ataque 2: carga y concurrencia';
caso($F, '300 preguntas al bot a la vez: el sitio aguanta y corta de a 40', function () use ($lluvia, $libre, $U) { $libre(); $r = $lluvia('/wp-json/lyb/v1/bot', array_fill(0, 300, ['mensaje' => 'cuánto cuesta el único'])); $cod = array_count_values(array_column($r, 0)); cierto(($cod[200] ?? 0) >= 1 && ($cod[0] ?? 0) === 0, 'se cayó: ' . json_encode($cod)); cierto(array_sum(array_map(function ($k) { return $k >= 500 ? 1 : 0; }, array_keys($cod))) === 0, 'error 500: ' . json_encode($cod)); $libre(); });
caso($F, 'después de la lluvia responde bien y con el precio real', function () use ($lluvia, $libre) { $libre(); $r = $lluvia('/wp-json/lyb/v1/bot', [['mensaje' => 'cuánto cuesta el único']]); cierto(strpos($r[0][1], '5.000') !== false || strpos($r[0][1], '5,000') !== false, $r[0][1]); });
caso($F, '50 clientes agendan la misma hora a la vez: 0 o 1, nunca 2', function () use ($lluvia, $libre, $wpdb) { $libre(); $wpdb->query('DELETE FROM ' . LYB_BD::tabla('reservas')); $i = strtotime('next monday 10:00'); $c = array_fill(0, 50, ['servicio' => LYB_Ajustes::ver('servicios')[0]['nombre'] ?? 'Taller', 'inicio' => $i, 'nombre' => 'Ana', 'correo' => 'a@ejemplo.test']); $r = $lluvia('/wp-json/lyb/v1/reservar', $c); $ok = count(array_filter($r, function ($x) { return strpos($x[1], 'confirmada') !== false || $x[0] === 200 && strpos($x[1], '"ok":true') !== false; })); $n = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . LYB_BD::tabla('reservas') . " WHERE inicio=$i AND estado='confirmada'"); cierto($n <= 1, "quedaron $n reservas en la misma hora"); $libre(); });
caso($F, '50 compras del único producto (stock 1): el stock nunca queda negativo', function () use ($lluvia, $ok, $wpdb, $libre) { $libre(); wc_update_product_stock($ok, 1); $r = $lluvia('/wp-json/lyb/v1/lista', array_fill(0, 50, ['items' => [['id' => $ok, 'q' => 1]]])); $p = wc_get_product($ok); cierto($p->get_stock_quantity() >= 0, 'stock negativo: ' . $p->get_stock_quantity()); $libre(); });
caso($F, 'muchos «avísame» a la vez no superan el tope por hora', function () use ($lluvia, $libre, $wpdb, $nuevo) { $libre(); $ag = $nuevo('Agotado test', ['stock_quantity' => 0]); $wpdb->query('DELETE FROM ' . LYB_BD::tabla('esperas')); $lluvia('/wp-json/lyb/v1/avisame', array_fill(0, 40, ['producto' => $ag, 'correo' => 'a@ejemplo.test'])); $n = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . LYB_BD::tabla('esperas') . " WHERE correo='a@ejemplo.test'"); cierto($n <= 1, "se anotó $n veces el mismo"); $libre(); });

$F = 'Ataque 2: números del dueño bajo presión';
// con pedidos reales, el total que da el bot del dueño debe cuadrar exacto con la suma hecha aquí, pase lo que pase
$mkped = function ($monto, $estado, $via = 'checkout') use ($wpdb, $ok) { $o = wc_create_order(); $o->add_product(wc_get_product($ok), 1); $o->set_total($monto); $o->set_status($estado); if ($via === 'admin') $o->set_created_via('admin'); $o->set_date_paid(time()); $o->save(); return $o; };
caso($F, 'ventas del día = suma exacta aunque haya cancelados, fallidos y devoluciones', function () use ($wpdb, $mkped, $ok) {
    foreach (wc_get_orders(['limit' => -1]) as $o) $o->delete(true);
    $esperado = 0; foreach ([['processing', 10000], ['completed', 25000]] as [$e, $m]) { $mkped($m, $e); $esperado += $m; }
    $mkped(7000, 'on-hold'); $mkped(99999, 'cancelled'); $mkped(88888, 'failed'); // esperando pago/cancelado/fallido: no suman
    $p = $mkped(30000, 'completed'); $esperado += 30000; $r = wc_create_refund(['order_id' => $p->get_id(), 'amount' => 12000]); $esperado -= 12000;
    $resp = LYB_Bot_Dueno::responder('ventas-hoy'); $txt = json_encode($resp, JSON_UNESCAPED_UNICODE);
    cierto(strpos($txt, number_format($esperado, 0, ',', '.')) !== false, "esperaba $esperado, dio: $txt"); });
caso($F, 'ese total no cambia si se pregunta 20 veces seguidas', function () { $a = json_encode(LYB_Bot_Dueno::responder('ventas-hoy')); for ($i = 0; $i < 20; $i++) igual($a, json_encode(LYB_Bot_Dueno::responder('ventas-hoy')), "cambió en la vuelta $i"); });

$F = 'Ataque 2: no queda basura';
caso($F, 'carros a medio guardar sin permiso no dejan filas', function () use ($lluvia, $wpdb, $libre) { $libre(); $wpdb->query('DELETE FROM ' . LYB_BD::tabla('carros')); $lluvia('/?wc-ajax=lyb_carro', array_fill(0, 20, ['correo' => 'a@ejemplo.test', 'acepta' => '0'])); igual(0, (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . LYB_BD::tabla('carros'))); });
caso($F, 'reservas «tomando» que no se confirmaron se limpian', function () use ($wpdb) { $t = LYB_BD::tabla('reservas'); $wpdb->query("INSERT INTO $t (servicio,inicio,fin,nombre,correo,telefono,nota,estado,codigo,google,creado) VALUES ('x'," . (time() + 99999) . "," . (time() + 999999) . ",'A','a@ejemplo.test','','','tomando','" . bin2hex(random_bytes(16)) . "','no'," . (time() - 1200) . ")"); do_action('lyb_cola'); igual(0, (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE estado='tomando'")); });
