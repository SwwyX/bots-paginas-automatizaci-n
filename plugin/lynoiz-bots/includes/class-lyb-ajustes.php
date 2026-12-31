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
            }
        }
        if (($v = $texto('correo_dueno')) !== null) {
            $lista = array_values(array_unique(array_filter(array_map('trim', explode(',', $v)), 'is_email')));
            if ($lista) {
                $sale['correo_dueno'] = implode(', ', $lista);
            } else {
                self::error('correo_dueno', 'El correo del dueño no es válido. Se mantuvo el anterior.');
            }
        }
        if (($v = $texto('smtp_remitente')) !== null) {
            $sale['smtp_remitente'] = ($v === '' || is_email($v)) ? $v : $antes['smtp_remitente'];
        }
        if (($v = $texto('whatsapp')) !== null) {
            $numero = self::whatsapp($v);
            if ($numero === null) {
                self::error('whatsapp', 'El WhatsApp no parece un número válido. Ejemplo: +56 9 1234 5678.');
            } else {
                $sale['whatsapp'] = $numero;
            }
        }
        foreach (['servicios', 'preguntas', 'agenda_cerrado'] as $k) {
            if (($v = $texto($k)) !== null) {
                $sale[$k] = mb_substr(sanitize_textarea_field($v), 0, 20000);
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
        if (($v = $texto('resumen_hora')) !== null && ctype_digit($v) && (int) $v <= 23) {
            $sale['resumen_hora'] = (int) $v;
        }
        if (($v = $texto('smtp_puerto')) !== null && in_array((int) $v, [25, 465, 587, 2525], true)) {
            $sale['smtp_puerto'] = (int) $v;
        }
        if (($v = $texto('smtp_servidor')) !== null) {
            $sale['smtp_servidor'] = preg_match('/^[a-z0-9.-]{0,253}$/i', $v) ? strtolower($v) : $antes['smtp_servidor'];
        }
        if (($v = $texto('telegram_chat')) !== null) {
            $sale['telegram_chat'] = preg_match('/^(-?\d{1,20})?$/', $v) ? $v : $antes['telegram_chat'];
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
        foreach (['agenda_paso' => [5, 240], 'agenda_pausa' => [0, 240], 'agenda_anticipo' => [0, 720], 'agenda_dias' => [1, 365], 'carro_horas' => [1, 48], 'comentario_dias' => [0, 30]] as $k => [$min, $max]) {
            if (($v = $texto($k)) !== null && ctype_digit($v) && (int) $v >= $min && (int) $v <= $max) {
                $sale[$k] = (int) $v;
            }
        }
        if (($v = $texto('google_calendario')) !== null) {
            $sale['google_calendario'] = $v === '' || is_email($v) ? $v : $antes['google_calendario'];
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

    /** Una por línea: Nombre | precio | minutos | detalle */
    public static function servicios() {
        $sale = [];
        foreach (preg_split('/\R/', (string) self::ver('servicios')) as $l) {
            $p = array_map('trim', explode('|', $l, 4)) + ['', '', '', ''];
            if ($p[0] !== '') {
                $sale[] = ['nombre' => $p[0], 'precio' => $p[1], 'minutos' => min(720, absint($p[2])), 'detalle' => $p[3]];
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

    /** Solo dígitos con código de país. Un celular chileno sin código (9 dígitos) recibe el 56. */
    public static function whatsapp($v) {
        $v = preg_replace('/\D/', '', $v);
        if ($v === '') {
            return '';
        }
        if (strlen($v) === 9 && $v[0] === '9') {
            $v = '56' . $v;
        }
        return strlen($v) >= 10 && strlen($v) <= 15 ? $v : null;
    }

    private static function error($campo, $mensaje) {
        if (function_exists('add_settings_error')) {
            add_settings_error(self::OPCION, $campo, $mensaje);
        }
    }
}
