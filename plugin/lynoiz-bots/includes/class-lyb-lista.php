<?php
defined('ABSPATH') || exit;

/** Pedido de varios productos por WhatsApp. El sitio revisa precio y stock; el pedido se cierra conversando con el negocio. */
class LYB_Lista {
    const MAXIMO = 20;
    const NUMEROS = ['un' => 1, 'una' => 1, 'uno' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'media docena de' => 6, 'una docena de' => 12];

    public static function iniciar() {
        add_action('rest_api_init', function () {
            register_rest_route('lyb/v1', '/lista', ['methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function ($q) {
                return LYB_Limite::pasa('lista', 60, 60) ? self::revisar($q['items']) : new WP_Error('lyb_limite', 'Vas muy rápido. Espera un minuto.', ['status' => 429]);
            }]);
        });
    }

    public static function activa() {
        return LYB_Ajustes::ver('pedido_whatsapp') && LYB_Ajustes::ver('whatsapp') !== '';
    }

    /** Lo que se puede agregar de un producto: él mismo o sus variaciones con stock. */
    public static function opciones($p) {
        if (!self::activa() || !$p->is_in_stock() || !$p->is_purchasable() || $p->is_type(['grouped', 'external'])) {
            return [];
        }
        if (!$p->is_type('variable')) {
            return [['id' => $p->get_id(), 'nombre' => LYB_Stock::nombre($p)]];
        }
        $sale = [];
        foreach (array_slice($p->get_children(), 0, 30) as $h) {
            $v = wc_get_product($h);
            // Una variación con «cualquier valor» necesita elegirse en la página del producto.
            if ($v && self::vendible($v) && !in_array('', $v->get_attributes(), true)) {
                $sale[] = ['id' => $h, 'nombre' => html_entity_decode(wp_strip_all_tags(wc_get_formatted_variation($v, true, false)), ENT_QUOTES, 'UTF-8') . ' · ' . LYB_Bot_Cliente::precio($v)];
            }
        }
        return $sale;
    }

    private static function vendible($p) {
        $papa = $p->get_parent_id() ? wc_get_product($p->get_parent_id()) : $p;
        return $papa && LYB_Bot_Cliente::visible($papa->get_id()) && $p->get_status() === 'publish' && $p->is_in_stock() && $p->is_purchasable();
    }

    /** Vuelve a mirar todo en la tienda: el precio y el stock nunca salen del navegador. */
    public static function revisar($items) {
        if (!self::activa()) {
            return new WP_Error('lyb_apagado', 'Esta opción no está disponible.', ['status' => 404]);
        }
        $cantidad = [];
        foreach (array_slice(is_array($items) ? $items : [], 0, self::MAXIMO) as $i) {
            $id = is_array($i) && is_scalar($i['id'] ?? null) ? absint($i['id']) : 0;
            $q = is_array($i) && is_scalar($i['q'] ?? null) ? (int) $i['q'] : 0;
            if ($id && $q > 0) {
                $cantidad[$id] = min(999, ($cantidad[$id] ?? 0) + $q);
            }
        }
        $lineas = $avisos = $quedan = [];
        $total = 0.0;
        foreach ($cantidad as $id => $q) {
            $p = wc_get_product($id);
            if (!$p || $p->is_type(['variable', 'grouped', 'external']) || !self::vendible($p)) {
                $avisos[] = ($p && LYB_Bot_Cliente::visible($p->get_parent_id() ?: $id) ? LYB_Stock::nombre($p) : 'Un producto') . ' ya no está disponible y lo saqué.';
                continue;
            }
            $nombre = LYB_Stock::nombre($p);
            if ($p->managing_stock() && !$p->backorders_allowed()) {
                $fuente = $p->get_stock_managed_by_id();
                $hay = $quedan[$fuente] ?? (int) $p->get_stock_quantity(); // dos variaciones pueden compartir stock
                if ($hay < $q) {
                    $avisos[] = "No alcanza para $q de $nombre. Dejé lo que hay: $hay.";
                    $q = max(0, $hay);
                }
                $quedan[$fuente] = $hay - $q;
            }
            if ($p->is_sold_individually() && $q > 1) {
                $avisos[] = "$nombre se vende de a uno.";
                $q = 1;
            }
            if ($q > 0) {
                $sub = (float) wc_get_price_to_display($p, ['qty' => $q]);
                $total += $sub;
                $lineas[] = ['id' => $id, 'q' => $q, 'nombre' => $nombre, 'precio' => LYB_Informes::plata($sub)];
            }
        }
        $r = ['items' => $lineas, 'avisos' => $avisos, 'total' => LYB_Informes::plata($total), 'url' => ''];
        if ($lineas) {
            $t = "Hola, quiero pedir:\n";
            foreach ($lineas as $l) {
                $t .= "• {$l['q']} × {$l['nombre']} ({$l['precio']})\n";
            }
            $r['url'] = LYB_Bot_Cliente::whatsapp($t . "Total de productos: {$r['total']}, sin envío.");
        }
        return $r;
    }

    /**
     * «2 colombia y 1 etiopía»: dos o más productos con su cantidad.
     * @return array|null respuesta del bot, o null si la frase no es un pedido así
     */
    public static function leer($mensaje) {
        if (!self::activa()) {
            return null;
        }
        $t = ' ' . preg_replace('/\s+/', ' ', strtolower(remove_accents($mensaje))) . ' ';
        $num = '(?:\d{1,3}|' . implode('|', array_reverse(array_keys(self::NUMEROS))) . ')(?! ?' . LYB_Cambios::MEDIDAS . ')';
        $t = preg_replace("/^.*?(?= $num [a-z])/", '', $t, 1);
        $partes = preg_split("/(?:,| y | e | mas |\+|;| con )+ ?(?=$num [a-z])/", $t);
        if (count($partes) < 2) {
            return null;
        }
        $lista = $dudas = $tarjetas = [];
        foreach (array_slice($partes, 0, self::MAXIMO) as $parte) {
            if (!preg_match("/^ ?($num) (.+)$/", trim($parte), $m)) {
                return null;
            }
            $q = self::NUMEROS[$m[1]] ?? (int) $m[1];
            $nombre = trim(preg_replace('/ (?:por favor|porfa|porfavor|gracias)\W*$/', '', ' ' . preg_replace('/^(?:(?:unidades|bolsas?|paquetes?|cajas?) )?(?:de )?(?:(?:el|la|los|las) )?/', '', $m[2])));
            $ps = array_values(array_filter(array_map(['LYB_Bot_Cliente', 'visible'], LYB_Buscador::buscar(LYB_Buscador::con_te($nombre, true)))));
            $o = count($ps) === 1 ? self::opciones($ps[0]) : [];
            if (count($o) === 1 && $q > 0) {
                $lista[] = ['id' => $o[0]['id'], 'q' => $q];
            } else {
                $dudas[] = !$ps ? "No encontré «{$nombre}»." : (count($ps) > 1 || $o ? "Elige cuál quieres de «{$nombre}»." : LYB_Stock::nombre($ps[0]) . ' no está disponible.');
                $tarjetas = array_merge($tarjetas, $ps);
            }
        }
        return $lista || $tarjetas ? ['lista' => $lista, 'dudas' => $dudas, 'productos' => array_slice($tarjetas, 0, 8)] : null;
    }
}
