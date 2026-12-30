<?php
// Servidor de laboratorio: archivos reales directo, lo demás a WordPress.
$r = $_SERVER['DOCUMENT_ROOT']; $p = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($p !== '/' && is_file($r . $p)) { return false; }
if (is_dir($r . $p) && is_file(rtrim($r . $p, '/') . '/index.php')) {
    if (substr($p, -1) !== '/') { header("Location: $p/"); exit; }
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $p . 'index.php';
    chdir($r . $p); require $r . $p . 'index.php'; return true;
}
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php'; chdir($r); require "$r/index.php";
