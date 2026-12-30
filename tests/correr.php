<?php
/**
 * Uso: php tests/correr.php CARPETA_DEL_SITIO GRUPO
 * Corre tests/casos/GRUPO.php dentro de un WordPress real y guarda el resultado en tests/resultados/GRUPO.json.
 * La red externa está bloqueada: todo lo de aquí cuenta como SIMULADO.
 */
[, $sitio, $grupo] = $argv;
$_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REQUEST_URI'] = '/';
require "$sitio/wp-load.php";
require_once ABSPATH . 'wp-admin/includes/plugin.php';
if (!is_plugin_active('lynoiz-bots/lynoiz-bots.php')) {
    $r = activate_plugin('lynoiz-bots/lynoiz-bots.php');
    if (is_wp_error($r)) { fwrite(STDERR, $r->get_error_message() . "\n"); exit(2); }
    passthru(PHP_BINARY . ' ' . implode(' ', array_map('escapeshellarg', $argv)), $c); exit($c); // recargar con el plugin activo
}
set_error_handler(function ($n, $m, $f, $l) { // un aviso de PHP dentro del plugin también es una falla
    if (strpos($f, 'lynoiz-bots') !== false) throw new ErrorException("$m ($f:$l)");
    return false;
});
$R = [];
function caso($funcion, $nombre, callable $f) {
    global $R;
    try { $f(); $ok = true; $e = ''; } catch (Throwable $x) { $ok = false; $e = $x->getMessage(); }
    $R[$funcion][] = ['caso' => $nombre, 'ok' => $ok, 'error' => $e];
    if (!$ok) echo "  FALLA [$funcion] $nombre: $e\n";
}
function igual($espera, $real, $que = '') {
    if ($espera !== $real) throw new Exception(($que ? "$que: " : '') . 'esperaba ' . json_encode($espera, JSON_UNESCAPED_UNICODE) . ', salió ' . json_encode($real, JSON_UNESCAPED_UNICODE));
}
function cierto($v, $que) { if (!$v) throw new Exception($que); }
function ajustar(array $a) { update_option('lyb_ajustes', array_merge(get_option('lyb_ajustes', []) ?: [], $a)); }
function avisos($donde = '1=1') { global $wpdb; return $wpdb->get_results('SELECT * FROM ' . LYB_BD::tabla('avisos') . " WHERE $donde ORDER BY id"); }
function vaciar_avisos() { global $wpdb; $wpdb->query('DELETE FROM ' . LYB_BD::tabla('avisos')); wp_clear_scheduled_hook('lyb_cola', ['ya']); }
require __DIR__ . "/casos/$grupo.php";
if (class_exists('WooCommerce')) { $hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled(); if ($hpos === (getenv('HPOS') === 'no')) { echo "FALLA: el taller no quedó con el guardado de pedidos pedido\n"; exit(1); }
    if (!$hpos) { $n = []; foreach ($R as $k => $v) $n["$k (guardado antiguo)"] = $v; $R = $n; } }
$mal = 0; $total = 0;
foreach ($R as $funcion => $casos) {
    $f = count(array_filter($casos, function ($c) { return !$c['ok']; })); $mal += $f; $total += count($casos);
    printf("%s %-42s %d/%d\n", $f ? '✗' : '✓', $funcion, count($casos) - $f, count($casos));
}
if (!getenv("SUF")) file_put_contents(__DIR__ . "/resultados/$grupo" . (getenv('HPOS') === 'no' ? '-antiguo' : '') . ".json", json_encode(['tipo' => 'simulado', 'fecha' => gmdate('c'), 'wordpress' => get_bloginfo('version'),
    'php' => PHP_VERSION, 'woocommerce' => defined('WC_VERSION') ? WC_VERSION : null, 'funciones' => $R], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo "$grupo: ", $total - $mal, "/$total\n";
exit($mal ? 1 : 0);
