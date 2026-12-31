<?php
// Al borrar el plugin se van sus tablas, ajustes y claves. Pedidos y productos no se tocan.
defined('WP_UNINSTALL_PLUGIN') || exit;
global $wpdb;
foreach (['avisos', 'stock', 'indice', 'limites', 'interesados', 'reservas', 'celdas', 'carros', 'bajas', 'cambios', 'temas', 'esperas', 'comentarios'] as $lyb_t) {
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}lyb_$lyb_t");
}
foreach (['lyb_ajustes', 'lyb_bd', 'lyb_stock_base', 'lyb_ultimo_resumen', 'lyb_stock_va', 'lyb_stock_listo', 'lyb_indice_va', 'lyb_indice_listo', 'lyb_google_visto', 'lyb_google_error', 'lyb_respaldo', 'lyb_correo_justo'] as $lyb_o) {
    delete_option($lyb_o);
}
remove_role('lyb_vendedor');
delete_transient('lyb_panel_ahora');
delete_transient('lyb_panel_tablero');
delete_metadata('user', 0, 'lyb_tema_panel', '', true);
delete_metadata('user', 0, 'lyb_color_panel', '', true);
delete_metadata('post', 0, '_lyb_costo', '', true);
