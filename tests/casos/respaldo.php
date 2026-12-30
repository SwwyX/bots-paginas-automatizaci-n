<?php
require __DIR__ . '/comun/tienda.php';
global $updraftplus; $url = getenv('URL_SITIO'); $dir = trailingslashit($updraftplus->backups_dir_location());
$AHORA = time(); $H = 3600;
$pon = function (array $copias, $ultimo = null, $servicio = []) use ($dir) { // simula el historial de UpdraftPlus, con archivos de verdad
    array_map('unlink', glob($dir . 'backup_sim*')); $h = [];
    foreach ($copias as $t => $que) { $h[$t] = ['nonce' => "n$t", 'service' => $servicio]; foreach (explode(',', $que) as $q) { $f = "backup_sim_$t-" . ltrim($q, '!') . ($q === 'db' ? '.gz' : '.zip'); if ($q[0] !== '!') file_put_contents($dir . $f, 'x'); $q = ltrim($q, '!'); $h[$t][$q] = $q === 'db' ? $f : [$f]; } }
    update_option('updraft_backup_history', $h); update_option('updraft_last_backup', $ultimo ?? ($h ? ['success' => 1, 'backup_time' => max(array_keys($h))] : [])); update_option('updraft_service', $servicio);
};
$todo = 'db,plugins,themes,uploads,others';
$F = 'Respaldo: detecta si hay problema';
foreach ([
    'al día' => [[1 => $todo], 'diario', ''], 'sin ninguna copia' => [[], 'diario', 'Todavía no hay'],
    'datos de hace 29 h' => [[29 => $todo], 'diario', ''], 'datos de hace 31 h' => [[31 => $todo], 'diario', 'Ya debería haber una más nueva'],
    'cada 4 h: de hace 9 h' => [[9 => $todo], '4horas', ''], 'cada 4 h: de hace 11 h' => [[11 => $todo], '4horas', 'Ya debería'],
    'datos nuevos y archivos de ayer' => [[2 => 'db', 25 => $todo], '4horas', ''], 'datos nuevos y archivos de hace 3 días' => [[2 => 'db', 72 => $todo], '4horas', 'archivos es del'],
    'solo datos' => [[2 => 'db'], 'diario', 'Falta una copia completa'], 'falta copiar las fotos' => [[2 => 'db,plugins,themes'], 'diario', 'Falta una copia completa'],
    'el archivo de datos ya no está' => [[2 => '!' . $todo], 'diario', 'Todavía no hay'], 'faltan los archivos nuevos, sirve la de ayer' => [[2 => '!' . $todo, 26 => $todo], 'diario', ''],
] as $n => [$c, $cada, $e]) caso($F, $n, function () use ($pon, $c, $cada, $e, $AHORA, $H) { ajustar(['respaldo' => $cada]); $x = []; foreach ($c as $h => $q) $x[$AHORA - $h * $H] = $q; $pon($x); $p = LYB_Respaldo::problema($AHORA); $e === '' ? igual('', $p) : cierto(strpos($p, $e) !== false, "salió «{$p}»"); });
caso($F, 'la última falló', function () use ($pon, $todo, $AHORA, $H) { ajustar(['respaldo' => 'diario']); $pon([$AHORA - 20 * $H => $todo], ['success' => 0, 'backup_time' => $AHORA - $H]); cierto(strpos(LYB_Respaldo::problema(), 'errores') !== false, 'no lo vio'); });
caso($F, 'guardada en Google Drive, sin archivo local', function () use ($pon, $todo, $AHORA, $H) { $pon([$AHORA - $H => '!db,!plugins,!themes,!uploads'], null, ['googledrive']); igual('', LYB_Respaldo::problema()); igual(true, LYB_Respaldo::afuera()); });
caso($F, 'mandada por correo no cuenta como guardada', function () use ($pon, $AHORA, $H) { $pon([$AHORA - $H => '!db'], null, ['email']); cierto(LYB_Respaldo::problema() !== '', 'la contó'); igual(false, LYB_Respaldo::afuera()); });
foreach (['texto' => 'basura', 'lista rara' => [1, 'x', null]] as $n => $v) caso($F, "historial dañado: $n", function () use ($v) { update_option('updraft_backup_history', $v); update_option('updraft_last_backup', $v); cierto(LYB_Respaldo::problema() !== '', 'lo dio por bueno'); });

$F = 'Respaldo: avisos al dueño';
$ini = function ($cada = 'diario') { vaciar_avisos(); delete_option('lyb_respaldo'); ajustar(['respaldo' => $cada]); };
$asuntos = function () { return array_column(avisos("tipo='respaldo'"), 'asunto'); }; $MAL = 'Tu sitio no tiene un respaldo al día'; $BIEN = 'El respaldo de tu sitio volvió a funcionar';
caso($F, 'recién instalado: espera un día antes de reclamar', function () use ($ini, $pon, $asuntos, $AHORA) { $ini(); $pon([]); LYB_Respaldo::vigilar($AHORA); LYB_Respaldo::vigilar($AHORA + 29 * 3600); igual([], $asuntos()); });
caso($F, 'pasado el plazo sin copias: avisa', function () use ($ini, $pon, $asuntos, $AHORA, $MAL) { $ini(); $pon([]); LYB_Respaldo::vigilar($AHORA); LYB_Respaldo::vigilar($AHORA + 31 * 3600); igual([$MAL], $asuntos()); });
foreach ([1, 24, 160] as $n) caso($F, "problema seguido por $n h: un solo aviso", function () use ($ini, $pon, $asuntos, $AHORA, $todo, $n, $MAL) { $ini(); $pon([$AHORA - 40 * 3600 => $todo]); for ($i = 0; $i <= $n; $i++) LYB_Respaldo::vigilar($AHORA + $i * 3600); igual([$MAL], $asuntos()); });
caso($F, 'sigue 3 semanas: uno por semana', function () use ($ini, $pon, $asuntos, $AHORA, $todo) { $ini(); $pon([$AHORA - 40 * 3600 => $todo]); for ($i = 0; $i < 21; $i++) LYB_Respaldo::vigilar($AHORA + $i * 86400); igual(3, count($asuntos())); });
caso($F, 'se arregla: avisa que volvió, una vez', function () use ($ini, $pon, $asuntos, $AHORA, $todo, $MAL, $BIEN) { $ini(); $pon([$AHORA - 40 * 3600 => $todo]); LYB_Respaldo::vigilar($AHORA); $pon([$AHORA => $todo]); for ($i = 1; $i < 5; $i++) LYB_Respaldo::vigilar($AHORA + $i * 3600); igual([$MAL, $BIEN], $asuntos()); });
caso($F, 'vuelve a fallar: avisa otra vez', function () use ($ini, $pon, $asuntos, $AHORA, $todo, $MAL, $BIEN) { $ini(); $pon([$AHORA - 40 * 3600 => $todo]); LYB_Respaldo::vigilar($AHORA); $pon([$AHORA => $todo]); LYB_Respaldo::vigilar($AHORA + 3600); LYB_Respaldo::vigilar($AHORA + 40 * 3600); igual([$MAL, $BIEN, $MAL], $asuntos()); });
caso($F, 'todo bien 30 días: silencio', function () use ($ini, $pon, $asuntos, $AHORA, $todo) { $ini(); for ($i = 0; $i < 30; $i++) { $pon([$AHORA + $i * 86400 => $todo]); LYB_Respaldo::vigilar($AHORA + $i * 86400 + 7200); } igual([], $asuntos()); });
caso($F, 'apagado: no avisa', function () use ($ini, $pon, $asuntos, $AHORA, $todo) { $ini('no'); $pon([$AHORA - 90 * 3600 => $todo]); LYB_Respaldo::vigilar($AHORA + 99 * 3600); igual([], $asuntos()); });
caso($F, 'la primera copia falla: avisa sin esperar', function () use ($ini, $pon, $asuntos, $AHORA, $MAL) { $ini(); $pon([], ['success' => 0, 'backup_time' => $AHORA]); LYB_Respaldo::vigilar($AHORA); igual([$MAL], $asuntos()); });
caso($F, 'corre con el reloj de cada hora', function () use ($ini, $pon, $asuntos, $AHORA, $todo, $MAL) { $ini(); $pon([$AHORA - 40 * 3600 => $todo]); do_action('lyb_cada_hora'); igual([$MAL], $asuntos()); });
foreach (['al día' => [1, 'Sí, tu sitio está respaldado.'], 'atrasado' => [40, 'Atención: La última copia']] as $n => [$h, $e]) caso($F, "el dueño pregunta: $n", function () use ($pon, $todo, $AHORA, $h, $e) { ajustar(['respaldo' => 'diario']); $pon([$AHORA - $h * 3600 => $todo]); $r = LYB_Bot_Dueno::responder('respaldo'); cierto(strpos($r['lineas'][0], $e) === 0, $r['lineas'][0]); cierto(strpos($r['lineas'][1], 'solo en tu hosting') !== false, 'no advierte'); });
foreach (['diario' => ['daily', 7], '4horas' => ['every4hours', 42]] as $c => [$cada, $g]) caso($F, "programar: $c", function () use ($c, $cada, $g) { ajustar(['respaldo' => $c]); igual(true, LYB_Respaldo::programar()); igual($cada, wp_get_schedule('updraft_backup_database')); igual('daily', wp_get_schedule('updraft_backup')); igual([$cada, $g, 3], [get_option('updraft_interval_database'), (int) get_option('updraft_retain_db'), (int) get_option('updraft_retain')]); LYB_Respaldo::programar(); igual(1, count(array_filter(_get_cron_array(), function ($x) { return isset($x['updraft_backup_database']); }))); });
caso($F, 'programar no toca dónde se guardan', function () { update_option('updraft_service', ['googledrive']); LYB_Respaldo::programar(); igual(['googledrive'], get_option('updraft_service')); update_option('updraft_service', []); });

// Ciclo completo de verdad: copiar, dañar, restaurar desde el panel, comparar.
$F = 'Recuperación completa'; $pon([]); $ini(); global $wpdb;
$P = $prod(7, ['name' => 'Producto Testigo', 'regular_price' => 9990]); $o = $pedido([$P => 2], 'processing'); $oid = is_object($o) ? $o->get_id() : $o;
ajustar(['nombre' => 'Café Ñuñoa "Ünico" 100%', 'telegram_token' => LYB_Cripto::cifrar('clave-secreta')]);
$foto = wp_upload_dir()['basedir'] . '/testigo.bin'; file_put_contents($foto, random_bytes(300000)); $mudo = get_theme_root() . '/' . get_stylesheet() . '/style.css';
vaciar_avisos(); LYB_Avisos::poner('prueba', 'e1', 'correo', 'a@ejemplo.test', 'Pendiente viejo', 'x');
$huella = function () use ($wpdb, $P, $oid, $foto, $mudo) { wp_cache_flush(); clearstatcache(); $p = wc_get_product($P); $o = wc_get_order($oid); return ['producto' => $p ? $p->get_name() : null, 'precio' => $p ? $p->get_price() : null, 'stock' => $p ? $p->get_stock_quantity() : null,
    'pedido' => $o ? $o->get_total() . ' ' . $o->get_status() . ' ' . $o->get_billing_email() : null, 'productos en total' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts WHERE post_type='product'"), 'nombre con ñ y comillas' => LYB_Ajustes::ver('nombre'),
    'clave cifrada se sigue leyendo' => LYB_Ajustes::ver('telegram_token'), 'foto idéntica' => is_file($foto) ? sha1_file($foto) : null, 'tema' => is_file($mudo) ? sha1_file($mudo) : null, 'archivos del plugin' => sha1(implode(array_map(function ($f) { return sha1_file($f); }, glob(WP_PLUGIN_DIR . '/lynoiz-bots/includes/*.php')))),
    'WooCommerce' => is_file(WP_PLUGIN_DIR . '/woocommerce/woocommerce.php') ? 1 : null, 'usuario admin' => (bool) get_user_by('login', 'admin'), 'página de pago' => get_post_status(get_option('woocommerce_checkout_page_id')), 'reservas' => $wpdb->get_var('SELECT COUNT(*) FROM ' . LYB_BD::tabla('reservas'))]; };
$antes = $huella();
caso($F, 'hace la copia de verdad', function () { global $updraftplus; do_action('updraft_backup_all', ['nocloud' => true]); wp_cache_flush(); igual('', LYB_Respaldo::problema()); });
caso($F, 'el daño se nota', function () use ($huella, $antes, $P, $oid, $foto, $mudo, $wpdb) { wp_delete_post($P, true); wc_get_order($oid)->delete(true); unlink($foto); file_put_contents($mudo, 'hackeado', FILE_APPEND); file_put_contents(WP_PLUGIN_DIR . '/lynoiz-bots/includes/class-lyb-telegram.php', "\n// dañado", FILE_APPEND); $wpdb->query("DELETE FROM $wpdb->posts WHERE post_type='product'"); ajustar(['nombre' => 'Otro', 'telegram_token' => '']); wp_update_post(['ID' => get_option('woocommerce_checkout_page_id'), 'post_status' => 'draft']); $d = $huella(); foreach (['producto', 'pedido', 'productos en total', 'nombre con ñ y comillas', 'foto idéntica', 'tema', 'archivos del plugin', 'página de pago'] as $k) cierto($d[$k] !== $antes[$k], "$k no cambió"); });
$s = []; exec('timeout 110 node ' . escapeshellarg(__DIR__ . '/respaldo.js') . ' ' . escapeshellarg($url) . ' 2>&1', $s);
caso($F, 'restaura desde el panel', function () use ($s) { igual('RESTAURADO', end($s)); });
$despues = $huella(); foreach ($antes as $k => $v) caso($F, "vuelve igual: $k", function () use ($v, $despues, $k) { igual($v, $despues[$k]); });
caso($F, 'los mensajes viejos no salen de nuevo', function () { wp_cache_flush(); igual(0, count(avisos("estado IN ('espera','enviando')"))); });
caso($F, 'la tienda abre después de recuperar', function () use ($url, $P) { $c = curl_init($url . '/?p=' . $P); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => 1]); $h = curl_exec($c); igual(200, curl_getinfo($c, CURLINFO_RESPONSE_CODE)); cierto(strpos($h, 'Producto Testigo') !== false, 'sin el producto'); });
