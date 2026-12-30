<?php
// Lanza el navegador contra el sitio servido y recoge sus resultados.
ajustar(['nombre' => 'Café Cordillera', 'color' => '#4a2c1a', 'whatsapp' => '56912345678', 'correo_dueno' => 'dueno@ejemplo.test', 'resumen' => 'no']);
LYB_Buscador::tanda(5000); vaciar_avisos();
// Página ajena, sin WordPress, para probar el bot incrustado.
file_put_contents(ABSPATH . 'ajena.html', '<!doctype html><html lang="es"><meta charset="utf-8"><title>Página ajena</title><style>button{background:red!important;font-size:40px!important}</style><h1>Página sin WordPress</h1><script src="' . plugins_url('assets/bot.js', LYB_ARCHIVO) . '" data-api="' . rest_url('lyb/v1/') . '" defer></script>');
exec('node ' . escapeshellarg(__DIR__ . '/widget.js') . ' ' . escapeshellarg(getenv('URL_SITIO')) . ' 2>&1', $s);
$d = json_decode(end($s), true); cierto(is_array($d), implode("\n", $s));
foreach ($d as [$n, $e]) caso('Widget en navegador real', $n, function () use ($e) { cierto($e === '', $e); });
caso('Widget en navegador real', 'el formulario enviado avisó al dueño', function () { wp_cache_flush(); igual(1, count(avisos("tipo='interesado'"))); });
