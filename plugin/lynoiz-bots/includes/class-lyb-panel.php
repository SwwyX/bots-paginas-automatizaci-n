<?php
defined('ABSPATH') || exit;

/** Pantalla de ajustes y registro de avisos en el panel de WordPress. */
class LYB_Panel {
    public static function iniciar() {
        if (!is_admin()) {
            return;
        }
        add_action('admin_menu', function () {
            add_menu_page('Asistente del negocio', 'Asistente', LYB_Bot_Dueno::permiso(), 'lyb-asistente', ['LYB_Bot_Dueno', 'pantalla'], 'dashicons-format-chat', 3);
            add_submenu_page('lyb-asistente', 'Asistente del negocio', 'Mi negocio', LYB_Bot_Dueno::permiso(), 'lyb-asistente', ['LYB_Bot_Dueno', 'pantalla']);
            add_submenu_page('lyb-asistente', 'Ajustes y avisos', 'Ajustes y avisos', 'manage_options', 'lynoiz-bots', [__CLASS__, 'pantalla']);
        });
        add_action('admin_init', function () {
            register_setting('lyb', LYB_Ajustes::OPCION, ['type' => 'array', 'sanitize_callback' => ['LYB_Ajustes', 'limpiar'], 'autoload' => false]);
        });
        add_action('admin_post_lyb_accion', [__CLASS__, 'accion']);
    }

    public static function accion() {
        if (!current_user_can('manage_options')) {
            wp_die('No tienes permiso para esto.', '', ['response' => 403]);
        }
        check_admin_referer('lyb_accion');
        $que = sanitize_key($_POST['que'] ?? '');
        $res = 'nada';
        if ($que === 'probar') {
            LYB_Avisos::dueno('prueba', 'prueba-' . wp_generate_uuid4(), 'Aviso de prueba',
                '<h2>Funciona</h2><p>Este es un aviso de prueba. Los avisos de tu negocio llegarán así.</p>', 'Aviso de prueba: funciona.');
            LYB_Avisos::procesar();
            $res = 'probado';
        } elseif ($que === 'google') {
            delete_transient('lyb_google_token');
            $g = LYB_Google::ocupado(time(), time() + DAY_IN_SECONDS);
            set_transient('lyb_prueba_google', is_wp_error($g) ? $g->get_error_message() : 'ok', 60);
            is_wp_error($g) || delete_option('lyb_google_error');
            $res = 'google';
        } elseif ($que === 'caja') {
            $res = LYB_Caja::poner_tope() ? 'caja' : 'nada';
        } elseif ($que === 'respaldo') {
            $res = LYB_Respaldo::programar() ? 'respaldo' : 'respaldo-no';
        } elseif ($que === 'planilla') {
            delete_transient('lyb_google_token');
            $g = LYB_Planilla::anotados(LYB_Ajustes::ver('planilla'));
            set_transient('lyb_prueba_planilla', is_wp_error($g) ? $g->get_error_message() : 'ok', 60);
        } elseif (in_array($que, ['base', 'copiar', 'cargar'], true)) {
            $res = LYB_Base::accion($que);
        } elseif ($que === 'reintentar') {
            LYB_Avisos::reintentar_fallidos();
            LYB_Avisos::procesar();
            $res = 'reintentado';
        }
        $vuelve = ['google' => 'google', 'planilla' => 'google', 'respaldo' => 'respaldo', 'caja' => 'avisos'][$que] ?? (strpos($res, 'base') === 0 ? 'negocio' : 'registro');
        wp_safe_redirect(admin_url('admin.php?page=lynoiz-bots&res=' . $res . '#' . $vuelve));
        exit;
    }

    private static function campo($k, $etiqueta, $tipo = 'text', $ayuda = '', $opciones = []) {
        $v = LYB_Ajustes::todo()[$k];
        $n = LYB_Ajustes::OPCION . "[$k]";
        $id = "lyb_$k";
        echo '<tr><th scope="row"><label for="' . esc_attr($id) . '">' . esc_html($etiqueta) . '</label></th><td>';
        if ($tipo === 'si') {
            echo '<input type="hidden" name="' . esc_attr($n) . '" value="0"><input type="checkbox" id="' . esc_attr($id) . '" name="' . esc_attr($n) . '" value="1" ' . checked($v, 1, false) . '>';
        } elseif ($tipo === 'lista') {
            echo '<select id="' . esc_attr($id) . '" name="' . esc_attr($n) . '">';
            foreach ($opciones as $o => $t) {
                echo '<option value="' . esc_attr($o) . '" ' . selected((string) $v, (string) $o, false) . '>' . esc_html($t) . '</option>';
            }
            echo '</select>';
        } elseif ($tipo === 'parrafo') {
            echo '<textarea class="large-text" rows="5" id="' . esc_attr($id) . '" name="' . esc_attr($n) . '">' . esc_textarea($v) . '</textarea>';
        } elseif ($tipo === 'secreto') {
            $hay = LYB_Ajustes::ver($k) !== '';
            echo '<input type="password" class="regular-text" autocomplete="new-password" id="' . esc_attr($id) . '" name="' . esc_attr($n) . '" value="" placeholder="' . ($hay ? 'Guardada. Escribe aquí solo para cambiarla' : '') . '">';
            if ($hay) {
                echo ' <label><input type="checkbox" name="' . esc_attr(LYB_Ajustes::OPCION . "[{$k}_borrar]") . '" value="1"> Quitar</label>';
            }
        } else {
            echo '<input type="' . esc_attr($tipo) . '" class="' . ($tipo === 'color' ? '' : 'regular-text') . '" id="' . esc_attr($id) . '" name="' . esc_attr($n) . '" value="' . esc_attr($v) . '">';
        }
        echo ($ayuda ? '<p class="description">' . esc_html($ayuda) . '</p>' : '') . '</td></tr>';
    }

    private static function boton($que, $texto) {
        // El botón va dentro de su sección, que ya está en otro formulario; por eso el suyo se escribe al final de la página.
        self::$formularios[$que] = true;
        echo '<button class="button" form="lyb-hacer-' . esc_attr($que) . '">' . esc_html($texto) . '</button> ';
    }

    private static $formularios = [];

    private static function formularios() {
        foreach (array_keys(self::$formularios) as $que) {
            echo '<form method="post" id="lyb-hacer-' . esc_attr($que) . '" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="lyb_accion"><input type="hidden" name="que" value="' . esc_attr($que) . '">';
            wp_nonce_field('lyb_accion', '_wpnonce', false);
            echo '</form>';
        }
    }

    /** Las secciones de la pantalla, en orden: ancla => [título, ícono, para qué sirve]. */
    const SECCIONES = [
        'negocio' => ['Tu negocio', 'store', 'Lo que el bot dice de tu negocio y los colores que usa.'],
        'bot' => ['Bot para clientes', 'format-chat', 'El chat que ven tus clientes en la página.'],
        'avisos' => ['Avisos', 'bell', 'Qué te avisamos a ti y qué le llega a tus clientes.'],
        'agenda' => ['Agenda de horas', 'calendar-alt', 'Para que tus clientes reserven solos.'],
        'google' => ['Google', 'cloud', 'Conecta tu calendario y, si quieres, una planilla.'],
        'correo' => ['Correo', 'email-alt', 'Desde qué cuenta salen los correos.'],
        'telegram' => ['Telegram', 'smartphone', 'Opcional: recibe los avisos en tu teléfono, gratis.'],
        'respaldo' => ['Respaldo', 'shield', 'Vigila que existan copias de tu sitio.'],
        'registro' => ['Últimos avisos', 'list-view', 'Lo que se envió y lo que falló.'],
        'bases' => ['Reutilizar en otra página', 'admin-page', 'Los datos de contacto y las claves de cada negocio no se copian ni se cambian.'],
    ];

    private static function seccion($k) {
        [$titulo, , $para] = self::SECCIONES[$k];
        echo '<section class="lyb-tarjeta lyb-sec" id="' . esc_attr($k) . '"><h2>' . esc_html($titulo) . '</h2><p class="lyb-para">' . esc_html($para) . '</p>';
    }

    public static function pantalla() {
        global $wpdb;
        $horas = [];
        for ($h = 0; $h < 24; $h++) {
            $horas[$h] = sprintf('%02d:00', $h);
        }
        echo '<div class="wrap lyb-pagina lyb-ajustes" style="' . esc_attr(LYB_Tema_Panel::colores()) . '"><header class="lyb-cabeza"><p>' . esc_html(LYB_Ajustes::ver('nombre')) . '</p><h1>Ajustes y avisos</h1>';
        LYB_Tema_Panel::elegir();
        echo '</header><hr class="wp-header-end">';
        settings_errors(LYB_Ajustes::OPCION);
        if (isset($_GET['settings-updated']) && get_settings_errors(LYB_Ajustes::OPCION)) {
            echo '<div class="notice notice-info"><p>Lo demás quedó guardado.</p></div>';
        }
        if (isset($_GET['settings-updated']) && !get_settings_errors(LYB_Ajustes::OPCION)) {
            echo '<div class="notice notice-success"><p>Cambios guardados.</p></div>';
        }
        $res = sanitize_key(wp_unslash($_GET['res'] ?? ''));
        LYB_Base::aviso($res);
        if (strpos($res, 'respaldo') === 0) {
            echo '<div class="notice notice-' . ($res === 'respaldo' ? 'success' : 'error') . '"><p>' . ($res === 'respaldo' ? 'Copias programadas.' : 'No se pudieron programar las copias. Revisa UpdraftPlus.') . '</p></div>';
        }
        if (!get_option('timezone_string')) {
            echo '<div class="notice notice-warning"><p>Falta elegir la ciudad del negocio en <a href="' . esc_url(admin_url('options-general.php')) . '">Ajustes → Generales → Zona horaria</a>. Sin eso, la agenda y las ventas del día pueden quedar a otra hora.</p></div>';
        }
        if (LYB_Caja::activa() && !LYB_Caja::con_tope()) {
            echo '<div class="notice notice-warning"><div style="padding:8px 0">La caja puede vender productos sin stock. ';
            self::boton('caja', 'Impedir ventas sin stock');
            echo '</div></div>';
        } elseif ($res === 'caja') {
            echo '<div class="notice notice-success"><p>Listo: la caja ya no vende más de lo que hay.</p></div>';
        }
        if ($g = get_transient('lyb_prueba_google')) {
            delete_transient('lyb_prueba_google');
            echo '<div class="notice notice-' . ($g === 'ok' ? 'success' : 'error') . '"><p>' . esc_html($g === 'ok' ? 'Google Calendar está conectado y puedo ver tus horas ocupadas.' : "Google Calendar: $g") . '</p></div>';
        }
        if ($g = get_transient('lyb_prueba_planilla')) {
            delete_transient('lyb_prueba_planilla');
            echo '<div class="notice notice-' . ($g === 'ok' ? 'success' : 'error') . '"><p>' . esc_html($g === 'ok' ? 'Puedo abrir la planilla. El próximo pedido se anotará ahí.' : "Planilla: $g") . '</p></div>';
        }
        // Sin JavaScript se ven todas las secciones seguidas y estos enlaces bajan a cada una.
        echo '<div class="lyb-dos"><nav class="lyb-tarjeta lyb-indice" aria-label="Secciones">';
        foreach (self::SECCIONES as $k => [$t, $icono]) {
            echo '<a href="#' . esc_attr($k) . '"><span class="dashicons dashicons-' . esc_attr($icono) . '" aria-hidden="true"></span>' . esc_html($t) . '</a>';
        }
        echo '</nav><div class="lyb-secciones"><form method="post" action="options.php">';
        settings_fields('lyb');
        self::seccion('negocio');
        echo '<table class="form-table" role="presentation">';
        self::campo('nombre', 'Nombre');
        self::campo('color', 'Color principal', 'color');
        self::campo('color_texto', 'Color del texto sobre el principal', 'color');
        self::campo('whatsapp', 'WhatsApp', 'text', 'Con código de país. Ejemplo: +56 9 1234 5678.');
        self::campo('correo_dueno', 'Correo donde llegan los avisos', 'text', 'Puedes poner más de uno, separados por coma.');
        self::campo('horario', 'Horario', 'text', 'Ejemplo: lunes a viernes de 9:00 a 18:00.');
        self::campo('direccion', 'Dirección');
        self::campo('servicios', 'Servicios', 'parrafo', 'Uno por línea: Nombre | precio | duración | detalle. Ejemplo: Corte de pelo | $12.000 | 45 | Incluye lavado. La duración va en minutos, y también sirve «1 hora».');
        echo '</table></section>';
        self::seccion('bot');
        echo '<table class="form-table" role="presentation">';
        self::campo('bot_cliente', 'Mostrar en la página', 'si');
        self::campo('bot_saludo', 'Saludo', 'text', 'Si lo dejas vacío dice: Hola, ¿en qué te ayudo?');
        self::campo('bot_lado', 'Lado de la pantalla', 'lista', '', ['derecha' => 'Derecha', 'izquierda' => 'Izquierda']);
        self::campo('preguntas', 'Preguntas frecuentes', 'parrafo', 'Una por línea: ¿Pregunta? = Respuesta. El bot responde con tu texto tal cual. Lo que no esté aquí ni en la tienda, lo deriva a una persona.');
        if (class_exists('WooCommerce')) {
            self::campo('pedido_whatsapp', 'Pedir varios productos por WhatsApp', 'si', 'El cliente arma su lista en el chat y te llega escrita. Necesita tu número de WhatsApp.');
        }
        echo '</table></section>';
        self::seccion('avisos');
        if (!class_exists('WooCommerce')) {
            echo '<p>Los avisos de pedidos, stock y ventas necesitan WooCommerce, que no está activo en este sitio.</p>';
        } else {
            echo '<table class="form-table" role="presentation">';
            self::campo('aviso_pedido', 'Pedido nuevo', 'si');
            self::campo('aviso_caja', 'Avisar también las ventas del local', 'si');
            self::campo('aviso_stock_bajo', 'Producto que se está acabando', 'si', 'El mínimo se define en WooCommerce, general o por producto.');
            self::campo('aviso_agotado', 'Producto agotado', 'si');
            self::campo('aviso_volvio', 'Producto que volvió a tener stock', 'si');
            self::campo('resumen', 'Resumen de ventas', 'lista', '', ['no' => 'No enviar', 'diario' => 'Todos los días', 'semanal' => 'Los lunes']);
            self::campo('resumen_hora', 'Hora del resumen', 'lista', 'Hora del sitio: ' . wp_timezone_string() . '.', $horas);
            self::campo('carro', 'Recordar carros abandonados', 'si', 'Agrega una casilla en el pago. Solo le escribe, una vez, a quien la marque.');
            self::campo('carro_horas', 'Enviar el recordatorio después de (horas)', 'number');
            self::campo('avisame', '«Avísame cuando vuelva» en productos agotados', 'si', 'El cliente deja su correo y le llega un solo aviso cuando repones.');
            self::campo('comentario_url', 'Enlace para comentar en Google', 'text', 'Opcional. Está en tu perfil de empresa de Google, en «Pedir opiniones». Si lo pones, cada comprador recibe un solo correo pidiendo su opinión.');
            self::campo('comentario_dias', 'Pedir el comentario después de completar el pedido (días)', 'number');
            echo '</table>';
        }
        echo '</section>';
        self::seccion('agenda');
        echo '<table class="form-table" role="presentation">';
        self::campo('agenda', 'Recibir reservas', 'si', 'Se agendan los servicios que tengan minutos en «Tu negocio», Servicios.');
        self::campo('agenda_horas', 'Horario de atención', 'parrafo', 'Una línea por día o grupo. Ejemplo: lunes a viernes: 09:00-13:00, 15:00-18:00.');
        self::campo('agenda_cerrado', 'Días sin atención', 'parrafo', 'Uno por línea: 18/09/2026, o un rango: 18/09/2026 al 21/09/2026. También sirve «18 de septiembre».');
        self::campo('agenda_paso', 'Ofrecer horas cada (minutos)', 'number');
        self::campo('agenda_pausa', 'Descanso entre horas (minutos)', 'number');
        self::campo('agenda_anticipo', 'Anticipación mínima (horas)', 'number');
        self::campo('agenda_dias', 'Hasta cuántos días adelante', 'number');
        echo '</table></section>';
        self::seccion('google');
        echo '<table class="form-table" role="presentation">';
        self::campo('google_clave', 'Clave de Google', 'secreto', 'El contenido completo del archivo .json. Se guarda cifrada.' . (LYB_Google::correo_servicio() ? ' Comparte tu calendario y tu planilla con: ' . LYB_Google::correo_servicio() : ''));
        self::campo('google_calendario', 'ID del calendario de Google', 'text', 'Normalmente es tu correo de Gmail. Está en la configuración del calendario.');
        if (class_exists('WooCommerce')) {
            self::campo('planilla', 'Planilla de pedidos (opcional)', 'text', 'Déjalo vacío si no la usas: tus pedidos ya están aquí y se descargan en Excel desde Asistente. Si pegas la dirección de una planilla de Google Sheets, cada pedido nuevo se copia ahí.');
        }
        echo '</table>';
        if ($e = get_option('lyb_google_error')) {
            echo '<div class="notice notice-error inline"><p>Google Calendar: ' . esc_html($e) . '</p></div>';
        }
        echo '<p class="lyb-hacer">';
        if (LYB_Google::conectado()) {
            self::boton('google', 'Probar Google Calendar');
        }
        if (class_exists('WooCommerce') && LYB_Planilla::conectada()) {
            self::boton('planilla', 'Probar planilla');
        }
        echo '</p></section>';
        self::seccion('correo');
        echo '<table class="form-table" role="presentation">';
        self::campo('correo_via', 'Envío', 'lista', 'Con el envío del hosting los correos suelen caer en spam. Es mejor conectar una cuenta.', ['wordpress' => 'El del hosting', 'smtp' => 'Cuenta propia (Brevo, Gmail u otra)']);
        self::campo('smtp_servidor', 'Servidor', 'text', 'Brevo: smtp-relay.brevo.com. Gmail: smtp.gmail.com.');
        self::campo('smtp_puerto', 'Puerto', 'lista', '', [587 => '587 (recomendado)', 465 => '465', 2525 => '2525', 25 => '25']);
        self::campo('smtp_usuario', 'Usuario');
        self::campo('smtp_clave', 'Clave', 'secreto', 'Se guarda cifrada.');
        self::campo('smtp_remitente', 'Correo que aparece como remitente', 'email');
        self::campo('correo_tope', 'Correos que permite tu plan al día', 'number', 'Brevo gratis: 300. Si contratas un plan sin tope diario, pon 0.' . (LYB_Correo::tope() ? ' Hoy han salido ' . LYB_Correo::usados() . '.' : ''));
        echo '</table></section>';
        self::seccion('telegram');
        echo '<table class="form-table" role="presentation">';
        self::campo('telegram_token', 'Clave del bot', 'secreto', 'Te la entrega @BotFather al crear el bot. Se guarda cifrada.');
        self::campo('telegram_chat', 'Número de tu chat');
        echo '</table></section>';
        self::seccion('respaldo');
        echo '<table class="form-table" role="presentation">';
        self::campo('respaldo', 'Copias del sitio', 'lista', 'Las hace UpdraftPlus. Aquí se vigila que existan y se avisa si fallan. Después de guardar, usa el botón «Programar copias».', ['diario' => 'Todos los días', '4horas' => 'Datos cada 4 horas y archivos todos los días', 'no' => 'No vigilar']);
        echo '</table><p class="lyb-hacer">';
        if (LYB_Respaldo::activo() && LYB_Ajustes::ver('respaldo') !== 'no') {
            self::boton('respaldo', 'Programar copias');
        }
        echo '</p></section>';
        echo '<div class="lyb-guardar">';
        submit_button('Guardar cambios', 'primary large', 'submit', false);
        echo '</div></form>';
        self::seccion('registro');
        echo '<p class="lyb-hacer">';
        self::boton('probar', 'Enviar aviso de prueba');
        self::boton('reintentar', 'Reintentar los que fallaron');
        echo '</p><div class="lyb-ancho"><table class="widefat striped"><thead><tr><th>Fecha</th><th>Aviso</th><th>Por</th><th>Estado</th></tr></thead><tbody>';
        $filas = $wpdb->get_results('SELECT asunto,canal,estado,error,creado FROM ' . LYB_BD::tabla('avisos') . ' ORDER BY id DESC LIMIT 30');
        $estados = ['espera' => 'En espera', 'enviando' => 'Enviando', 'enviado' => 'Enviado', 'fallo' => 'Falló'];
        foreach ($filas as $f) {
            echo '<tr><td>' . esc_html(wp_date('d/m/Y H:i', $f->creado)) . '</td><td>' . esc_html($f->asunto) . '</td><td>' . esc_html(['correo' => 'Correo', 'telegram' => 'Telegram'][$f->canal] ?? $f->canal) . '</td><td><span class="lyb-estado lyb-' . esc_attr($f->estado) . '">'
                . esc_html($estados[$f->estado] ?? $f->estado) . '</span>' . ($f->error ? ' ' . esc_html($f->error) : '') . '</td></tr>';
        }
        echo $filas ? '' : '<tr><td colspan="4">Todavía no hay avisos.</td></tr>';
        echo '</tbody></table></div></section>';
        self::seccion('bases');
        LYB_Base::pantalla();
        echo '</section></div></div>';
        self::formularios();
        echo '<script>' . file_get_contents(LYB_DIR . 'assets/ajustes.js') . '</script></div>'; // phpcs:ignore -- archivo propio
    }
}
