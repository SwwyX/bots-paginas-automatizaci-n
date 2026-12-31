<?php
defined('ABSPATH') || exit;

/**
 * Sigue el estado de cada producto (ok, poco, agotado) y avisa solo cuando cambia.
 * La revisión por tandas atrapa cambios hechos por importaciones u otros programas.
 */
class LYB_Stock {
    private static $revisar = [];

    public static function iniciar() {
        foreach (['woocommerce_product_set_stock', 'woocommerce_variation_set_stock'] as $gancho) {
            add_action($gancho, function ($p) {
                self::anotar($p->get_id());
            });
        }
        foreach (['woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'woocommerce_update_product',
                  'woocommerce_new_product', 'woocommerce_update_product_variation', 'woocommerce_new_product_variation'] as $gancho) {
            add_action($gancho, [__CLASS__, 'anotar']);
        }
        add_action('lyb_cola', function () { LYB_BD::de_corrido([__CLASS__, 'tanda'], 'lyb_stock_listo'); });
        // Al instalar: anota cómo está todo, sin llenar de avisos al dueño.
        add_action('init', function () {
            if (!get_option('lyb_stock_base') && add_option('lyb_stock_base', time(), '', false)) {
                wp_schedule_single_event(time(), 'lyb_cola', ['inicio']);
            }
        }, 99);
    }

    public static function anotar($id) {
        if (!self::$revisar) {
            add_action('shutdown', [__CLASS__, 'despachar'], 6);
        }
        self::$revisar[(int) $id] = true;
    }

    public static function despachar() {
        $ids = array_keys(self::$revisar);
        self::$revisar = [];
        foreach ($ids as $id) {
            try {
                self::revisar($id);
            } catch (\Throwable $e) {
                wc_get_logger()->error('Aviso de stock ' . $id . ': ' . $e->getMessage(), ['source' => 'lynoiz-bots']);
            }
        }
    }

    public static function revisar_todo() {
        update_option('lyb_stock_va', 0, false);
        while (self::tanda(500) === 500);
    }

    /** Revisa el catálogo de a poco en cada tarea programada. Al llegar al final empieza de nuevo. */
    public static function tanda($cuantos = 0) {
        global $wpdb;
        $cuantos = (int) $cuantos ?: 300;
        $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE post_type IN ('product','product_variation') AND post_status IN ('publish','private') AND ID > %d ORDER BY ID LIMIT %d", (int) get_option('lyb_stock_va', 0), $cuantos));
        _prime_post_caches($ids);
        array_map([__CLASS__, 'revisar'], $ids);
        $fin = count($ids) < $cuantos;
        update_option('lyb_stock_va', $fin ? 0 : (int) end($ids), false);
        if ($fin && !get_option('lyb_stock_listo')) {
            update_option('lyb_stock_listo', time(), false);
        }
        return count($ids);
    }

    /** Devuelve ok, poco, agotado, o null si el producto no se controla por sí mismo. */
    public static function estado($p) {
        if (!$p || !in_array($p->get_status(), ['publish', 'private'], true) || $p->is_type(['grouped', 'external'])) {
            return null;
        }
        $propio = $p->managing_stock() === true;
        if ($p->is_type('variable') && !$propio) {
            return null; // hablan sus variaciones
        }
        if ($p->is_type('variation') && $p->managing_stock() === 'parent') {
            return null; // habla el producto padre
        }
        if (!$propio) {
            return $p->get_stock_status() === 'outofstock' ? 'agotado' : 'ok';
        }
        $quedan = (float) $p->get_stock_quantity();
        if ($quedan <= (float) get_option('woocommerce_notify_no_stock_amount', 0) || $quedan <= 0) {
            return 'agotado';
        }
        return $quedan <= (float) wc_get_low_stock_amount($p) ? 'poco' : 'ok';
    }

    public static function nombre($p) {
        return html_entity_decode(wp_strip_all_tags($p->get_name()), ENT_QUOTES, 'UTF-8');
    }

    private static function revisar($id) {
        global $wpdb;
        $t = LYB_BD::tabla('stock');
        clean_post_cache($id);
        $p = wc_get_product($id);
        $nuevo = self::estado($p);
        if ($nuevo === null) {
            $wpdb->delete($t, ['producto' => $id]);
            return;
        }
        $antes = $wpdb->get_row($wpdb->prepare("SELECT estado, cambio FROM $t WHERE producto=%d", $id));
        if (!$antes) {
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $t (producto,estado,cambio) VALUES (%d,%s,0)", $id, $nuevo));
            return;
        }
        if ($antes->estado === $nuevo) {
            return;
        }
        // Dos compras a la vez: solo una logra anotar el cambio, y esa avisa.
        if (!$wpdb->query($wpdb->prepare("UPDATE $t SET estado=%s, cambio=cambio+1 WHERE producto=%d AND estado=%s AND cambio=%d", $nuevo, $id, $antes->estado, $antes->cambio))) {
            return;
        }
        self::avisar($p, $antes->estado, $nuevo, $antes->cambio + 1);
    }

    private static function avisar($p, $antes, $nuevo, $cambio) {
        $quedan = $p->managing_stock() ? (int) $p->get_stock_quantity() : null;
        $nombre = self::nombre($p);
        if ($nuevo === 'agotado') {
            $tipo = 'agotado';
            $titulo = "Se agotó: $nombre";
            $detalle = $p->backorders_allowed() ? 'Tienes activado seguir vendiendo sin stock, así que aún lo pueden comprar.' : 'Ya no se puede comprar en la tienda hasta que repongas.';
        } elseif ($antes === 'agotado') {
            $tipo = 'volvio';
            $titulo = "Volvió a tener stock: $nombre";
            $detalle = $quedan === null ? 'Ya se puede comprar de nuevo.' : "Unidades disponibles: $quedan.";
        } elseif ($nuevo === 'poco') {
            $tipo = 'stock_bajo';
            $titulo = "Se está acabando: $nombre";
            $detalle = "Unidades disponibles: $quedan.";
        } else {
            return; // de poco a ok: repuso antes de agotarse
        }
        if (!LYB_Ajustes::ver("aviso_$tipo")) {
            return;
        }
        $url = admin_url('post.php?action=edit&post=' . ($p->get_parent_id() ?: $p->get_id()));
        LYB_Avisos::dueno($tipo, 'stock-' . $p->get_id() . '-' . $cambio . '-' . get_option('lyb_stock_base'), $titulo,
            '<h2 style="margin:0 0 12px">' . esc_html($titulo) . '</h2><p>' . esc_html($detalle) . '</p>' . LYB_Correo::boton($url, 'Ver el producto'),
            "$titulo\n$detalle\n$url");
    }
}
