<?php
// Los números que ve el dueño, contra una cuenta hecha aparte. Pedidos y movimientos al azar, con semilla fija para poder repetirlos.
require __DIR__ . '/comun/tienda.php';
update_option('timezone_string', 'America/Santiago'); update_option('woocommerce_calc_taxes', 'yes');
$IVA = WC_Tax::_insert_tax_rate(['tax_rate_country' => '', 'tax_rate' => '19.0000', 'tax_rate_name' => 'IVA', 'tax_rate_priority' => 1, 'tax_rate_shipping' => 1, 'tax_rate_class' => '']);
$tz = wp_timezone(); $hoy = (new DateTimeImmutable('now', $tz))->setTime(0, 0);
$borrar = function () { foreach (wc_get_orders(['limit' => -1, 'type' => 'shop_order', 'return' => 'ids']) as $i) wc_get_order($i)->delete(true); };
$P = []; foreach (['Zafiro', 'Topacio', 'Rubelita'] as $x) $P[$x] = $prod(100000, ['name' => $x]);
$plata = function ($n) { return LYB_Informes::plata($n); };
// Crea un pedido al azar y devuelve lo que un contador anotaría a mano.
$azar = function ($cuando) use ($P, $IVA) {
    $o = wc_create_order(); $l = []; $t = 0;
    foreach (array_rand($P, 1 + mt_rand(0, 1)) ?: [] as $_) {} $cuales = (array) array_rand($P, mt_rand(1, 3));
    foreach ($cuales as $x) { $q = mt_rand(1, 6); $neto = $q * mt_rand(10, 300) * 100 - mt_rand(0, 5) * 100; $iva = (int) round($neto * 0.19); $i = new WC_Order_Item_Product(); $i->set_props(['name' => $x, 'product_id' => $P[$x], 'quantity' => $q, 'subtotal' => $neto + 500, 'total' => $neto]); $i->set_taxes(['total' => [$IVA => $iva], 'subtotal' => [$IVA => $iva]]); $o->add_item($i); $l[$x] = [$q, $neto + $iva, $neto, $iva]; $t += $neto + $iva; }
    if (mt_rand(0, 1)) { $e = mt_rand(1, 9) * 990; $s = new WC_Order_Item_Shipping(); $s->set_props(['method_title' => 'Envío', 'total' => $e]); $o->add_item($s); $t += $e; }
    $local = mt_rand(0, 3) === 0; $local && $o->set_created_via('lyb-mostrador'); $otra = mt_rand(0, 9) === 0; $otra && $o->set_currency('USD');
    $o->update_taxes(); $o->calculate_totals(false);
    if ((int) $o->get_total() !== $t) throw new Exception("la prueba armó mal el pedido: {$o->get_total()} y $t");
    $e = ['processing', 'completed', 'completed', 'on-hold', 'pending', 'cancelled', 'failed'][mt_rand(0, 6)];
    // Un tercio se paga después; contra entrega y los anotados a mano van por la fecha del pedido.
    $pago = mt_rand(0, 2) ? $cuando : min(time() - 1, $cuando + mt_rand(1, 5 * 86400)); $como = ['bacs', 'bacs', 'cod', 'admin'][mt_rand(0, 3)]; $como === 'admin' ? (!$local && $o->set_created_via('admin')) : $o->set_payment_method($como);
    $o->set_date_created($cuando); in_array($e, ['processing', 'completed'], true) && $o->set_date_paid($pago); $o->set_status($e); $o->save();
    if ($como !== 'cod' && $o->get_created_via() !== 'admin' && $o->get_date_paid()) $cuando = $pago;
    $vale = in_array($e, ['processing', 'completed'], true); $q = array_map(function ($x) { return $x[0]; }, $l); $m = array_map(function ($x) { return $x[1]; }, $l);
    if ($vale && ($d = mt_rand(0, 4)) < 3) {
        if ($d === 0) { $a = mt_rand(1, 9) * 100; wc_create_refund(['order_id' => $o->get_id(), 'amount' => $a]); $t -= $a; } // devolución sin decir de qué
        else foreach ($o->get_items() as $id => $i) { $x = $i->get_name(); $k = $d === 1 ? $l[$x][0] : 1; $n = $k === $l[$x][0] ? $l[$x][2] : intdiv($l[$x][2], $l[$x][0]); $v = $k === $l[$x][0] ? $l[$x][3] : (int) round($n * 0.19);
            $r = wc_create_refund(['order_id' => $o->get_id(), 'amount' => $n + $v, 'line_items' => [$id => ['qty' => $k, 'refund_total' => $n, 'refund_tax' => [$IVA => $v]]]]); if (is_wp_error($r)) throw new Exception($r->get_error_message()); $t -= $n + $v; $q[$x] -= $k; $m[$x] -= $n + $v; break; }
        $vale = in_array(wc_get_order($o->get_id())->get_status(), ['processing', 'completed'], true);
    }
    return ['cuando' => $cuando, 'vale' => $vale, 'otra' => $otra, 'espera' => $e === 'on-hold', 'total' => $t, 'local' => $local, 'q' => $q, 'm' => $m];
};
$sumar = function ($libro, $a, $b) { $r = ['pedidos' => 0, 'total' => 0, 'caja' => 0, 'q' => [], 'm' => []]; foreach ($libro as $x) if ($x['vale'] && !$x['otra'] && $x['cuando'] >= $a && $x['cuando'] < $b) { $r['pedidos']++; $r['total'] += $x['total']; $r['caja'] += $x['local'] ? $x['total'] : 0; foreach ($x['q'] as $k => $c) if ($c > 0) { $r['q'][$k] = ($r['q'][$k] ?? 0) + $c; $r['m'][$k] = ($r['m'][$k] ?? 0) + $x['m'][$k]; } } ksort($r['q']); ksort($r['m']); return $r; };

$F = 'Cuentas: ventas contra un cálculo aparte';
$dia = function ($n) use ($hoy) { return $hoy->modify("$n days")->setTime(0, 0); }; $mes = $hoy->modify('first day of this month')->setTime(0, 0);
foreach (range(1, 20) as $s) caso($F, "pedidos al azar n.º $s", function () use ($s, $azar, $borrar, $sumar, $dia, $mes, $hoy, $plata) {
    $borrar(); mt_srand($s); $libro = []; $bordes = [$dia(0)->getTimestamp(), $dia(0)->getTimestamp() - 1, $dia(-1)->getTimestamp(), $dia(-1)->getTimestamp() - 1, $mes->getTimestamp(), $mes->getTimestamp() - 1];
    foreach (range(1, 14) as $i) $libro[] = $azar($bordes[$i] ?? mt_rand($dia(-45)->getTimestamp(), time() - 5));
    $fin = time() + 1; $lunes = $dia(-($hoy->format('N') - 1));
    foreach (['ventas de hoy' => [$dia(0), null], 'cuánto vendí ayer' => [$dia(-1), $dia(0)], 'ventas de esta semana' => [$lunes, null], 'cuánto llevo este mes' => [$mes, null], 'ventas del mes pasado' => [$mes->modify('-1 month')->setTime(0, 0), $mes], 'ventas de los últimos 45 días' => [$dia(-44), null]] as $t => [$a, $b]) {
        $e = $sumar($libro, $a->getTimestamp(), $b ? $b->getTimestamp() : $fin); $r = LYB_Cambios::escribir($t);
        igual("Vendiste {$plata($e['total'])} en {$e['pedidos']}" . ($e['pedidos'] === 1 ? ' pedido.' : ' pedidos.'), $r['lineas'][0], $t);
        $v = LYB_Informes::ventas($a->getTimestamp(), $b ? $b->getTimestamp() : $fin); $q = array_column($v['productos'], 'cantidad', 'nombre'); $m = array_map('intval', array_map('round', array_column($v['productos'], 'total', 'nombre'))); ksort($q); ksort($m);
        igual([$e['q'], $e['m'], $e['caja'], true], [$q, $m, (int) round($v['caja']), $v['cuadra']], $t);
        foreach ($e['q'] as $x => $c) { $w = LYB_Cambios::escribir(str_replace(['ventas de', 'ventas del'], ["cuántos $x vendí", "cuántos $x vendí el"], $t === 'cuánto vendí ayer' ? 'ventas de ayer' : ($t === 'cuánto llevo este mes' ? 'ventas de este mes' : $t))); igual("$c " . ($c === 1 ? 'unidad' : 'unidades') . " por {$plata($e['m'][$x])}.", $w['lineas'][0], "$t: $x"); }
    }
});

$F = 'Cuentas: la cuenta para empresas grandes da lo mismo';
LYB_Ganancia::poner(wc_get_product($P['Zafiro']), 1234.5); LYB_Ganancia::poner(wc_get_product($P['Rubelita']), 700);
$V = new WC_Product_Variable(); $at = new WC_Product_Attribute(); $at->set_name('Peso'); $at->set_options(['1', '2']); $at->set_variation(true); $V->set_props(['name' => 'Variable', 'status' => 'publish', 'attributes' => [$at], 'manage_stock' => true, 'stock_quantity' => 40]); $VP = $V->save();
foreach ([['1', null], ['2', 7]] as [$x, $st]) { $w = new WC_Product_Variation(); $w->set_props(['parent_id' => $VP, 'attributes' => ['peso' => $x], 'regular_price' => 1000, 'status' => 'publish', 'manage_stock' => $st !== null]); $st !== null && $w->set_stock_quantity($st); $VV[] = $w->save(); } WC_Product_Variable::sync($VP);
$dos = function (callable $f) { $a = LYB_Informes::$muchos; $n = $f(); LYB_Informes::$muchos = 0; try { $g = $f(); } finally { LYB_Informes::$muchos = $a; } return [$n, $g]; };
foreach (range(41, 60) as $s) caso($F, "pedidos al azar n.º $s", function () use ($s, $azar, $borrar, $dia, $mes, $dos, $pedido, $VV, $VP) {
    $borrar(); wc_update_product_stock($VP, 40); wc_update_product_stock($VV[1], 7); mt_srand($s); foreach (range(1, 12) as $_) $azar(mt_rand($dia(-40)->getTimestamp(), time() - 5)); $o = $pedido([$VV[0] => mt_rand(1, 9), $VV[1] => mt_rand(1, 3)]);
    foreach ([[$dia(-44)->getTimestamp(), time() + 1], [$mes->getTimestamp(), time() + 1], [$dia(-20)->getTimestamp(), $dia(-3)->getTimestamp()], [$dia(5)->getTimestamp(), $dia(6)->getTimestamp()]] as [$a, $b]) { [$n, $g] = $dos(function () use ($a, $b) { $v = LYB_Informes::ventas($a, $b); foreach (['total', 'caja', 'sin_detalle'] as $k) $v[$k] = round($v[$k], 2); foreach ($v['productos'] as $k => $p) foreach (['total', 'neto', 'costo', 'neto_sin'] as $c) $v['productos'][$k][$c] = round($p[$c], 2); ksort($v['productos']); return $v; }); igual(true, $n['cuadra']); igual($n, $g); }
    [$n, $g] = $dos(['LYB_Informes', 'dias_que_quedan']); cierto(count($n) >= 2, 'sin productos'); igual($n, $g); [$n, $g] = $dos(function () { return LYB_Bot_Dueno::responder('sin-venta'); }); igual($n, $g);
});
foreach ($VV as $x) wp_delete_post($x, true); wp_delete_post($VP, true);

$F = 'Cuentas: la venta cuenta el día en que se paga';
$lun = new DateTimeImmutable('2026-03-02 12:00', $tz); $mie = $lun->modify('+2 days'); $en = function ($d) { $v = LYB_Informes::ventas($d->setTime(0, 0)->getTimestamp(), $d->setTime(0, 0)->modify('+1 day')->getTimestamp()); return [$v['pedidos'], (int) round($v['total']), $v['cuadra']]; };
foreach ([['bacs', 'web', 'miércoles'], ['webpay', 'web', 'miércoles'], ['', 'checkout', 'miércoles'], ['cod', 'checkout', 'lunes'], ['bacs', 'admin', 'lunes']] as [$m, $via, $e]) foreach (['processing', 'completed'] as $s) caso($F, "$m por $via, $s: $e", function () use ($m, $via, $e, $s, $borrar, $pedido, $P, $lun, $mie, $en) { $borrar(); $o = $pedido([$P['Zafiro'] => 1], 'on-hold'); $o->set_payment_method($m); $o->set_created_via($via); $o->set_date_created($lun->getTimestamp()); $o->save(); igual([[0, 0, true], [0, 0, true]], [$en($lun), $en($mie)]); $o->set_date_paid($mie->getTimestamp()); $o->set_status($s); $o->save(); $x = [1, (int) $o->get_total(), true]; igual($e === 'lunes' ? [$x, [0, 0, true]] : [[0, 0, true], $x], [$en($lun), $en($mie)]); });
foreach (['web' => 'processing', 'checkout' => 'completed'] as $via => $s) caso($F, "sin fecha de pago usa la del pedido: $via", function () use ($via, $s, $borrar, $pedido, $P, $lun, $en) { $borrar(); $o = $pedido([$P['Zafiro'] => 1], $s); $o->set_created_via($via); $o->set_date_created($lun->getTimestamp()); $o->set_date_paid(null); $o->save(); if ($o->get_date_paid()) return; igual(1, $en($lun)[0]); });
caso($F, 'contra entrega no cambia de día al completarse', function () use ($borrar, $pedido, $P, $lun, $en) { $borrar(); $o = $pedido([$P['Zafiro'] => 1]); $o->set_payment_method('cod'); $o->set_date_created($lun->getTimestamp()); $o->save(); $a = $en($lun); $o->update_status('completed'); igual($a, $en($lun)); igual(0, $en(new DateTimeImmutable('now', $lun->getTimezone()))[0]); });
caso($F, 'pagado en el borde de la medianoche', function () use ($borrar, $pedido, $P, $mie, $en) { foreach ([0 => [0, 1], -1 => [1, 0]] as $s => $e) { $borrar(); $o = $pedido([$P['Zafiro'] => 1]); $o->set_date_created($mie->setTime(0, 0)->getTimestamp() - 600); $o->set_date_paid($mie->setTime(0, 0)->getTimestamp() + $s); $o->save(); igual($e, [$en($mie->modify('-1 day'))[0], $en($mie)[0]]); } });
caso($F, 'creado y pagado el mismo día se cuenta una vez', function () use ($borrar, $pedido, $P, $mie, $en) { $borrar(); $o = $pedido([$P['Zafiro'] => 1]); $o->set_date_created($mie->getTimestamp()); $o->set_date_paid($mie->getTimestamp() + 60); $o->save(); igual(1, $en($mie)[0]); });

$F = 'Cuentas: el Excel suma lo mismo que el informe';
foreach (range(21, 36) as $s) caso($F, "pedidos al azar n.º $s", function () use ($s, $azar, $borrar, $dia) {
    $borrar(); mt_srand($s); foreach (range(1, 8) as $i) $azar(mt_rand($dia(-20)->getTimestamp(), time() - 5));
    foreach (wc_get_orders(['limit' => -1, 'type' => 'shop_order']) as $o) if ($o->get_currency() !== 'CLP') $o->delete(true);
    $a = LYB_Exportar::armar(30); exec('python3 -I ' . escapeshellarg(__DIR__ . '/../lab/leer_xlsx.py') . ' ' . escapeshellarg($a), $z); unlink($a); $f = array_map(function ($x) { return array_column($x, 1); }, json_decode(implode("\n", $z), true)['filas']);
    $c = array_flip(LYB_Exportar::TITULOS); $t = 0; $n = 0; foreach (array_slice($f, 1) as $x) if (in_array($x[2], [wc_get_order_status_name('processing'), wc_get_order_status_name('completed')], true)) { $t += $x[7] - $x[8]; $n++; }
    $v = LYB_Informes::ventas($dia(-25)->getTimestamp(), time() + 1); igual([$n, (int) round($t)], [$v['pedidos'], (int) round($v['total'])]);
});

$F = 'Cuentas: si no cuadra, no da el número';
$borrar(); mt_srand(99); $o = $pedido([$P['Zafiro'] => 3]); $o->set_date_created(time() - 60); $o->set_date_paid(time() - 60); $o->save();
$romper = function (callable $f) { $h = function ($t) { return (float) $t + 5000; }; add_filter('woocommerce_order_get_total', $h); try { return $f(); } finally { remove_filter('woocommerce_order_get_total', $h); } };
foreach (['ventas de hoy', 'cuánto vendí esta semana', 'ventas del mes', 'últimos 7 días de ventas', 'cuantos zafiro vendí hoy', 'lo más vendido de hoy', 'cuánto gané hoy', 'stock del zafiro'] as $t) caso($F, "«{$t}»", function () use ($t, $romper) { $r = $romper(function () use ($t) { return LYB_Cambios::escribir($t); }); igual(['No te doy ese número', []], [$r['titulo'], $r['filas']]); cierto(!preg_match('/\$/', implode($r['lineas'])), 'mostró plata'); });
foreach (['ventas-hoy', 'ventas-semana', 'ventas-mes', 'vendido-7', 'vendido-30', 'sin-venta', 'dias'] as $q) caso($F, "botón $q", function () use ($q, $romper) { igual('No te doy ese número', $romper(function () use ($q) { return LYB_Bot_Dueno::responder($q); })['titulo']); });
foreach ([1 => 0, 7 => 1] as $h => $n) caso($F, "resumen diario, $h h después del corte", function () use ($h, $n, $romper, $hoy) { delete_option('lyb_ultimo_resumen'); update_option('lyb_stock_base', 1); vaciar_avisos(); ajustar(['nombre' => 'Café Cordillera', 'correo_dueno' => 'dueno@ejemplo.test', 'resumen' => 'diario', 'resumen_hora' => '0']); $o = wc_get_orders(['limit' => 1])[0]; $o->set_date_created($hoy->getTimestamp() - 3600); $o->set_date_paid($hoy->getTimestamp() - 3600); $o->save(); $romper(function () use ($hoy, $h) { LYB_Resumen::si_toca($hoy->modify("+$h hours")); }); $a = avisos(); igual($n, count($a)); $n && cierto(strpos(json_encode($a), 'no pude confirmar') !== false && strpos(json_encode($a), 'Resumen del d') === false, json_encode($a)); ajustar(['nombre' => 'Café Cordillera', 'correo_dueno' => 'dueno@ejemplo.test', 'resumen' => 'no']); });
caso($F, 'sin la falla vuelve a responder', function () { igual('Ventas de hoy', LYB_Cambios::escribir('ventas de hoy')['titulo']); });

$F = 'Cuentas: fechas y cambio de hora';
foreach ([['2026-09-06 12:00', 'ventas-ayer', '2026-09-05 00:00', '2026-09-06 01:00'], ['2026-09-06 12:00', 'ventas-semana', '2026-08-31 00:00', '2026-09-06 12:00'], ['2026-09-07 09:00', 'ventas-ayer', '2026-09-06 01:00', '2026-09-07 00:00'], ['2026-09-06 12:00', 'ventas-mes', '2026-09-01 00:00', '2026-09-06 12:00'], ['2026-04-05 12:00', 'ventas-ayer', '2026-04-04 00:00', '2026-04-05 00:00'], ['2026-04-05 12:00', 'ventas-hoy', '2026-04-05 00:00', '2026-04-05 12:00'], ['2026-04-06 08:00', 'ventas-ayer', '2026-04-05 00:00', '2026-04-06 00:00'], ['2026-01-01 08:00', 'ventas-ayer', '2025-12-31 00:00', '2026-01-01 00:00'], ['2026-01-15 08:00', 'ventas-mes-pasado', '2025-12-01 00:00', '2026-01-01 00:00'], ['2026-03-31 08:00', 'ventas-mes-pasado', '2026-02-01 00:00', '2026-03-01 00:00'], ['2028-03-01 08:00', 'ventas-mes-pasado', '2028-02-01 00:00', '2028-03-01 00:00'], ['2026-03-02 00:30', 'ventas-semana', '2026-03-02 00:00', '2026-03-02 00:30']] as [$a, $q, $d, $h]) caso($F, "$q escrito el $a", function () use ($a, $q, $d, $h, $tz) { $x = LYB_Preguntas::tramo($q, new DateTimeImmutable($a, $tz)); igual([$d, $h], [$x[0]->format('Y-m-d H:i'), $x[1]->format('Y-m-d H:i')]); });
foreach ([['2026-03-31 18:00', '2026-03-01 00:00'], ['2026-05-31 18:00', '2026-05-01 00:00'], ['2026-05-15 18:00', '2026-04-15 18:00'], ['2026-01-10 07:30', '2025-12-10 07:30']] as [$a, $h]) caso($F, "mes pasado «a esta altura», el $a", function () use ($a, $h, $tz) { igual($h, LYB_Preguntas::tramo('ventas-mes', new DateTimeImmutable($a, $tz))[3]->format('Y-m-d H:i')); });

foreach (['', 'America/Santiago'] as $z) caso($F, $z ? 'con ciudad no molesta' : 'sin ciudad lo advierte junto al número', function () use ($z) { update_option('timezone_string', $z); $t = implode(LYB_Bot_Dueno::responder('ventas-hoy')['lineas']); update_option('timezone_string', 'America/Santiago'); igual(!$z, strpos($t, 'falta elegir la ciudad') !== false); });

$F = 'Cuentas: entiende la pregunta o no responde';
$A = new DateTimeImmutable('2026-03-10 15:00', $tz); $pre = function ($t) use ($A) { return LYB_Preguntas::ventas(LYB_Buscador::normal($t), $A); };
foreach (['ventas del 3 al 10 de febrero' => 'Ventas del 3 al 10 de febrero de 2026', 'cuánto vendí entre el 1 y el 5 de marzo' => 'Ventas del 1 al 5 de marzo de 2026', 'ventas del 14 de febrero' => 'Ventas del 14 de febrero de 2026', 'ventas de diciembre' => 'Ventas de diciembre de 2025', 'ventas de marzo' => 'Ventas de marzo de 2026', 'ventas del 11 de marzo' => 'Ventas del 11 de marzo de 2025', 'ventas de enero de 2024' => 'Ventas de enero de 2024', 'ventas de setiembre' => 'Ventas de septiembre de 2025', 'ventas del 2025' => 'Ventas de 2025', 'cuánto he vendido este año' => 'Ventas de este año', 'ventas del año pasado' => 'Ventas de 2025', 'cuanto vendi la semana pasada' => 'Ventas de la semana pasada', 'cuánto vendí antes de ayer' => 'Ventas de anteayer', 'ventas del lunes' => 'Ventas del lunes 09/03', 'ventas del martes' => 'Ventas del martes 10/03', 'ventas del martes pasado' => 'Ventas del martes 03/03', 'pedidos de ayer' => 'Ventas de ayer', 'cuánto gané ayer' => 'Ganancia de ayer', 'ventas del 5' => 'Ventas del 5 de marzo de 2026', 'lo más vendido de febrero' => 'Lo más vendido de febrero de 2026', 'lo más vendido ayer' => 'Lo más vendido de ayer', 'cuánto vendí en la página hoy' => 'Ventas de hoy', 'como voy hoy' => 'Ventas de hoy'] as $t => $e) caso($F, "«{$t}»", function () use ($t, $e, $pre) { igual($e, $pre($t)['titulo']); });
foreach (['cuánto vendí en la noche', 'cuánto vendí hoy hasta las 3', 'ventas de ayer y hoy', 'ventas de enero y febrero', 'cuánto vendí ayer a crédito', 'ventas del 31 de febrero', 'vendí más que ayer', 'cuánto vendió Pedro hoy', 'ventas de hoy sin iva', 'ventas del primer trimestre 2025', 'cuántos zafiros azules vendí ayer', 'cuánto vendí hoy en Santiago', 'ventas de los últimos 900 días', 'cuánto vendí ayer con descuento', 'ventas de los últimos 3 meses del 2025', 'ventas promedio de este mes', 'lo más vendido en la noche', 'ventas del mes y de la semana', 'cuánto vendí hace 2 semanas'] as $t) caso($F, "no adivina «{$t}»", function () use ($t, $pre) { $r = $pre($t) ?? LYB_Cambios::escribir($t); igual(['No quiero darte un número equivocado', 4], [$r['titulo'], count($r['opciones'] ?? [])]); cierto(!preg_match('/\$\d/', implode($r['lineas'])), 'dio un número'); });
caso($F, 'hace 3 días es ese día', function () use ($pre) { igual('Ventas del 07/03/2026', $pre('cuánto vendí hace 3 días')['titulo']); });
caso($F, 'ganancia: responde ganancia, no ventas', function () use ($pre) { igual('Ganancia de ayer', $pre('cuánto gané ayer')['titulo']); });
caso($F, 'dice qué tramo contó', function () use ($pre) { cierto(strpos(implode($pre('ventas de ayer')['lineas']), 'desde el 09/03/2026 00:00 hasta el 09/03/2026 23:59') !== false, implode($pre('ventas de ayer')['lineas'])); });

$F = 'Cuentas: stock contra una lista aparte';
foreach (range(1, 18) as $s) caso($F, "movimientos al azar n.º $s", function () use ($s, $prod, $pedido) {
    mt_srand(500 + $s); $m = []; foreach (range(1, 5) as $i) { $q = mt_rand(0, 12); $m[$prod($q, ['name' => "Mov $s-$i"])] = ['q' => $q, 'bajo' => (int) get_option('woocommerce_notify_low_stock_amount')]; } $ab = [];
    foreach (range(1, 25) as $_) { $id = array_rand($m); switch (mt_rand(0, 5)) {
        case 0: $q = mt_rand(0, 12); wc_update_product_stock($id, $q); $m[$id]['q'] = $q; break;
        case 1: $b = mt_rand(1, 6); $p = wc_get_product($id); $p->set_low_stock_amount($b); $p->save(); $m[$id]['bajo'] = $b; break;
        case 2: if ($ab) { $k = array_rand($ab); $ab[$k][0]->update_status('cancelled'); $m[$ab[$k][1]]['q'] += $ab[$k][2]; unset($ab[$k]); } break;
        case 3: if ($m[$id]['q'] > 0) { $r = LYB_Cambios::escribir('vendí 1 Mov ' . $s . '-' . substr(wc_get_product($id)->get_name(), -1)); if (!empty($r['confirmar'])) { $x = LYB_Cambios::confirmar($r['confirmar']); if ($x['titulo'] !== 'Venta anotada') throw new Exception(json_encode($x)); $m[$id]['q']--; if (mt_rand(0, 1)) { LYB_Cambios::deshacer($x['deshacer']); $m[$id]['q']++; } } } break;
        default: $q = mt_rand(1, 4); if ($m[$id]['q'] >= $q) { $ab[] = [$pedido([$id => $q]), $id, $q]; $m[$id]['q'] -= $q; } } }
    $e = ['falta' => [], 'poco' => []]; foreach ($m as $id => $x) { igual($x['q'], (int) wc_get_product($id)->get_stock_quantity(), "stock de $id"); $n = wc_get_product($id)->get_name(); if ($x['q'] <= 0) $e['falta'][] = "$n Agotado"; elseif ($x['q'] <= $x['bajo']) $e['poco'][] = "$n Quedan {$x['q']}"; }
    foreach ($e as $k => $l) { $r = array_values(array_filter(array_map(function ($f) { return "{$f['texto']} {$f['dato']}"; }, LYB_Bot_Dueno::responder($k)['filas']), function ($t) use ($s) { return strpos($t, "Mov $s-") === 0; })); sort($r); sort($l); igual($l, $r, $k); }
    foreach (array_keys($m) as $id) wp_delete_post($id, true);
});
