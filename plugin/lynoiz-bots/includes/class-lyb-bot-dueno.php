<?php
defined('ABSPATH') || exit;

/** Bot del dueño: preguntas con botones o escritas. Nada de aquí modifica la tienda: los cambios los hace LYB_Cambios, siempre con confirmación. */
class LYB_Bot_Dueno {
    public static function iniciar() {
        add_action('rest_api_init', function () {
            register_rest_route('lyb/v1', '/dueno', [
                'methods' => 'GET',
                'callback' => function ($q) {
                    $r = self::responder((string) $q['pregunta']);
                    $r = rest_ensure_response($r ?: new WP_Error('lyb_pregunta', 'No conozco esa pregunta.', ['status' => 404]));
                    if (!is_wp_error($r)) {
                        $r->header('Cache-Control', 'no-store, private');
                    }
                    return $r;
                },
                'permission_callback' => [__CLASS__, 'puede'],
                'args' => ['pregunta' => ['required' => true, 'type' => 'string']],
            ]);
        });
        add_action('admin_enqueue_scripts', function ($pagina) {
            if (self::puede() && in_array($pagina, ['toplevel_page_lyb-asistente', 'index.php'], true)) {
                wp_enqueue_style('lyb-dueno', plugins_url('assets/dueno.css', LYB_ARCHIVO), [], LYB_VERSION);
                wp_enqueue_script('lyb-dueno', plugins_url('assets/dueno.js', LYB_ARCHIVO), [], LYB_VERSION, true);
                wp_localize_script('lyb-dueno', 'lybDueno', ['url' => rest_url('lyb/v1/dueno'), 'nonce' => wp_create_nonce('wp_rest')]);
            }
        });
        add_action('wp_dashboard_setup', function () {
            if (self::puede()) {
                wp_add_dashboard_widget('lyb_dueno', 'Asistente de ' . LYB_Ajustes::ver('nombre'), [__CLASS__, 'caja']);
            }
        });
    }

    /** En una tienda también entra el encargado (shop_manager), no solo el administrador. */
    public static function permiso() {
        return class_exists('WooCommerce') ? 'manage_woocommerce' : 'manage_options';
    }

    public static function puede() {
        return current_user_can(self::permiso());
    }

    public static function preguntas() {
        $p = class_exists('WooCommerce') ? [
            'falta' => '¿Qué falta?',
            'poco' => '¿Qué se está acabando?',
            'dias' => '¿Para cuántos días me queda?',
            'por-atender' => 'Pedidos por atender',
            'vendido-7' => 'Lo más vendido (7 días)',
            'vendido-30' => 'Lo más vendido (30 días)',
            'ventas-hoy' => 'Ventas de hoy',
            'ventas-ayer' => 'Ventas de ayer',
            'ventas-semana' => 'Ventas de la semana',
            'ventas-mes' => 'Ventas del mes',
            'ventas-mes-pasado' => 'Ventas del mes pasado',
            'sin-venta' => '¿Qué no se vende?',
        ] : [];
        return apply_filters('lyb_preguntas_dueno', $p);
    }

    public static function es_boton($n) {
        return in_array(trim($n), array_map(['LYB_Buscador', 'normal'], self::preguntas()), true);
    }

    /** Qué pregunta de los botones corresponde a lo que escribió. @return string|null */
    public static function que_pregunta($texto) {
        $n = ' ' . LYB_Buscador::normal($texto) . ' ';
        $hay = self::preguntas();
        foreach ($hay as $k => $t) {
            if (trim($n) === LYB_Buscador::normal($t)) {
                return (string) $k;
            }
        }
        foreach ([
            'sin-venta' => 'no se (?:vend|mueve)|sin ventas?|no (?:he )?vend\w+ nada de|pegad[oa]s|menos vendid',
            'dias' => 'cuantos dias|para cuant|cuanto (?:me )?(?:dura|alcanza)|me alcanza',
            '' => 'cuant[oa]s? (?:pedidos?|ventas?)|promedio|ticket',
            'por-atender' => 'por (?:atender|preparar|despachar|enviar|entregar)|pedidos? pendientes?|pedidos? (?:de |para )?hoy|pedidos $|pedidos? nuev|que pedidos|tengo pedidos|hay pedidos|pendientes',
            'interesados' => 'interesad|contactar|quien quiere|dejaron sus datos|clientes nuevos',
            'poco' => 'acab|qued\w* poco|poco stock|por agotar|bajo stock|stock bajo|se me esta',
            'falta' => 'falta|agotad|sin stock|se agoto|reponer|comprar|no queda|no hay',
            'esperan' => 'esperan|esperando',
            'preguntan' => 'preguntan|preguntaron|preguntas|consultan|dudas',
            'carros' => 'carros?|carritos?|abandon',
            'cambios' => 'cambios|deshacer|que cambie|historial',
            'respaldo' => 'respald|copia|backup',
        ] as $k => $patron) {
            if ($k === '' && preg_match("/ (?:$patron)/", $n) && !preg_match('/ (?:pendient\w*|por (?:atender|preparar|despachar|enviar|entregar)|tengo) /', $n)) {
                return isset($hay['ventas-hoy']) ? 'ventas-hoy' : null;
            }
            if (isset($hay[$k]) && preg_match("/ (?:$patron)/", $n)) {
                return $k;
            }
        }
        return null;
    }

    /** @return array|null titulo, lineas[], filas[] (texto, dato, url), nota */
    public static function responder($q) {
        if (!isset(self::preguntas()[$q])) {
            return null;
        }
        $r = ['titulo' => self::preguntas()[$q], 'lineas' => [], 'filas' => []];
        $extra = apply_filters('lyb_respuesta_dueno', null, $q, $r);
        if ($extra !== null) {
            return $extra;
        }
        $hoy = new DateTimeImmutable('today', wp_timezone());
        switch ($q) {
            case 'falta':
            case 'poco':
                $lista = LYB_Informes::stock($q === 'falta' ? 'agotado' : 'poco', 51);
                foreach (array_slice($lista, 0, 50) as $p) {
                    $r['filas'][] = self::fila($p['nombre'], $q === 'falta' ? 'Agotado' : "Quedan {$p['quedan']}", self::editar($p['id']));
                }
                $n = count($lista) > 50 ? 'Más de 50' : count($lista);
                $r['lineas'][] = !$lista
                    ? ($q === 'falta' ? 'No tienes productos agotados.' : 'Ningún producto está por acabarse.')
                    : ($q === 'falta' ? "$n sin stock." : "$n por acabarse.");
                return $r;
            case 'dias':
                $dias = LYB_Informes::dias_que_quedan();
                if ($dias === null) {
                    return LYB_Preguntas::no_cuadra();
                }
                foreach (array_slice($dias, 0, 20) as $p) {
                    $r['filas'][] = self::fila($p['nombre'], ($p['dias'] < 1 ? 'Menos de 1 día' : 'Cerca de ' . $p['dias'] . ($p['dias'] === 1 ? ' día' : ' días')) . " · quedan {$p['quedan']}" . ($p['nuevo'] ? " · es nuevo: calculado con {$p['nuevo']}" : ''), self::editar($p['id']));
                }
                $r['lineas'][] = $r['filas'] ? 'Según lo que vendiste en los últimos 30 días. Es una cuenta, no una predicción.' : 'Aún no hay ventas suficientes de productos con stock contado.';
                return $r;
            case 'por-atender':
                $o = ['type' => 'shop_order', 'orderby' => 'date', 'order' => 'ASC', 'return' => 'ids', 'limit' => -1];
                $listos = wc_get_orders($o + ['status' => ['wc-processing']]);
                $espera = wc_get_orders($o + ['status' => ['wc-on-hold']]);
                $r['lineas'][] = !$listos && !$espera ? 'No tienes pedidos pendientes.' : 'Por preparar: ' . count($listos) . '. Esperando pago: ' . count($espera) . '.';
                foreach (array_slice(array_merge($listos, $espera), 0, 30) as $id) {
                    if ($p = wc_get_order($id)) {
                        $r['filas'][] = self::fila('#' . $p->get_order_number() . ' ' . $p->get_formatted_billing_full_name() . ($p->has_status('on-hold') ? ' (falta pago)' : ''),
                            LYB_Informes::plata($p->get_total() - $p->get_total_refunded()) . ($p->get_payment_method() === 'cod' ? ' · se cobra al entregar' : ''), $p->get_edit_order_url());
                    }
                }
                return $r;
            case 'vendido-7':
            case 'vendido-30':
                return self::mas_vendido($r, $hoy->modify('-' . ($q === 'vendido-7' ? 6 : 29) . ' days')->setTime(0, 0), new DateTimeImmutable('now', wp_timezone()));
            case 'sin-venta':
                $v = LYB_Informes::ventas($hoy->modify('-29 days')->setTime(0, 0)->getTimestamp(), time() + 1);
                if (!$v['cuadra']) {
                    return LYB_Preguntas::no_cuadra();
                }
                global $wpdb;
                $vendidos = [0];
                foreach (array_chunk(array_filter(array_keys($v['productos']), 'is_int'), 2000) as $ids) {
                    $vendidos = array_merge($vendidos, array_map('intval', $wpdb->get_col("SELECT IF(post_parent>0,post_parent,ID) FROM $wpdb->posts WHERE ID IN (" . implode(',', $ids) . ')')));
                }
                $quietos = wc_get_products(['limit' => 21, 'status' => 'publish', 'stock_status' => 'instock', 'exclude' => $vendidos,
                    'orderby' => 'date', 'order' => 'ASC', 'date_created' => '<' . ($hoy->getTimestamp() - 30 * DAY_IN_SECONDS)]);
                foreach (array_slice($quietos, 0, 20) as $p) {
                    $r['filas'][] = self::fila(LYB_Stock::nombre($p), $p->managing_stock() ? "Hay {$p->get_stock_quantity()}" : 'Disponible', self::editar($p->get_id()));
                }
                $viejo = $quietos || wc_get_products(['limit' => 1, 'return' => 'ids', 'status' => 'publish', 'date_created' => '<' . ($hoy->getTimestamp() - 30 * DAY_IN_SECONDS)]);
                $r['lineas'][] = $quietos ? 'Con stock, publicados hace más de 30 días y sin ventas en ese tiempo.'
                    : ($viejo ? 'Todo lo publicado hace más de 30 días tuvo ventas o está agotado.' : 'Todavía no se puede saber: ningún producto lleva más de 30 días publicado.');
                return $r;
        }
        return self::ventas($q, new DateTimeImmutable('now', wp_timezone()), $r);
    }

    /** De cuándo a cuándo se contó y qué incluye, para que se pueda revisar. */
    public static function cuenta($desde, $hasta, $total = true) {
        $justo = $hasta->format('H:i:s') === '00:00:00';
        $fin = $justo ? $hasta->modify('-1 second') : $hasta;
        return 'Contado desde el ' . $desde->format('d/m/Y H:i') . ' hasta el ' . $fin->format('d/m/Y H:i') . ', por fecha de pago (contra entrega y pedidos hechos a mano: fecha del pedido). '
            . ($total ? 'Incluye envío e impuestos, y ya descuenta las devoluciones.' : 'Incluye impuestos, sin envío, y ya descuenta las devoluciones.')
            . (get_option('timezone_string') ? '' : ' Ojo: falta elegir la ciudad en Ajustes → Generales → Zona horaria, y el día puede cortarse a otra hora.');
    }

    /** Lo que quedó fuera de la cuenta. */
    public static function ojos($v) {
        $s = [];
        if ($v['por_pagar']) {
            $s[] = "Además hay {$v['por_pagar']} esperando pago, que no están sumados.";
        }
        if ($v['otra_moneda']) {
            $s[] = "Hay {$v['otra_moneda']} en otra moneda, que no están sumados.";
        }
        if ($v['sin_detalle'] > 0) {
            $s[] = 'Hay devoluciones por ' . LYB_Informes::plata($v['sin_detalle']) . ' sin producto indicado: están en el total de ventas, pero no en cada producto.';
        }
        return $s;
    }

    public static function mas_vendido($r, $desde, $hasta) {
        $v = LYB_Informes::ventas($desde->getTimestamp(), $hasta->getTimestamp() + ($hasta->format('H:i:s') === '00:00:00' ? 0 : 1));
        if (!$v['cuadra']) {
            return LYB_Preguntas::no_cuadra();
        }
        foreach (array_slice($v['productos'], 0, 10, true) as $id => $p) {
            $r['filas'][] = self::fila($p['nombre'], "{$p['cantidad']} vendidos · " . LYB_Informes::plata($p['total']), is_int($id) ? self::editar($id) : '');
        }
        $r['lineas'][] = $v['productos'] ? self::cuenta($desde, $hasta, false) : 'No hubo ventas en ese tiempo.';
        $r['lineas'] = array_merge($r['lineas'], self::ojos($v));
        return $r;
    }

    public static function ventas($q, $ahora, $r, $rango = null, $canales = false) {
        [$desde, $hasta, $a_desde, $a_hasta, $contra] = $q ? LYB_Preguntas::tramo($q, $ahora) : [$rango[0], $rango[1], null, null, ''];
        $v = LYB_Informes::ventas($desde->getTimestamp(), $hasta->getTimestamp() + ($hasta == $ahora ? 1 : 0));
        $a = $q ? LYB_Informes::ventas($a_desde->getTimestamp(), $a_hasta->getTimestamp()) : ['total' => 0, 'cuadra' => true];
        if (!$v['cuadra'] || !$a['cuadra']) {
            return LYB_Preguntas::no_cuadra();
        }
        $r['lineas'][] = 'Vendiste ' . LYB_Informes::plata($v['total']) . ' en ' . $v['pedidos'] . ($v['pedidos'] === 1 ? ' pedido.' : ' pedidos.');
        if ($v['pedidos']) {
            $r['lineas'][] = 'Promedio por pedido: ' . LYB_Informes::plata($v['total'] / $v['pedidos']) . '.';
        }
        if ($canal = LYB_Informes::por_canal($v, $canales)) {
            $r['lineas'][] = $canal;
        }
        $r['lineas'] = array_merge($r['lineas'], self::ojos($v));
        if ($a['total'] > 0) {
            $cambio = (int) round(($v['total'] - $a['total']) / $a['total'] * 100);
            $r['lineas'][] = $cambio === 0 ? "Igual que $contra." : abs($cambio) . '% ' . ($cambio > 0 ? 'más' : 'menos') . " que $contra (" . LYB_Informes::plata($a['total']) . ').';
        }
        if (count($v['productos']) > 5) {
            $r['lineas'][] = 'Abajo van los 5 productos que más se vendieron, de ' . count($v['productos']) . '.';
        }
        foreach (array_slice($v['productos'], 0, 5) as $p) {
            $r['filas'][] = self::fila($p['nombre'], "{$p['cantidad']} · " . LYB_Informes::plata($p['total']), '');
        }
        $r['lineas'][] = self::cuenta($desde, $hasta);
        return $r;
    }

    public static function fila($texto, $dato, $url) {
        return ['texto' => html_entity_decode($texto, ENT_QUOTES, 'UTF-8'), 'dato' => (string) $dato, 'url' => (string) $url];
    }

    private static function editar($id) {
        return admin_url('post.php?action=edit&post=' . (wp_get_post_parent_id($id) ?: (int) $id));
    }

    public static function caja() {
        $a = LYB_Ajustes::todo();
        $tienda = class_exists('WooCommerce');
        $aviso = $tienda ? 'Escribe «vendí 2 filtros» para anotar una venta del local, cambia un precio o elige una pregunta. Siempre te pido confirmar.' : (self::preguntas() ? 'Elige una pregunta.' : 'Todavía no hay informes para este sitio.');
        echo '<div class="lyb-dueno" style="--lyb:' . esc_attr($a['color']) . ';--lyb-t:' . esc_attr($a['color_texto']) . '">';
        if ($tienda) {
            echo '<form class="lyb-escribir"><label>Anota una venta, cambia algo o pregunta<input type="text" maxlength="300" autocomplete="off" placeholder="Ej: vendí 2 filtros"></label><button>Enviar</button></form>';
        }
        // La respuesta va arriba de los botones: en el teléfono, abajo no se vería.
        echo '<div class="lyb-resp" aria-live="polite"><p>' . esc_html($aviso) . '</p></div><div class="lyb-botones">';
        foreach (self::preguntas() as $k => $t) {
            echo '<button type="button" data-q="' . esc_attr($k) . '">' . esc_html($t) . '</button>';
        }
        echo '</div>';
        if ($tienda) {
            LYB_Exportar::formulario();
        }
        echo '</div>';
    }

    public static function pantalla() {
        echo '<div class="wrap"><h1>' . esc_html(LYB_Ajustes::ver('nombre')) . '</h1><div style="max-width:760px;margin-top:16px">';
        self::caja();
        echo '</div></div>';
    }
}
