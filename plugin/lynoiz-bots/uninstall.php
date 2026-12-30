<?php
// Al borrar el plugin se van sus tablas, ajustes y claves. Pedidos y productos no se tocan.
defined('WP_UNINSTALL_PLUGIN') || exit;
global $wpdb;
foreach (['avisos', 'stock'] as $lyb_t) {
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}lyb_$lyb_t");
}
foreach (['lyb_ajustes', 'lyb_bd', 'lyb_stock_base', 'lyb_ultimo_resumen'] as $lyb_o) {
    delete_option($lyb_o);
}
