<?php
defined('ABSPATH') || exit;

/** Anota cada pedido en una planilla de Google Sheets. Va por la cola de avisos: si Google falla, se reintenta y la compra no se entera. */
class LYB_Planilla {
    const API = 'https://sheets.googleapis.com/v4/spreadsheets/';
    const TITULOS = ['Pedido', 'Fecha', 'Cliente', 'Teléfono', 'Correo', 'Productos', 'Total', 'Pago', 'Envío', 'Estado al entrar', 'Dónde'];

    public static function conectada() {
        return LYB_Ajustes::ver('planilla') !== '' && LYB_Google::correo_servicio() !== '';
    }

    /** Acepta la dirección completa de la planilla o solo su ID. @return string|null */
    public static function leer_id($v) {
        $v = trim($v);
        if (preg_match('#^https://docs\.google\.com/spreadsheets/(?:u/\d+/)?d/([\w-]{20,100})(?:[/?\#]|$)#', $v, $m)) {
            return $m[1];
        }
        return $v === '' || preg_match('/^[\w-]{20,100}$/', $v) ? $v : null;
    }

    public static function anotar($p) {
        if (!self::conectada()) {
            return;
        }
        $productos = [];
        foreach ($p->get_items() as $i) {
            $productos[] = $i->get_quantity() . ' × ' . $i->get_name();
        }
        $limpio = function ($t) {
            return mb_substr(trim(html_entity_decode(wp_strip_all_tags((string) $t), ENT_QUOTES, 'UTF-8')), 0, 5000);
        };
        $fila = [
            (string) $p->get_order_number(),
            wp_date('Y-m-d H:i', $p->get_date_created() ? $p->get_date_created()->getTimestamp() : time()),
            $limpio($p->get_formatted_billing_full_name()),
            $limpio($p->get_billing_phone()),
            $limpio($p->get_billing_email()),
            $limpio(implode(', ', $productos)),
            (float) $p->get_total(),
            $limpio($p->get_payment_method_title()),
            $limpio($p->get_shipping_method()),
            wc_get_order_status_name($p->get_status()),
            LYB_Pedidos::de_caja($p) ? 'Local' : 'Web',
        ];
        LYB_Avisos::poner('planilla', 'planilla-' . $p->get_id(), 'planilla', LYB_Ajustes::ver('planilla'),
            "Pedido #{$p->get_order_number()} a la planilla", wp_json_encode($fila, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return array|WP_Error lo que hay en la primera columna */
    public static function anotados($id) {
        $r = LYB_Google::pedir('GET', self::API . rawurlencode($id) . '/values/A:A?majorDimension=COLUMNS', null, 'planilla');
        return is_wp_error($r) ? $r : array_map('strval', $r['values'][0] ?? []);
    }

    /** @return true|string true o el motivo de la falla */
    public static function enviar($id, $cuerpo) {
        $fila = json_decode($cuerpo, true);
        if (!is_array($fila)) {
            return 'La fila está dañada.';
        }
        // Si Google anotó y la respuesta se perdió, el reintento la encuentra y no la repite.
        $hay = self::anotados($id);
        if (is_wp_error($hay)) {
            return $hay->get_error_message();
        }
        if (in_array((string) $fila[0], $hay, true)) {
            return true;
        }
        // RAW: lo que escribió el comprador entra como texto y nunca como fórmula.
        $r = LYB_Google::pedir('POST', self::API . rawurlencode($id) . '/values/A:K:append?valueInputOption=RAW&insertDataOption=INSERT_ROWS',
            ['values' => $hay ? [$fila] : [self::TITULOS, $fila]], 'planilla');
        return is_wp_error($r) ? $r->get_error_message() : true;
    }
}
