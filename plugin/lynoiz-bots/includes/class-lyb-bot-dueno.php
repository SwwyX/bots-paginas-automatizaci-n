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
            register_rest_route('lyb/v1', '/dueno/ahora', ['methods' => 'GET', 'permission_callback' => [__CLASS__, 'puede'], 'callback' => function () {
                $r = rest_ensure_response(self::recordar('ahora', self::ahora()));
                $r->header('Cache-Control', 'no-store, private');
                return $r;
            }]);
        });
        add_action('admin_enqueue_scripts', function ($pagina) {
            $nuestra = strpos($pagina, 'lyb-') !== false || strpos($pagina, 'lynoiz-bots') !== false; // Asistente, Agenda y Ajustes
            if (self::puede() && ($nuestra || $pagina === 'index.php')) {
                wp_enqueue_style('lyb-dueno', plugins_url('assets/dueno.css', LYB_ARCHIVO), ['dashicons'], LYB_VERSION);
            }
            if (self::puede() && in_array($pagina, ['toplevel_page_lyb-asistente', 'index.php'], true)) {
                wp_enqueue_script('lyb-dueno', plugins_url('assets/dueno.js', LYB_ARCHIVO), [], LYB_VERSION, true);
                wp_localize_script('lyb-dueno', 'lybDueno', ['url' => rest_url('lyb/v1/dueno'), 'nonce' => wp_create_nonce('wp_rest'), 'antes' => $pagina === 'index.php' ? [] : self::recuerdo()]);
            }
        });
        add_action('wp_dashboard_setup', function () {
            if (self::puede()) {
                wp_add_dashboard_widget('lyb_dueno', 'Asistente de ' . LYB_Ajustes::ver('nombre'), [__CLASS__, 'caja']);
            }
        });
    }

    /** Guarda los últimos números del panel, para que la próxima vez abra con ellos puestos y no en blanco. */
    public static function recordar($que, $datos) {
        $x = ['dia' => wp_date('Y-m-d'), 'datos' => $datos];
        if (get_transient("lyb_panel_$que") !== $x) {
            set_transient("lyb_panel_$que", $x, DAY_IN_SECONDS);
        }
        return $datos;
    }

    /** Solo los de hoy: las ventas de ayer no pueden aparecer como de hoy. */
    private static function recuerdo() {
        $r = [];
        foreach (['ahora', 'tablero'] as $que) {
            $x = get_transient("lyb_panel_$que");
            if (is_array($x) && ($x['dia'] ?? '') === wp_date('Y-m-d') && !empty($x['datos'])) {
                $r["/$que"] = $x['datos'];
            }
        }
        return $r;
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
            'sin-venta' => 'no se (?:\w+ )?(?:vend|mueve)|sin ventas?|no (?:he )?vend\w+ nada de|(?:que|tengo|esta|estan|productos?) (?:\w+ )?(?:pegad|parad|estancad)[oa]s?|menos (?:vendid|se vend|sale|rota)|no (?:sale|salen|rota|rotan) |sin (?:rotacion|movimiento|salida)',
            'dias' => 'cuantos dias|para cuant|cuanto (?:tiempo )?(?:me |nos )?(?:va a |van a |puede )?(?:dura|alcanza)|me alcanza',
            // La agenda, sin confundirla con «qué hora es» ni con el horario.
            'agenda-hoy' => '(?:agenda|citas?|horas?|reservas?|turnos?|atenciones) (?:\w+ ){0,3}hoy|quien(?:es)? (?:viene|vienen|tiene hora|tengo) hoy|(?:a )?quien(?:es)? (?:atiendo|atendemos|me toca)(?: atender)? hoy|hoy (?:\w+ ){0,3}(?:citas?|reservas?|agenda)',
            'agenda-semana' => '(?:mi |la )?agenda (?!\w+ (?:producto|venta))|citas? |horas? (?:agendad|reservad|tomad|pedid)|(?:tengo|hay) (?:alguna )?(?:horas?|reservas?|turnos?) |reservas (?:de|para|esta)|quien(?:es)? (?:viene|vienen) |proxim[oa]s (?:horas|citas|reservas|7 dias)',
            '' => 'cuant[oa]s? (?:pedidos?|ventas?|ordenes)|promedio|ticket',
            'por-atender' => 'por (?:atender|preparar|despachar|enviar|entregar)|pedidos? pendientes?|pedidos? (?:de |para )?hoy|pedidos $|pedidos? nuev|que pedidos|tengo pedidos|hay pedidos|pendientes|pedidos? (?:en espera|atrasad)|sin (?:despachar|enviar|entregar)|(?:que|algo|falta|tengo|debo|quien|hay) (?:\w+ ){0,3}(?:despachar|enviar|entregar|preparar) |(?:llego|entro|cayo) (?:algun|un) pedido|(?:llegaron|entraron|cayeron) pedidos|encargos |ordenes ',
            'interesados' => 'interesad|contactar|quien quiere|(?:dejo|dejaron) (?:sus|los) datos|clientes nuevos|(?:a )?quien(?:es)? (?:\w+ ){0,3}(?:llam|respond|contest|escrib|habl)\w*|(?:clientes?|gente) por (?:llamar|responder)',
            // «se me acabó» ya pasó; «se me está acabando» todavía no.
            'falta' => 'se (?:me |nos )?(?:acabo|acabaron|agoto|agotaron|termino|terminaron) |sin (?:existencias|inventario|unidades)|productos? en (?:cero|0) |que (?:\w+ )?(?:tengo|hay|debo|tenemos) (?:que )?(?:encargar|pedir|comprar|reponer|traer)',
            'poco' => 'acab(?!o de |aron de |an de )|(?:esta|estan) (?:terminando|agotando)|qued\w* (?:muy )?po(?:c|qu)|poc[oa]s? (?:stock|unidades|existencias|inventario)|por (?:agotar|terminar)|bajo (?:stock|inventario)|(?:stock|inventario) bajo|ultimas unidades|se me esta',
            'falta ' => 'falta|agotad|sin stock|se agoto|reponer|comprar|no (?:me |nos )?quedan? |no hay',
            'esperan' => 'esperan? |esperando',
            'preguntan' => 'preguntan|preguntaron|preguntas|consult|dudas',
            'carros' => 'carros?|carritos?|abandon',
            'cambios' => 'cambios|deshacer|que (?:he )?cambi(?:e|ado)|historial',
            'respaldo' => 'respald|copias? (?:de|del|segur)|copia |backup|guardad[oa] (?:\w+ ){0,3}(?:pagina|sitio|web|tienda)',
        ] as $k => $patron) {
            $k = trim($k);
            if ($k === '' && preg_match("/ (?:$patron)/", $n) && !preg_match('/ (?:pendient\w*|por (?:atender|preparar|despachar|enviar|entregar)|sin (?:despachar|enviar|entregar)|faltan?|tengo) /', $n)) {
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

    /** Cómo se ordenan las preguntas en pantalla: grupo => [ícono, [pregunta => texto corto]]. Lo que no esté aquí sale en «Más». */
    const GRUPOS = [
        'Ventas' => ['chart-bar', ['ventas-hoy' => 'Hoy', 'ventas-ayer' => 'Ayer', 'ventas-semana' => 'Esta semana', 'ventas-mes' => 'Este mes', 'ventas-mes-pasado' => 'Mes pasado', 'vendido-7' => 'Más vendido, 7 días', 'vendido-30' => 'Más vendido, 30 días']],
        'Ganancia' => ['money-alt', ['ganancia-hoy' => 'Hoy', 'ganancia-semana' => 'Esta semana', 'ganancia-mes' => 'Este mes', 'ganancia-mes-pasado' => 'Mes pasado']],
        'Productos' => ['products', ['falta' => '', 'poco' => '', 'dias' => '', 'sin-venta' => '', 'esperan' => '']],
        'Pedidos y clientes' => ['groups', ['por-atender' => '', 'interesados' => '', 'preguntan' => '', 'carros' => '']],
        'Agenda' => ['calendar-alt', ['agenda-hoy' => '', 'agenda-semana' => '']],
        'Tu sitio' => ['shield', ['respaldo' => '', 'cambios' => '']],
    ];

    /** @return array grupo => [ícono, [pregunta => [texto corto, texto completo]]], solo con lo que este sitio usa */
    private static function grupos() {
        $hay = self::preguntas();
        $sale = [];
        foreach (self::GRUPOS as $g => [$icono, $claves]) {
            foreach ($claves as $k => $corto) {
                if (isset($hay[$k])) {
                    $sale[$g] = $sale[$g] ?? [$icono, []];
                    $sale[$g][1][$k] = [$corto ?: $hay[$k], $hay[$k]];
                    unset($hay[$k]);
                }
            }
        }
        foreach ($hay as $k => $t) {
            $sale['Más'] = $sale['Más'] ?? ['plus-alt2', []];
            $sale['Más'][1][$k] = [$t, $t];
        }
        return $sale;
    }

    /** Los cuatro números de arriba. Se piden aparte para que la pantalla abra al tiro aunque la tienda sea enorme. */
    public static function ahora() {
        if (!class_exists('WooCommerce')) {
            return [];
        }
        $v = LYB_Informes::ventas((new DateTimeImmutable('today', wp_timezone()))->getTimestamp(), time() + 1);
        [, , $a, $b] = LYB_Preguntas::tramo('ventas-hoy', new DateTimeImmutable('now', wp_timezone()));
        $ayer = LYB_Informes::ventas($a->getTimestamp(), $b->getTimestamp());
        $cuantos = function ($estado) {
            return (int) wc_get_orders(['type' => 'shop_order', 'status' => $estado, 'limit' => 1, 'return' => 'ids', 'paginate' => true])->total;
        };
        $stock = function ($que) {
            $n = count(LYB_Informes::stock($que, 51));
            return [$n > 50 ? '50+' : (string) $n, $n];
        };
        $espera = $cuantos(['wc-on-hold']);
        $listos = $cuantos(['wc-processing']);
        [$poco, $np] = $stock('poco');
        [$falta, $nf] = $stock('agotado');
        return [
            'ventas-hoy' => ['dato' => $v['cuadra'] ? LYB_Informes::plata($v['total']) : 'Ver', 'nota' => $v['cuadra'] ? $v['pedidos'] . ($v['pedidos'] === 1 ? ' pedido' : ' pedidos') . ($ayer['cuadra'] && $ayer['total'] > 0 ? '. Ayer a esta hora: ' . LYB_Informes::plata($ayer['total']) : '') : 'Revisar la cuenta', 'tono' => ''],
            'por-atender' => ['dato' => (string) $listos, 'nota' => $espera ? "y $espera esperando pago" : 'por preparar', 'tono' => $listos ? 'ojo' : ''],
            'poco' => ['dato' => $poco, 'nota' => $np === 1 ? 'producto' : 'productos', 'tono' => $np ? 'ojo' : ''],
            'falta' => ['dato' => $falta, 'nota' => $nf === 1 ? 'producto' : 'productos', 'tono' => $nf ? 'mal' : ''],
        ];
    }

    private static function escribir() {
        echo '<form class="lyb-escribir"><label>Anota una venta, cambia algo o pregunta<input type="text" maxlength="300" autocomplete="off" placeholder="Ej: vendí 2 filtros"></label><button>Enviar</button></form>';
    }

    private static function abre($clase) {
        echo '<div class="lyb-dueno ' . esc_attr($clase) . '">';
    }

    private static function boton($k, $corto, $largo) {
        echo '<button type="button" data-q="' . esc_attr($k) . '"' . ($corto === $largo ? '' : ' aria-label="' . esc_attr($largo) . '"') . '>' . esc_html($corto) . '</button>';
    }

    /** Versión corta para el Escritorio de WordPress. */
    public static function caja() {
        $hay = self::preguntas();
        self::abre('lyb-corto');
        class_exists('WooCommerce') && self::escribir();
        echo '<div class="lyb-resp" aria-live="polite"><p>' . (class_exists('WooCommerce') ? 'Escribe aquí o elige una pregunta. Siempre te pido confirmar antes de cambiar algo.' : 'Elige una pregunta.') . '</p></div><div class="lyb-botones">';
        foreach (array_intersect_key($hay, array_flip(['ventas-hoy', 'por-atender', 'falta', 'poco', 'agenda-hoy', 'interesados'])) as $k => $t) {
            self::boton($k, $t, $t);
        }
        echo '</div><p class="lyb-mas"><a href="' . esc_url(admin_url('admin.php?page=lyb-asistente')) . '">Ver todas las preguntas</a></p></div>';
    }

    /** Los productos más vendidos como botones: la venta del local se anota tocando, sin escribir. Pasa por la misma confirmación de siempre. */
    private static function caja_rapida() {
        global $wpdb;
        // La tabla de búsqueda de WooCommerce evita cargar todo el catálogo.
        $ids = $wpdb->get_col("SELECT l.product_id FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID=l.product_id AND p.post_type='product' AND p.post_status='publish' WHERE l.stock_status='instock' ORDER BY l.total_sales DESC, l.product_id LIMIT 30");
        LYB_Informes::juntar($ids);
        $h = '';
        $n = 0;
        foreach ($ids as $id) {
            $p = wc_get_product($id);
            if ($n >= 9 || !$p || !$p->is_type('simple') || $p->get_price() === '' || !current_user_can('edit_product', $id)) {
                continue;
            }
            $n++;
            $h .= '<li><button type="button" data-vende="' . (int) $id . '"><b class="lyb-cuenta" aria-hidden="true"></b><span>' . esc_html($p->get_name()) . '</span><small>' . esc_html(LYB_Informes::plata(wc_get_price_including_tax($p))) . '</small></button></li>';
        }
        if (!$n) {
            return;
        }
        echo '<section class="lyb-tarjeta lyb-rapida"><h2>Vender en el local</h2><p>Toca lo que vendiste. Dos toques son dos unidades. Si no está aquí, escríbeselo al asistente.</p><ul>' . $h . '</ul>';
        self::cobrar();
        if (current_user_can('create_users')) {
            echo '<p class="lyb-otro">¿Vende otra persona? <a href="' . esc_url(admin_url('user-new.php')) . '">Créale su cuenta</a> con el perfil «Vendedor del local». No ve costos, ganancia ni ajustes.</p>';
        }
        echo '</section>';
    }

    public static function cobrar() {
        echo '<div class="lyb-cobrar" hidden><ul class="lyb-boleta"></ul><label>Pago <select><option value="">Sin anotar</option><option value="efectivo">Efectivo</option><option value="debito">Débito</option><option value="credito">Crédito</option><option value="transferencia">Transferencia</option></select></label><button type="button" class="lyb-si">Revisar venta</button><button type="button" class="lyb-vaciar">Borrar</button></div>';
    }

    public static function pantalla() {
        $tienda = class_exists('WooCommerce');
        echo '<div class="wrap lyb-pagina">';
        self::abre('lyb-completo');
        LYB_Tema_Panel::cabeza('lyb-asistente', 'Hola de nuevo,', 'yo', 'Así va ' . LYB_Ajustes::ver('nombre') . ' hoy.');
        echo '<div class="lyb-cuerpo"><div class="lyb-izq">';
        if ($tienda) {
            echo '<div class="lyb-numeros">';
            foreach (['ventas-hoy' => ['Ventas de hoy', 'chart-line'], 'por-atender' => ['Por atender', 'cart'], 'poco' => ['Se acaban', 'warning'], 'falta' => ['Agotados', 'dismiss']] as $k => [$t, $icono]) {
                echo '<button type="button" data-q="' . esc_attr($k) . '" data-n><span class="lyb-et"><i class="dashicons dashicons-' . esc_attr($icono) . '" aria-hidden="true"></i>' . esc_html($t) . '</span><strong>…</strong><small>&nbsp;</small></button>';
            }
            echo '</div><div class="lyb-tablero" data-tablero><section class="lyb-tarjeta lyb-ventas"><h2>Ventas de 14 días</h2><p class="lyb-total">…</p><p class="lyb-antes"></p><p class="lyb-leyenda" aria-hidden="true"><span>Estos 14 días</span><span>Los 14 anteriores</span></p><div class="lyb-barras"></div></section>'
                . '<section class="lyb-tarjeta lyb-ganas"><h2>Ganancia de este mes</h2><div class="lyb-medidor"><p class="lyb-total">…</p><p class="lyb-margen"></p></div><dl></dl><p class="lyb-falta"></p><p class="lyb-antes">Antes de arriendo, sueldos y comisiones.</p><a class="button" href="' . esc_url(admin_url('admin.php?page=lyb-costos')) . '">Anotar costos</a></section>'
                . '<section class="lyb-tarjeta lyb-top" hidden><h2>Lo más vendido en 28 días</h2><ol></ol></section></div>';
            self::caja_rapida();
            echo '<div class="lyb-tarjeta lyb-bajar">';
            LYB_Exportar::formulario();
            echo '</div>';
        }
        echo '</div><div class="lyb-der"><section class="lyb-tarjeta lyb-respuesta"><p class="lyb-vivo">Tu asistente</p>';
        $tienda && self::escribir();
        echo '<div class="lyb-resp" aria-live="polite"><h3>¿Qué necesitas?</h3>';
        if ($tienda) {
            echo '<ul class="lyb-guia"><li><button type="button" data-frase="vendí 2 filtros"><span class="dashicons dashicons-cart" aria-hidden="true"></span><span><strong>Anotar una venta del local</strong>vendí 2 filtros</span></button></li><li><button type="button" data-frase="colombia a 9.990"><span class="dashicons dashicons-edit" aria-hidden="true"></span><span><strong>Cambiar un precio o el stock</strong>colombia a 9.990</span></button></li><li><button type="button" data-frase="cuánto vendí ayer"><span class="dashicons dashicons-search" aria-hidden="true"></span><span><strong>Preguntar por tu negocio</strong>cuánto vendí ayer</span></button></li></ul><p>Escríbelo arriba con tus palabras. Antes de cambiar algo, siempre te pido confirmar.</p>';
        } else {
            echo '<p>Elige una pregunta de la lista.</p>';
        }
        echo '</div></section>';
        echo '<nav class="lyb-tarjeta lyb-grupos" aria-label="Preguntas">';
        $primero = true;
        foreach (self::grupos() as $g => [$icono, $qs]) {
            // «name» deja abierto un solo grupo a la vez, sin JavaScript.
            echo '<details name="lyb-grupo"' . ($primero ? ' open' : '') . '><summary><span class="dashicons dashicons-' . esc_attr($icono) . '" aria-hidden="true"></span>' . esc_html($g) . '</summary><div class="lyb-botones">';
            foreach ($qs as $k => [$corto, $largo]) {
                self::boton($k, $corto, $largo);
            }
            echo '</div></details>';
            $primero = false;
        }
        echo '</nav>';
        echo '</div></div></div></div>';
    }
}
