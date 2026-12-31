<?php
defined('ABSPATH') || exit;

/** Todo lo que cambia de un negocio a otro. */
class LYB_Ajustes {
    const OPCION = 'lyb_ajustes';
    const SECRETOS = ['smtp_clave', 'telegram_token', 'google_clave'];

    public static function base() {
        return [
            'nombre' => get_bloginfo('name'),
            'color' => '#1f4d3a',
            'color_texto' => '#ffffff',
            'correo_dueno' => get_option('admin_email'),
            'whatsapp' => '',
            'horario' => '',
            'direccion' => '',
            'servicios' => '',
            'bot_cliente' => 1,
            'bot_lado' => 'derecha',
            'bot_saludo' => '',
            'preguntas' => '',
            'carro' => 0,
            'carro_horas' => 2,
            'agenda' => 0,
            'agenda_horas' => "lunes a viernes: 09:00-13:00, 15:00-18:00",
            'agenda_cerrado' => '',
            'agenda_paso' => 30,
            'agenda_pausa' => 0,
            'agenda_anticipo' => 2,
            'agenda_dias' => 30,
            'google_calendario' => '',
            'google_clave' => '',
            'planilla' => '',
            'pedido_whatsapp' => 1,
            'avisame' => 1,
            'comentario_url' => '',
            'comentario_dias' => 3,
            'aviso_pedido' => 1,
            'aviso_caja' => 0,
            'aviso_stock_bajo' => 1,
            'aviso_agotado' => 1,
            'aviso_volvio' => 1,
            'respaldo' => 'diario',
            'resumen' => 'diario',
            'resumen_hora' => 20,
            'correo_via' => 'wordpress',
            'correo_tope' => 300,
            'smtp_servidor' => '',
            'smtp_puerto' => 587,
            'smtp_usuario' => '',
            'smtp_clave' => '',
            'smtp_remitente' => '',
            'telegram_token' => '',
            'telegram_chat' => '',
        ];
    }

    public static function todo() {
        $guardado = get_option(self::OPCION, []);
        return array_merge(self::base(), is_array($guardado) ? $guardado : []);
    }

    public static function ver($clave) {
        $todo = self::todo();
        $valor = $todo[$clave] ?? null;
        return in_array($clave, self::SECRETOS, true) ? LYB_Cripto::abrir($valor) : $valor;
    }

    /** Limpia lo que llega del formulario. Lo inválido conserva el valor anterior. */
    public static function limpiar($entra) {
        $entra = is_array($entra) ? $entra : [];
        $antes = self::todo();
        $sale = $antes;
        $texto = function ($k) use (&$entra) {
            return isset($entra[$k]) && is_scalar($entra[$k]) ? trim((string) $entra[$k]) : null;
        };

        $guardar = function ($k, $bien, $v, $error) use (&$sale, $antes) {
            $sale[$k] = $bien ? $v : $antes[$k];
            $bien || self::error($k, "$error Se mantuvo lo anterior.");
        };

        foreach (['nombre', 'smtp_usuario', 'horario', 'direccion', 'bot_saludo'] as $k) {
            if (($v = $texto($k)) !== null) {
                $sale[$k] = sanitize_text_field($v);
            }
        }
        if ($sale['nombre'] === '') {
            $sale['nombre'] = get_bloginfo('name');
        }
        foreach (['color', 'color_texto'] as $k) {
            if (($v = $texto($k)) !== null) {
                $sale[$k] = sanitize_hex_color($v) ?: $antes[$k];
                sanitize_hex_color($v) || self::error($k, 'Ese color no es válido. Ejemplo: #1f4d3a.');
            }
        }
        if (($v = $texto('correo_dueno')) !== null) {
            $dichos = array_filter(array_map('trim', explode(',', $v)), 'strlen');
            $lista = array_values(array_unique(array_filter($dichos, 'is_email')));
            if ($lista) {
                if ($malos = array_diff($dichos, $lista)) {
                    self::error('correo_dueno', 'Este correo no es válido y no se guardó: ' . implode(', ', $malos) . '.');
                }
                $sale['correo_dueno'] = implode(', ', $lista);
            } else {
                self::error('correo_dueno', 'El correo del dueño no es válido. Se mantuvo el anterior.');
            }
        }
        if (($v = $texto('smtp_remitente')) !== null) {
            $guardar('smtp_remitente', $v === '' || is_email($v), $v, 'El correo remitente no es válido.');
        }
        if (($v = $texto('whatsapp')) !== null) {
            $numero = self::whatsapp($v);
            if ($numero === null || ($numero === '' && trim($v) !== '')) {
                self::error('whatsapp', 'El WhatsApp no parece un número válido. Ejemplo: +56 9 1234 5678.');
            } else {
                $sale['whatsapp'] = $numero;
            }
        }
        foreach (['servicios', 'preguntas', 'agenda_cerrado'] as $k) {
            if (($v = $texto($k)) !== null) {
                $sale[$k] = mb_substr(sanitize_textarea_field($v), 0, 20000);
                $lineas = [];
                foreach (array_filter(array_map('trim', preg_split('/\R/', $sale[$k])), 'strlen') as $l) {
                    $lineas[] = self::linea($k, $l);
                }
                $sale[$k] = implode("\n", $lineas);
            }
        }
        if (in_array($texto('bot_lado'), ['derecha', 'izquierda'], true)) {
            $sale['bot_lado'] = $texto('bot_lado');
        }
        foreach (['aviso_pedido', 'aviso_caja', 'aviso_stock_bajo', 'aviso_agotado', 'aviso_volvio', 'bot_cliente', 'agenda', 'carro', 'pedido_whatsapp', 'avisame'] as $k) {
            if (array_key_exists($k, $entra)) {
                $sale[$k] = empty($entra[$k]) ? 0 : 1;
            }
        }
        if (in_array($texto('respaldo'), ['no', 'diario', '4horas'], true)) {
            $sale['respaldo'] = $texto('respaldo');
        }
        if (in_array($texto('resumen'), ['no', 'diario', 'semanal'], true)) {
            $sale['resumen'] = $texto('resumen');
        }
        if (in_array($texto('correo_via'), ['wordpress', 'smtp'], true)) {
            $sale['correo_via'] = $texto('correo_via');
        }
        if (($v = $texto('resumen_hora')) !== null) {
            $guardar('resumen_hora', ctype_digit($v) && (int) $v <= 23, (int) $v, 'La hora del resumen va de 0 a 23.');
        }
        if (($v = $texto('smtp_puerto')) !== null) {
            $guardar('smtp_puerto', in_array($v, ['25', '465', '587', '2525'], true), (int) $v, 'El puerto del correo tiene que ser 587, 465, 2525 o 25.');
        }
        if (($v = $texto('smtp_servidor')) !== null) {
            $guardar('smtp_servidor', (bool) preg_match('/^[a-z0-9.-]{0,253}$/iD', $v), strtolower($v), 'El servidor de correo no es válido. Va sin https ni barras. Ejemplo: smtp-relay.brevo.com.');
        }
        if (($v = $texto('telegram_chat')) !== null) {
            $guardar('telegram_chat', (bool) preg_match('/^(-?\d{1,20})?$/D', $v), $v, 'El chat de Telegram es un número, no un nombre.');
        }
        if (($v = $texto('agenda_horas')) !== null) {
            $v = sanitize_textarea_field($v);
            foreach (array_filter(array_map('trim', preg_split('/\R/', $v))) as $l) {
                if (!array_filter(LYB_Agenda::horario($l))) {
                    self::error('agenda_horas', "No entendí esta línea del horario: \"$l\". Ejemplo: lunes a viernes: 09:00-13:00, 15:00-18:00.");
                    $v = $antes['agenda_horas'];
                    break;
                }
            }
            $sale['agenda_horas'] = $v;
        }
        foreach (['agenda_paso' => [5, 240, 'Ofrecer horas cada'], 'agenda_pausa' => [0, 240, 'Descanso entre horas'], 'agenda_anticipo' => [0, 720, 'Anticipación mínima'], 'agenda_dias' => [1, 365, 'Hasta cuántos días adelante'],
            'carro_horas' => [1, 48, 'Horas antes de recordar el carro'], 'comentario_dias' => [0, 30, 'Días antes de pedir un comentario'], 'correo_tope' => [0, 1000000, 'Correos que permite tu plan al día']] as $k => [$min, $max, $nombre]) {
            if (($v = $texto($k)) !== null) {
                $guardar($k, ctype_digit($v) && (int) $v >= $min && (int) $v <= $max, (int) $v, "«{$nombre}» va de $min a $max, sin decimales.");
            }
        }
        if (($v = $texto('google_calendario')) !== null) {
            $guardar('google_calendario', $v === '' || is_email($v), $v, 'El calendario se escribe como un correo. Cópialo desde Google Calendar, en «ID del calendario».');
            delete_transient('lyb_google_token');
        }
        if (($v = $texto('comentario_url')) !== null) {
            $u = LYB_Clientes::leer_enlace($v);
            if ($u === null) {
                self::error('comentario_url', 'Ese enlace no es de Google. Cópialo desde tu perfil de empresa, en "Pedir opiniones".');
            } else {
                $sale['comentario_url'] = $u;
            }
        }
        if (($v = $texto('planilla')) !== null) {
            $id = LYB_Planilla::leer_id($v);
            if ($id === null) {
                self::error('planilla', 'Esa dirección de planilla no sirve. Cópiala completa desde Google Sheets.');
            } else {
                $sale['planilla'] = $id;
            }
        }
        if (($v = $texto('google_clave')) !== null && $v !== '' && strpos($v, 'c1:') !== 0) {
            if ($c = LYB_Google::leer_clave($v)) {
                $entra['google_clave'] = wp_json_encode($c); // se guarda solo lo necesario
                delete_transient('lyb_google_token');
            } else {
                $entra['google_clave'] = '';
                self::error('google_clave', 'Esa clave de Google no sirve. Pega el contenido completo del archivo .json que descargaste.');
            }
        }
        // Una clave vacía significa "no la cambié". Para quitarla hay una casilla aparte.
        foreach (self::SECRETOS as $k) {
            if (!empty($entra[$k . '_borrar'])) {
                $sale[$k] = '';
            } elseif (($v = $texto($k)) !== null && $v !== '' && strpos($v, 'c1:') !== 0) {
                $sale[$k] = LYB_Cripto::cifrar($v);
            }
        }
        return array_intersect_key($sale, self::base());
    }

    /** Revisa una línea de las listas. Lo que no se entiende se guarda igual, para corregirlo, pero se avisa. */
    private static function linea($k, $l) {
        $corta = mb_substr($l, 0, 80);
        if ($k === 'agenda_cerrado') {
            if ($c = LYB_Agenda::cierre($l)) {
                return $c[0] . ($c[1] !== $c[0] ? " a $c[1]" : '') . ($c[2] !== '' ? " $c[2]" : '');
            }
            self::error($k, "Esta línea de los días sin atención no se entiende, así que la agenda sigue abierta: «{$corta}». Ejemplos: 18/09/2026, o 18/09/2026 al 21/09/2026. Una por línea.");
        } elseif ($k === 'preguntas') {
            $p = array_map('trim', explode('=', $l, 2));
            if (count($p) < 2 || $p[0] === '' || $p[1] === '') {
                self::error($k, "A esta pregunta frecuente le falta el signo = entre la pregunta y la respuesta, y el bot no la usa: «{$corta}».");
            }
        } else {
            $p = array_map('trim', explode('|', $l, 4)) + ['', '', '', ''];
            $m = self::minutos($p[2]);
            if ($p[0] === '') {
                self::error($k, "A este servicio le falta el nombre y no se muestra: «{$corta}».");
            } elseif ($m === null || ($m > 0 && $m < 5) || $m > 720) {
                self::error($k, "La duración de «{$p[0]}» no sirve, así que no se puede agendar. Escríbela en minutos, de 5 a 720. Ejemplo: 45.");
            }
        }
        return $l;
    }

    /** «45», «45 min», «1:30», «1,5 horas», «1h 30m», «una hora y media». @return int|null null si no se entiende */
    public static function minutos($v) {
        $v = preg_replace(['/\s+/', '/^(?:una? )?hora/', '/^(?:una? )?media hora$/', '/^tres cuartos de hora$/'], [' ', '1 hora', '30', '45'], strtolower(remove_accents(trim((string) $v))));
        if ($v === '') {
            return 0;
        }
        if (preg_match('/^(\d{1,4}) ?(?:m|min|mins|minutos?)?\.?$/', $v, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/^(\d{1,2}):([0-5]\d) ?(?:h|hrs?|horas?)?\.?$/', $v, $m)) {
            return $m[1] * 60 + $m[2];
        }
        if (preg_match('/^(\d{1,2}(?:[.,]\d{1,2})?) ?(?:h|hrs?|horas?)\.?(?: ?(?:y |con )?(?:(media)|(?:un )?(cuarto)|([0-5]?\d) ?(?:m|min|mins|minutos?)?\.?))?$/', $v, $m)) {
            return (int) round((float) str_replace(',', '.', $m[1]) * 60) + (!empty($m[2]) ? 30 : (!empty($m[3]) ? 15 : (int) ($m[4] ?? 0)));
        }
        return null;
    }

    /** Una por línea: Nombre | precio | minutos | detalle */
    public static function servicios() {
        $sale = [];
        foreach (preg_split('/\R/', (string) self::ver('servicios')) as $l) {
            $p = array_map('trim', explode('|', $l, 4)) + ['', '', '', ''];
            if ($p[0] !== '') {
                $sale[] = ['nombre' => $p[0], 'precio' => $p[1], 'minutos' => (int) (($m = self::minutos($p[2])) > 720 ? 0 : $m), 'detalle' => $p[3]];
            }
        }
        return array_slice($sale, 0, 50);
    }

    /** Una por línea: ¿Pregunta? = Respuesta */
    public static function preguntas_frecuentes() {
        $sale = [];
        foreach (preg_split('/\R/', (string) self::ver('preguntas')) as $l) {
            $p = array_map('trim', explode('=', $l, 2));
            if (count($p) === 2 && $p[0] !== '' && $p[1] !== '') {
                $sale[] = ['pregunta' => $p[0], 'respuesta' => $p[1]];
            }
        }
        return array_slice($sale, 0, 200);
    }

    /** Solo dígitos con código de país. Un número chileno sin código (9 dígitos, celular o fijo) recibe el 56. */
    public static function whatsapp($v) {
        $mas = strpos(ltrim((string) $v), '+') === 0;
        $v = preg_replace('/\D/', '', $v);
        if ($v === '') {
            return '';
        }
        if (!$mas) {
            $mas = strpos($v, '00') === 0;
            $v = ltrim($v, '0');
        }
        if (!$mas && preg_match('/^[2-79]\d{8}$/', $v)) {
            $v = '56' . $v;
        }
        if (strpos($v, '56') === 0 && !preg_match('/^56[2-79]\d{8}$/', $v)) {
            return null; // un número chileno siempre tiene 9 dígitos después del 56
        }
        return strlen($v) >= 10 && strlen($v) <= 15 ? $v : null;
    }

    private static function error($campo, $mensaje) {
        if (function_exists('add_settings_error')) {
            add_settings_error(self::OPCION, $campo, $mensaje);
        }
    }
}
