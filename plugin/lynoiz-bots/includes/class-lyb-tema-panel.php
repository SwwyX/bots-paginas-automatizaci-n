<?php
defined('ABSPATH') || exit;

/** Aspecto de nuestras pantallas en el panel: claro, oscuro o neón. Cada persona elige el suyo. Solo cambia colores: no carga nada extra. */
class LYB_Tema_Panel {
    const META = 'lyb_tema_panel';
    const TEMAS = ['claro' => 'Claro', 'oscuro' => 'Oscuro', 'neon' => 'Neón'];

    public static function iniciar() {
        add_action('admin_post_lyb_tema', [__CLASS__, 'guardar']);
        add_filter('admin_body_class', function ($clases) {
            $t = self::actual();
            return $t === 'claro' || !self::nuestra() ? $clases : "$clases lyb-noche lyb-$t";
        });
    }

    public static function actual() {
        $t = get_user_meta(get_current_user_id(), self::META, true);
        return is_string($t) && isset(self::TEMAS[$t]) ? $t : 'claro';
    }

    private static function nuestra() {
        $p = function_exists('get_current_screen') ? get_current_screen() : null;
        return $p && (strpos($p->id, 'lyb-') !== false || strpos($p->id, 'lynoiz-bots') !== false);
    }

    /** Las variables de color del negocio. El neón parte del mismo color; si es negro, blanco o gris no tiene tono, y se usa verde. */
    public static function colores() {
        $c = LYB_Ajustes::ver('color');
        $rgb = preg_match('/^#[0-9a-f]{6}$/i', $c) ? array_map('hexdec', str_split(substr($c, 1), 2)) : [0, 0, 0];
        return "--lyb:$c;--lyb-t:" . LYB_Ajustes::ver('color_texto') . ';--lyb-tono:' . (max($rgb) - min($rgb) < 30 ? '#00b050' : $c);
    }

    /** Los tres botones de la cabecera. */
    public static function elegir() {
        $t = self::actual();
        echo '<form class="lyb-aspecto" method="post" action="' . esc_url(admin_url('admin-post.php')) . '" role="group" aria-label="Aspecto del panel"><input type="hidden" name="action" value="lyb_tema">';
        wp_nonce_field('lyb_tema');
        foreach (self::TEMAS as $k => $n) {
            echo '<button name="tema" value="' . esc_attr($k) . '" aria-pressed="' . ($k === $t ? 'true' : 'false') . '">' . esc_html($n) . '</button>';
        }
        echo '</form>';
    }

    public static function guardar() {
        if (!LYB_Bot_Dueno::puede()) {
            wp_die('No tienes permiso.', '', ['response' => 403]);
        }
        check_admin_referer('lyb_tema');
        $t = isset($_POST['tema']) && is_string($_POST['tema']) ? sanitize_key(wp_unslash($_POST['tema'])) : '';
        if (isset(self::TEMAS[$t])) {
            update_user_meta(get_current_user_id(), self::META, $t);
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=lyb-asistente'));
        exit;
    }
}
