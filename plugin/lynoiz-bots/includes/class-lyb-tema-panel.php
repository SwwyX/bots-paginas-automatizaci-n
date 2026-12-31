<?php
defined('ABSPATH') || exit;

/** Aspecto de nuestras pantallas en el panel: claro, oscuro o neón, y seis colores. Cada persona elige el suyo. */
class LYB_Tema_Panel {
    const META = 'lyb_tema_panel';
    const META_COLOR = 'lyb_color_panel';
    const COLORES = ['morado' => 'Morado', 'azul' => 'Azul', 'celeste' => 'Celeste', 'rosado' => 'Rosado', 'naranjo' => 'Naranjo', 'verde' => 'Verde'];
    const TEMAS = ['claro' => 'Claro', 'oscuro' => 'Oscuro', 'neon' => 'Neón'];

    public static function iniciar() {
        add_action('admin_post_lyb_tema', [__CLASS__, 'guardar']);
        add_filter('admin_body_class', function ($clases) {
            $t = self::actual();
            return !self::nuestra() ? $clases : "$clases lyb-app lyb-c-" . self::color() . ($t === 'claro' ? '' : " lyb-noche lyb-$t");
        });
    }

    public static function actual() {
        $t = get_user_meta(get_current_user_id(), self::META, true);
        return is_string($t) && isset(self::TEMAS[$t]) ? $t : 'claro';
    }

    public static function color() {
        $c = get_user_meta(get_current_user_id(), self::META_COLOR, true);
        return is_string($c) && isset(self::COLORES[$c]) ? $c : 'morado';
    }

    private static function nuestra() {
        $p = function_exists('get_current_screen') ? get_current_screen() : null;
        return $p && (strpos($p->id, 'lyb-') !== false || strpos($p->id, 'lynoiz-bots') !== false);
    }

    /** Menú propio, barra de arriba y título de cada pantalla. El menú de WordPress se esconde solo aquí, con un enlace para volver. */
    public static function cabeza($pagina, $titulo, $acento, $bajo) {
        $u = wp_get_current_user();
        $yo = $u->first_name ?: $u->display_name;
        $enlace = function ($url, $icono, $t, $aqui = false) {
            return '<a href="' . esc_url($url) . '"' . ($aqui ? ' aria-current="page"' : '') . '><i class="dashicons dashicons-' . esc_attr($icono) . '" aria-hidden="true"></i><span>' . esc_html($t) . '</span></a>';
        };
        $h = '';
        $aqui = '';
        $vende = LYB_Vendedor::soy();
        foreach ($vende ? ['lyb-vender' => ['cart', 'Vender']] : ['lyb-asistente' => ['chart-bar', 'Mi negocio'], 'lyb-costos' => ['money-alt', 'Costos'], 'lyb-agenda' => ['calendar-alt', 'Agenda'], 'lynoiz-bots' => ['admin-generic', 'Ajustes']] as $k => [$icono, $t]) {
            $aqui = $k === $pagina ? $t : $aqui;
            // Solo las que existen en este sitio y esta persona puede abrir.
            $url = function_exists('menu_page_url') ? menu_page_url($k, false) : '';
            $h .= $url ? $enlace(html_entity_decode($url), $icono, $t, $k === $pagina) : '';
        }
        // Al apuntar un botón del menú, el navegador va pidiendo esa pantalla: al hacer clic ya llegó. Los que no conocen esto lo ignoran.
        echo '<script type="speculationrules">{"prefetch":[{"source":"document","where":{"selector_matches":".lyb-riel a[href*=\\"page=\\"]"},"eagerness":"moderate"}]}</script>';
        echo '<nav class="lyb-riel" aria-label="Asistente"><b class="lyb-marca" aria-hidden="true">' . esc_html(self::letra(LYB_Ajustes::ver('nombre'))) . '</b>' . $h . '<hr>' . $enlace(home_url('/'), 'store', 'Mi página') . ($vende ? $enlace(wp_logout_url(), 'exit', 'Salir') : $enlace(admin_url(), 'wordpress', 'WordPress')) . '</nav>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $enlace escapa todo.
        echo '<div class="lyb-barra"><p class="lyb-miga"><b>' . esc_html(LYB_Ajustes::ver('nombre')) . '</b><span>' . esc_html($aqui) . '</span></p><p class="lyb-hoy">' . esc_html(ucfirst(preg_replace('/ a las .*$/', '', LYB_Agenda::fecha(time())))) . '</p>';
        self::elegir();
        echo '<p class="lyb-yo"><b aria-hidden="true">' . esc_html(self::letra($yo)) . '</b>' . esc_html($yo) . '</p></div>';
        echo '<header class="lyb-cabeza"><h1>' . esc_html($titulo) . ' <em>' . esc_html($acento === 'yo' ? $yo : $acento) . '</em></h1><p>' . esc_html($bajo) . '</p></header><hr class="wp-header-end">';
    }

    private static function letra($t) {
        return mb_strtoupper(mb_substr(trim($t), 0, 1));
    }

    /** Los botones de color y de aspecto. */
    public static function elegir() {
        $t = self::actual();
        echo '<form class="lyb-colores" method="post" action="' . esc_url(admin_url('admin-post.php')) . '" role="group" aria-label="Color del panel"><input type="hidden" name="action" value="lyb_tema">';
        wp_nonce_field('lyb_tema', '_wpnonce', true);
        foreach (self::COLORES as $k => $n) {
            echo '<button name="color" value="' . esc_attr($k) . '" class="lyb-c-' . esc_attr($k) . '" title="' . esc_attr($n) . '" aria-label="' . esc_attr($n) . '" aria-pressed="' . ($k === self::color() ? 'true' : 'false') . '"></button>';
        }
        echo '</form>';
        echo '<form class="lyb-aspecto" method="post" action="' . esc_url(admin_url('admin-post.php')) . '" role="group" aria-label="Aspecto del panel"><input type="hidden" name="action" value="lyb_tema">';
        wp_nonce_field('lyb_tema');
        foreach (self::TEMAS as $k => $n) {
            echo '<button name="tema" value="' . esc_attr($k) . '" aria-pressed="' . ($k === $t ? 'true' : 'false') . '">' . esc_html($n) . '</button>';
        }
        echo '</form>';
    }

    public static function guardar() {
        if (!LYB_Bot_Dueno::puede() && !LYB_Vendedor::soy()) {
            wp_die('No tienes permiso.', '', ['response' => 403]);
        }
        check_admin_referer('lyb_tema');
        $t = isset($_POST['tema']) && is_string($_POST['tema']) ? sanitize_key(wp_unslash($_POST['tema'])) : '';
        if (isset(self::TEMAS[$t])) {
            update_user_meta(get_current_user_id(), self::META, $t);
        }
        $c = isset($_POST['color']) && is_string($_POST['color']) ? sanitize_key(wp_unslash($_POST['color'])) : '';
        if (isset(self::COLORES[$c])) {
            update_user_meta(get_current_user_id(), self::META_COLOR, $c);
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=lyb-asistente'));
        exit;
    }
}
