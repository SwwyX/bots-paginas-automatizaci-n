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

    /** Qué pregunta de los botones corresponde a lo que escribió. @return string|null */
    public static function que_pregunta($texto) {
        $n = ' ' . LYB_Buscador::normal($texto) . ' ';
        $hay = self::preguntas();
        foreach ($hay as $k => $t) {
            if (trim($n) === LYB_Buscador::normal($t)) {
                return (string) $k;
            }
        }
        $vendi = '(?:ventas?|vend\w*|gan[eo]\w*|ingres\w*|factur\w*|entro|llevo|voy)';
        foreach ([
            'sin-venta' => 'no se (?:vend|mueve)|sin ventas?|no (?:he )?vend\w+ nada de|pegad[oa]s|menos vendid',
            'dias' => 'cuantos dias|para cuant|cuanto (?:me )?(?:dura|alcanza)|me alcanza',
            'por-atender' => 'por (?:atender|preparar|despachar|enviar|entregar)|pedidos? pendientes?|pedidos? nuev|que pedidos|tengo pedidos|hay pedidos|pendientes',
            'interesados' => 'interesad|contactar|quien quiere|dejaron sus datos|clientes nuevos',
            'poco' => 'acab|qued\w* poco|poco stock|por agotar|bajo stock|stock bajo|se me esta',
            'falta' => 'falta|agotad|sin stock|se agoto|reponer|comprar|no queda|no hay',
            'esperan' => 'esperan|esperando',
            'preguntan' => 'preguntan|preguntaron|preguntas|consultan|dudas',
            'carros' => 'carros?|carritos?|abandon',
            'cambios' => 'cambios|deshacer|que cambie|historial',
            'respaldo' => 'respald|copia|backup',
            'vendido-7' => '(?:mas vendid|se vende mas|vendo mas|top|estrella|mejor).*(?:semana|7 dias)',
            'vendido-30' => 'mas vendid|se vende mas|vendo mas|top |estrella|mejor producto',
            'ventas-mes-pasado' => "$vendi.*mes (?:pasado|anterior)|mes (?:pasado|anterior).*$vendi",
            'ventas-ayer' => 'ayer',
            'ventas-semana' => "$vendi.*semana|semana.*$vendi",
            'ventas-mes' => "$vendi.* mes |mes.*$vendi",
            'ventas-hoy' => "$vendi",
        ] as $k => $patron) {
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
                foreach (array_slice(LYB_Informes::dias_que_quedan(), 0, 20) as $p) {
                    $r['filas'][] = self::fila($p['nombre'], ($p['dias'] < 1 ? 'Menos de 1 día' : 'Cerca de ' . $p['dias'] . ($p['dias'] === 1 ? ' día' : ' días')) . " · quedan {$p['quedan']}", self::editar($p['id']));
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
                            LYB_Informes::plata($p->get_total()), $p->get_edit_order_url());
                    }
                }
                return $r;
            case 'vendido-7':
            case 'vendido-30':
                $dias = $q === 'vendido-7' ? 7 : 30;
                $v = LYB_Informes::ventas($hoy->modify('-' . ($dias - 1) . ' days')->getTimestamp(), time() + 1);
                foreach (array_slice($v['productos'], 0, 10, true) as $id => $p) {
                    $r['filas'][] = self::fila($p['nombre'], "{$p['cantidad']} vendidos · " . LYB_Informes::plata($p['total']), is_int($id) ? self::editar($id) : '');
                }
                $r['lineas'][] = $v['productos'] ? "Contando hoy y los " . ($dias - 1) . ' días anteriores.' : "No hubo ventas en los últimos $dias días.";
                return $r;
            case 'sin-venta':
                $v = LYB_Informes::ventas($hoy->modify('-29 days')->getTimestamp(), time() + 1);
                $vendidos = [];
                foreach (array_keys($v['productos']) as $id) {
                    $vendidos[] = is_int($id) ? (wp_get_post_parent_id($id) ?: $id) : 0;
                }
                $quietos = wc_get_products(['limit' => 21, 'status' => 'publish', 'stock_status' => 'instock', 'exclude' => $vendidos,
                    'orderby' => 'date', 'order' => 'ASC', 'date_created' => '<' . ($hoy->getTimestamp() - 30 * DAY_IN_SECONDS)]);
                foreach (array_slice($quietos, 0, 20) as $p) {
                    $r['filas'][] = self::fila(LYB_Stock::nombre($p), $p->managing_stock() ? "Hay {$p->get_stock_quantity()}" : 'Disponible', self::editar($p->get_id()));
                }
                $r['lineas'][] = $quietos ? 'Con stock, publicados hace más de 30 días y sin ventas en ese tiempo.' : 'Todo lo publicado hace más de 30 días tuvo ventas o está agotado.';
                return $r;
        }
        return self::ventas($q, $hoy, $r);
    }

    private static function ventas($q, $hoy, $r) {
        $ahora = new DateTimeImmutable('now', wp_timezone());
        $lunes = $hoy->modify('-' . ($hoy->format('N') - 1) . ' days');
        $mes = $hoy->modify('first day of this month');
        // Cada período se compara con un tramo anterior de igual avance, para no comparar medio mes con un mes entero.
        $avance = function ($desde, $salto) use ($ahora) {
            return min($ahora->modify($salto), $desde);
        };
        $periodos = [
            'ventas-hoy' => [$hoy, $ahora, $hoy->modify('-1 day'), $avance($hoy, '-1 day'), 'ayer a esta hora'],
            'ventas-ayer' => [$hoy->modify('-1 day'), $hoy, $hoy->modify('-2 days'), $hoy->modify('-1 day'), 'el día anterior'],
            'ventas-semana' => [$lunes, $ahora, $lunes->modify('-7 days'), $avance($lunes, '-7 days'), 'la semana pasada a esta altura'],
            'ventas-mes' => [$mes, $ahora, $mes->modify('-1 month'), $avance($mes, '-1 month'), 'el mes pasado a esta altura'],
            'ventas-mes-pasado' => [$mes->modify('-1 month'), $mes, $mes->modify('-2 months'), $mes->modify('-1 month'), 'el mes anterior a ese'],
        ];
        [$desde, $hasta, $a_desde, $a_hasta, $contra] = $periodos[$q];
        $v = LYB_Informes::ventas($desde->getTimestamp(), $hasta->getTimestamp() + ($hasta == $ahora ? 1 : 0));
        $a = LYB_Informes::ventas($a_desde->getTimestamp(), $a_hasta->getTimestamp());
        $r['lineas'][] = 'Vendiste ' . LYB_Informes::plata($v['total']) . ' en ' . $v['pedidos'] . ($v['pedidos'] === 1 ? ' pedido.' : ' pedidos.');
        if ($v['pedidos']) {
            $r['lineas'][] = 'Promedio por pedido: ' . LYB_Informes::plata($v['total'] / $v['pedidos']) . '.';
        }
        if ($canal = LYB_Informes::por_canal($v)) {
            $r['lineas'][] = $canal;
        }
        if ($v['por_pagar']) {
            $r['lineas'][] = "Además hay {$v['por_pagar']} esperando pago, que no están sumados.";
        }
        if ($a['total'] > 0) {
            $cambio = (int) round(($v['total'] - $a['total']) / $a['total'] * 100);
            $r['lineas'][] = $cambio === 0 ? "Igual que $contra." : abs($cambio) . '% ' . ($cambio > 0 ? 'más' : 'menos') . " que $contra (" . LYB_Informes::plata($a['total']) . ').';
        }
        foreach (array_slice($v['productos'], 0, 5) as $p) {
            $r['filas'][] = self::fila($p['nombre'], "{$p['cantidad']} · " . LYB_Informes::plata($p['total']), '');
        }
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
        $aviso = $tienda ? 'Escribe o elige una pregunta. Antes de cambiar algo, siempre te pido confirmar.' : (self::preguntas() ? 'Elige una pregunta.' : 'Todavía no hay informes para este sitio.');
        echo '<div class="lyb-dueno" style="--lyb:' . esc_attr($a['color']) . ';--lyb-t:' . esc_attr($a['color_texto']) . '">';
        if ($tienda) {
            echo '<form class="lyb-escribir"><label>Pregunta o cambia algo<input type="text" maxlength="300" autocomplete="off" placeholder="Ej: sube el café Colombia a 6.490"></label><button>Enviar</button></form>';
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
