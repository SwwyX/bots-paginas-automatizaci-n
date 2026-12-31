<?php
defined('ABSPATH') || exit;

/**
 * Cuánto deja cada venta. El costo lo anota el dueño una vez por producto y queda copiado en cada venta,
 * así, si después cambia, las ventas viejas conservan el suyo.
 */
class LYB_Ganancia {
    const META = '_lyb_costo';

    const PREGUNTAS = ['ganancia-hoy' => ['ventas-hoy', 'Ganancia de hoy'], 'ganancia-semana' => ['ventas-semana', 'Ganancia de la semana'], 'ganancia-mes' => ['ventas-mes', 'Ganancia del mes'], 'ganancia-mes-pasado' => ['ventas-mes-pasado', 'Ganancia del mes pasado']];

    public static function iniciar() {
        add_action('woocommerce_new_order_item', function ($id, $item) {
            if ($item instanceof WC_Order_Item_Product && ($p = $item->get_product()) && ($c = self::costo($p)) !== null) {
                wc_update_order_item_meta($id, self::META, wc_format_decimal($c));
            }
        }, 10, 2);
        add_filter('lyb_preguntas_dueno', function ($p) { return $p + array_map(function ($x) { return $x[1]; }, self::PREGUNTAS); }, 5);
        add_filter('lyb_respuesta_dueno', function ($r, $q) {
            if (!isset(self::PREGUNTAS[$q])) {
                return $r;
            }
            $ahora = new DateTimeImmutable('now', wp_timezone());
            [$desde, $hasta] = LYB_Preguntas::tramo(self::PREGUNTAS[$q][0], $ahora);
            return self::responder(self::PREGUNTAS[$q][1], $desde, $hasta, $ahora);
        }, 10, 2);
        add_action('admin_menu', function () {
            add_submenu_page('lyb-asistente', 'Costos y ganancia', 'Costos y ganancia', LYB_Bot_Dueno::permiso(), 'lyb-costos', [__CLASS__, 'pantalla'], 1);
        }, 20);
        add_action('admin_post_lyb_costos', [__CLASS__, 'guardar']);
        add_action('rest_api_init', function () {
            register_rest_route('lyb/v1', '/dueno/tablero', ['methods' => 'GET', 'permission_callback' => ['LYB_Bot_Dueno', 'puede'], 'callback' => function () {
                $r = rest_ensure_response(LYB_Bot_Dueno::recordar('tablero', self::tablero()));
                $r->header('Cache-Control', 'no-store, private');
                return $r;
            }]);
        });
    }

    /** ¿WooCommerce lleva sus propios costos en esta tienda? Entonces mandan esos, para que no haya dos distintos. */
    private static function de_woo() {
        return method_exists('WC_Product', 'get_cogs_total_value') && \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled('cost_of_goods_sold');
    }

    /** @return float|null lo que cuesta una unidad, o null si nadie lo ha anotado */
    public static function costo($p) {
        if (self::de_woo() && ($c = (float) $p->get_cogs_total_value()) > 0) {
            return $c;
        }
        $c = $p->get_meta(self::META);
        if ($c === '' && $p->get_parent_id() && ($padre = wc_get_product($p->get_parent_id()))) {
            $c = $padre->get_meta(self::META);
        }
        return is_numeric($c) ? (float) $c : null;
    }

    /** @param float|null $costo null lo borra */
    public static function poner($p, $costo) {
        $costo === null ? $p->delete_meta_data(self::META) : $p->update_meta_data(self::META, wc_format_decimal($costo));
        if (self::de_woo()) {
            $p->set_cogs_value($costo);
        }
        $p->save();
    }

    /** @return array|null null si la cuenta de ventas no calza y no conviene mostrar un número */
    public static function calcular($desde, $hasta) {
        $v = LYB_Informes::ventas($desde, $hasta);
        if (!$v['cuadra']) {
            return null;
        }
        $r = ['vendido' => 0.0, 'costo' => 0.0, 'faltan' => [], 'falta_monto' => 0.0, 'con_hoy' => false, 'productos' => [], 'v' => $v];
        LYB_Informes::juntar(array_keys(array_filter($v['productos'], function ($x, $k) { return is_int($k) && $x['sin_costo'] > 0; }, ARRAY_FILTER_USE_BOTH)));
        foreach ($v['productos'] as $k => $x) {
            $costo = $x['costo'];
            $neto = $x['neto'];
            if ($x['sin_costo'] > 0) {
                $p = is_int($k) ? wc_get_product($k) : null;
                $hoy = $p ? self::costo($p) : null;
                if ($hoy === null) {
                    $r['faltan'][$k] = $x['nombre'];
                    $r['falta_monto'] += $x['neto_sin'];
                    $neto -= $x['neto_sin'];
                } else {
                    $costo += $hoy * $x['sin_costo'];
                    $r['con_hoy'] = true;
                }
            }
            if (!isset($r['faltan'][$k]) || $x['sin_costo'] < $x['cantidad']) {
                $r['productos'][$k] = ['nombre' => $x['nombre'], 'gana' => $neto - $costo, 'neto' => $neto];
                $r['vendido'] += $neto;
                $r['costo'] += $costo;
            }
        }
        $r['gana'] = $r['vendido'] - $r['costo'];
        uasort($r['productos'], function ($a, $b) { return $b['gana'] <=> $a['gana']; });
        return $r;
    }

    private static function margen($gana, $neto) {
        return $neto > 0 ? (int) round($gana / $neto * 100) . '%' : '—';
    }

    public static function responder($titulo, $desde, $hasta, $ahora) {
        $g = self::calcular($desde->getTimestamp(), $hasta->getTimestamp() + ($hasta == $ahora ? 1 : 0));
        if (!$g) {
            return LYB_Preguntas::no_cuadra();
        }
        $plata = ['LYB_Informes', 'plata'];
        $r = ['titulo' => $titulo, 'lineas' => [], 'filas' => []];
        $n = count($g['faltan']);
        if (!$g['v']['productos']) {
            $r['lineas'][] = 'No hubo ventas en ese tiempo.';
        } elseif (!$g['productos']) {
            $r['lineas'][] = 'Todavía no puedo decirte la ganancia: falta anotar cuánto te cuestan los productos. Vendiste ' . $plata($g['falta_monto']) . '.';
        } else {
            $r['lineas'][] = ($g['gana'] < 0 ? 'Perdiste ' : 'Ganaste ') . $plata(abs($g['gana'])) . ($n ? ' con los productos que tienen costo anotado.' : ' con tus productos.');
            $r['lineas'][] = 'Los vendiste en ' . $plata($g['vendido']) . ' y te costaron ' . $plata($g['costo']) . '. Margen: ' . self::margen($g['gana'], $g['vendido']) . '.';
            if ($n) {
                $r['lineas'][] = "Fuera de esta cuenta " . ($n === 1 ? 'queda 1 producto sin costo, que vendió ' : "quedan $n productos sin costo, que vendieron ") . $plata($g['falta_monto']) . '.';
            }
        }
        if ($n) {
            $r['lineas'][] = 'Anota los costos en Asistente → Costos y ganancia.';
        }
        if ($g['con_hoy']) {
            $r['lineas'][] = 'Algunas ventas son de antes de anotar el costo: usé el costo de hoy.';
        }
        if ($g['v']['sin_detalle'] > 0) {
            $r['lineas'][] = 'Falta restar ' . $plata($g['v']['sin_detalle']) . ' en devoluciones que no dicen de qué producto son.';
        }
        if ($g['productos']) {
            $r['lineas'][] = 'Es antes de gastos: no resta arriendo, sueldos, envíos ni comisiones de pago.' . (wc_tax_enabled() ? '' : ' Tampoco el IVA, porque la tienda no lo separa.');
        }
        foreach (array_slice($g['productos'], 0, 10, true) as $k => $x) {
            $r['filas'][] = LYB_Bot_Dueno::fila($x['nombre'], $plata($x['gana']) . ' · ' . self::margen($x['gana'], $x['neto']), '');
        }
        foreach (array_slice($g['faltan'], 0, 10, true) as $k => $nombre) {
            isset($g['productos'][$k]) || $r['filas'][] = LYB_Bot_Dueno::fila($nombre, 'Falta el costo', admin_url('admin.php?page=lyb-costos&s=' . rawurlencode($nombre)));
        }
        $r['lineas'][] = str_replace('Incluye impuestos, sin envío, y ya descuenta', 'Va sin envío' . (wc_tax_enabled() ? ' ni impuestos' : '') . ', y ya descuenta', LYB_Bot_Dueno::cuenta($desde, $hasta, false));
        return $r;
    }

    /** Lo que dibuja la pantalla: ventas de 14 días y la ganancia del mes. */
    public static function tablero() {
        $hoy = new DateTimeImmutable('today', wp_timezone());
        $v = LYB_Informes::ventas($hoy->modify('-27 days')->getTimestamp(), time() + 1); // de una vez, los 14 días y los 14 anteriores
        $dias = [];
        $suma = 0.0;
        for ($i = 13; $i >= 0 && $v['cuadra']; $i--) {
            $d = $hoy->modify("-$i days");
            [$total, $n] = $v['dias'][$d->format('Y-m-d')] ?? [0, 0];
            $suma += $total;
            $dias[] = ['dia' => $d->format('j'), 'nombre' => ucfirst(preg_replace('/ a las .*$/', '', LYB_Agenda::fecha($d->getTimestamp()))), 'monto' => max(0, (float) $total), 'previo' => max(0, (float) ($v['dias'][$hoy->modify('-' . ($i + 14) . ' days')->format('Y-m-d')][0] ?? 0)), 'dato' => LYB_Informes::plata($total), 'nota' => $n . ($n === 1 ? ' pedido' : ' pedidos')];
        }
        $g = self::calcular($hoy->modify('first day of this month')->getTimestamp(), time() + 1);
        $n = $g ? count($g['faltan']) : 0;
        $antes = $v['total'] - $suma;
        $top = $v['cuadra'] ? array_filter($v['productos'], function ($p, $id) { return is_int($id) && $p['cantidad'] > 0; }, ARRAY_FILTER_USE_BOTH) : [];
        $todas = array_sum(array_column($top, 'cantidad'));
        uasort($top, function ($a, $b) { return $b['cantidad'] <=> $a['cantidad']; });
        $top = array_map(function ($p) use ($todas) { return ['nombre' => $p['nombre'], 'cantidad' => $p['cantidad'], 'parte' => (int) round($p['cantidad'] / $todas * 100)]; }, array_values(array_slice($top, 0, 5, true)));
        return ['top' => $top, 'cambio' => $v['cuadra'] && $antes > 0 ? (int) round(($suma - $antes) / $antes * 100) : null, 'dias' => $dias, 'total' => LYB_Informes::plata($suma), 'antes' => $v['total'] - $suma > 0 ? 'Los 14 días anteriores: ' . LYB_Informes::plata($v['total'] - $suma) : '', 'ganancia' => $g ? [
            'titulo' => $g['productos'] && $g['gana'] < 0 ? 'Pérdida de este mes' : 'Ganancia de este mes',
            'dato' => $g['productos'] ? LYB_Informes::plata(abs($g['gana'])) : '',
            'filas' => $g['productos'] ? [['Vendiste', LYB_Informes::plata($g['vendido'])], ['Te costó', LYB_Informes::plata($g['costo'])], ['Margen', self::margen($g['gana'], $g['vendido'])]] : [],
            'mal' => $g['productos'] && $g['gana'] < 0,
            'parte' => $g['productos'] && $g['vendido'] > 0 ? max(-1, min(1, round($g['gana'] / $g['vendido'], 3))) : 0,
            'falta' => $n ? ($n === 1 ? 'No cuenta 1 producto vendido: falta su costo.' : "No cuenta $n productos vendidos: faltan sus costos.") : ($g['v']['productos'] ? '' : 'Este mes todavía no hay ventas.'),
        ] : null];
    }

    /** «4.500», «4500», «$4.500», «1.234,5». @return float|null|false null = vacío, false = no se entiende */
    public static function numero($t) {
        $t = str_replace(['$', ' ', "\u{a0}"], '', trim((string) $t));
        if ($t === '') {
            return null;
        }
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/', $t)) {
            return (float) str_replace(',', '.', str_replace('.', '', $t));
        }
        return preg_match('/^\d{1,9}(?:[.,]\d{1,2})?$/', $t) ? (float) str_replace(',', '.', $t) : false;
    }

    /** Un número como lo escribiría el dueño: 4.500. */
    private static function escrito($c) {
        return $c === null ? '' : number_format($c, $c == floor($c) ? 0 : 2, ',', '.');
    }

    /** @return array [ids de productos y variaciones con precio, cuántas páginas] */
    private static function lista($busca, $pagina, $solo) {
        global $wpdb;
        $donde = "p.post_status IN ('publish','private') AND (p.post_type='product_variation' OR (p.post_type='product' AND NOT EXISTS (SELECT 1 FROM $wpdb->posts h WHERE h.post_parent=p.ID AND h.post_type='product_variation')))"
            . " AND (p.post_parent=0 OR EXISTS (SELECT 1 FROM $wpdb->posts m WHERE m.ID=p.post_parent AND m.post_status IN ('publish','private')))";
        if ($busca !== '') {
            $donde .= $wpdb->prepare(' AND p.post_title LIKE %s', '%' . $wpdb->esc_like($busca) . '%');
        }
        if ($solo) {
            $donde .= $wpdb->prepare(" AND NOT EXISTS (SELECT 1 FROM $wpdb->postmeta c WHERE c.post_id IN (p.ID, p.post_parent) AND c.meta_key=%s AND c.meta_value<>'')", self::META);
        }
        $n = (int) $wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts p WHERE $donde");
        return [$wpdb->get_col($wpdb->prepare("SELECT p.ID FROM $wpdb->posts p WHERE $donde ORDER BY p.post_title, p.ID LIMIT 50 OFFSET %d", 50 * ($pagina - 1))), (int) ceil($n / 50)];
    }

    public static function pantalla() {
        $busca = isset($_GET['s']) && is_string($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $solo = !empty($_GET['faltan']);
        $pagina = isset($_GET['p']) && is_scalar($_GET['p']) ? max(1, absint($_GET['p'])) : 1;
        [$ids, $paginas] = self::lista($busca, $pagina, $solo);
        echo '<div class="wrap lyb-pagina">';
        LYB_Tema_Panel::cabeza('lyb-costos', 'Costos y', 'ganancia', 'Con esto el bot sabe cuánto ganas, no solo cuánto vendes.');
        $malos = get_transient('lyb_costos_' . get_current_user_id());
        if (isset($_GET['listo'])) {
            delete_transient('lyb_costos_' . get_current_user_id());
            echo '<div class="notice notice-success"><p>' . (absint($_GET['listo']) === 1 ? 'Guardé 1 costo.' : 'Guardé ' . absint($_GET['listo']) . ' costos.') . '</p></div>';
            if ($malos) {
                echo '<div class="notice notice-error"><p>No entendí estos, así que no los cambié: ' . esc_html(implode(', ', $malos)) . '. Escribe solo el número, por ejemplo 4.500.</p></div>';
            }
        }
        echo '<section class="lyb-tarjeta lyb-costos"><h2>¿A cuánto compraste cada producto?</h2><p class="lyb-para">Anota el <b>costo de compra</b>: lo que le pagaste a tu proveedor por una unidad. No es el precio de venta. Tus clientes y tus vendedores no lo ven.</p><p class="lyb-ejemplo"><b>Ejemplo:</b> compras un filtro a $3.000 y lo vendes a $5.000. Escribe 3.000 y verás que ganas $2.000.</p>'
            . '<form method="get" class="lyb-filtro"><input type="hidden" name="page" value="lyb-costos"><label>Buscar<input type="text" name="s" value="' . esc_attr($busca) . '"></label><label class="lyb-solo"><input type="checkbox" name="faltan" value="1"' . checked($solo, true, false) . '> Solo los que faltan</label><button class="button">Buscar</button></form>';
        if (!$ids) {
            echo '<p class="lyb-vacio"><span class="dashicons dashicons-products" aria-hidden="true"></span>' . ($solo && $busca === '' ? 'Todos tus productos tienen costo.' : 'No encontré productos.') . '</p></section></div>';
            return;
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="lyb_costos"><input type="hidden" name="vuelve" value="' . esc_attr(http_build_query(array_filter(['s' => $busca, 'faltan' => $solo ? 1 : 0, 'p' => $pagina > 1 ? $pagina : 0]))) . '">';
        wp_nonce_field('lyb_costos');
        echo '<div class="lyb-titulos" aria-hidden="true"><span>Producto</span><span>Lo compraste a</span><span>Ganas por unidad</span></div><ul>';
        LYB_Informes::juntar($ids);
        foreach ($ids as $id) {
            if (!($p = wc_get_product($id)) || !self::editable($p)) {
                continue;
            }
            $c = self::costo($p);
            $precio = $p->get_price() === '' ? null : (float) wc_get_price_excluding_tax($p);
            echo '<li data-precio="' . esc_attr((string) $precio) . '"><label for="lyb-c' . (int) $id . '">' . esc_html(LYB_Stock::nombre($p)) . '</label><span class="lyb-vende">' . ($precio === null ? 'Sin precio' : 'Lo vendes a ' . esc_html(LYB_Informes::plata($precio))) . '</span><input type="text" inputmode="decimal" id="lyb-c' . (int) $id . '" name="costo[' . (int) $id . ']" value="' . esc_attr(self::escrito($c)) . '" placeholder="Costo compra"><output for="lyb-c' . (int) $id . '"></output></li>';
        }
        echo '</ul><div class="lyb-guardar"><button class="button button-primary">Guardar costos</button></div></form>';
        if ($paginas > 1) {
            echo '<p class="lyb-paginas">';
            foreach (['Anterior' => $pagina - 1, 'Siguiente' => $pagina + 1] as $t => $n) {
                if ($n >= 1 && $n <= $paginas) {
                    echo '<a class="button" href="' . esc_url(add_query_arg(array_filter(['page' => 'lyb-costos', 's' => rawurlencode($busca), 'faltan' => $solo ? 1 : 0, 'p' => $n]), admin_url('admin.php'))) . '">' . esc_html($t) . '</a> ';
                }
            }
            echo ' Página ' . (int) $pagina . ' de ' . (int) $paginas . '. Guarda antes de cambiar de página.</p>';
        }
        echo '</section></div>';
        // Muestra al escribir cuánto deja cada unidad; el cálculo de verdad lo hace el servidor.
        echo "<script>document.querySelectorAll('.lyb-costos li').forEach(function(l){var i=l.querySelector('input'),o=l.querySelector('output'),v=l.dataset.precio;function f(){var t=i.value.replace(/[$\\s]/g,''),c=/^\\d{1,3}(\\.\\d{3})+(,\\d{1,2})?$/.test(t)?+t.replace(/\\./g,'').replace(',','.'):/^\\d{1,9}([.,]\\d{1,2})?$/.test(t)?+t.replace(',','.'):NaN,g=v-c;o.className='';if(t===''||v===''){o.textContent='';return}if(isNaN(c)){o.textContent='Escribe solo el número';o.className='lyb-mal';return}o.textContent=(g<0?'Pierdes $':'Ganas $')+Math.round(Math.abs(g)).toLocaleString('es-CL')+(g<0?'. ¿Está bien?':v>0?' ('+Math.round(g/v*100)+'%)':'');if(g<0)o.className='lyb-mal'}i.addEventListener('input',f);f()})</script>";
    }

    private static function editable($p) {
        return !$p->is_type(['variable', 'grouped', 'external']) && current_user_can('edit_product', $p->get_parent_id() ?: $p->get_id());
    }

    public static function guardar() {
        if (!LYB_Bot_Dueno::puede()) {
            wp_die('No tienes permiso.', '', ['response' => 403]);
        }
        check_admin_referer('lyb_costos');
        $n = 0;
        $malos = [];
        foreach (array_slice(isset($_POST['costo']) && is_array($_POST['costo']) ? wp_unslash($_POST['costo']) : [], 0, 50, true) as $id => $t) {
            $p = wc_get_product(absint($id));
            if (!$p || !self::editable($p) || !is_scalar($t)) {
                continue;
            }
            $c = self::numero($t);
            if ($c === false) {
                $malos[] = LYB_Stock::nombre($p);
            } elseif ($c !== self::costo($p)) {
                self::poner($p, $c);
                $n++;
            }
        }
        $malos && set_transient('lyb_costos_' . get_current_user_id(), $malos, 60);
        parse_str(isset($_POST['vuelve']) && is_string($_POST['vuelve']) ? wp_unslash($_POST['vuelve']) : '', $v);
        $v = array_filter(['s' => is_string($v['s'] ?? null) ? rawurlencode(sanitize_text_field($v['s'])) : '', 'faltan' => empty($v['faltan']) ? 0 : 1, 'p' => is_scalar($v['p'] ?? null) ? absint($v['p']) : 0]);
        wp_safe_redirect(add_query_arg(['page' => 'lyb-costos', 'listo' => $n] + $v, admin_url('admin.php')));
        exit;
    }
}
