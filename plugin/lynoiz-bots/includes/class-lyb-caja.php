<?php
defined('ABSPATH') || exit;

/** La caja la pone WCPOS (gratis) y usa el mismo stock de WooCommerce. Aquí solo se revisa que no pueda vender de más. */
class LYB_Caja {
    public static function iniciar() {
        add_filter('rest_pre_dispatch', [__CLASS__, 'de_a_una'], 5, 3);
    }

    /**
     * El tope de WCPOS falla si varias cajas cobran en el mismo instante. Con este candado graban de a una.
     * La base lo suelta sola si la visita se corta, y a los 10 segundos la venta sigue igual.
     */
    public static function de_a_una($r, $servidor, $pide) {
        if ($r === null && !in_array($pide->get_method(), ['GET', 'HEAD', 'OPTIONS'], true) && preg_match('#^/wcpos/v\d+/(orders|push|payments|checkout)#', $pide->get_route()) && self::con_tope()) {
            if (self::candado()) {
                add_action('shutdown', [__CLASS__, 'soltar'], 0);
            }
        }
        return $r;
    }

    private static function llave() {
        global $wpdb;
        return 'lyb_caja_' . substr(md5(DB_NAME . $wpdb->prefix), 0, 12);
    }

    public static function candado() {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', self::llave()));
    }

    public static function soltar() {
        global $wpdb;
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::llave()));
    }

    private static function ajustes() {
        $c = '\WCPOS\WooCommercePOS\Services\Settings';
        return class_exists('WooCommerce') && class_exists($c) && method_exists($c, 'prevent_overselling_enabled') ? $c::instance() : null;
    }

    public static function activa() {
        return self::ajustes() !== null;
    }

    public static function con_tope() {
        return ($a = self::ajustes()) !== null && $a->prevent_overselling_enabled();
    }

    /** WCPOS trae esta opción apagada: sin ella la caja vende aunque no queden unidades. */
    public static function poner_tope() {
        if ($a = self::ajustes()) {
            $a->save_settings('checkout', array_merge((array) $a->get_checkout_settings(), ['prevent_overselling' => true]));
        }
        return self::con_tope();
    }
}
