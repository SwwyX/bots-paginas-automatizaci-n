<?php
require __DIR__ . '/comun/tienda.php';
$S = 'Resumen de ventas'; $tz = wp_timezone(); $f = function ($t) use ($tz) { return new DateTimeImmutable($t, $tz); };
foreach ([['diario', 20, '2026-03-10 21:00', '2026-03-09 20:00', '2026-03-10 20:00'], ['diario', 20, '2026-03-10 19:59', '2026-03-08 20:00', '2026-03-09 20:00'], ['diario', 20, '2026-03-10 20:00', '2026-03-09 20:00', '2026-03-10 20:00'],
    ['diario', 0, '2026-01-01 00:30', '2025-12-31 00:00', '2026-01-01 00:00'], ['semanal', 9, '2026-03-11 10:00', '2026-03-02 09:00', '2026-03-09 09:00'], ['semanal', 9, '2026-03-09 08:00', '2026-02-23 09:00', '2026-03-02 09:00'],
    ['diario', 20, '2026-04-05 21:00', '2026-04-04 20:00', '2026-04-05 20:00'], ['diario', 20, '2026-09-06 21:00', '2026-09-05 20:00', '2026-09-06 20:00']] as [$c, $h, $ah, $d, $hh])
    caso($S, "período $c, son las $ah", function () use ($c, $h, $ah, $d, $hh, $f) { [$x, $y] = LYB_Resumen::periodo($f($ah), $c, $h); igual("$d|$hh", $x->format('Y-m-d H:i') . '|' . $y->format('Y-m-d H:i')); });
$base = get_option('lyb_stock_base'); update_option('lyb_stock_base', 1);
$manana = $f('tomorrow')->setTime(21, 0);
$limpio = function () { foreach (wc_get_orders(['limit' => -1, 'type' => 'shop_order']) as $o) $o->delete(true); delete_option('lyb_ultimo_resumen'); ajustar(['resumen' => 'diario', 'resumen_hora' => 20]); vaciar_avisos(); };
$hora = $f('tomorrow')->setTime(10, 0)->getTimestamp();
$ped = function ($items, $e = 'processing') use ($pedido, $hora) { $o = $pedido($items, $e); $o->set_date_created($hora); $o->get_date_paid() && $o->set_date_paid($hora); $o->save(); return $o; };
$pide = function () use ($manana) { vaciar_avisos(); return LYB_Resumen::si_toca($manana); };
caso($S, 'sin ventas', function () use ($limpio, $pide) { $limpio(); igual(1, $pide()); cierto(strpos(avisos()[0]->cuerpo, 'No hubo ventas') !== false, 'no lo dice'); });
caso($S, 'suma, promedio y más vendido', function () use ($limpio, $pide, $ped, $prod) { $a = $prod(99, ['name' => 'Uno']); $b = $prod(99, ['name' => 'Dos', 'regular_price' => 500]); $limpio(); $ped([$a => 1, $b => 3]); $ped([$a => 1], 'completed'); $pide(); $x = avisos()[0]; igual('Resumen del día: $3.500', $x->asunto); cierto(strpos($x->cuerpo, 'Pedidos: 2. Promedio por pedido: $1.750') !== false, $x->cuerpo); cierto(strpos($x->cuerpo, '3 × Dos') < strpos($x->cuerpo, '2 × Uno'), 'orden'); });
caso($S, 'no cuenta cancelados, fallidos ni pendientes', function () use ($limpio, $pide, $ped, $K) { $limpio(); $ped([$K => 1]); foreach (['cancelled', 'failed', 'pending'] as $e) $ped([$K => 1], $e); $pide(); igual('Resumen del día: $1.000', avisos()[0]->asunto); });
caso($S, 'por confirmar pago va aparte', function () use ($limpio, $pide, $ped, $K) { $limpio(); $ped([$K => 1], 'on-hold'); $pide(); igual('Resumen del día: $0', avisos()[0]->asunto); cierto(strpos(avisos()[0]->cuerpo, 'hay 1 esperando pago') !== false, 'falta'); });
caso($S, 'descuenta devoluciones', function () use ($limpio, $pide, $ped, $K) { $limpio(); $o = $ped([$K => 5]); $i = array_key_first($o->get_items()); wc_create_refund(['order_id' => $o->get_id(), 'amount' => 2000, 'line_items' => [$i => ['qty' => 2, 'refund_total' => 2000]]]); $pide(); igual('Resumen del día: $3.000', avisos()[0]->asunto); cierto(strpos(avisos()[0]->cuerpo, '3 × ') !== false, 'cantidad'); });
caso($S, 'fuera del período no cuenta', function () use ($limpio, $pide, $ped, $K, $hora) { $limpio(); $o = $ped([$K => 1]); $o->set_date_created($hora - 2 * DAY_IN_SECONDS); $o->set_date_paid($hora - 2 * DAY_IN_SECONDS); $o->save(); $pide(); igual('Resumen del día: $0', avisos()[0]->asunto); });
caso($S, 'un solo resumen aunque la tarea corra 20 veces', function () use ($limpio, $manana) { $limpio(); $t = 0; for ($i = 0; $i < 20; $i++) $t += LYB_Resumen::si_toca($manana); igual(1, $t); });
caso($S, 'al día siguiente sale otro', function () use ($limpio, $manana) { $limpio(); LYB_Resumen::si_toca($manana); igual(1, LYB_Resumen::si_toca($manana->modify('+1 day'))); });
caso($S, 'apagado', function () use ($limpio, $manana) { $limpio(); ajustar(['resumen' => 'no']); igual(0, LYB_Resumen::si_toca($manana)); });
caso($S, 'recién instalado no manda resumen viejo', function () use ($limpio, $manana) { $limpio(); update_option('lyb_stock_base', $manana->getTimestamp()); $r = LYB_Resumen::si_toca($manana); update_option('lyb_stock_base', 1); igual(0, $r); });
caso($S, 'más de 200 pedidos', function () use ($limpio, $ped, $pide, $K) { $limpio(); for ($i = 0; $i < 205; $i++) $ped([$K => 1]); $pide(); igual('Resumen del día: $205.000', avisos()[0]->asunto); });
