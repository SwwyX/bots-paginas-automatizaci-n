<?php
defined('ABSPATH') || exit;

/** Consultas de solo lectura sobre la tienda. Las usan el resumen y el bot del dueño. */
class LYB_Informes {
    const VENDIDO = ['wc-processing', 'wc-completed'];

    /** Desde tantos pedidos se lee la base por tandas: abrir uno a uno tardaría más de lo que espera un hosting. */
    public static $muchos = 1000;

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
        $r = ['pedidos' => 0, 'total' => 0.0, 'caja' => 0.0, 'por_pagar' => 0, 'otra_moneda' => 0, 'sin_detalle' => 0.0, 'cuadra' => true, 'productos' => [], 'dias' => []];
        $moneda = get_woocommerce_currency();
        // Primero la lista completa: así, si un pedido cambia mientras se cuenta, ninguno se salta ni se repite.
        $todos = [];
        foreach (['date_created', 'date_paid'] as $fecha) {
            if ($fecha === 'date_paid' && !\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
                // Con el guardado antiguo, WooCommerce busca el pago cruzando wp_postmeta consigo misma: con miles de pedidos tarda demasiado.
                global $wpdb;
                $todos = array_merge($todos, $wpdb->get_col($wpdb->prepare("SELECT p.ID FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID=m.post_id WHERE m.meta_key='_date_paid' AND m.meta_value+0>=%d AND m.meta_value+0<%d AND p.post_type='shop_order' AND p.post_status IN ('" . implode("','", self::VENDIDO) . "')", $desde, $hasta)));
                continue;
            }
            $todos = array_merge($todos, wc_get_orders(['type' => 'shop_order', 'status' => self::VENDIDO, 'limit' => -1, 'return' => 'ids', $fecha => $desde . '...' . ($hasta - 1)]));
        }
        $todos = array_values(array_unique(array_map('intval', $todos)));
        sort($todos);
        $rapido = count($todos) > self::$muchos;
        if ($rapido) {
            wc_set_time_limit(0);
            foreach (array_chunk($todos, 1000) as $ids) {
                self::sumar($r, $ids, $desde, $hasta, $moneda);
            }
        }
        foreach ($rapido ? [] : array_chunk($todos, 200) as $ids) {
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
                self::al_dia($r, $cuando, $neto);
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
                    $r['productos'][$k] = $r['productos'][$k] ?? ['nombre' => $item->get_name(), 'cantidad' => 0, 'total' => 0.0] + self::EN_CERO;
                    $r['productos'][$k]['cantidad'] += $cantidad;
                    $r['productos'][$k]['total'] += (float) $item->get_total() + (float) $item->get_total_tax() - ($devuelto ? self::devuelto($p, $item, $id) : 0);
                    self::con_costo($r['productos'][$k], $cantidad, (float) $item->get_total() - ($devuelto ? (float) $p->get_total_refunded_for_item($id) : 0), $item->get_meta('_lyb_costo'));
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

    /** neto = sin impuesto; costo = lo que costaron las unidades con costo anotado al venderlas; sin_costo = las que no lo tenían. */
    const EN_CERO = ['neto' => 0.0, 'costo' => 0.0, 'sin_costo' => 0.0, 'neto_sin' => 0.0];

    private static function con_costo(&$x, $cantidad, $neto, $costo) {
        $x['neto'] += $neto;
        if (is_numeric($costo)) {
            $x['costo'] += $costo * $cantidad;
        } else {
            $x['sin_costo'] += (float) $cantidad;
            $x['neto_sin'] += $neto;
        }
    }

    private static function al_dia(&$r, $cuando, $neto) {
        $d = wp_date('Y-m-d', $cuando);
        $r['dias'][$d] = [($r['dias'][$d][0] ?? 0) + $neto, ($r['dias'][$d][1] ?? 0) + 1];
    }

    /** Lo mismo que la cuenta pedido a pedido, leyendo muchos de una vez. Las pruebas comparan las dos. */
    private static function sumar(&$r, $ids, $desde, $hasta, $moneda) {
        global $wpdb;
        $en = implode(',', array_map('intval', $ids));
        $ts = function ($f) { return $f && $f !== '0000-00-00 00:00:00' ? strtotime("$f UTC") : 0; };
        $pedidos = $devs = [];
        if (\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $t = $wpdb->prefix . 'wc_orders';
            foreach ($wpdb->get_results("SELECT o.id, o.total_amount total, o.currency moneda, o.payment_method pago, x.created_via via, o.date_created_gmt creado, x.date_paid_gmt pagado FROM $t o LEFT JOIN {$wpdb->prefix}wc_order_operational_data x ON x.order_id=o.id WHERE o.id IN ($en) ORDER BY o.id") as $f) {
                $pedidos[(int) $f->id] = [(float) $f->total, $f->moneda, (string) $f->pago, (string) $f->via, $ts($f->creado), $ts($f->pagado)];
            }
            $d = $wpdb->get_results("SELECT id, parent_order_id pedido, total_amount total FROM $t WHERE type='shop_order_refund' AND parent_order_id IN ($en)");
        } else {
            foreach ($wpdb->get_results("SELECT ID, post_date_gmt creado FROM $wpdb->posts WHERE ID IN ($en) ORDER BY ID") as $f) {
                $pedidos[(int) $f->ID] = [0.0, '', '', '', $ts($f->creado), 0];
            }
            $campo = ['_order_total' => 0, '_order_currency' => 1, '_payment_method' => 2, '_created_via' => 3, '_date_paid' => 5];
            foreach ($wpdb->get_results("SELECT post_id, meta_key, meta_value FROM $wpdb->postmeta WHERE post_id IN ($en) AND meta_key IN ('" . implode("','", array_keys($campo)) . "')") as $m) {
                $c = $campo[$m->meta_key];
                $pedidos[(int) $m->post_id][$c] = $c === 0 ? (float) $m->meta_value : ($c === 5 ? (int) $m->meta_value : $m->meta_value);
            }
            $d = $wpdb->get_results("SELECT o.ID id, o.post_parent pedido, t.meta_value total FROM $wpdb->posts o LEFT JOIN $wpdb->postmeta t ON t.post_id=o.ID AND t.meta_key='_order_total' WHERE o.post_type='shop_order_refund' AND o.post_parent IN ($en)");
        }
        $entran = $neto = $dia = [];
        foreach ($pedidos as $id => [$total, $mon, $pago, $via, $creado, $pagado]) {
            $cuando = $pago === 'cod' || $via === 'admin' ? $creado : ($pagado ?: $creado);
            if ($cuando < $desde || $cuando >= $hasta) {
                continue;
            }
            if ($mon !== $moneda) {
                $r['otra_moneda']++;
                continue;
            }
            $entran[$id] = LYB_Pedidos::via_caja($via);
            $neto[$id] = $total;
            $dia[$id] = $cuando;
        }
        foreach ($d as $f) {
            if (isset($neto[(int) $f->pedido])) {
                $devs[(int) $f->id] = -(float) $f->total;
                $neto[(int) $f->pedido] += (float) $f->total; // se guardan en negativo
            }
        }
        foreach ($entran as $id => $caja) {
            $r['pedidos']++;
            $r['total'] += $neto[$id];
            self::al_dia($r, $dia[$id], $neto[$id]);
            $r['caja'] += $caja ? $neto[$id] : 0;
        }
        if (!$entran) {
            return;
        }
        $lineas = $menos = $con_detalle = [];
        $i = $wpdb->prefix . 'woocommerce_order_items';
        $quienes = implode(',', array_merge(array_keys($entran), array_keys($devs)));
        foreach ($wpdb->get_results("SELECT order_item_id id, order_id pedido, order_item_name nombre, order_item_type tipo FROM $i WHERE order_id IN ($quienes) AND order_item_type IN ('line_item','shipping','fee') ORDER BY order_id, order_item_id") as $f) {
            if (isset($devs[(int) $f->pedido])) {
                $con_detalle[(int) $f->pedido] = true;
            }
            if ($f->tipo === 'line_item') {
                $lineas[(int) $f->id] = ['pedido' => (int) $f->pedido, 'nombre' => $f->nombre];
            }
        }
        foreach (array_diff_key($devs, $con_detalle) as $monto) {
            $r['sin_detalle'] += $monto;
        }
        foreach (array_chunk(array_keys($lineas), 2000) as $tanda) {
            foreach ($wpdb->get_results("SELECT order_item_id id, meta_key, meta_value FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE order_item_id IN (" . implode(',', $tanda) . ") AND meta_key IN ('_product_id','_variation_id','_qty','_line_total','_line_tax','_refunded_item_id','_lyb_costo')", ARRAY_N) as [$id, $k, $v]) {
                $lineas[(int) $id][$k] = $k === '_lyb_costo' ? $v : (float) $v;
            }
        }
        foreach ($lineas as $l) {
            if (isset($devs[$l['pedido']]) && ($de = (int) ($l['_refunded_item_id'] ?? 0))) {
                $menos[$de][0] = ($menos[$de][0] ?? 0) + abs($l['_qty'] ?? 0);
                $menos[$de][1] = ($menos[$de][1] ?? 0) + abs($l['_line_total'] ?? 0) + abs($l['_line_tax'] ?? 0);
                $menos[$de][2] = ($menos[$de][2] ?? 0) + abs($l['_line_total'] ?? 0);
            }
        }
        foreach ($lineas as $id => $l) {
            $cantidad = ($l['_qty'] ?? 0) - ($menos[$id][0] ?? 0);
            if (isset($devs[$l['pedido']]) || $cantidad <= 0) {
                continue;
            }
            $k = ((int) ($l['_variation_id'] ?? 0) ?: (int) ($l['_product_id'] ?? 0)) ?: 'n:' . $l['nombre'];
            $r['productos'][$k] = $r['productos'][$k] ?? ['nombre' => $l['nombre'], 'cantidad' => 0, 'total' => 0.0] + self::EN_CERO;
            $r['productos'][$k]['cantidad'] += $cantidad == (int) $cantidad ? (int) $cantidad : $cantidad;
            $r['productos'][$k]['total'] += ($l['_line_total'] ?? 0) + ($l['_line_tax'] ?? 0) - ($menos[$id][1] ?? 0);
            self::con_costo($r['productos'][$k], $cantidad, ($l['_line_total'] ?? 0) - ($menos[$id][2] ?? 0), $l['_lyb_costo'] ?? '');
        }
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
            $n = 0;
            $total = 0.0;
            // Dos preguntas que no se topan: juntas en una, la base no puede usar sus índices y se demora el doble.
            foreach (["o.date_created_gmt>=%s AND o.date_created_gmt<%s AND (x.date_paid_gmt IS NULL OR o.payment_method='cod' OR x.created_via='admin')",
                "x.date_paid_gmt>=%s AND x.date_paid_gmt<%s AND COALESCE(o.payment_method,'')<>'cod' AND COALESCE(x.created_via,'')<>'admin'"] as $cual) {
                $f = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) n, COALESCE(SUM(o.total_amount),0) t, COALESCE(SUM((SELECT SUM(d.total_amount) FROM $t d WHERE d.parent_order_id=o.id AND d.type='shop_order_refund')),0) d
                    FROM $t o LEFT JOIN {$wpdb->prefix}wc_order_operational_data x ON x.order_id=o.id WHERE o.type='shop_order' AND o.status IN ($e) AND o.currency=%s AND $cual", $moneda, $a, $b));
                if (!$f) {
                    return [-1, 0.0];
                }
                $n += (int) $f->n;
                $total += (float) $f->t + (float) $f->d;
            }
            return [$n, $total];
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
        return $v['caja'] || $siempre ? 'En el local: ' . self::plata($v['caja']) . '. En la web y pedidos hechos a mano: ' . self::plata($v['total'] - $v['caja']) . '.' : '';
    }

    /** Stock dividido por la venta diaria promedio. Primero lo que se acaba antes. */
    public static function dias_que_quedan() {
        $ahora = time();
        $grupos = [];
        $ventas = self::ventas($ahora - 30 * DAY_IN_SECONDS, $ahora + 1);
        if (!$ventas['cuadra']) {
            return null;
        }
        $vendidos = $ventas['productos'];
        if (count($vendidos) > min(300, self::$muchos)) {
            $vendidos = self::los_que_se_acaban($vendidos, $ahora);
        }
        self::juntar(array_filter(array_keys($vendidos), 'is_int'));
        foreach ($vendidos as $id => $v) {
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
            $sale[] = ['id' => $id, 'nombre' => LYB_Stock::nombre($p), 'quedan' => $quedan, 'dias' => (int) floor($quedan * $dias / $vendido), 'nuevo' => $dias < 7 ? ((int) $dias === 1 ? 'un día' : (int) $dias . ' días') : ''];
        }
        usort($sale, function ($a, $b) {
            return [$a['dias'], $a['quedan'], $a['id']] <=> [$b['dias'], $b['quedan'], $b['id']];
        });
        return $sale;
    }

    /** Con miles de productos vendidos, elige directo de la base los que se acaban antes. Después se revisa cada uno con la tienda. */
    private static function los_que_se_acaban($vendidos, $ahora) {
        global $wpdb;
        $quien = $grupos = $hay = [];
        foreach (array_chunk(array_filter(array_keys($vendidos), 'is_int'), 2000) as $ids) {
            foreach ($wpdb->get_results("SELECT p.ID id, IF(p.post_type='product_variation' AND COALESCE(m.meta_value,'no')<>'yes', p.post_parent, p.ID) dueno FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id=p.ID AND m.meta_key='_manage_stock' WHERE p.ID IN (" . implode(',', $ids) . ')') as $f) {
                $quien[(int) $f->id] = (int) $f->dueno;
                $grupos[(int) $f->dueno] = ($grupos[(int) $f->dueno] ?? 0) + $vendidos[(int) $f->id]['cantidad'];
            }
        }
        foreach (array_chunk(array_keys($grupos), 2000) as $ids) {
            foreach ($wpdb->get_results("SELECT p.ID id, p.post_date_gmt creado, s.meta_value+0 stock FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID AND m.meta_key='_manage_stock' AND m.meta_value='yes' JOIN $wpdb->postmeta s ON s.post_id=p.ID AND s.meta_key='_stock' WHERE p.ID IN (" . implode(',', $ids) . ') AND s.meta_value+0>0') as $f) {
                $dias = max(1, min(30, ($ahora - strtotime("$f->creado UTC")) / DAY_IN_SECONDS));
                $hay[(int) $f->id] = [(int) floor($f->stock * $dias / $grupos[(int) $f->id]), (int) $f->stock, (int) $f->id];
            }
        }
        asort($hay);
        $primeros = array_slice($hay, 0, 50, true);
        return array_filter($vendidos, function ($id) use ($quien, $primeros) { return isset($quien[$id], $primeros[$quien[$id]]); }, ARRAY_FILTER_USE_KEY);
    }

    /** Trae de una sola vez los productos que se van a mirar uno por uno: unas pocas consultas en vez de cuatro por producto. */
    public static function juntar($ids) {
        $ids = array_filter(array_map('intval', $ids));
        if (count($ids) > 1 && function_exists('_prime_post_caches')) {
            _prime_post_caches($ids, true, true);
            _prime_post_caches(array_unique(array_filter(array_map('wp_get_post_parent_id', $ids))), true, true); // de una variación también se mira su producto
        }
    }

    /** Productos en un estado: 'poco' o 'agotado'. */
    public static function stock($estado, $limite = 20) {
        global $wpdb;
        $t = LYB_BD::tabla('stock');
        if (!get_option('lyb_stock_listo')) {
            // Recién instalado: sin esto diría que no falta nada. Un catálogo enorme se termina de revisar en segundo plano; mientras, abajo se le pregunta directo a la tienda.
            (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}wc_product_meta_lookup") > 1000 ? LYB_Stock::tanda() : LYB_Stock::revisar_todo();
        }
        $sale = [];
        // Lo anotado al último cambio y, además, lo que dice la tienda en este momento.
        $w = $wpdb->prefix . 'wc_product_meta_lookup';
        $cero = (int) get_option('woocommerce_notify_no_stock_amount', 0);
        $ahora = $estado === 'agotado'
            ? $wpdb->prepare("SELECT product_id FROM $w WHERE stock_status='outofstock' OR stock_quantity<=%d ORDER BY product_id LIMIT 2000", $cero)
            : $wpdb->prepare("SELECT w.product_id FROM $w w LEFT JOIN $wpdb->postmeta m ON m.post_id=w.product_id AND m.meta_key='_low_stock_amount' AND m.meta_value<>'' WHERE w.stock_quantity>%d AND w.stock_quantity<=COALESCE(m.meta_value+0,%d) ORDER BY w.product_id LIMIT 2000", $cero, (int) get_option('woocommerce_notify_low_stock_amount', 2));
        $ids = array_merge($wpdb->get_col($wpdb->prepare("SELECT producto FROM $t WHERE estado=%s ORDER BY cambio DESC, producto LIMIT %d", $estado, $limite * 3)), $wpdb->get_col($ahora));
        $ids = array_values(array_unique(array_map('intval', $ids)));
        foreach ($ids as $i => $id) {
            if (count($sale) >= $limite) {
                break;
            }
            if ($i % 60 === 0) {
                self::juntar(array_slice($ids, $i, 60));
            }
            $p = wc_get_product($id);
            if ($p && LYB_Stock::estado($p) === $estado && count($sale) < $limite) {
                $sale[] = ['id' => (int) $id, 'nombre' => LYB_Stock::nombre($p), 'quedan' => $p->managing_stock() ? (int) $p->get_stock_quantity() : null];
            }
        }
        return $sale;
    }
}
