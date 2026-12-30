<?php // Rastros del plugin en un sitio. Uso: php mirar.php SITIO
$_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REQUEST_URI'] = '/'; require $argv[1] . '/wp-load.php'; global $wpdb; $wpdb->suppress_errors();
$cron = []; foreach (_get_cron_array() ?: [] as $x) foreach ($x as $g => $_) if (strpos($g, 'lyb') === 0) $cron[] = $g;
echo json_encode(['tablas' => $wpdb->get_col("SHOW TABLES LIKE '%lyb\\_%'"), 'opciones' => $wpdb->get_col("SELECT option_name FROM $wpdb->options WHERE option_name LIKE '%lyb%'"), 'cron' => $cron,
 'ajustes' => array_map(function ($v) { return is_scalar($v) ? $v : null; }, (array) get_option('lyb_ajustes', [])), 'reservas' => (int) @$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lyb_reservas"), 'interesados' => (int) @$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lyb_interesados")]);
