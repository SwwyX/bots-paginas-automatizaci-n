<?php
// Uso: php tienda.php CARPETA_DEL_SITIO. Convierte un WordPress limpio en la tienda de café de ejemplo.
[, $sitio] = $argv;
$_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REQUEST_URI'] = '/';
require "$sitio/wp-load.php";
require_once ABSPATH . 'wp-admin/includes/plugin.php';
if (!class_exists('WooCommerce')) {
    $r = activate_plugin('woocommerce/woocommerce.php');
    if (is_wp_error($r)) { fwrite(STDERR, $r->get_error_message()); exit(1); }
    passthru(PHP_BINARY . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($sitio), $c); exit($c);
}
add_filter('pre_wp_mail', '__return_true');
WC_Install::install();
foreach (['blogname' => 'Café Cordillera', 'woocommerce_currency' => 'CLP', 'woocommerce_price_num_decimals' => 0, 'woocommerce_price_thousand_sep' => '.', 'woocommerce_price_decimal_sep' => ',',
    'woocommerce_default_country' => 'CL:CL-RM', 'woocommerce_manage_stock' => 'yes', 'woocommerce_notify_low_stock_amount' => 3, 'woocommerce_notify_no_stock_amount' => 0,
    'woocommerce_coming_soon' => 'no', 'woocommerce_enable_guest_checkout' => 'yes', 'woocommerce_calc_taxes' => 'no',
    'woocommerce_bacs_settings' => ['enabled' => 'yes', 'title' => 'Transferencia'], 'woocommerce_cod_settings' => ['enabled' => 'yes', 'title' => 'Pago al recibir', 'enable_for_virtual' => 'yes']] as $k => $v) update_option($k, $v);
WC_Install::create_pages();
// Las tiendas nuevas guardan los pedidos en tablas propias (HPOS); con HPOS=no se prueba el guardado antiguo.
update_option('woocommerce_custom_orders_table_enabled', getenv('HPOS') === 'no' ? 'no' : 'yes');
$zona = new WC_Shipping_Zone(0); if (!$zona->get_shipping_methods()) $zona->add_shipping_method('free_shipping');
$cat = []; foreach (['Café en grano', 'Café molido', 'Accesorios'] as $n) { $t = term_exists($n, 'product_cat') ?: wp_insert_term($n, 'product_cat'); $cat[$n] = (int) $t['term_id']; }
$poner = function ($sku, $nombre, $precio, $stock, $c, $desc) use ($cat) {
    $p = new WC_Product_Simple(wc_get_product_id_by_sku($sku)); $p->set_props(['sku' => $sku, 'name' => $nombre, 'regular_price' => $precio, 'status' => 'publish', 'category_ids' => [$cat[$c]], 'short_description' => $desc, 'manage_stock' => $stock !== null]);
    if ($stock !== null) $p->set_stock_quantity($stock); return $p->save();
};
$poner('GRANO-ETI', 'Etiopía Yirgacheffe 250 g', 11990, 20, 'Café en grano', 'Tueste claro. Notas de jazmín, limón y durazno.');
$poner('GRANO-COL', 'Colombia Huila 250 g', 9990, 12, 'Café en grano', 'Tueste medio. Notas de caramelo y chocolate.');
$poner('MOLIDO-BRA', 'Brasil Santos molido 500 g', 12990, 4, 'Café molido', 'Molido medio para cafetera de filtro.');
$poner('ACC-PRENSA', 'Prensa francesa 600 ml', 24990, 0, 'Accesorios', 'Vidrio y acero, para 4 tazas.');
$poner('ACC-FILTRO', 'Filtros de papel V60', 5990, null, 'Accesorios', 'Paquete de 100 filtros.');
if (!wc_get_product_id_by_sku('BLEND')) {
    $a = new WC_Product_Attribute(); $a->set_name('Tamaño'); $a->set_options(['250 g', '1 kg']); $a->set_visible(true); $a->set_variation(true);
    $v = new WC_Product_Variable(); $v->set_props(['sku' => 'BLEND', 'name' => 'Blend de la Casa', 'status' => 'publish', 'category_ids' => [$cat['Café en grano']], 'short_description' => 'Tueste medio oscuro para espresso.', 'attributes' => [$a]]); $id = $v->save();
    foreach ([['250 g', 8990, 10], ['1 kg', 29990, 5]] as [$t, $pr, $st]) { $x = new WC_Product_Variation(); $x->set_props(['parent_id' => $id, 'attributes' => ['tamano' => $t], 'regular_price' => $pr, 'manage_stock' => true, 'stock_quantity' => $st, 'status' => 'publish']); $x->save(); }
    WC_Product_Variable::sync($id);
}
$r = getenv('SIN_BOTS') ? null : activate_plugin('lynoiz-bots/lynoiz-bots.php'); if (is_wp_error($r)) { fwrite(STDERR, $r->get_error_message()); exit(1); }
flush_rewrite_rules();
echo 'Tienda lista: ', count(wc_get_products(['limit' => -1])), " productos, WooCommerce ", WC_VERSION, "\n";
