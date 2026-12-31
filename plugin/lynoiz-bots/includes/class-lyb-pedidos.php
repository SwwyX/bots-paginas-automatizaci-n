<?php
defined('ABSPATH') || exit;

/** Avisa los pedidos nuevos, sin importar por dónde entraron (tienda, caja o panel). */
class LYB_Pedidos {
    private static $vistos = [];
    private static $venia = []; // estado anterior a la primera novedad de esta visita
    private static $cierto = []; // ya se confirmó de dónde venía

    public static function iniciar() {
        // WooCommerce antiguo (8.2) no dice en el aviso de estado de dónde venía el pedido; este otro aviso sí.
        add_action('woocommerce_order_status_changed', function ($id, $de) {
            if (isset(self::$vistos[(int) $id]) && empty(self::$cierto[(int) $id])) {
                self::$cierto[(int) $id] = true;
                self::$venia[(int) $id] = self::$venia[(int) $id] ?: (string) $de;
            }
        }, 1, 2);
        foreach (['processing', 'completed', 'on-hold'] as $estado) {
            add_action("woocommerce_order_status_$estado", function ($id, $pedido = null, $paso = []) use ($estado) {
                if (!self::$vistos) {
                    add_action('shutdown', [__CLASS__, 'despachar'], 5);
                }
                self::$vistos[(int) $id][] = $estado;
                if (!isset(self::$venia[(int) $id])) {
                    self::$venia[(int) $id] = (string) ($paso['from'] ?? '');
                    self::$cierto[(int) $id] = isset($paso['from']);
                }
            }, 10, 3);
        }
    }

    /** Se arma al terminar la visita, cuando el pedido ya está completo. */
    public static function despachar() {
        $vistos = self::$vistos;
        $venia = self::$venia;
        self::$vistos = self::$venia = self::$cierto = [];
        foreach ($vistos as $id => $estados) {
            try {
                // Un pedido que ya estaba en curso no es nuevo, aunque el plugin se haya instalado después.
                $nuevo = !in_array($venia[$id] ?? '', ['processing', 'completed', 'on-hold'], true);
                $pedido = wc_get_order($id);
                if ($pedido && $nuevo) {
                    LYB_Planilla::anotar($pedido);
                }
                self::avisar($pedido, $estados, $nuevo);
            } catch (\Throwable $e) {
                wc_get_logger()->error('Aviso de pedido ' . $id . ': ' . $e->getMessage(), ['source' => 'lynoiz-bots']);
            }
        }
    }

    /** Venta hecha en el local: con WCPOS o escribiéndole al bot. */
    public static function de_caja($pedido) {
        return self::via_caja($pedido->get_created_via());
    }

    public static function via_caja($via) {
        return in_array($via, ['woocommerce-pos', LYB_Mostrador::VIA], true);
    }

    private static function avisar($pedido, $estados, $nuevo) {
        if (!$pedido || !LYB_Ajustes::ver('aviso_pedido')) {
            return;
        }
        if (self::de_caja($pedido) && !LYB_Ajustes::ver('aviso_caja')) {
            return; // quien vende en el mostrador ya sabe que vendió
        }
        $id = $pedido->get_id();
        $pagado = $pedido->has_status(['processing', 'completed']);
        $espero = $pedido->get_meta('_lyb_espera_pago') === '1';
        if ($pagado && $espero) {
            $pedido->delete_meta_data('_lyb_espera_pago');
            $pedido->save_meta_data();
            self::poner($pedido, 'pago', "pedido-$id-pago", "Pago confirmado del pedido #{$pedido->get_order_number()}");
            return;
        }
        if (!$nuevo) {
            return;
        }
        // Un pedido ya avisado que se completa después no vuelve a avisar: el evento es el mismo.
        self::poner($pedido, 'pedido', "pedido-$id", "Pedido nuevo #{$pedido->get_order_number()}" . ($pagado ? '' : ' (falta confirmar el pago)'));
        if (!$pagado && in_array('on-hold', $estados, true) && !$pedido->get_date_paid()) {
            $pedido->update_meta_data('_lyb_espera_pago', '1');
            $pedido->save_meta_data();
        }
    }

    private static function poner($p, $tipo, $evento, $titulo) {
        $total = html_entity_decode(wp_strip_all_tags(wc_price($p->get_total(), ['currency' => $p->get_currency()])), ENT_QUOTES, 'UTF-8');
        $filas = '';
        $lineas = [];
        foreach ($p->get_items() as $i) {
            $filas .= '<li>' . esc_html($i->get_quantity() . ' × ' . $i->get_name()) . '</li>';
            $lineas[] = $i->get_quantity() . ' × ' . $i->get_name();
        }
        $datos = array_filter([
            'Cliente' => trim($p->get_formatted_billing_full_name()),
            'Teléfono' => $p->get_billing_phone(),
            'Correo' => $p->get_billing_email(),
            'Pago' => $p->get_payment_method_title(),
            'Envío' => $p->get_shipping_method(),
            'Dirección' => $p->get_shipping_method() ? wp_strip_all_tags(str_replace('<br/>', ', ', $p->get_formatted_shipping_address() ?: $p->get_formatted_billing_address())) : '',
            'Nota' => $p->get_customer_note(),
        ]);
        $html = '<h2 style="margin:0 0 12px">' . esc_html($titulo) . '</h2><ul>' . $filas . '</ul><p><strong>Total: ' . esc_html($total) . '</strong></p><p>';
        foreach ($datos as $k => $v) {
            $html .= esc_html($k) . ': ' . esc_html(html_entity_decode($v, ENT_QUOTES, 'UTF-8')) . '<br>';
        }
        $url = $p->get_edit_order_url();
        LYB_Avisos::dueno($tipo, $evento, "$titulo · $total", $html . '</p>' . LYB_Correo::boton($url, 'Ver el pedido'),
            "$titulo\n" . implode("\n", $lineas) . "\nTotal: $total\n$url");
    }
}
