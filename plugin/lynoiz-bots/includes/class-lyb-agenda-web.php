<?php
defined('ABSPATH') || exit;

/** Página para agendar y cancelar, el código corto [lynoiz_agenda] y la lista en el panel. */
class LYB_Agenda_Web {
    public static function iniciar() {
        add_shortcode('lynoiz_agenda', function () {
            return LYB_Ajustes::ver('agenda') ? self::caja() : '';
        });
        add_action('template_redirect', [__CLASS__, 'pagina'], 1);
        add_action('rest_api_init', [__CLASS__, 'rutas']);
        add_filter('lyb_respuesta_cliente', function ($r, $n, $mensaje) {
            if ($r !== null || !LYB_Ajustes::ver('agenda') || !LYB_Agenda::servicios() || !preg_match('/ (?:agend|reserv|pedir (?:una )?hora|tomar (?:una )?hora|una hora |cita |turno|horas? (?:disponible|libre|para (?:el|la|este|manana|hoy) )|(?:hay|tienen|tienes|tendran|quedan?) (?:alguna )?horas? (?!de |cierran|abren))/', $n)) {
                return $r;
            }
            return ['texto' => 'Puedes ver las horas libres y agendar ahora.', 'productos' => [], 'producto' => 0, 'botones' => [['tipo' => 'enlace', 'texto' => 'Agendar una hora', 'url' => LYB_Agenda::url()]]];
        }, 10, 3);
        add_filter('lyb_botones_servicio', function ($b, $lista) {
            foreach ($lista as $s) {
                if (LYB_Ajustes::ver('agenda') && $s['minutos'] >= 5) {
                    return array_merge([['tipo' => 'enlace', 'texto' => 'Agendar una hora', 'url' => LYB_Agenda::url(count($lista) === 1 ? ['servicio' => rawurlencode($s['nombre'])] : [])]], $b);
                }
            }
            return $b;
        }, 10, 2);
        add_action('admin_menu', function () {
            if (LYB_Ajustes::ver('agenda')) {
                add_submenu_page('lyb-asistente', 'Agenda', 'Agenda', LYB_Bot_Dueno::permiso(), 'lyb-agenda', [__CLASS__, 'panel'], 1);
            }
        }, 20);
        add_action('admin_post_lyb_cancelar', function () {
            if (!LYB_Bot_Dueno::puede()) {
                wp_die('No tienes permiso para esto.', '', ['response' => 403]);
            }
            $id = absint($_POST['id'] ?? 0);
            check_admin_referer("lyb_cancelar_$id");
            LYB_Agenda::cancelar($id, 'dueno');
            wp_safe_redirect(admin_url('admin.php?page=lyb-agenda'));
            exit;
        });
    }

    public static function rutas() {
        $activa = function () { return (bool) LYB_Ajustes::ver('agenda'); };
        register_rest_route('lyb/v1', '/horas', ['methods' => 'GET', 'permission_callback' => $activa, 'callback' => function ($q) {
            if (!LYB_Limite::pasa('horas', 90, 60)) {
                return new WP_Error('lyb_limite', 'Vas muy rápido. Espera un minuto.', ['status' => 429]);
            }
            $f = is_string($q['fecha']) ? $q['fecha'] : '';
            $s = is_string($q['servicio']) ? $q['servicio'] : '';
            $r = rest_ensure_response(['horas' => array_map(function ($t) { return ['inicio' => $t, 'texto' => wp_date('H:i', $t)]; }, LYB_Agenda::libres($s, $f))]);
            $r->header('Cache-Control', 'no-store');
            return $r;
        }]);
        register_rest_route('lyb/v1', '/reservar', ['methods' => 'POST', 'permission_callback' => $activa, 'callback' => function ($q) {
            if (is_scalar($q['sitio_web']) && (string) $q['sitio_web'] !== '') {
                return ['ok' => true];
            }
            if (!LYB_Limite::pasa('reservar', 12, HOUR_IN_SECONDS)) {
                return new WP_Error('lyb_limite', 'Hiciste muchos intentos. Espera un rato.', ['status' => 429]);
            }
            $r = LYB_Agenda::reservar($q->get_params());
            return is_wp_error($r) ? $r : ['ok' => true, 'texto' => 'Tu hora quedó confirmada: ' . LYB_Agenda::fecha($r->inicio) . '.', 'correo' => 'Te enviamos los detalles a ' . $r->correo . '.'];
        }]);
    }

    public static function pagina() {
        if (!isset($_GET['lyb_agenda']) || !LYB_Ajustes::ver('agenda')) {
            return;
        }
        nocache_headers();
        header('X-Robots-Tag: noindex');
        header('Referrer-Policy: no-referrer');
        $a = LYB_Ajustes::todo();
        $r = null;
        if (isset($_GET['codigo'])) {
            $r = LYB_Agenda::por_codigo(is_string($_GET['codigo']) ? sanitize_key(wp_unslash($_GET['codigo'])) : '');
            // Cancela solo con el botón: los antivirus de correo abren los enlaces por su cuenta.
            if ($r && $_SERVER['REQUEST_METHOD'] === 'POST' && $r->estado === 'confirmada' && $r->inicio > time()) {
                LYB_Agenda::cancelar($r->id, 'cliente');
                $r = LYB_Agenda::ver($r->id);
            }
        }
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Agendar en ' . esc_html($a['nombre']) . '</title><style>body{margin:0;background:#f4f4f2;color:#1c1c1c;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}header{background:' . esc_attr($a['color']) . ';color:' . esc_attr($a['color_texto']) . '}header a{display:block;max-width:640px;margin:0 auto;padding:18px 20px;color:inherit;text-decoration:none;font-weight:600;font-size:18px}main{max-width:640px;margin:0 auto;padding:28px 20px 60px}h1{margin:0 0 20px;font-size:26px;line-height:1.2}</style></head><body><header><a href="' . esc_url(home_url('/')) . '">' . esc_html($a['nombre']) . '</a></header><main>';
        if (!isset($_GET['codigo'])) {
            echo '<h1>Agenda tu hora</h1>' . self::caja();
        } elseif (!$r) {
            echo '<h1>No encontramos esa hora</h1><p>Revisa que el enlace esté completo. <a href="' . esc_url(LYB_Agenda::url()) . '">Agendar una hora</a></p>';
        } else {
            $boton = 'style="min-height:48px;padding:0 20px;border:0;border-radius:8px;background:' . esc_attr($a['color']) . ';color:' . esc_attr($a['color_texto']) . ';font:inherit;font-weight:600;cursor:pointer"';
            echo '<h1>' . ($r->estado === 'cancelada' ? 'Esta hora está cancelada' : ($r->inicio <= time() ? 'Esta hora ya pasó' : 'Tu hora')) . '</h1><p>' . esc_html($r->servicio) . '<br><strong>' . esc_html(ucfirst(LYB_Agenda::fecha($r->inicio))) . '</strong></p>';
            if ($r->estado === 'confirmada' && $r->inicio > time()) {
                echo '<form method="post"><button ' . $boton . '>Cancelar mi hora</button></form>';
            } else {
                echo '<p><a href="' . esc_url(LYB_Agenda::url()) . '">Agendar otra hora</a></p>';
            }
        }
        echo '</main></body></html>';
        exit;
    }

    private static function caja() {
        $a = LYB_Ajustes::todo();
        $s = LYB_Agenda::servicios();
        if (!$s) {
            return '<p>Por ahora no hay horas para agendar en línea.</p>';
        }
        $elegido = isset($_GET['servicio']) && is_string($_GET['servicio']) ? sanitize_text_field(wp_unslash($_GET['servicio'])) : '';
        $hoy = new DateTimeImmutable('today', wp_timezone());
        $h = '<form class="lyb-agenda" novalidate data-api="' . esc_url(rest_url('lyb/v1/')) . '" style="--lyb:' . esc_attr($a['color']) . ';--lyb-t:' . esc_attr($a['color_texto']) . '"><label>Servicio<select name="servicio">';
        foreach ($s as $x) {
            $h .= '<option value="' . esc_attr($x['nombre']) . '"' . selected($elegido, $x['nombre'], false) . '>' . esc_html($x['nombre'] . ' · ' . $x['minutos'] . ' min' . ($x['precio'] !== '' ? ' · ' . $x['precio'] : '')) . '</option>';
        }
        $h .= '</select></label><label>Día<input type="date" name="fecha" required min="' . $hoy->format('Y-m-d') . '" max="' . $hoy->modify('+' . (int) $a['agenda_dias'] . ' days')->format('Y-m-d') . '"></label>'
            . '<fieldset><legend>Hora</legend><div class="lyb-horas" aria-live="polite">Elige un día para ver las horas libres.</div></fieldset>'
            . '<label>Tu nombre<input name="nombre" autocomplete="name" maxlength="80" required></label><label>Correo<input type="email" name="correo" autocomplete="email" maxlength="120" required></label>'
            . '<label>Teléfono (opcional)<input type="tel" name="telefono" autocomplete="tel" maxlength="30"></label><label>¿Algo que debamos saber? (opcional)<textarea name="nota" maxlength="500" rows="2"></textarea></label>'
            . '<input name="sitio_web" tabindex="-1" autocomplete="off" aria-hidden="true" class="lyb-trampa"><p class="lyb-error" role="alert"></p><button type="submit">Confirmar hora</button></form>';
        return $h . '<style>' . file_get_contents(LYB_DIR . 'assets/agenda.css') . '</style><script>' . file_get_contents(LYB_DIR . 'assets/agenda.js') . '</script>';
    }

    public static function panel() {
        global $wpdb;
        echo '<div class="wrap"><h1>Agenda</h1><p>Enlace para tus clientes: <a href="' . esc_url(LYB_Agenda::url()) . '">' . esc_html(LYB_Agenda::url()) . '</a>. También puedes poner [lynoiz_agenda] en cualquier página.</p>';
        $filas = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . LYB_BD::tabla('reservas') . " WHERE estado='confirmada' AND fin > %d ORDER BY inicio LIMIT 200", time()));
        echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>Cuándo</th><th>Servicio</th><th>Cliente</th><th>Google</th><th></th></tr></thead><tbody>';
        foreach ($filas as $f) {
            echo '<tr><td>' . esc_html(ucfirst(LYB_Agenda::fecha($f->inicio))) . '</td><td>' . esc_html($f->servicio) . '</td><td>' . esc_html($f->nombre) . '<br>' . esc_html($f->correo) . '<br>' . esc_html($f->telefono) . ($f->nota ? '<br>' . esc_html($f->nota) : '') . '</td><td>'
                . esc_html(['no' => 'Sin conectar', 'crear' => 'Por subir', 'listo' => 'Al día', 'borrar' => 'Por borrar'][$f->google] ?? '') . '</td><td><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'Se cancelará la hora y se avisará al cliente por correo.\')"><input type="hidden" name="action" value="lyb_cancelar"><input type="hidden" name="id" value="' . (int) $f->id . '">';
            wp_nonce_field("lyb_cancelar_$f->id");
            echo '<button class="button">Cancelar hora</button></form></td></tr>';
        }
        echo ($filas ? '' : '<tr><td colspan="5">No hay horas agendadas.</td></tr>') . '</tbody></table></div></div>';
    }
}
