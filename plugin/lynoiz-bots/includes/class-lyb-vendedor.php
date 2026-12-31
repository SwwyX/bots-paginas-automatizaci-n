<?php
defined('ABSPATH') || exit;

/**
 * Quien atiende el local y no es el dueño: anota ventas y ve las suyas.
 * No tiene permiso de tienda, así que WordPress mismo le niega costos, ganancia, pedidos, precios y ajustes.
 */
class LYB_Vendedor {
    const ROL = 'lyb_vendedor';
    const PERMISO = 'lyb_vender';
    const PLAZO = 10 * MINUTE_IN_SECONDS; // para anular una venta propia; después la anula el encargado

    public static function rol() {
        remove_role(self::ROL); // se rehace, para que una versión nueva pueda quitar un permiso
        // «view_admin_dashboard» es de WooCommerce: sin él manda a «Mi cuenta» a quien no edita la tienda.
        add_role(self::ROL, 'Vendedor del local', ['read' => true, self::PERMISO => true, 'view_admin_dashboard' => true]);
    }

    /** Solo vendedor: el dueño y el encargado ya tienen su propio panel. */
    public static function soy() {
        return current_user_can(self::PERMISO) && !LYB_Bot_Dueno::puede();
    }

    public static function iniciar() {
        add_action('admin_menu', function () {
            if (self::soy()) {
                add_menu_page('Vender', 'Vender', self::PERMISO, 'lyb-vender', [__CLASS__, 'pantalla'], 'dashicons-cart', 3);
            }
        });
        // Antes de que otra pantalla alcance a cargar. Los permisos ya la negarían: esto solo evita una página de error.
        add_action('admin_menu', function () {
            global $pagenow;
            if (self::soy() && $pagenow !== 'profile.php' && ($_GET['page'] ?? '') !== 'lyb-vender') {
                wp_safe_redirect(self::url());
                exit;
            }
        }, 0);
        add_filter('login_redirect', function ($a, $pedido, $u) {
            return $u instanceof WP_User && user_can($u, self::PERMISO) && !user_can($u, LYB_Bot_Dueno::permiso()) ? self::url() : $a;
        }, 20, 3);
        add_filter('woocommerce_login_redirect', function ($a, $u) {
            return $u instanceof WP_User && user_can($u, self::PERMISO) && !user_can($u, LYB_Bot_Dueno::permiso()) ? self::url() : $a;
        }, 20, 2);
        add_action('admin_enqueue_scripts', function ($pagina) {
            if (self::soy() && $pagina === 'toplevel_page_lyb-vender') {
                wp_enqueue_style('lyb-dueno', plugins_url('assets/dueno.css', LYB_ARCHIVO), ['dashicons'], LYB_VERSION);
                wp_enqueue_script('lyb-dueno', plugins_url('assets/dueno.js', LYB_ARCHIVO), [], LYB_VERSION, true);
                wp_localize_script('lyb-dueno', 'lybDueno', ['url' => rest_url('lyb/v1/vendedor'), 'nonce' => wp_create_nonce('wp_rest'), 'antes' => []]);
            }
        });
        add_action('rest_api_init', function () {
            $texto = function ($x) { return is_scalar($x) ? (string) $x : ''; };
            foreach ([
                'escribir' => ['POST', function ($q) use ($texto) { return self::escribir($texto($q['texto'])); }],
                'confirmar' => ['POST', function ($q) use ($texto) { return LYB_Cambios::confirmar(absint($texto($q['id']))); }],
                'deshacer' => ['POST', function ($q) use ($texto) { return self::anular(absint($texto($q['id']))); }],
                'productos' => ['GET', function ($q) use ($texto) { return self::productos($texto($q['busca'])); }],
                'hoy' => ['GET', function () { return self::hoy(); }],
            ] as $ruta => [$metodo, $hacer]) {
                register_rest_route('lyb/v1', "/vendedor/$ruta", ['methods' => $metodo, 'permission_callback' => [__CLASS__, 'soy'], 'callback' => function ($q) use ($hacer) {
                    $r = rest_ensure_response($hacer($q));
                    is_wp_error($r) || $r->header('Cache-Control', 'no-store, private');
                    return $r;
                }]);
            }
        });
    }

    private static function url() {
        return admin_url('admin.php?page=lyb-vender');
    }

    /** Solo ventas. Precios, stock y preguntas del negocio no pasan por aquí. */
    private static function escribir($texto) {
        $o = LYB_Cambios::venta($texto);
        return $o ? LYB_Mostrador::proponer($o) : LYB_Cambios::decir('Aquí solo se anotan ventas', 'Toca los productos o escribe lo que vendiste. ' . LYB_Mostrador::EJEMPLO);
    }

    private static function anular($id) {
        $r = LYB_Cambios::deshacer($id);
        return $r['titulo'] === 'No hice ningún cambio' ? LYB_Cambios::decir('No anulé la venta', 'Ya estaba anulada, no es tuya o pasaron más de 10 minutos. Pídele a tu encargado que la anule.') : $r;
    }

    /** Lo que se puede tocar para vender. Sin buscar, lo más vendido con stock. */
    public static function productos($busca) {
        global $wpdb;
        $busca = trim(mb_substr(sanitize_text_field($busca), 0, 80));
        $ids = $busca !== '' ? LYB_Buscador::buscar(LYB_Buscador::con_te($busca, true), 12)
            : $wpdb->get_col("SELECT l.product_id FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID=l.product_id AND p.post_type='product' AND p.post_status='publish' WHERE l.stock_status='instock' ORDER BY l.total_sales DESC, l.product_id LIMIT 24");
        LYB_Informes::juntar($ids);
        $r = [];
        foreach ($ids as $id) {
            $p = wc_get_product($id);
            foreach ($p && $p->is_type('variable') ? array_map('wc_get_product', $p->get_children()) : [$p] as $v) {
                if (!self::vendible($v) || $v->is_type(['variable', 'grouped', 'external']) || $v->get_price() === '' || count($r) >= 24) {
                    continue;
                }
                $n = $v->managing_stock() ? (int) $v->get_stock_quantity() : null;
                $hay = $v->is_in_stock();
                if (!$hay && $busca === '') {
                    continue;
                }
                $r[] = ['id' => $v->get_id(), 'nombre' => LYB_Stock::nombre($v), 'precio' => LYB_Informes::plata(wc_get_price_including_tax($v)), 'stock' => !$hay ? 'Agotado' : ($n !== null && $n > 0 ? ($n === 1 ? 'Queda 1' : "Quedan $n") : ''), 'hay' => $hay];
            }
        }
        return $r;
    }

    /** Lo publicado, y nada más: un producto oculto o en borrador es cosa del dueño. */
    public static function vendible($p) {
        return $p && $p->get_status() === 'publish' && (!$p->get_parent_id() || get_post_status($p->get_parent_id()) === 'publish');
    }

    /** Las ventas de hoy de esta persona. Las de los demás no se muestran. */
    public static function hoy() {
        global $wpdb;
        $desde = (new DateTimeImmutable('today', wp_timezone()))->getTimestamp();
        $filas = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . LYB_BD::tabla('cambios') . " WHERE usuario=%d AND campo='venta' AND estado IN ('hecho','deshecho') AND hecho >= %d ORDER BY hecho DESC, id DESC LIMIT 500", get_current_user_id(), $desde));
        $r = ['total' => 0.0, 'ventas' => 0, 'filas' => []];
        foreach ($filas as $i => $c) {
            $o = wc_get_order((int) $c->despues);
            $va = $c->estado === 'hecho' && $o && $o->has_status('completed');
            $monto = $va ? (float) $o->get_total() - (float) $o->get_total_refunded() : 0.0;
            $r['total'] += $monto;
            $r['ventas'] += $va ? 1 : 0;
            if ($i < 30) {
                $r['filas'][] = ['texto' => preg_replace('/^Venta en el local: /', '', LYB_Mostrador::contar($c)), 'hora' => wp_date('H:i', $c->hecho), 'dato' => $va ? LYB_Informes::plata($monto) : 'Anulada', 'deshacer' => $va && $c->hecho > time() - self::PLAZO ? (int) $c->id : 0];
            }
        }
        $r['total'] = LYB_Informes::plata($r['total']);
        return $r;
    }

    public static function pantalla() {
        echo '<div class="wrap lyb-pagina"><div class="lyb-dueno lyb-completo lyb-puesto">';
        LYB_Tema_Panel::cabeza('lyb-vender', 'Hola,', 'yo', 'Toca lo que vendiste, revisa el total y confirma.');
        echo '<div class="lyb-cuerpo"><div class="lyb-izq"><section class="lyb-tarjeta lyb-rapida"><h2>¿Qué vendiste?</h2><p>Dos toques son dos unidades.</p>'
            . '<label class="lyb-busca">Buscar producto<input type="search" maxlength="80" autocomplete="off" placeholder="Ej: colombia"></label><ul aria-live="polite">';
        $hay = self::productos('');
        foreach ($hay as $p) {
            echo '<li><button type="button" data-vende="' . (int) $p['id'] . '"><b class="lyb-cuenta" aria-hidden="true"></b><span>' . esc_html($p['nombre']) . '</span><small>' . esc_html($p['precio'] . ($p['stock'] ? " · {$p['stock']}" : '')) . '</small></button></li>';
        }
        echo '</ul><p class="lyb-nadie"' . ($hay ? ' hidden' : '') . '>No hay productos para mostrar.</p>';
        LYB_Bot_Dueno::cobrar();
        echo '</section></div><div class="lyb-der"><section class="lyb-tarjeta lyb-respuesta"><p class="lyb-vivo">Tu venta</p><form class="lyb-escribir"><label>También puedes escribirla<input type="text" maxlength="300" autocomplete="off" placeholder="Ej: vendí 2 filtros en efectivo"></label><button>Enviar</button></form>'
            . '<div class="lyb-resp" aria-live="polite"><p>Aquí aparece el total antes de anotar. Nada se guarda hasta que confirmes.</p></div></section>'
            . '<section class="lyb-tarjeta lyb-mias" data-hoy><h2>Tus ventas de hoy</h2><p class="lyb-total">…</p><p class="lyb-antes"></p><ul></ul><p class="lyb-antes">Puedes anular una venta tuya durante 10 minutos. Después, pídeselo a tu encargado.</p></section></div></div></div></div>';
    }
}
