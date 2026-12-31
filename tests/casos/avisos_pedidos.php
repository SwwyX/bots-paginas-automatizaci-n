<?php
require __DIR__ . '/comun/tienda.php';
$P = 'Aviso: pedido nuevo';
foreach (['processing' => 1, 'completed' => 1, 'on-hold' => 1, 'pending' => 0, 'failed' => 0, 'cancelled' => 0] as $e => $c)
    caso($P, "estado $e", function () use ($e, $c, $pedido, $K) { vaciar_avisos(); $pedido([$K => 1], $e); igual($c, count(avisos())); });
caso($P, 'contenido completo', function () use ($pedido, $K) { vaciar_avisos(); $o = $pedido([$K => 2]); $a = avisos()[0];
    igual('dueno@ejemplo.test', $a->destino); igual("Pedido nuevo #{$o->get_order_number()} · $2.000", $a->asunto);
    foreach (['2 × Café «Ñandú» &amp; Cía', 'Ana Pérez', '+56911112222', 'ana@ejemplo.test', 'Total: $2.000', 'Transferencia'] as $t) cierto(strpos($a->cuerpo, $t) !== false, "falta $t"); });
caso($P, 'pasar a completado no repite', function () use ($pedido, $K, $fin) { vaciar_avisos(); $o = $pedido([$K => 1]); $o->update_status('completed'); $fin(); igual(1, count(avisos())); });
caso($P, 'transferencia: avisa y luego confirma pago', function () use ($pedido, $K, $fin, $tipos) { vaciar_avisos(); $o = $pedido([$K => 1], 'on-hold'); cierto(strpos(avisos()[0]->asunto, 'falta confirmar el pago') !== false, 'no lo dice'); $o = wc_get_order($o->get_id()); $o->update_status('processing'); $fin(); $o->update_status('completed'); $fin(); igual(['pedido', 'pago'], $tipos()); });
caso($P, 'pendiente que después se paga', function () use ($pedido, $K, $fin, $tipos) { vaciar_avisos(); $o = $pedido([$K => 1], 'pending'); $o->payment_complete('x'); $fin(); igual(['pedido'], $tipos()); });
caso($P, 'ida y vuelta de estados no repite', function () use ($pedido, $K, $fin) { vaciar_avisos(); $o = $pedido([$K => 1]); foreach (['on-hold', 'processing', 'completed', 'processing'] as $e) { $o->update_status($e); $fin(); } igual(1, count(array_filter(avisos(), function ($a) { return $a->tipo === 'pedido'; }))); });
caso($P, 'HTML malicioso del cliente queda inofensivo', function () use ($pedido, $K) { vaciar_avisos(); $pedido([$K => 1], 'processing', ['first_name' => '<img src=x onerror=alert(1)>']); cierto(strpos(avisos()[0]->cuerpo, '<img') === false, 'pasó HTML'); });
caso($P, 'producto borrado después', function () use ($pedido, $prod, $fin) { $x = $prod(5); vaciar_avisos(); $o = $pedido([$x => 1], 'pending'); wp_delete_post($x, true); $o->update_status('processing'); $fin(); igual(1, count(array_filter(avisos(), function ($a) { return $a->tipo === 'pedido'; }))); });
caso($P, 'pedido sin datos ni productos', function () use ($fin) { vaciar_avisos(); $o = wc_create_order(); $o->set_status('processing'); $o->save(); $fin(); igual(1, count(avisos())); });
caso($P, 'apagado no avisa', function () use ($pedido, $K) { vaciar_avisos(); ajustar(['aviso_pedido' => 0]); $pedido([$K => 1]); ajustar(['aviso_pedido' => 1]); igual(0, count(avisos())); });
caso($P, '30 productos', function () use ($pedido, $K, $prod) { $i = [$K => 1]; for ($j = 0; $j < 29; $j++) $i[$prod(50)] = 1; vaciar_avisos(); $pedido($i); igual(30, substr_count(avisos()[0]->cuerpo, '<li>')); });
caso($P, 'Telegram no lleva datos del cliente', function () use ($pedido, $K) { vaciar_avisos(); ajustar(['telegram_token' => LYB_Cripto::cifrar('1:a'), 'telegram_chat' => '5']); $pedido([$K => 1]); ajustar(['telegram_token' => '', 'telegram_chat' => '']); $t = avisos("canal='telegram'")[0]->cuerpo; foreach (['Ana', '1111', 'ana@'] as $x) cierto(strpos($t, $x) === false, "va $x"); });
caso($P, 'gratis (total 0)', function () use ($pedido, $prod) { $g = $prod(9, ['regular_price' => 0]); vaciar_avisos(); $pedido([$g => 1]); igual(1, count(avisos())); });
caso($P, '20 pedidos, 20 avisos', function () use ($pedido, $K) { vaciar_avisos(); for ($i = 0; $i < 20; $i++) $pedido([$K => 1]); igual(20, count(avisos())); });
foreach (['processing' => 'completed', 'on-hold' => 'processing', 'completed' => 'processing'] as $de => $a) caso($P, "pedido anterior al plugin pasa de $de a $a: no es nuevo", function () use ($pedido, $K, $fin, $de, $a) { $o = $pedido([$K => 1], $de); $o = wc_get_order($o->get_id()); $o->delete_meta_data('_lyb_espera_pago'); $o->save(); vaciar_avisos(); $o->update_status($a); $fin(); igual(0, count(avisos())); });

// WooCommerce 8.2 no entrega de dónde venía el pedido. Se imita quitando ese dato.
$F = 'Pedido: también con WooCommerce antiguo';
foreach ([['pending', 'processing', 1], ['pending', 'on-hold', 1], ['failed', 'processing', 1], ['processing', 'completed', 0], ['on-hold', 'completed', 0]] as [$de, $a, $n]) foreach ([true, false] as $antiguo) caso($F, "$de a $a" . ($antiguo ? ', sin el dato' : ', con el dato'), function () use ($de, $a, $n, $antiguo, $pedido, $fin, $K) {
    ajustar(['aviso_pedido' => 1]); $o = $pedido([$K => 1], $de); vaciar_avisos(); $o = wc_get_order($o->get_id());
    if ($antiguo) { do_action("woocommerce_order_status_$a", $o->get_id(), $o); do_action('woocommerce_order_status_changed', $o->get_id(), $de, $a, $o); $h = 'nada'; } else { $o->update_status($a); }
    $x = (new ReflectionClass('LYB_Pedidos'))->getProperty('venia'); $x->setAccessible(true); igual($de, $x->getValue()[$o->get_id()]); $fin(); $o->delete(true); vaciar_avisos();
});
