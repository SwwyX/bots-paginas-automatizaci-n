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
        $r = self::contar($desde, $hasta);
        if (!$r['cuadra']) {
            $r = self::contar($desde, $hasta); // pudo entrar un pedido justo entre las dos cuentas
        }
        return $r;
    }

    private static function contar($desde, $hasta) {
        $r = ['pedidos' => 0, 'total' => 0.0, 'caja' => 0.0, 'por_pagar' => 0, 'otra_moneda' => 0, 'sin_detalle' => 0.0, 'cuadra' => true, 'productos' => []];
        $moneda = get_woocommerce_currency();
        // Primero la lista completa: así, si un pedido cambia mientras se cuenta, ninguno se salta ni se repite.
        $todos = [];
        foreach (['date_created', 'date_paid'] as $fecha) {
            $todos = array_merge($todos, wc_get_orders(['type' => 'shop_order', 'status' => self::VENDIDO, 'limit' => -1, 'return' => 'ids', $fecha => $desde . '...' . ($hasta - 1)]));
        }
        $todos = array_values(array_unique(array_map('intval', $todos)));
        sort($todos);
        foreach (array_chunk($todos, 200) as $ids) {
            $pedidos = wc_get_orders(['type' => 'shop_order', 'status' => self::VENDIDO, 'limit' => -1, 'post__in' => $ids, 'orderby' => 'ID', 'order' => 'ASC']);
            foreach ($pedidos as $p) {
                $cuando = self::vendido_el($p);
                if ($cuando < $desde || $cuando >= $hasta) {
                    continue; // se creó en este tramo, pero se pagó en otro
                }
                if ($p->get_currency() !== $moneda) {
                    $r['otra_moneda']++;
                    continue;
                }
                $r['pedidos']++;
                $neto = (float) $p->get_total() - (float) $p->get_total_refunded();
                $r['total'] += $neto;
                $r['caja'] += LYB_Pedidos::de_caja($p) ? $neto : 0;
                $devuelto = (float) $p->get_total_refunded() > 0;
                foreach ($devuelto ? $p->get_refunds() : [] as $d) {
                    $r['sin_detalle'] += $d->get_items(['line_item', 'shipping', 'fee']) ? 0 : (float) $d->get_amount();
                }
                foreach ($p->get_items() as $id => $item) {
                    $cantidad = $item->get_quantity() + $p->get_qty_refunded_for_item($id);
                    if ($cantidad <= 0) {
                        continue;
                    }
                    $k = ($item->get_variation_id() ?: $item->get_product_id()) ?: 'n:' . $item->get_name();
                    $r['productos'][$k] = $r['productos'][$k] ?? ['nombre' => $item->get_name(), 'cantidad' => 0, 'total' => 0.0];
                    $r['productos'][$k]['cantidad'] += $cantidad;
                    $r['productos'][$k]['total'] += (float) $item->get_total() + (float) $item->get_total_tax() - ($devuelto ? self::devuelto($p, $item, $id) : 0);
                }
            }
            if (count($todos) > 200) {
                wp_cache_flush_runtime(); // con miles de pedidos la memoria del hosting no alcanza
            }
        }
        [$n, $total] = self::contraprueba($desde, $hasta, $moneda);
        $r['cuadra'] = $n === $r['pedidos'] && abs($total - $r['total']) < 0.01 * max(1, $n);
        $r['por_pagar'] = count(wc_get_orders([
            'type' => 'shop_order', 'status' => ['wc-on-hold'], 'limit' => -1, 'return' => 'ids',
            'date_created' => $desde . '...' . ($hasta - 1),
        ]));
        uasort($r['productos'], function ($a, $b) {
            return [$b['cantidad'], $b['total']] <=> [$a['cantidad'], $a['total']];
        });
        return $r;
    }

    /**
     * El momento de la venta: cuando se pagó, igual que en los informes de WooCommerce. Así, una transferencia que llega el miércoles es venta del miércoles.
     * Contra entrega y los que se anotan a mano en el panel van por su fecha: WooCommerce les pone la de pago mucho después, y la venta cambiaría de día.
     */
    public static function vendido_el($p) {
        $pago = $p->get_payment_method() === 'cod' || $p->get_created_via() === 'admin' ? null : $p->get_date_paid();
        $d = $pago ?: $p->get_date_created();
        return $d ? $d->getTimestamp() : 0;
    }

    /** Lo devuelto de una línea, con su impuesto: WooCommerce los guarda aparte. */
    private static function devuelto($p, $item, $id) {
        $s = (float) $p->get_total_refunded_for_item($id);
        foreach (array_keys($item->get_taxes()['total'] ?? []) as $impuesto) {
            $s += (float) $p->get_tax_refunded_for_item($id, $impuesto);
        }
        return $s;
    }

    /** La misma cuenta por otro camino: directo de la base, sin pasar por WooCommerce. @return array [pedidos, total] */
    private static function contraprueba($desde, $hasta, $moneda) {
        global $wpdb;
        $e = "'" . implode("','", self::VENDIDO) . "'";
        $a = gmdate('Y-m-d H:i:s', $desde);
        $b = gmdate('Y-m-d H:i:s', $hasta);
        if (\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $t = $wpdb->prefix . 'wc_orders';
            $f = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) n, COALESCE(SUM(o.total_amount),0) t, COALESCE(SUM((SELECT SUM(d.total_amount) FROM $t d WHERE d.parent_order_id=o.id AND d.type='shop_order_refund')),0) d
                FROM $t o LEFT JOIN {$wpdb->prefix}wc_order_operational_data x ON x.order_id=o.id
                WHERE o.type='shop_order' AND o.status IN ($e) AND o.currency=%s AND ((o.date_created_gmt>=%s AND o.date_created_gmt<%s AND (x.date_paid_gmt IS NULL OR o.payment_method='cod' OR x.created_via='admin'))
                OR (x.date_paid_gmt>=%s AND x.date_paid_gmt<%s AND COALESCE(o.payment_method,'')<>'cod' AND COALESCE(x.created_via,'')<>'admin'))", $moneda, $a, $b, $a, $b));
        } else {
            $m = $wpdb->postmeta;
            $f = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) n, COALESCE(SUM(t.meta_value+0),0) t, COALESCE(SUM((SELECT SUM(x.meta_value+0) FROM $wpdb->posts d JOIN $m x ON x.post_id=d.ID AND x.meta_key='_order_total' WHERE d.post_parent=o.ID AND d.post_type='shop_order_refund')),0) d
                FROM $wpdb->posts o JOIN $m c ON c.post_id=o.ID AND c.meta_key='_order_currency' AND c.meta_value=%s LEFT JOIN $m t ON t.post_id=o.ID AND t.meta_key='_order_total'
                LEFT JOIN $m y ON y.post_id=o.ID AND y.meta_key='_date_paid' LEFT JOIN $m z ON z.post_id=o.ID AND z.meta_key='_payment_method' LEFT JOIN $m v ON v.post_id=o.ID AND v.meta_key='_created_via'
                WHERE o.post_type='shop_order' AND o.post_status IN ($e) AND ((o.post_date_gmt>=%s AND o.post_date_gmt<%s AND (COALESCE(y.meta_value,'')='' OR z.meta_value='cod' OR v.meta_value='admin'))
                OR (y.meta_value+0>=%d AND y.meta_value+0<%d AND COALESCE(z.meta_value,'')<>'cod' AND COALESCE(v.meta_value,'')<>'admin'))", $moneda, $a, $b, $desde, $hasta));
        }
        return $f ? [(int) $f->n, (float) $f->t + (float) $f->d] : [-1, 0.0]; // las devoluciones se guardan en negativo
    }

    /** Frase que separa caja y web; vacía si no se usa la caja. */
    public static function por_canal($v, $siempre = false) {
        return $v['caja'] || $siempre ? 'En el local: ' . self::plata($v['caja']) . '. En la web: ' . self::plata($v['total'] - $v['caja']) . '.' : '';
    }

    /** Stock dividido por la venta diaria promedio. Primero lo que se acaba antes. */
    public static function dias_que_quedan() {
        $ahora = time();
        $grupos = [];
        $ventas = self::ventas($ahora - 30 * DAY_IN_SECONDS, $ahora + 1);
        if (!$ventas['cuadra']) {
            return null;
        }
        foreach ($ventas['productos'] as $id => $v) {
            $p = is_int($id) ? wc_get_product($id) : null;
            if ($p && $p->managing_stock()) {
                $dueno = $p->get_stock_managed_by_id(); // las variaciones pueden compartir el stock del producto
                $grupos[$dueno] = ($grupos[$dueno] ?? 0) + $v['cantidad'];
            }
        }
        $sale = [];
        foreach ($grupos as $id => $vendido) {
            $p = wc_get_product($id);
            $quedan = $p ? (int) $p->get_stock_quantity() : 0;
            if ($quedan <= 0) {
                continue; // eso ya lo responde "¿Qué falta?"
            }
            $creado = $p->get_date_created() ? $p->get_date_created()->getTimestamp() : 0;
            $dias = max(1, min(30, ($ahora - $creado) / DAY_IN_SECONDS)); // un producto nuevo no lleva 30 días vendiendo
            $sale[] = ['id' => $id, 'nombre' => LYB_Stock::nombre($p), 'quedan' => $quedan, 'dias' => (int) floor($quedan * $dias / $vendido)];
        }
        usort($sale, function ($a, $b) {
            return [$a['dias'], $a['quedan'], $a['id']] <=> [$b['dias'], $b['quedan'], $b['id']];
        });
        return $sale;
    }

    /** Productos en un estado: 'poco' o 'agotado'. */
    public static function stock($estado, $limite = 20) {
        global $wpdb;
        $t = LYB_BD::tabla('stock');
        if (!get_option('lyb_stock_listo')) {
            LYB_Stock::revisar_todo(); // recién instalado: sin esto diría que no falta nada
        }
        $sale = [];
        // Lo anotado al último cambio y, además, lo que dice la tienda en este momento.
        $w = $wpdb->prefix . 'wc_product_meta_lookup';
        $cero = (int) get_option('woocommerce_notify_no_stock_amount', 0);
        $ahora = $estado === 'agotado'
            ? $wpdb->prepare("SELECT product_id FROM $w WHERE stock_status='outofstock' OR stock_quantity<=%d ORDER BY product_id LIMIT 2000", $cero)
            : $wpdb->prepare("SELECT w.product_id FROM $w w LEFT JOIN $wpdb->postmeta m ON m.post_id=w.product_id AND m.meta_key='_low_stock_amount' AND m.meta_value<>'' WHERE w.stock_quantity>%d AND w.stock_quantity<=COALESCE(m.meta_value+0,%d) ORDER BY w.product_id LIMIT 2000", $cero, (int) get_option('woocommerce_notify_low_stock_amount', 2));
        $ids = array_merge($wpdb->get_col($wpdb->prepare("SELECT producto FROM $t WHERE estado=%s ORDER BY cambio DESC, producto LIMIT %d", $estado, $limite * 3)), $wpdb->get_col($ahora));
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if (count($sale) >= $limite) {
                break;
            }
            $p = wc_get_product($id);
            if ($p && LYB_Stock::estado($p) === $estado && count($sale) < $limite) {
                $sale[] = ['id' => (int) $id, 'nombre' => LYB_Stock::nombre($p), 'quedan' => $p->managing_stock() ? (int) $p->get_stock_quantity() : null];
            }
        }
        return $sale;
    }
}
