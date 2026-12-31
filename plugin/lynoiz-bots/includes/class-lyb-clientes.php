<?php
defined('ABSPATH') || exit;

/** Correos que un comprador recibe de la tienda: "avísame cuando vuelva" y pedir un comentario después de comprar. */
class LYB_Clientes {
    const POR_DIA = 100; // Brevo gratis permite 300 correos al día: quedan libres para los avisos del dueño
    const GOOGLE = '/(^|\.)(google\.[a-z.]{2,6}|g\.page|goo\.gl|share\.google)$/';

    public static function iniciar() {
        add_action('rest_api_init', function () {
            register_rest_route('lyb/v1', '/avisame', ['methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function ($q) { return self::esperar($q->get_params()); }]);
        });
        add_filter('woocommerce_get_stock_html', [__CLASS__, 'casilla'], 20, 2);
        add_action('wp_enqueue_scripts', function () {
            if (LYB_Ajustes::ver('avisame') && is_product()) {
                wp_enqueue_script('lyb-avisame', plugins_url('assets/avisame.js', LYB_ARCHIVO), [], LYB_VERSION, ['in_footer' => true, 'strategy' => 'defer']);
                wp_localize_script('lyb-avisame', 'lybAvisame', ['url' => rest_url('lyb/v1/avisame')]);
            }
        });
        add_action('lyb_cola', [__CLASS__, 'avisar_vueltos'], 6);
        add_action('lyb_cola', [__CLASS__, 'pedir_comentarios'], 7);
        add_action('woocommerce_order_status_completed', [__CLASS__, 'completado'], 30);
        add_action('template_redirect', [__CLASS__, 'enlaces'], 1);
        add_action('lyb_cada_hora', function () {
            global $wpdb;
            $wpdb->query($wpdb->prepare('DELETE FROM ' . LYB_BD::tabla('esperas') . ' WHERE creado < %d', time() - 180 * DAY_IN_SECONDS));
            $wpdb->query($wpdb->prepare('DELETE FROM ' . LYB_BD::tabla('comentarios') . ' WHERE cuando < %d', time() - YEAR_IN_SECONDS));
        });
        add_filter('lyb_preguntas_dueno', function ($p) {
            return LYB_Ajustes::ver('avisame') ? $p + ['esperan' => 'Agotados que alguien espera'] : $p;
        }, 26);
        add_filter('lyb_respuesta_dueno', [__CLASS__, 'para_dueno'], 10, 3);
    }

    // ---- Avísame cuando vuelva ----

    private static function agotado($id) {
        $p = wc_get_product($id);
        $papa = $p ? wc_get_product($p->get_parent_id() ?: $id) : null;
        return $papa && $papa->get_status() === 'publish' && $p->get_status() === 'publish' && $papa->get_catalog_visibility() !== 'hidden' && !get_post_field('post_password', $papa->get_id()) && !$p->is_in_stock() ? $p : null;
    }

    public static function casilla($html, $p) {
        if (!LYB_Ajustes::ver('avisame') || !(is_product() || wp_doing_ajax()) || !self::agotado($p->get_id())) {
            return $html;
        }
        $id = 'lyb-av-' . $p->get_id();
        $a = LYB_Ajustes::todo();
        // Sin <form>: en productos con variaciones quedaría dentro de otro formulario.
        return $html . '<div class="lyb-avisame" data-producto="' . (int) $p->get_id() . '" style="margin:12px 0;max-width:420px"><label for="' . $id . '" style="display:block;margin-bottom:6px">Te avisamos por correo cuando vuelva</label>'
            . '<div style="display:flex;flex-wrap:wrap;gap:8px"><input type="email" id="' . $id . '" autocomplete="email" maxlength="120" placeholder="tu@correo.cl" style="flex:1 1 180px;min-width:0;min-height:44px;box-sizing:border-box;padding:8px 12px;font-size:16px">'
            . '<button type="button" style="min-height:44px;padding:8px 18px;border:0;border-radius:6px;cursor:pointer;font-size:16px;background:' . esc_attr($a['color']) . ';color:' . esc_attr($a['color_texto']) . '">Avísame</button></div><p role="status" style="margin:6px 0 0"></p></div>';
    }

    public static function esperar($d) {
        global $wpdb;
        $t = function ($k) use ($d) { return isset($d[$k]) && is_scalar($d[$k]) ? trim((string) $d[$k]) : ''; };
        $listo = ['ok' => true, 'texto' => 'Listo. Te escribiremos una sola vez, cuando vuelva.'];
        if (!LYB_Ajustes::ver('avisame')) {
            return new WP_Error('lyb_apagado', 'Esta opción no está disponible.', ['status' => 404]);
        }
        if ($t('sitio_web') !== '') {
            return $listo;
        }
        $correo = strtolower($t('correo'));
        if (!is_email($correo) || strlen($correo) > 120) {
            return new WP_Error('lyb_correo', 'Escribe un correo válido.', ['status' => 400]);
        }
        $p = self::agotado(absint($t('producto')));
        if (!$p) {
            return new WP_Error('lyb_producto', 'Ese producto ya está disponible o no existe. Recarga la página.', ['status' => 409]);
        }
        if (!LYB_Limite::pasa('avisame', 10, HOUR_IN_SECONDS) || !LYB_Limite::pasa('avisame-total', 300, HOUR_IN_SECONDS, false)) {
            return new WP_Error('lyb_limite', 'Son muchas solicitudes. Espera un rato.', ['status' => 429]);
        }
        $tabla = LYB_BD::tabla('esperas');
        // Misma respuesta si ya estaba anotado o llegó al tope, para no revelar nada de ese correo.
        if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $tabla WHERE correo=%s", $correo)) < 20) {
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $tabla (producto,correo,creado) VALUES (%d,%s,%d)", $p->get_id(), $correo, time()));
        }
        return $listo;
    }

    /** Revisa si volvió lo que alguien espera. Primero quien se anotó antes. */
    public static function avisar_vueltos() {
        global $wpdb;
        $t = LYB_BD::tabla('esperas');
        $quedan = self::POR_DIA - (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . LYB_BD::tabla('avisos') . " WHERE tipo='volvio_cliente' AND creado > %d", time() - DAY_IN_SECONDS));
        $n = 0;
        foreach ($wpdb->get_col("SELECT producto FROM $t GROUP BY producto ORDER BY MIN(id)") as $id) {
            clean_post_cache($id);
            $p = wc_get_product($id);
            $papa = $p ? wc_get_product($p->get_parent_id() ?: $id) : null;
            if (!$papa) {
                $wpdb->delete($t, ['producto' => $id]);
                continue;
            }
            if (!$p->is_in_stock() || !$p->is_purchasable() || $papa->get_status() !== 'publish') {
                continue;
            }
            foreach ($wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE producto=%d ORDER BY id LIMIT 30", $id)) as $e) {
                if ($n >= $quedan) {
                    return $n;
                }
                $nombre = LYB_Stock::nombre($p);
                // Primero queda el aviso y después se borra la espera: si se corta entre medio, no se pierde ni se repite.
                $n += LYB_Avisos::poner('volvio_cliente', "espera-$e->id", 'correo', $e->correo, "Volvió: $nombre", '<h2 style="margin:0 0 12px">' . esc_html("Volvió $nombre") . '</h2><p>Nos pediste que te avisáramos. Ya está disponible en ' . esc_html(LYB_Ajustes::ver('nombre')) . '.</p><p>No lo reservamos: se vende por orden de compra.</p>'
                    . LYB_Correo::boton($p->get_permalink(), 'Ver el producto') . self::pie($e->correo, 'Te escribimos solo por este aviso.'));
                $wpdb->delete($t, ['id' => $e->id]);
            }
        }
        return $n;
    }

    // ---- Comentario en Google ----

    /** Solo direcciones de Google. @return string|null null si no sirve */
    public static function leer_enlace($v) {
        $v = trim($v);
        $u = wp_parse_url($v);
        return $v === '' ? '' : (($u['scheme'] ?? '') === 'https' && !isset($u['user']) && preg_match(self::GOOGLE, strtolower($u['host'] ?? '')) ? esc_url_raw($v, ['https']) : null);
    }

    private static function huella($correo) {
        return hash_hmac('sha256', strtolower(trim($correo)), wp_salt('auth'));
    }

    public static function completado($id) {
        global $wpdb;
        $p = LYB_Ajustes::ver('comentario_url') !== '' ? wc_get_order($id) : null;
        // Un pedido viejo que se completa ahora al ordenar la tienda no recibe nada.
        if ($p && is_email($p->get_billing_email()) && $p->get_date_created() && $p->get_date_created()->getTimestamp() > time() - 60 * DAY_IN_SECONDS) {
            $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . LYB_BD::tabla('comentarios') . " (pedido,huella,cuando,estado) VALUES (%d,%s,%d,'espera')", $id, self::huella($p->get_billing_email()), time() + DAY_IN_SECONDS * (int) LYB_Ajustes::ver('comentario_dias')));
        }
    }

    public static function pedir_comentarios() {
        global $wpdb;
        $t = LYB_BD::tabla('comentarios');
        $url = LYB_Ajustes::ver('comentario_url');
        $n = 0;
        foreach ($wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE estado='espera' AND cuando <= %d ORDER BY cuando, pedido LIMIT 20", time())) as $c) {
            $p = wc_get_order($c->pedido);
            $va = $url !== '' && $p && $p->has_status('completed') && (float) $p->get_total_refunded() <= 0 && is_email($p->get_billing_email()) && !LYB_Carro::de_baja($p->get_billing_email())
                && $c->cuando > time() - 14 * DAY_IN_SECONDS
                && !$wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE huella=%s AND estado='enviado' AND cuando > %d LIMIT 1", $c->huella, time() - 180 * DAY_IN_SECONDS));
            if (!$wpdb->query($wpdb->prepare("UPDATE $t SET estado=%s, cuando=%d WHERE pedido=%d AND estado='espera'", $va ? 'enviado' : 'no', time(), $c->pedido)) || !$va) {
                continue;
            }
            $neg = LYB_Ajustes::ver('nombre');
            LYB_Avisos::poner('comentario', "comentario-$c->pedido", 'correo', $p->get_billing_email(), "¿Cómo te fue con tu compra en $neg?", '<h2 style="margin:0 0 12px">¿Cómo te fue con tu compra?</h2><p>Tu opinión, buena o mala, nos ayuda a mejorar y orienta a otras personas.</p>'
                . LYB_Correo::boton($url, 'Dejar un comentario en Google') . (($w = LYB_Bot_Cliente::whatsapp("Hola, tuve un problema con mi pedido #{$p->get_order_number()}.")) ? '<p>¿Hubo un problema? <a href="' . esc_url($w) . '">Escríbenos por WhatsApp</a>.</p>' : '')
                . self::pie($p->get_billing_email(), 'Te escribimos porque compraste con nosotros.'));
            $n++;
        }
        return $n;
    }

    // ---- No recibir más ----

    public static function firma($correo) {
        $c = rtrim(strtr(base64_encode(strtolower(trim($correo))), '+/', '-_'), '=');
        return $c . '.' . substr(hash_hmac('sha256', $c, wp_salt('auth') . 'lyb-no-mas'), 0, 32);
    }

    public static function leer_firma($f) {
        $f = is_string($f) ? rtrim($f, '.') : ''; // algunos correos pegan el punto final de la frase
        if (!preg_match('/^([\w-]{4,240})\.[a-f0-9]{32}$/', $f, $m)) {
            return null;
        }
        $correo = (string) base64_decode(strtr($m[1], '-_', '+/'));
        return hash_equals(self::firma($correo), $f) ? $correo : null;
    }

    private static function pie($correo, $motivo) {
        return '<p style="font-size:13px;color:#666;margin-top:28px">' . esc_html($motivo) . ' <a href="' . esc_url(add_query_arg('lyb_no_mas', self::firma($correo), home_url('/'))) . '" style="color:#666">No quiero recibir más correos como este</a>.</p>';
    }

    public static function enlaces() {
        global $wpdb;
        if (!isset($_GET['lyb_no_mas'])) {
            return;
        }
        nocache_headers();
        $correo = self::leer_firma(is_string($_GET['lyb_no_mas']) ? sanitize_text_field(wp_unslash($_GET['lyb_no_mas'])) : '');
        $lista = $correo && $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($lista) {
            LYB_Carro::dar_baja($correo);
            $wpdb->delete(LYB_BD::tabla('esperas'), ['correo' => $correo]);
        }
        wp_die($lista ? '<p>Listo. No te enviaremos más.</p>' : ($correo ? '<p>¿Dejar de recibir recordatorios y pedidos de opinión?</p><form method="post"><button class="button">Sí, no enviar más</button></form>' : '<p>Este enlace no sirve.</p>'),
            esc_html(LYB_Ajustes::ver('nombre')), ['response' => $correo ? 200 : 404]);
    }

    public static function para_dueno($r, $q, $base) {
        global $wpdb;
        if ($q !== 'esperan') {
            return $r;
        }
        foreach ($wpdb->get_results('SELECT producto, COUNT(*) n FROM ' . LYB_BD::tabla('esperas') . ' GROUP BY producto ORDER BY n DESC, producto LIMIT 30') as $f) {
            if ($p = wc_get_product($f->producto)) {
                $base['filas'][] = LYB_Bot_Dueno::fila(LYB_Stock::nombre($p), $f->n === '1' ? '1 persona' : "$f->n personas", admin_url('post.php?action=edit&post=' . ($p->get_parent_id() ?: $p->get_id())));
            }
        }
        $base['lineas'][] = $base['filas'] ? 'Les llega un correo solo cuando repongas.' : 'Nadie está esperando un producto.';
        return $base;
    }
}
