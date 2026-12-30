<?php // Uso: php activar.php SITIO carpeta/archivo.php
$_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php'; require_once ABSPATH . 'wp-admin/includes/plugin.php';
$r = activate_plugin($argv[2]); echo is_wp_error($r) ? 'No activó: ' . $r->get_error_message() : "Activo: $argv[2]", "\n";
