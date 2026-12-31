<?php
// El dueño usando su panel en un navegador de verdad, con doble toque y en el celular.
delete_option('lyb_ajustes'); ajustar(['nombre' => 'Café Cordillera', 'correo_dueno' => 'dueno@ejemplo.test', 'whatsapp' => '56912345678', 'resumen' => 'no', 'agenda' => '1', 'servicios' => 'Taller de barismo | $25.000 | 90']);
LYB_Buscador::tanda(5000); LYB_Stock::revisar_todo(); vaciar_avisos();
$hechas = function () { global $wpdb; return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . LYB_BD::tabla('cambios') . " WHERE campo='venta' AND estado='hecho'"); };
exec('node ' . escapeshellarg(__DIR__ . '/panel.js') . ' ' . escapeshellarg(getenv('URL_SITIO')) . ' 2>&1', $s);
$d = json_decode(end($s), true); cierto(is_array($d), implode("\n", $s)); $F = 'Panel del dueño en navegador real';
foreach ($d['casos'] as [$n, $e]) caso($F, $n, function () use ($e) { cierto($e === '', $e); });
caso($F, 'las ventas quedaron anotadas, ni una más ni una menos', function () use ($hechas, $d) { igual($d['ventas'], $hechas()); });
