<?php
// Instala WordPress sin navegador, como lo haría el asistente.
[, $dir, $url, $nombre] = $argv;
define('WP_INSTALLING', true);
$_SERVER['HTTP_HOST'] = parse_url($url, PHP_URL_HOST) . ':' . parse_url($url, PHP_URL_PORT);
$_SERVER['REQUEST_URI'] = '/';
require "$dir/wp-config.php";
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
add_filter('pre_wp_mail', '__return_true');
$r = wp_install("Negocio $nombre", 'admin', 'admin@ejemplo.test', false, '', 'clave-de-laboratorio');
if (empty($r['user_id'])) { fwrite(STDERR, "No instaló\n"); exit(1); }
update_option('siteurl', $url); update_option('home', $url);
update_option('timezone_string', 'America/Santiago');
update_option('permalink_structure', '/%postname%/');
echo "WordPress ", get_bloginfo('version'), " en $url\n";
