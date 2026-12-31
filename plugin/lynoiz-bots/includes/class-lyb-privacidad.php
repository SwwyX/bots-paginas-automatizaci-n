<?php
defined('ABSPATH') || exit;

/** Datos de una persona: verlos o borrarlos desde Herramientas, Exportar o Borrar datos personales. */
class LYB_Privacidad {
    public static function iniciar() {
        add_filter('wp_privacy_personal_data_exporters', function ($x) {
            return $x + ['lynoiz-bots' => ['exporter_friendly_name' => 'Asistente del negocio', 'callback' => [__CLASS__, 'exportar']]];
        });
        add_filter('wp_privacy_personal_data_erasers', function ($x) {
            return $x + ['lynoiz-bots' => ['eraser_friendly_name' => 'Asistente del negocio', 'callback' => [__CLASS__, 'borrar']]];
        });
        add_action('admin_init', function () {
            wp_add_privacy_policy_content('Asistente del negocio', '<p>Si dejas tus datos en el chat, los usamos solo para contactarte. Si reservas una hora, guardamos tu nombre, correo, teléfono y la hora, y la hora puede anotarse en el Google Calendar del negocio. Si compras, el pedido puede anotarse en una planilla de Google del negocio. Si marcas la casilla al pagar, guardamos tu correo y tu carro para enviarte un único recordatorio, y puedes darte de baja desde ese correo. Si pides que te avisemos cuando vuelva un producto, guardamos tu correo hasta avisarte, y como máximo 180 días. Después de una compra podemos enviarte un correo para pedir tu opinión. Del chat solo contamos los temas más preguntados: lo que escribes no se guarda ni se envía a servicios de inteligencia artificial.</p>');
        });
    }

    public static function exportar($correo, $pagina = 1) {
        global $wpdb;
        $sale = [];
        $poner = function ($grupo, $nombre, $id, $datos) use (&$sale) {
            $d = [];
            foreach (array_filter($datos, 'strlen') as $k => $v) {
                $d[] = ['name' => $k, 'value' => $v];
            }
            $sale[] = ['group_id' => "lyb-$grupo", 'group_label' => $nombre, 'item_id' => "lyb-$grupo-$id", 'data' => $d];
        };
        foreach (self::filas('interesados', 'contacto', $correo) as $f) {
            $poner('interesados', 'Solicitudes de contacto', $f->id, ['Fecha' => wp_date('d/m/Y H:i', $f->creado), 'Nombre' => $f->nombre, 'Contacto' => $f->contacto, 'Sobre' => $f->sobre, 'Mensaje' => $f->mensaje]);
        }
        foreach (self::filas('reservas', 'correo', $correo) as $f) {
            $poner('reservas', 'Horas reservadas', $f->id, ['Hora' => wp_date('d/m/Y H:i', $f->inicio), 'Servicio' => $f->servicio, 'Nombre' => $f->nombre, 'Correo' => $f->correo, 'Teléfono' => $f->telefono, 'Nota' => $f->nota, 'Estado' => $f->estado]);
        }
        foreach (self::filas('carros', 'correo', $correo) as $f) {
            $poner('carros', 'Compras sin terminar', $f->id, ['Fecha' => wp_date('d/m/Y H:i', $f->creado), 'Correo' => $f->correo, 'Total' => (string) (float) $f->total, 'Estado' => $f->estado]);
        }
        foreach (self::filas('esperas', 'correo', strtolower($correo)) as $f) {
            $poner('esperas', 'Avisos de productos que vuelven', $f->id, ['Fecha' => wp_date('d/m/Y H:i', $f->creado), 'Correo' => $f->correo, 'Producto' => get_the_title($f->producto)]);
        }
        return ['data' => $sale, 'done' => true];
    }

    private static function filas($tabla, $campo, $correo) {
        global $wpdb;
        return $correo === '' ? [] : $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . LYB_BD::tabla($tabla) . " WHERE $campo=%s ORDER BY id", $correo));
    }

    public static function borrar($correo, $pagina = 1) {
        global $wpdb;
        $n = 0;
        $queda = 0;
        if (is_email($correo)) {
            $queda = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . LYB_BD::tabla('reservas') . " WHERE correo=%s AND estado='confirmada' AND fin > %d", $correo, time()));
            $n += (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . LYB_BD::tabla('reservas') . " WHERE correo=%s AND NOT (estado='confirmada' AND fin > %d)", $correo, time()));
            $n += (int) $wpdb->delete(LYB_BD::tabla('interesados'), ['contacto' => $correo]);
            $n += (int) $wpdb->delete(LYB_BD::tabla('carros'), ['correo' => $correo]);
            $n += (int) $wpdb->delete(LYB_BD::tabla('esperas'), ['correo' => strtolower($correo)]);
            // Los avisos ya enviados también llevan sus datos.
            $wpdb->query($wpdb->prepare('DELETE FROM ' . LYB_BD::tabla('avisos') . " WHERE estado IN ('enviado','fallo') AND (destino=%s OR cuerpo LIKE %s)", $correo, '%' . $wpdb->esc_like($correo) . '%'));
        }
        return ['items_removed' => $n > 0, 'items_retained' => $queda > 0, 'done' => true,
            'messages' => array_merge($queda ? ['Tiene horas reservadas que aún no pasan. Cancélalas en Asistente, Agenda, y vuelve a borrar.'] : [],
                LYB_Planilla::conectada() ? ['Si compró, borra también sus filas en tu planilla de Google.'] : [])];
    }
}
