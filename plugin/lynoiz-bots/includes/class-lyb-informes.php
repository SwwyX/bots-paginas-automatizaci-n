<?php
defined('ABSPATH') || exit;

/** Consultas de solo lectura sobre la tienda. Las usan el resumen y el bot del dueño. */
class LYB_Informes {
    const VENDIDO = ['wc-processing', 'wc-completed'];

    public static function plata($monto) {
        return trim(html_entity_decode(wp_strip_all_tags(wc_price($monto)), ENT_QUOTES, 'UTF-8'));
    }

    /** @param int $desde @param int $hasta Marcas de tiempo; $hasta no se incluye. */
    public static function ventas($desde, $hasta) {
        $r = ['pedidos' => 0, 'total' => 0.0, 'caja' => 0.0, 'por_pagar' => 0, 'productos' => []];
        $pagina = 1;
        do {
            $pedidos = wc_get_orders([
                'type' => 'shop_order', 'status' => self::VENDIDO, 'limit' => 200, 'page' => $pagina++,
                'orderby' => 'ID', 'order' => 'ASC', 'date_created' => $desde . '...' . ($hasta - 1),
            ]);
            foreach ($pedidos as $p) {
                $r['pedidos']++;
                $neto = (float) $p->get_total() - (float) $p->get_total_refunded();
                $r['total'] += $neto;
                $r['caja'] += LYB_Pedidos::de_caja($p) ? $neto : 0;
                foreach ($p->get_items() as $id => $item) {
                    $cantidad = $item->get_quantity() + $p->get_qty_refunded_for_item($id);
                    if ($cantidad <= 0) {
                        continue;
                    }
                    $k = ($item->get_variation_id() ?: $item->get_product_id()) ?: 'n:' . $item->get_name();
                    $r['productos'][$k] = $r['productos'][$k] ?? ['nombre' => $item->get_name(), 'cantidad' => 0, 'total' => 0.0];
                    $r['productos'][$k]['cantidad'] += $cantidad;
                    $r['productos'][$k]['total'] += (float) $p->get_line_total($item, true) - (float) $p->get_total_refunded_for_item($id);
                }
            }
            if (count($pedidos) === 200) {
                wp_cache_flush_runtime(); // con miles de pedidos la memoria del hosting no alcanza
            }
        } while (count($pedidos) === 200);
        $r['por_pagar'] = count(wc_get_orders([
            'type' => 'shop_order', 'status' => ['wc-on-hold'], 'limit' => -1, 'return' => 'ids',
            'date_created' => $desde . '...' . ($hasta - 1),
        ]));
        uasort($r['productos'], function ($a, $b) {
            return [$b['cantidad'], $b['total']] <=> [$a['cantidad'], $a['total']];
        });
        return $r;
    }

    /** Frase que separa caja y web; vacía si no se usa la caja. */
    public static function por_canal($v) {
        return $v['caja'] ? 'En caja: ' . self::plata($v['caja']) . '. En la web: ' . self::plata($v['total'] - $v['caja']) . '.' : '';
    }

    /** Productos en un estado: 'poco' o 'agotado'. */
    public static function stock($estado, $limite = 20) {
        global $wpdb;
        $t = LYB_BD::tabla('stock');
        if (!get_option('lyb_stock_listo')) {
            LYB_Stock::revisar_todo(); // recién instalado: sin esto diría que no falta nada
        }
        $sale = [];
        foreach ($wpdb->get_col($wpdb->prepare("SELECT producto FROM $t WHERE estado=%s ORDER BY cambio DESC, producto LIMIT %d", $estado, $limite * 3)) as $id) {
            $p = wc_get_product($id);
            if ($p && LYB_Stock::estado($p) === $estado && count($sale) < $limite) {
                $sale[] = ['id' => (int) $id, 'nombre' => LYB_Stock::nombre($p), 'quedan' => $p->managing_stock() ? (int) $p->get_stock_quantity() : null];
            }
        }
        return $sale;
    }
}
