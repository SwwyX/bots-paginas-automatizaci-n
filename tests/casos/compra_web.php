<?php
// Compra por HTTP, como el comprador en la tienda: carro, checkout, tarea programada y correo SMTP al buzón local.
$url = getenv('URL_SITIO'); $buzon = getenv('BUZON'); cierto($url && $buzon, 'faltan URL_SITIO y BUZON');
ajustar(['nombre' => 'Café Cordillera', 'correo_dueno' => 'dueno@ejemplo.test', 'resumen' => 'no', 'correo_via' => 'smtp', 'smtp_servidor' => '127.0.0.1', 'smtp_remitente' => 'tienda@ejemplo.test']);
$http = function ($m, $ruta, $cuerpo = null, $cab = []) use ($url) {
    $c = curl_init($url . $ruta); $h = [];
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $m, CURLOPT_TIMEOUT => 30, CURLOPT_PROXY => '', CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $cab),
        CURLOPT_HEADERFUNCTION => function ($_, $l) use (&$h) { $p = explode(':', $l, 2); if (isset($p[1])) $h[strtolower($p[0])] = trim($p[1]); return strlen($l); }]);
    if ($cuerpo !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($cuerpo));
    $r = curl_exec($c); $s = curl_getinfo($c, CURLINFO_RESPONSE_CODE); return [$s, json_decode($r, true), $h, $r];
};
$carro = function ($items) use ($http) { [, , $h] = $http('GET', '/wp-json/wc/store/v1/cart'); $t = ['Cart-Token: ' . $h['cart-token'], 'Nonce: ' . $h['nonce']]; $s = 0; foreach ($items as $id => $q) [$s] = $http('POST', '/wp-json/wc/store/v1/cart/add-item', ['id' => $id, 'quantity' => $q], $t); return [$t, $s]; };
$dir = ['first_name' => 'Ana', 'last_name' => 'Pérez', 'address_1' => 'Calle 1', 'city' => 'Santiago', 'state' => 'CL-RM', 'postcode' => '8320000', 'country' => 'CL', 'email' => 'comprador@ejemplo.test', 'phone' => '+56911112222'];
$pagar = function ($t, $medio = 'cod', $d = []) use ($http, $dir) { $x = array_merge($dir, $d); return $http('POST', '/wp-json/wc/store/v1/checkout', ['billing_address' => $x, 'shipping_address' => $x, 'payment_method' => $medio], $t); };
$cron = function () use ($http) { delete_transient('doing_cron'); [$s] = $http('GET', '/wp-cron.php?doing_wp_cron'); igual(200, $s); usleep(300000); };
$al_dueno = function () use ($buzon) { $s = []; $l = glob("$buzon/*.eml"); sort($l); foreach ($l as $f) { $e = file_get_contents($f); if (strpos($e, 'To: dueno@') !== false) $s[] = iconv_mime_decode_headers($e, 0, 'UTF-8')['Subject']; } return $s; };
$poner = function ($n, $q) { $p = new WC_Product_Simple(); $p->set_props(['name' => $n, 'regular_price' => 3000, 'status' => 'publish', 'manage_stock' => true, 'stock_quantity' => $q]); $i = $p->save(); LYB_Stock::despachar(); return $i; };
$borrar = [];
$W = 'Compra por la web de punta a punta';
foreach ([['cod', 10, 1, 1], ['cod', 10, 8, 2], ['cod', 5, 5, 2], ['bacs', 10, 1, 1], ['bacs', 2, 2, 2], ['cod', 4, 1, 2], ['cod', 100, 99, 2], ['bacs', 5, 4, 2]] as $i => [$medio, $hay, $lleva, $correos])
    caso($W, "$medio: hay $hay, lleva $lleva", function () use ($i, $medio, $hay, $lleva, $correos, $carro, $pagar, $cron, $al_dueno, $poner, &$borrar) {
        vaciar_avisos(); $id = $borrar[] = $poner("Web $i", $hay); $a = count($al_dueno()); [$t, $s] = $carro([$id => $lleva]); igual(201, $s, 'agregar'); [$s, $r] = $pagar($t, $medio); igual(200, $s, 'pagar ' . json_encode($r)); $cron();
        $n = array_slice($al_dueno(), $a); igual($correos, count($n), implode(' | ', $n)); cierto((bool) preg_grep("/Pedido nuevo #{$r['order_id']}/", $n), 'falta el pedido'); clean_post_cache($id); igual($hay - $lleva, (int) wc_get_product($id)->get_stock_quantity(), 'stock'); });
$id = $borrar[] = $poner('Web fija', 1000);
caso($W, 'no deja llevar más de lo que hay', function () use ($carro, $poner, &$borrar) { $x = $borrar[] = $poner('Web pocas', 2); [, $s] = $carro([$x => 5]); igual(400, $s); });
caso($W, 'agotado no se compra', function () use ($carro, $poner, &$borrar) { $x = $borrar[] = $poner('Web cero', 0); [, $s] = $carro([$x => 1]); igual(400, $s); });
caso($W, 'correo inválido no crea aviso', function () use ($carro, $pagar, $id) { vaciar_avisos(); [$t] = $carro([$id => 1]); [$s] = $pagar($t, 'cod', ['email' => 'nada']); cierto($s >= 400, "$s"); igual(0, count(avisos())); });
caso($W, 'medio de pago inventado no crea aviso', function () use ($carro, $pagar, $id) { vaciar_avisos(); [$t] = $carro([$id => 1]); [$s] = $pagar($t, 'inventado'); cierto($s >= 400, "$s"); igual(0, count(avisos())); });
caso($W, 'carro vacío no crea aviso', function () use ($carro, $pagar) { vaciar_avisos(); [$t] = $carro([]); [$s] = $pagar($t); cierto($s >= 400, "$s"); igual(0, count(avisos())); });
caso($W, 'correo caído: la compra igual pasa y el aviso sale después', function () use ($carro, $pagar, $cron, $al_dueno, $id) { global $wpdb; vaciar_avisos(); ajustar(['smtp_servidor' => '127.0.0.9']); wp_cache_flush(); $a = count($al_dueno()); [$t] = $carro([$id => 1]); [$s] = $pagar($t); igual(200, $s); $cron(); igual($a, count($al_dueno())); wp_cache_flush(); igual('espera', avisos()[0]->estado); ajustar(['smtp_servidor' => '127.0.0.1']); $wpdb->query('UPDATE ' . LYB_BD::tabla('avisos') . ' SET proximo=0'); wp_schedule_single_event(time(), 'lyb_cola', ['ya']); $cron(); igual($a + 1, count($al_dueno())); });
caso($W, '4 compran a la vez la última unidad: solo una pasa', function () use ($carro, $url, $dir, $poner, &$borrar) { vaciar_avisos(); $x = $borrar[] = $poner('Web última', 1); $mh = curl_multi_init(); $cs = [];
    foreach (range(1, 4) as $_) { [$t] = $carro([$x => 1]); $c = curl_init("$url/wp-json/wc/store/v1/checkout"); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 40, CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $t), CURLOPT_POSTFIELDS => json_encode(['billing_address' => $dir, 'shipping_address' => $dir, 'payment_method' => 'cod'])]); curl_multi_add_handle($mh, $c); $cs[] = $c; }
    do { curl_multi_exec($mh, $v); curl_multi_select($mh, .2); } while ($v); $ok = 0; foreach ($cs as $c) $ok += curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200; clean_post_cache($x); igual([1, 0], [$ok, (int) wc_get_product($x)->get_stock_quantity()]); igual(1, count(avisos("tipo='pedido'"))); igual(1, count(avisos("tipo='agotado'"))); });
caso($W, 'la página de la tienda abre sin errores', function () use ($http) { foreach (['/', '/shop/', '/cart/', '/checkout/'] as $r) { [$s, , , $h] = $http('GET', $r); cierto(in_array($s, [200, 302], true) && stripos($h, 'critical error') === false, "$r dio $s"); } });
foreach ($borrar as $x) { $p = wc_get_product($x); if ($p) $p->delete(true); }
