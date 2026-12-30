<?php
// Preparación común de los avisos con WooCommerce real. No sale ningún correo.
add_filter('pre_wp_mail', '__return_true');
delete_option('lyb_ajustes'); ajustar(['nombre' => 'Café Cordillera', 'correo_dueno' => 'dueno@ejemplo.test', 'resumen' => 'no']);
foreach (wc_get_orders(['limit' => -1, 'type' => 'shop_order']) as $o) $o->delete(true);
LYB_Stock::despachar(); LYB_Pedidos::despachar(); vaciar_avisos();
$fin = function () { LYB_Stock::despachar(); LYB_Pedidos::despachar(); };
$n = 0;
$prod = function ($stock, $extra = []) use (&$n, $fin) {
    $p = new WC_Product_Simple(); $p->set_props(array_merge(['name' => 'Prueba ' . ++$n, 'regular_price' => 1000, 'status' => 'publish', 'manage_stock' => $stock !== null], $extra));
    if ($stock !== null) $p->set_stock_quantity($stock); $id = $p->save(); $fin(); return $id;
};
$stock = function ($id, $q) use ($fin) { wc_update_product_stock($id, $q); $fin(); };
$tipos = function () { return array_column(avisos(), 'tipo'); };
$pedido = function ($items, $estado = 'processing', $datos = []) use ($fin) {
    $o = wc_create_order(); foreach ($items as $id => $q) $o->add_product(wc_get_product($id), $q);
    $o->set_address(array_merge(['first_name' => 'Ana', 'last_name' => 'Pérez', 'phone' => '+56911112222', 'email' => 'ana@ejemplo.test'], $datos), 'billing');
    $o->set_payment_method_title('Transferencia'); $o->calculate_totals(); $o->set_status($estado); $o->save(); $fin(); return $o;
};
$K = $prod(1000, ['name' => 'Café «Ñandú» & Cía']); vaciar_avisos();
