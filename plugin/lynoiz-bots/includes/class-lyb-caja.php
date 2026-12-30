<?php
defined('ABSPATH') || exit;

/** La caja la pone WCPOS (gratis) y usa el mismo stock de WooCommerce. Aquí solo se revisa que no pueda vender de más. */
class LYB_Caja {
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
