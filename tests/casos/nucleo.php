<?php
// Base del plugin: ajustes, claves, cola, correo por SMTP local, Telegram simulado.
$C = function ($a) { return LYB_Ajustes::limpiar($a); };

foreach ([
    ['+56 9 1234 5678', '56912345678'], ['912345678', '56912345678'], ['56912345678', '56912345678'], ['(56) 9-1234-5678', '56912345678'],
    ['', ''], ['+54 9 11 2345 6789', '5491123456789'], ['+1 202 555 0143', '12025550143'], ['  +56912345678  ', '56912345678'],
    ['12', null], ['1234567890123456', null], ['hola', ''], ['+34 612 345 678', '34612345678'], ['56 2 2345 6789', '56223456789'],
    ['912 345 678', '56912345678'], ['212345678', '56212345678'], ['32 212 3456', '56322123456'], ['+56 2 2345 6789', '56223456789'], ['09 1234 5678', '56912345678'], ['0056 9 1234 5678', '56912345678'], ['0034 612 345 678', '34612345678'], ['56 9 1234 567', null], ['+56 9 1234 56789', null], ['56 1 1234 5678', null], ['0', null], ['+612345678', null], ['<b>56912345678</b>', '56912345678'],
] as [$entra, $sale]) caso('WhatsApp válido', "«{$entra}»", function () use ($entra, $sale) { igual($sale, LYB_Ajustes::whatsapp($entra)); });

foreach (['45' => 45, '45 min' => 45, '90' => 90, '90 minutos' => 90, '1 hora' => 60, 'una hora' => 60, 'hora y media' => 90, '1 hora y media' => 90, 'media hora' => 30, '1,5 horas' => 90, '1.5 h' => 90, '1:30' => 90, '1h 30m' => 90, '1h30' => 90, '2 horas y 15 minutos' => 135, '1 hora y cuarto' => 75, '2 hrs' => 120, '' => 0, 'un rato' => null, 'depende' => null, '-30' => null, '1 día' => null] as $t => $e) caso('Ajustes: duración de los servicios', "«{$t}»", function () use ($t, $e) { igual($e, LYB_Ajustes::minutos((string) $t)); });
if (!function_exists('add_settings_error')) require_once ABSPATH . 'wp-admin/includes/template.php';
$dice = function ($entra) use ($C) { global $wp_settings_errors; $wp_settings_errors = []; $C($entra); return array_column($wp_settings_errors, 'message', 'code'); };
foreach (['correo_dueno' => 'a@b.cl, malo', 'smtp_remitente' => 'x', 'smtp_servidor' => 'https://a.cl/', 'smtp_puerto' => '22', 'telegram_chat' => '@tienda', 'google_calendario' => 'principal', 'resumen_hora' => '25', 'agenda_paso' => '1', 'agenda_pausa' => '-5', 'agenda_anticipo' => '1.5', 'agenda_dias' => '999', 'carro_horas' => '0', 'comentario_dias' => 'x', 'color' => 'rojo', 'whatsapp' => '12', 'servicios' => 'Corte | 1000 | un rato', 'preguntas' => '¿Aceptan mascotas? Sí', 'agenda_cerrado' => 'el feriado'] as $k => $v)
    caso('Ajustes: avisa lo que no guardó', $k, function () use ($k, $v, $dice) { $e = $dice([$k => $v]); igual([$k], array_keys($e)); cierto(strlen($e[$k]) > 20, 'mensaje vacío'); });
foreach (['todo bueno' => ['correo_dueno' => 'a@b.cl', 'smtp_puerto' => '465', 'telegram_chat' => '-100123', 'agenda_paso' => '30', 'servicios' => "Corte | 1000 | 1 hora\nVenta | 500", 'preguntas' => '¿A? = B', 'agenda_cerrado' => "2026-09-18\n"], 'todo vacío' => ['smtp_remitente' => '', 'smtp_servidor' => '', 'telegram_chat' => '', 'google_calendario' => '', 'servicios' => '', 'preguntas' => '', 'agenda_cerrado' => '']] as $n => $v) caso('Ajustes: avisa lo que no guardó', "$n: sin quejas", function () use ($v, $dice) { igual([], $dice($v)); });
caso('Ajustes: avisa lo que no guardó', 'lo mal escrito no se borra, para corregirlo', function () use ($C) { igual("Corte | 1000 | un rato\nBarba | 500 | 30", $C(['servicios' => "Corte | 1000 | un rato\nBarba | 500 | 30"])['servicios']); });

$V = 'Freno: reconoce a cada visita'; $serv = $_SERVER;
foreach (['directo' => ['200.1.2.3', '', '', '200.1.2.3'], 'cabecera inventada' => ['200.1.2.3', '9.9.9.9', '', '200.1.2.3'], 'lista inventada' => ['200.1.2.3', '', '9.9.9.9', '200.1.2.3'], 'por Cloudflare' => ['172.68.1.1', '200.1.2.3', '', '200.1.2.3'], 'borde de Cloudflare' => ['104.23.255.255', '200.1.2.3', '', '200.1.2.3'], 'fuera por uno' => ['104.28.0.0', '200.1.2.3', '', '104.28.0.0'], 'Cloudflare IPv6' => ['2606:4700::1', '200.1.2.3', '', '200.1.2.3'],
    'servidor interno' => ['127.0.0.1', '', '200.1.2.3', '200.1.2.3'], 'interno con lista inventada delante' => ['10.0.0.5', '', '9.9.9.9, 200.1.2.3', '200.1.2.3'], 'interno y Cloudflare' => ['10.0.0.5', '200.1.2.3', '9.9.9.9, 172.68.1.1', '200.1.2.3'], 'interno con cabecera inventada' => ['10.0.0.5', '9.9.9.9', '200.1.2.3', '200.1.2.3'], 'interno sin lista' => ['127.0.0.1', '9.9.9.9', '', '127.0.0.1'],
    'IPv6 de una casa' => ['2800:1:2:3::5', '', '', bin2hex(substr(inet_pton('2800:1:2:3::'), 0, 8))], 'IPv6 vecina, misma casa' => ['2800:1:2:3:ffff::9', '', '', bin2hex(substr(inet_pton('2800:1:2:3::'), 0, 8))], 'sin dirección' => ['', '9.9.9.9', '9.9.9.9', 'x'], 'basura' => ["x' OR 1", '', '', 'x']] as $n => [$ip, $cf, $xf, $e])
    caso($V, $n, function () use ($ip, $cf, $xf, $e, $serv) { $_SERVER = ['REMOTE_ADDR' => $ip, 'HTTP_CF_CONNECTING_IP' => $cf, 'HTTP_X_FORWARDED_FOR' => $xf] + $serv; try { igual($e, LYB_Limite::visita()); } finally { $_SERVER = $serv; } });
caso($V, 'cambiar la cabecera en cada envío no sirve', function () use ($serv) { $n = 0; foreach (range(1, 100) as $i) { $_SERVER = ['REMOTE_ADDR' => '200.1.2.3', 'HTTP_CF_CONNECTING_IP' => "9.9.9.$i"] + $serv; $n += LYB_Limite::pasa('prueba-cabecera', 12, 3600) ? 1 : 0; } $_SERVER = $serv; igual(12, $n); });

$base = $C(['nombre' => 'Café Prueba', 'color' => '#112233', 'correo_dueno' => 'dueno@ejemplo.test', 'whatsapp' => '912345678']);
update_option('lyb_ajustes', $base);
foreach ([
    'nombre con HTML' => [['nombre' => '<script>x</script>Ñandú & Cía'], 'nombre', 'Ñandú & Cía'],
    'nombre vacío usa el del sitio' => [['nombre' => ' '], 'nombre', get_bloginfo('name')],
    'color malo conserva' => [['color' => 'rojo'], 'color', '#112233'],
    'color con código conserva' => [['color' => '#fff;}body{'], 'color', '#112233'],
    'color corto' => [['color' => '#abc'], 'color', '#abc'],
    'dos correos' => [['correo_dueno' => 'a@b.cl, c@d.cl'], 'correo_dueno', 'a@b.cl, c@d.cl'],
    'correo repetido' => [['correo_dueno' => 'a@b.cl,a@b.cl'], 'correo_dueno', 'a@b.cl'],
    'correo malo conserva' => [['correo_dueno' => 'nada'], 'correo_dueno', 'dueno@ejemplo.test'],
    'un correo bueno y uno malo' => [['correo_dueno' => 'nada, a+b@b.cl'], 'correo_dueno', 'a+b@b.cl'],
    'WhatsApp malo conserva' => [['whatsapp' => '12'], 'whatsapp', '56912345678'],
    'aviso apagado' => [['aviso_pedido' => '0'], 'aviso_pedido', 0],
    'aviso ausente conserva' => [[], 'aviso_pedido', 1],
    'resumen inventado conserva' => [['resumen' => 'mensual'], 'resumen', 'diario'],
    'hora 25 conserva' => [['resumen_hora' => '25'], 'resumen_hora', 20],
    'hora 0' => [['resumen_hora' => '0'], 'resumen_hora', 0],
    'puerto raro conserva' => [['smtp_puerto' => '22'], 'smtp_puerto', 587],
    'servidor con inyección conserva' => [['smtp_servidor' => "a.cl\nX: y"], 'smtp_servidor', ''],
    'chat de grupo' => [['telegram_chat' => '-100123'], 'telegram_chat', '-100123'],
    'chat con letras conserva' => [['telegram_chat' => 'abc'], 'telegram_chat', ''],
    'arreglo en vez de texto' => [['nombre' => ['x']], 'nombre', 'Café Prueba'],
] as $n => [$entra, $k, $sale]) caso('Ajustes por negocio', $n, function () use ($C, $entra, $k, $sale) { igual($sale, $C($entra)[$k]); });
caso('Ajustes por negocio', 'entrada que no es formulario', function () use ($C, $base) { igual($base['nombre'], $C('x')['nombre']); });
caso('Ajustes por negocio', 'campo desconocido no entra', function () use ($C) { cierto(!isset($C(['malo' => 1])['malo']), 'entró'); });

foreach (['simple', 'con ñ y emoji ☕', str_repeat('a', 5000), '0', "salto\nde línea", 'c1:falsa', '"comillas\'', ' espacios ', "nulo\0x", '{"json":1}'] as $i => $t)
    caso('Claves cifradas', "ida y vuelta $i", function () use ($t) { $c = LYB_Cripto::cifrar($t); cierto(strpos($c, 'c1:') === 0 && ($t === '0' || strpos($c, $t) === false), 'se ve'); igual($t, LYB_Cripto::abrir($c)); });
foreach (['texto sin cifrar', 'c1:%%%', 'c1:YWJj', '', null, ['x']] as $i => $t) caso('Claves cifradas', "basura $i no rompe", function () use ($t) { igual('', LYB_Cripto::abrir($t)); });
caso('Claves cifradas', 'manoseada no abre', function () { $c = LYB_Cripto::cifrar('abc'); $c[20] = $c[20] === 'A' ? 'B' : 'A'; igual('', LYB_Cripto::abrir($c)); });
caso('Claves cifradas', 'dos veces da distinto', function () { cierto(LYB_Cripto::cifrar('a') !== LYB_Cripto::cifrar('a'), 'igual'); });
caso('Claves cifradas', 'vacía conserva, casilla borra', function () use ($C) {
    update_option('lyb_ajustes', $C(['smtp_clave' => 'secreta'])); igual('secreta', LYB_Ajustes::ver('smtp_clave'));
    update_option('lyb_ajustes', $C(['smtp_clave' => ''])); igual('secreta', LYB_Ajustes::ver('smtp_clave'));
    cierto(strpos(json_encode(get_option('lyb_ajustes')), 'secreta') === false, 'quedó legible');
    update_option('lyb_ajustes', $C(['smtp_clave_borrar' => '1'])); igual('', LYB_Ajustes::ver('smtp_clave'));
});
caso('Claves cifradas', 'guardar dos veces no la cifra doble', function () use ($C) {
    update_option('lyb_ajustes', $C(['smtp_clave' => 'uno'])); update_option('lyb_ajustes', $C(LYB_Ajustes::todo())); igual('uno', LYB_Ajustes::ver('smtp_clave'));
    update_option('lyb_ajustes', $C(['smtp_clave_borrar' => '1']));
});

// Cola. $respuesta decide qué pasa con cada correo.
$respuesta = true; $cartas = [];
$trampa = function ($n, $m) use (&$respuesta, &$cartas) { $cartas[] = $m; if ($respuesta instanceof Throwable) throw $respuesta; return $respuesta; };
add_filter('pre_wp_mail', $trampa, 10, 2);
$Q = 'Cola de avisos sin duplicados';
$pon = function ($ev = 'e', $asunto = 'Hola') { return LYB_Avisos::dueno('prueba', $ev, $asunto, '<p>x</p>', 'x'); };
$nueva = function ($r = true) use (&$respuesta, &$cartas) { vaciar_avisos(); ajustar(['correo_dueno' => 'dueno@ejemplo.test', 'telegram_token' => '', 'telegram_chat' => '']); $respuesta = $r; $cartas = []; };
$adelantar = function () { global $wpdb; $wpdb->query('UPDATE ' . LYB_BD::tabla('avisos') . ' SET proximo=0'); };
caso($Q, 'envía y marca', function () use ($nueva, $pon, &$cartas) { $nueva(); igual(1, $pon()); igual(1, LYB_Avisos::procesar()); igual('enviado', avisos()[0]->estado); igual(1, count($cartas)); });
caso($Q, 'mismo hecho 20 veces, un aviso', function () use ($nueva, $pon, &$cartas) { $nueva(); for ($i = 0; $i < 20; $i++) $pon(); LYB_Avisos::procesar(); LYB_Avisos::procesar(); igual(1, count($cartas)); });
caso($Q, 'repetido después de enviado', function () use ($nueva, $pon) { $nueva(); $pon(); LYB_Avisos::procesar(); igual(0, $pon()); });
caso($Q, 'dos dueños, dos correos', function () use ($nueva, $pon, &$cartas) { $nueva(); ajustar(['correo_dueno' => 'a@b.cl, c@d.cl']); igual(2, $pon()); LYB_Avisos::procesar(); igual(['a@b.cl', 'c@d.cl'], array_column($cartas, 'to')); });
caso($Q, 'falla y espera 1 minuto', function () use ($nueva, $pon) { $nueva(false); $pon(); igual(0, LYB_Avisos::procesar()); $a = avisos()[0]; igual('espera', $a->estado); cierto(abs($a->proximo - time() - 60) < 3, 'espera mala'); cierto($a->error !== '', 'sin motivo'); });
caso($Q, 'no reintenta antes de tiempo', function () use ($nueva, $pon, &$cartas) { $nueva(false); $pon(); LYB_Avisos::procesar(); LYB_Avisos::procesar(); igual(1, count($cartas)); });
caso($Q, 'se recupera al segundo intento', function () use ($nueva, $pon, $adelantar, &$respuesta) { $nueva(false); $pon(); LYB_Avisos::procesar(); $respuesta = true; $adelantar(); LYB_Avisos::procesar(); $a = avisos()[0]; igual('enviado', $a->estado); igual('', $a->error); igual('2', $a->intentos); });
caso($Q, 'ocho fallas y queda como fallo', function () use ($nueva, $pon, $adelantar, &$cartas) { $nueva(false); $pon(); for ($i = 0; $i < 11; $i++) { LYB_Avisos::procesar(); $adelantar(); } igual('fallo', avisos()[0]->estado); igual(8, count($cartas)); });
caso($Q, 'reintento a mano', function () use ($nueva, $pon, $adelantar, &$respuesta) { $nueva(false); $pon(); for ($i = 0; $i < 9; $i++) { LYB_Avisos::procesar(); $adelantar(); } $respuesta = true; igual(1, LYB_Avisos::reintentar_fallidos()); LYB_Avisos::procesar(); igual('enviado', avisos()[0]->estado); });
caso($Q, 'el correo explota y la cola sigue', function () use ($nueva, $pon) { $nueva(new Exception('explotó')); $pon('a'); $pon('b'); LYB_Avisos::procesar(); igual(['explotó', 'explotó'], array_column(avisos(), 'error')); });
caso($Q, 'proceso muerto se rescata a los 10 min', function () use ($nueva, $pon) { global $wpdb; $nueva(); $pon(); $wpdb->query('UPDATE ' . LYB_BD::tabla('avisos') . " SET estado='enviando', proximo=" . (time() - 700)); igual(1, LYB_Avisos::procesar()); });
caso($Q, 'envío en curso no se toca', function () use ($nueva, $pon) { global $wpdb; $nueva(); $pon(); $wpdb->query('UPDATE ' . LYB_BD::tabla('avisos') . " SET estado='enviando', proximo=" . time()); igual(0, LYB_Avisos::procesar()); });
caso($Q, 'asunto larguísimo y con saltos', function () use ($nueva, $pon) { $nueva(); igual(1, $pon('l', str_repeat("ñ\n", 400))); $a = avisos()[0]; cierto(mb_strlen($a->asunto) <= 250 && strpos($a->asunto, "\n") === false, 'asunto malo'); });
caso($Q, 'sin correo de dueño no rompe', function () use ($nueva, $pon) { $nueva(); ajustar(['correo_dueno' => '']); igual(0, $pon()); });
caso($Q, '100 avisos salen por tandas y en orden', function () use ($nueva, $pon, &$cartas) { $nueva(); for ($i = 0; $i < 100; $i++) $pon("m$i", "n$i"); igual([30, 30, 30, 10, 0], array_map(function () { return LYB_Avisos::procesar(); }, range(1, 5))); igual('n99', $cartas[99]['subject']); });
caso($Q, 'borra lo viejo y conserva lo pendiente', function () use ($nueva, $pon) { global $wpdb; $nueva(); $pon('v'); LYB_Avisos::procesar(); $pon('p'); $wpdb->query('UPDATE ' . LYB_BD::tabla('avisos') . ' SET creado=1'); LYB_Avisos::limpiar(); igual(['espera'], array_column(avisos(), 'estado')); });
caso($Q, 'deja programado el envío inmediato', function () use ($nueva, $pon) { $nueva(); $pon(); cierto(wp_next_scheduled('lyb_cola', ['ya']) <= time(), 'sin programar'); });
caso($Q, '6 procesos a la vez, 30 avisos, 30 envíos', function () use ($nueva, $pon) {
    $nueva(); for ($i = 0; $i < 30; $i++) $pon("par$i");
    $f = tempnam(sys_get_temp_dir(), 'lyb'); global $sitio;
    $cod = '$_SERVER["HTTP_HOST"]="x"; require ' . var_export("$sitio/wp-load.php", true) . '; add_filter("pre_wp_mail", function ($n,$m) { usleep(20000); file_put_contents(' . var_export($f, true) . ', "x", FILE_APPEND|LOCK_EX); return true; }, 10, 2); LYB_Avisos::procesar();';
    $ps = []; for ($i = 0; $i < 6; $i++) $ps[] = proc_open([PHP_BINARY, '-r', $cod], [], $tubos);
    foreach ($ps as $p) proc_close($p);
    igual(30, strlen(file_get_contents($f))); igual(30, count(avisos("estado='enviado'"))); unlink($f);
});

$Q = 'Correos gratis del día: que no se pierda nada';
$cupo = function ($van, $tope = 100) use ($nueva) { global $wpdb; $nueva(); delete_option('lyb_correo_justo'); $wpdb->query('DELETE FROM ' . LYB_BD::tabla('limites')); ajustar(['correo_via' => 'smtp', 'correo_tope' => $tope]); if ($van) LYB_Correo::contar(['to' => array_fill(0, $van, 'x@ejemplo.test')]); };
$suelta = function ($tipo) { return LYB_Avisos::poner($tipo, "cupo-$tipo", 'correo', 'ana@ejemplo.test', 'x', 'y'); };
foreach ([[0, false], [69, false], [70, true], [100, true]] as [$v, $e]) caso($Q, "con $v de 100: " . ($e ? 'cuida lo que queda' : 'todo normal'), function () use ($v, $e, $cupo) { $cupo($v); igual([$v, $e], [LYB_Correo::usados(), LYB_Correo::cupo_justo()]); });
foreach (['carro', 'comentario', 'volvio_cliente'] as $t) caso($Q, "$t espera a mañana y después sale", function () use ($t, $cupo, $suelta, $adelantar) { global $wpdb; $cupo(75); $suelta($t); igual(0, LYB_Avisos::procesar()); $a = avisos()[0]; igual(['espera', '0', true], [$a->estado, $a->intentos, (int) $a->proximo > time()]); $wpdb->query('DELETE FROM ' . LYB_BD::tabla('limites')); $adelantar(); igual(1, LYB_Avisos::procesar()); });
foreach (['pedido', 'reserva', 'interesado', 'agotado', 'resumen'] as $t) caso($Q, "$t sale igual aunque quede poco", function () use ($t, $cupo, $suelta) { $cupo(100); vaciar_avisos(); $suelta($t); igual(1, LYB_Avisos::procesar()); });
caso($Q, 'avisa al dueño una vez al día', function () use ($cupo) { $cupo(79); igual(0, count(avisos())); foreach (range(1, 10) as $_) LYB_Correo::contar(['to' => ['x@ejemplo.test']]); $a = avisos(); igual(1, count($a)); igual('Hoy ya salieron 80 de tus 100 correos', $a[0]->asunto); cierto(strpos($a[0]->cuerpo, 'no tienes que hacer nada') !== false, 'asusta de más'); });
caso($Q, 'al tercer día del mes recomienda agrandar', function () use ($cupo) { $cupo(0); update_option('lyb_correo_justo', [wp_date('Y-m-d', time() - 40 * 86400), wp_date('Y-m-d', time() - 9 * 86400), wp_date('Y-m-d', time() - 2 * 86400)]); LYB_Correo::contar(['to' => array_fill(0, 85, 'x')]); cierto(strpos(avisos()[0]->cuerpo, 'Ya pasó 3 días') !== false, avisos()[0]->cuerpo); });
caso($Q, 'si contrata más, se cambia el número y listo', function () use ($cupo, $suelta) { $cupo(100); ajustar(['correo_tope' => 5000]); vaciar_avisos(); $suelta('carro'); igual(1, LYB_Avisos::procesar()); });
caso($Q, 'tope 0 no frena nada', function () use ($cupo, $suelta) { $cupo(5000, 0); $suelta('carro'); igual(1, LYB_Avisos::procesar()); igual(1, count(avisos())); });
caso($Q, 'sin cuenta propia no frena nada', function () use ($cupo, $suelta) { $cupo(200); vaciar_avisos(); ajustar(['correo_via' => 'wordpress']); $suelta('carro'); igual(1, LYB_Avisos::procesar()); });
caso($Q, 'rechazado todo el día, sale al siguiente', function () use ($cupo, $suelta, &$respuesta) { global $wpdb; $cupo(0); $respuesta = false; $suelta('pedido'); $t = 0; for ($i = 0; $i < 7; $i++) { LYB_Avisos::procesar(); $a = avisos()[0]; igual('espera', $a->estado); $t += $a->proximo - time(); $wpdb->query('UPDATE ' . LYB_BD::tabla('avisos') . ' SET proximo=0'); if ($t > 86400) break; } cierto($t > 86400, "solo $t s"); $respuesta = true; igual(1, LYB_Avisos::procesar()); });
caso($Q, 'un recordatorio de hora no llega después de la hora', function () use ($cupo, $suelta, &$respuesta) { global $wpdb; $cupo(0); $respuesta = false; $suelta('reserva'); $t = 0; for ($i = 0; $i < 12 && avisos()[0]->estado !== 'fallo'; $i++) { LYB_Avisos::procesar(); $a = avisos()[0]; if ($a->estado === 'espera') $t += $a->proximo - time(); $wpdb->query('UPDATE ' . LYB_BD::tabla('avisos') . ' SET proximo=0'); } igual('fallo', avisos()[0]->estado); cierto($t < 86400, "siguió $t s"); $respuesta = true; });
ajustar(['correo_via' => 'wordpress', 'correo_tope' => 300]); global $wpdb; $wpdb->query('DELETE FROM ' . LYB_BD::tabla('limites')); vaciar_avisos();
remove_filter('pre_wp_mail', $trampa, 10);

// Correo de verdad contra un servidor SMTP local.
$buzon = getenv('BUZON'); $puerto = (int) getenv('PUERTO_SMTP');
$S = 'Correo por SMTP (servidor local)';
if (!$buzon) { echo "  (sin BUZON: se omite SMTP)\n"; } else {
    $cli = function ($m) use ($puerto) { $m->Port = $puerto; $m->SMTPSecure = ''; return $m; };
    add_filter('lyb_smtp', $cli);
    ajustar(['correo_via' => 'smtp', 'smtp_servidor' => '127.0.0.1', 'smtp_usuario' => 'u', 'smtp_clave' => LYB_Cripto::cifrar('buena'), 'smtp_remitente' => 'tienda@ejemplo.test', 'nombre' => 'Café Ñuñoa', 'color' => '#4a2c1a']);
    $ultima = function () use ($buzon) { $l = glob("$buzon/*.eml"); sort($l); return $l ? file_get_contents(end($l)) : ''; };
    $cuantas = function () use ($buzon) { return count(glob("$buzon/*.eml")); };
    $partes = function ($eml) { // decodifica las partes del mensaje
        preg_match_all('/Content-Type: (text\/\w+).*?\r\n(?:Content-Transfer-Encoding: (\S+)\r\n)?\r\n(.*?)(?=\r\n--|\z)/s', $eml, $m, PREG_SET_ORDER); $s = [];
        foreach ($m as $p) $s[$p[1]] = $p[2] === 'base64' ? base64_decode($p[3]) : ($p[2] === 'quoted-printable' ? quoted_printable_decode($p[3]) : $p[3]); return $s;
    };
    foreach (['simple' => 'Hola', 'tildes' => 'Se agotó: Café Ñandú', 'emoji' => 'Pedido ☕', 'largo' => str_repeat('Asunto largo ', 15), 'símbolos' => '50% & "más" <b>'] as $n => $as)
        caso($S, "asunto $n llega igual", function () use ($as, $ultima) { igual(true, LYB_Correo::enviar('dueno@ejemplo.test', $as, '<p>a</p>')); igual(trim($as), trim(iconv_mime_decode_headers($ultima(), 0, 'UTF-8')['Subject'])); });
    caso($S, 'lleva marca, color y versión en texto', function () use ($ultima, $partes) { LYB_Correo::enviar('dueno@ejemplo.test', 'x', '<h2>Título</h2><ul><li>uno</li><li>dos</li></ul>' . LYB_Correo::boton('https://x.cl/?a=1&b=2', 'Ver')); $p = $partes($ultima());
        cierto(strpos($p['text/html'], 'Café Ñuñoa') && strpos($p['text/html'], '#4a2c1a'), 'sin marca'); cierto(strpos($p['text/plain'], "- uno") !== false && strpos($p['text/plain'], 'Ver: https://x.cl/?a=1&b=2') !== false, 'texto: ' . $p['text/plain']); });
    caso($S, 'cuenta cada correo que sale, y no los que fallan', function () { $a = LYB_Correo::usados(); LYB_Correo::enviar('dueno@ejemplo.test', 'x', 'y'); wp_mail('dueno@ejemplo.test', 'de la tienda', 'z'); igual($a + 2, LYB_Correo::usados()); LYB_Correo::enviar('rebota@ejemplo.test', 'x', 'y'); igual($a + 2, LYB_Correo::usados()); });
    caso($S, 'remitente configurado', function () use ($ultima) { LYB_Correo::enviar('dueno@ejemplo.test', 'x', 'y'); cierto(strpos($ultima(), '<tienda@ejemplo.test>') !== false, 'otro remitente'); });
    caso($S, 'no filtra la clave en el correo', function () use ($ultima) { cierto(strpos($ultima(), 'buena') === false, 'clave'); });
    caso($S, 'clave mala explica', function () { ajustar(['smtp_clave' => LYB_Cripto::cifrar('mala')]); $r = LYB_Correo::enviar('dueno@ejemplo.test', 'x', 'y'); ajustar(['smtp_clave' => LYB_Cripto::cifrar('buena')]); cierto(is_string($r) && stripos($r, 'authenticate') !== false, json_encode($r)); });
    caso($S, 'casilla que rebota', function () { cierto(is_string(LYB_Correo::enviar('rebota@ejemplo.test', 'x', 'y')), 'dijo que sí'); });
    caso($S, 'destinatario inválido', function () { cierto(is_string(LYB_Correo::enviar('nada', 'x', 'y')), 'dijo que sí'); });
    caso($S, 'servidor caído', function () { $m = function ($x) { $x->Port = 1; return $x; }; add_filter('lyb_smtp', $m, 20); $r = LYB_Correo::enviar('dueno@ejemplo.test', 'x', 'y'); remove_filter('lyb_smtp', $m, 20); cierto(is_string($r), 'dijo que sí'); });
    caso($S, 'después de una caída vuelve a enviar', function () { igual(true, LYB_Correo::enviar('dueno@ejemplo.test', 'x', 'y')); });
    caso($S, 'dirección con +', function () use ($ultima) { igual(true, LYB_Correo::enviar('dueno+comprador@ejemplo.test', 'x', 'y')); cierto(strpos($ultima(), 'dueno+comprador@') !== false, 'no llegó'); });
    caso($S, 'cuerpo de 200 KB', function () use ($ultima) { igual(true, LYB_Correo::enviar('dueno@ejemplo.test', 'x', str_repeat('<p>línea</p>', 16000))); });
    caso($S, '20 seguidos llegan 20', function () use ($cuantas) { $a = $cuantas(); for ($i = 0; $i < 20; $i++) LYB_Correo::enviar('dueno@ejemplo.test', "n$i", 'y'); usleep(100000); igual($a + 20, $cuantas()); });
    caso($S, 'recorrido completo por la cola', function () use ($cuantas) { vaciar_avisos(); $a = $cuantas(); LYB_Avisos::dueno('prueba', 'smtp-cola', 'Por la cola', '<p>x</p>', 'x'); igual(1, LYB_Avisos::procesar()); usleep(50000); igual($a + 1, $cuantas()); });
    ajustar(['correo_via' => 'wordpress']);
}

// Telegram con respuestas simuladas.
$T = 'Telegram (respuestas simuladas)'; $visto = null; $resp = null;
add_filter('pre_http_request', function ($n, $a, $u) use (&$visto, &$resp) { if (strpos($u, 'api.telegram.org') === false) return $n; $visto = [$u, $a['body']]; return $resp; }, 10, 3);
$ok = ['response' => ['code' => 200], 'body' => '{"ok":true}', 'headers' => [], 'cookies' => []];
$err = function ($c, $b) { return ['response' => ['code' => $c], 'body' => $b, 'headers' => [], 'cookies' => []]; };
ajustar(['telegram_token' => LYB_Cripto::cifrar('123:ABC'), 'telegram_chat' => '55']);
foreach (['corto' => 'hola', 'tildes y emoji' => 'Se agotó ☕ ñ', 'símbolos' => '<b>&"_*[', 'vacío de formato' => "a\n\nb"] as $n => $t)
    caso($T, "texto $n", function () use ($t, $ok, &$resp, &$visto) { $resp = $ok; igual(true, LYB_Telegram::enviar('55', $t)); igual($t, $visto[1]['text']); igual('55', $visto[1]['chat_id']); });
caso($T, 'corta a 4000', function () use ($ok, &$resp, &$visto) { $resp = $ok; LYB_Telegram::enviar('55', str_repeat('ñ', 9000)); igual(4000, mb_strlen($visto[1]['text'])); });
foreach (['clave mala' => [401, '{"ok":false,"description":"Unauthorized"}'], 'chat no existe' => [400, '{"ok":false,"description":"chat not found"}'], 'muchos envíos' => [429, '{"ok":false,"description":"Too Many Requests"}'],
          'caído' => [502, '<html>'], 'respuesta vacía' => [200, ''], '200 pero no ok' => [200, '{"ok":false}'], 'json roto' => [200, '{ok'], 'bloqueado' => [403, '{"ok":false,"description":"bot was blocked by the user"}']] as $n => [$c, $b])
    caso($T, $n, function () use ($err, $c, $b, &$resp) { $resp = $err($c, $b); $r = LYB_Telegram::enviar('55', 'x'); cierto(is_string($r) && strpos($r, 'Telegram respondió') === 0, json_encode($r)); });
caso($T, 'sin red no muestra la clave', function () use (&$resp) { $resp = new WP_Error('x', 'falló https://api.telegram.org/bot123:ABC/sendMessage'); $r = LYB_Telegram::enviar('55', 'x'); cierto(strpos($r, '123:ABC') === false, $r); });
caso($T, 'sin clave configurada', function () { $a = get_option('lyb_ajustes'); ajustar(['telegram_token' => '']); $r = LYB_Telegram::enviar('55', 'x'); update_option('lyb_ajustes', $a); cierto(is_string($r), 'dijo que sí'); });
caso($T, 'por la cola llega a correo y Telegram', function () use ($ok, &$resp) { vaciar_avisos(); $resp = $ok; igual(2, LYB_Avisos::dueno('prueba', 'tg', 'a', 'b', 'c')); igual(['correo', 'telegram'], array_column(avisos(), 'canal')); });
caso($T, 'si Telegram falla, el correo igual sale', function () use ($err, &$resp) { vaciar_avisos(); $resp = $err(500, ''); add_filter('pre_wp_mail', '__return_true'); LYB_Avisos::dueno('prueba', 'tg2', 'a', 'b', 'c'); LYB_Avisos::procesar(); remove_filter('pre_wp_mail', '__return_true'); igual(['enviado', 'espera'], array_column(avisos(), 'estado')); });
vaciar_avisos(); delete_option('lyb_ajustes');

$F = 'Núcleo: al desactivar no quedan tareas';
$tareas = function () { $n = 0; foreach (_get_cron_array() ?: [] as $x) foreach ($x as $g => $v) $n += strpos($g, 'lyb') === 0 ? count($v) : 0; return $n; };
foreach (range(1, 16) as $i) caso($F, "con $i tareas de una vez pendientes", function () use ($i, $tareas) { for ($k = 0; $k < $i; $k++) wp_schedule_single_event(time() + $k * 700, 'lyb_cola', [['ya', 'inicio'][$k % 2], $k]); wp_schedule_event(time(), 'hourly', 'lyb_cada_hora'); cierto($tareas() > $i, 'no se programaron'); LYB_BD::desactivar(); igual(0, $tareas()); });
