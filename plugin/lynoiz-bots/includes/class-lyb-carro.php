<?php
defined('ABSPATH') || exit;

/**
 * Carro abandonado: un solo correo, solo a quien marcó la casilla, con enlace para retomar y para no recibir más.
 * Estados: abierto, avisado, comprado, recuperado (compró después del correo), vencido.
 */
class LYB_Carro {
    const HOLGURA = 6 * HOUR_IN_SECONDS; // el pago por bloques crea el borrador del pedido antes de que se marque la casilla
    const DESCANSO = 7 * DAY_IN_SECONDS; // entre un correo y otro a la misma persona

    public static function iniciar() {
        add_action('lyb_cada_hora', [__CLASS__, 'limpiar']);
        add_filter('lyb_preguntas_dueno', function ($p) {
            return LYB_Ajustes::ver('carro') ? $p + ['carros' => 'Carros abandonados (30 días)'] : $p;
        }, 30);
        add_filter('lyb_respuesta_dueno', [__CLASS__, 'para_dueno'], 10, 3);
        add_action('template_redirect', [__CLASS__, 'enlaces'], 1);
        foreach (['processing', 'completed', 'on-hold'] as $e) {
            add_action("woocommerce_order_status_$e", [__CLASS__, 'compro'], 20);
        }
        if (!LYB_Ajustes::ver('carro')) {
            return;
        }
        add_action('lyb_cola', [__CLASS__, 'procesar'], 5);
        add_action('wc_ajax_lyb_carro', [__CLASS__, 'recibir']);
        add_action('init', function () {
            if (function_exists('woocommerce_register_additional_checkout_field')) {
                woocommerce_register_additional_checkout_field(['id' => 'lynoiz/recordar', 'label' => self::texto_casilla(), 'location' => 'contact', 'type' => 'checkbox', 'required' => false, 'show_in_order_confirmation' => false]);
            }
        });
        add_filter('woocommerce_billing_fields', function ($c) {
            if (is_checkout() && !is_wc_endpoint_url()) {
                $c['billing_lyb_recordar'] = ['type' => 'checkbox', 'label' => self::texto_casilla(), 'required' => false, 'priority' => 111, 'class' => ['form-row-wide']];
            }
            return $c;
        });
        add_action('wp_enqueue_scripts', function () {
            if (is_checkout() && !is_wc_endpoint_url()) {
                wp_enqueue_script('lyb-carro', plugins_url('assets/carro.js', LYB_ARCHIVO), [], LYB_VERSION, ['in_footer' => true, 'strategy' => 'defer']);
                wp_localize_script('lyb-carro', 'lybCarro', ['url' => WC_AJAX::get_endpoint('lyb_carro')]);
            }
        });
        add_action('woocommerce_cart_updated', [__CLASS__, 'cambio']);
    }

    private static function texto_casilla() {
        return 'Si no termino la compra, envíenme un correo para retomarla';
    }

    private static function huella($correo) {
        return hash_hmac('sha256', strtolower(trim($correo)), 'lyb-baja');
    }

    public static function de_baja($correo) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . LYB_BD::tabla('bajas') . ' WHERE huella=%s', self::huella($correo)));
    }

    public static function dar_baja($correo) {
        global $wpdb;
        $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . LYB_BD::tabla('bajas') . ' (huella) VALUES (%s)', self::huella($correo)));
        $wpdb->query($wpdb->prepare('DELETE FROM ' . LYB_BD::tabla('carros') . " WHERE correo=%s AND estado='abierto'", $correo));
    }

    public static function recibir() {
        nocache_headers();
        $correo = isset($_POST['correo']) && is_string($_POST['correo']) ? sanitize_email(wp_unslash($_POST['correo'])) : '';
        $si = ($_POST['acepta'] ?? '') === '1';
        if (!WC()->cart || !WC()->session || !LYB_Limite::pasa('carro', 30, HOUR_IN_SECONDS)) {
            wp_send_json(['ok' => false], 429);
        }
        wp_send_json(['ok' => self::guardar((string) WC()->session->get_customer_id(), $correo, $si, WC()->cart)]);
    }

    /** Sin permiso no se guarda nada, y si lo quitó se borra lo guardado. */
    public static function guardar($sesion, $correo, $acepta, $carro) {
        global $wpdb;
        $t = LYB_BD::tabla('carros');
        $clave = hash_hmac('sha256', $sesion, wp_salt('nonce'));
        $items = [];
        foreach ($carro->get_cart() as $i) {
            $items[] = ['p' => $i['product_id'], 'v' => $i['variation_id'], 'a' => $i['variation'], 'q' => $i['quantity']];
        }
        if (!$acepta || !is_email($correo) || !$items || self::de_baja($correo)) {
            $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE sesion=%s AND estado='abierto'", $clave));
            return false;
        }
        $fila = $wpdb->get_row($wpdb->prepare("SELECT id FROM $t WHERE sesion=%s AND estado='abierto'", $clave));
        $d = ['correo' => $correo, 'contenido' => wp_json_encode($items), 'total' => (float) $carro->get_total('edit'), 'actualizado' => time()];
        if ($fila) {
            $wpdb->update($t, $d, ['id' => $fila->id]);
        } else {
            $wpdb->insert($t, $d + ['sesion' => $clave, 'estado' => 'abierto', 'codigo' => bin2hex(random_bytes(16)), 'creado' => time()]);
        }
        return true;
    }

    /** Si ya dio permiso y cambia el carro, se guarda lo último. */
    public static function cambio() {
        global $wpdb;
        static $ocupado = false;
        if ($ocupado || !WC()->session || !WC()->cart || !WC()->session->has_session()) {
            return;
        }
        $ocupado = true;
        $clave = hash_hmac('sha256', (string) WC()->session->get_customer_id(), wp_salt('nonce'));
        $c = $wpdb->get_var($wpdb->prepare('SELECT correo FROM ' . LYB_BD::tabla('carros') . " WHERE sesion=%s AND estado='abierto'", $clave));
        if ($c) {
            self::guardar((string) WC()->session->get_customer_id(), $c, true, WC()->cart);
        }
        $ocupado = false;
    }

    public static function compro($id) {
        global $wpdb;
        $p = wc_get_order($id);
        $correo = $p ? $p->get_billing_email() : '';
        $t = LYB_BD::tabla('carros');
        $desde = $p && $p->get_date_created() ? $p->get_date_created()->getTimestamp() : time();
        $claves = [''];
        if (function_exists('WC') && WC()->session && !is_admin()) {
            $claves[] = hash_hmac('sha256', (string) WC()->session->get_customer_id(), wp_salt('nonce'));
        }
        if (!$correo && !isset($claves[1])) {
            return;
        }
        $wpdb->query($wpdb->prepare(
            "UPDATE $t SET estado=IF(estado='avisado','recuperado','comprado'), pedido=%d, actualizado=%d WHERE estado IN ('abierto','avisado') AND creado <= %d AND ((correo=%s AND correo<>'') OR sesion=%s)",
            $id, time(), $desde + self::HOLGURA, $correo, end($claves)
        ));
    }

    public static function procesar() {
        global $wpdb;
        $t = LYB_BD::tabla('carros');
        $ahora = time();
        $espera = HOUR_IN_SECONDS * (int) LYB_Ajustes::ver('carro_horas');
        $n = 0;
        foreach ($wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE estado='abierto' AND actualizado <= %d ORDER BY id LIMIT 30", $ahora - $espera)) as $c) {
            $items = self::disponibles($c);
            $hace_poco = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $t WHERE correo=%s AND avisado > %d", $c->correo, $ahora - self::DESCANSO));
            $viejo = $c->actualizado < $ahora - 3 * DAY_IN_SECONDS; // el sitio estuvo caído: ya no viene al caso
            $va = $items && !$hace_poco && !$viejo && !self::ya_compro($c);
            if (!$wpdb->query($wpdb->prepare("UPDATE $t SET estado=%s, avisado=%d WHERE id=%d AND estado='abierto' AND actualizado=%d", $va ? 'avisado' : 'vencido', $va ? $ahora : 0, $c->id, $c->actualizado))) {
                continue;
            }
            if ($va) {
                self::correo($c, $items);
                $n++;
            }
        }
        return $n;
    }

    private static function ya_compro($c) {
        return (bool) wc_get_orders(['billing_email' => $c->correo, 'status' => ['wc-processing', 'wc-completed', 'wc-on-hold'], 'date_created' => '>=' . ($c->creado - self::HOLGURA), 'limit' => 1, 'return' => 'ids']);
    }

    /** Solo lo que todavía se puede comprar, con el precio de hoy. */
    private static function disponibles($c) {
        $sale = [];
        foreach (json_decode($c->contenido, true) ?: [] as $i) {
            $p = wc_get_product($i['v'] ?: $i['p']);
            if ($p && $p->is_purchasable() && $p->is_in_stock()) {
                $q = $p->managing_stock() && !$p->backorders_allowed() ? min($i['q'], $p->get_stock_quantity()) : $i['q'];
                if ($q > 0) {
                    $sale[] = ['producto' => $p, 'q' => $q] + $i;
                }
            }
        }
        return $sale;
    }

    private static function correo($c, $items) {
        $neg = LYB_Ajustes::ver('nombre');
        $h = '<h2 style="margin:0 0 12px">Tu carro sigue guardado</h2><p>Dejaste esto en ' . esc_html($neg) . ':</p><table style="width:100%;border-collapse:collapse">';
        foreach ($items as $i) {
            $h .= '<tr><td style="padding:10px 0;border-top:1px solid #e5e5e5">' . esc_html($i['q'] . ' × ' . LYB_Stock::nombre($i['producto'])) . '</td><td style="padding:10px 0;border-top:1px solid #e5e5e5;text-align:right;white-space:nowrap">'
                . esc_html(LYB_Informes::plata(wc_get_price_to_display($i['producto'], ['qty' => $i['q']]))) . '</td></tr>';
        }
        $h .= '</table>' . LYB_Correo::boton(add_query_arg('lyb_carro', $c->codigo, home_url('/')), 'Retomar mi compra');
        $w = LYB_Bot_Cliente::whatsapp('Hola, tengo una duda con mi compra.');
        $h .= $w ? '<p>¿Tienes alguna duda? <a href="' . esc_url($w) . '">Escríbenos por WhatsApp</a>.</p>' : '';
        $h .= '<p style="font-size:13px;color:#666;margin-top:28px">Te escribimos porque marcaste la casilla para recibir este recordatorio. <a href="' . esc_url(add_query_arg('lyb_baja', $c->codigo, home_url('/'))) . '" style="color:#666">No quiero recibir más recordatorios</a>.</p>';
        LYB_Avisos::poner('carro', "carro-$c->id", 'correo', $c->correo, "Tu carro en $neg sigue guardado", $h);
    }

    private static function por_codigo($c) {
        global $wpdb;
        return is_string($c) && preg_match('/^[a-f0-9]{32}$/', $c) ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . LYB_BD::tabla('carros') . ' WHERE codigo=%s', $c)) : null;
    }

    /** Pone los productos en el carro del visitante. @return int cuántos quedaron */
    public static function retomar($c, $carro) {
        $ya = [];
        foreach ($carro->get_cart() as $i) {
            $ya[$i['product_id'] . '-' . $i['variation_id']] = true;
        }
        foreach (self::disponibles($c) as $i) {
            if (!isset($ya[$i['p'] . '-' . $i['v']])) {
                $carro->add_to_cart($i['p'], $i['q'], $i['v'], $i['a'] ?: []);
            }
        }
        return count($carro->get_cart());
    }

    public static function enlaces() {
        if (isset($_GET['lyb_carro'])) {
            nocache_headers();
            $c = self::por_codigo(is_string($_GET['lyb_carro']) ? sanitize_key(wp_unslash($_GET['lyb_carro'])) : '');
            if (!$c || !WC()->cart) {
                wp_safe_redirect(wc_get_page_permalink('shop'));
                exit;
            }
            $n = self::retomar($c, WC()->cart);
            wc_clear_notices();
            if (!$n) {
                wc_add_notice('Los productos que tenías guardados ya no están disponibles.', 'notice');
            }
            wp_safe_redirect($n ? wc_get_checkout_url() : wc_get_page_permalink('shop'));
            exit;
        }
        if (isset($_GET['lyb_baja'])) {
            nocache_headers();
            $c = self::por_codigo(is_string($_GET['lyb_baja']) ? sanitize_key(wp_unslash($_GET['lyb_baja'])) : '');
            $lista = $c && $_SERVER['REQUEST_METHOD'] === 'POST';
            if ($lista) {
                self::dar_baja($c->correo);
            }
            wp_die($lista ? '<p>Listo. No te enviaremos más recordatorios.</p>' : ($c ? '<p>¿Dejar de recibir recordatorios de compras sin terminar?</p><form method="post"><button class="button">Sí, no enviar más</button></form>' : '<p>Este enlace ya no sirve.</p>'),
                esc_html(LYB_Ajustes::ver('nombre')), ['response' => $c ? 200 : 404]);
        }
    }

    public static function limpiar() {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . LYB_BD::tabla('carros') . ' WHERE actualizado < %d', time() - 60 * DAY_IN_SECONDS));
    }

    public static function para_dueno($r, $q, $base) {
        global $wpdb;
        if ($q !== 'carros') {
            return $r;
        }
        $t = LYB_BD::tabla('carros');
        $n = [];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT estado, COUNT(*) c FROM $t WHERE creado > %d GROUP BY estado", time() - 30 * DAY_IN_SECONDS)) as $f) {
            $n[$f->estado] = (int) $f->c;
        }
        $avisados = ($n['avisado'] ?? 0) + ($n['recuperado'] ?? 0);
        $total = 0.0;
        $pagadas = $faltan = 0;
        foreach ($wpdb->get_col($wpdb->prepare("SELECT DISTINCT pedido FROM $t WHERE estado='recuperado' AND creado > %d ORDER BY pedido DESC", time() - 30 * DAY_IN_SECONDS)) as $id) {
            $p = wc_get_order($id);
            if ($p && $p->has_status(['pending', 'on-hold'])) {
                $faltan++;
            } elseif ($p && $p->has_status(['processing', 'completed']) && $p->get_currency() === get_woocommerce_currency()) {
                $pagadas++;
                $neto = (float) $p->get_total() - (float) $p->get_total_refunded();
                $total += $neto;
                if (count($base['filas']) < 20) {
                    $base['filas'][] = LYB_Bot_Dueno::fila('#' . $p->get_order_number(), LYB_Informes::plata($neto), $p->get_edit_order_url());
                }
            }
        }
        $base['lineas'][] = $avisados ? "Recordatorios enviados: $avisados. Compras recuperadas: $pagadas." : 'Todavía no se ha enviado ningún recordatorio.';
        if ($faltan) {
            $base['lineas'][] = $faltan === 1 ? 'Otra está sin pagar y no se suma.' : "Otras $faltan están sin pagar y no se suman.";
        }
        if ($total > 0) {
            $base['lineas'][] = 'Ventas recuperadas: ' . LYB_Informes::plata($total) . '.';
        }
        return $base;
    }
}
