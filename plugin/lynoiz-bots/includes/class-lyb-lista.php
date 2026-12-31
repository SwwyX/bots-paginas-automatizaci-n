<?php
defined('ABSPATH') || exit;

/** Pedido de varios productos por WhatsApp. El sitio revisa precio y stock; el pedido se cierra conversando con el negocio. */
class LYB_Lista {
    const MAXIMO = 20;
    const NUMEROS = ['un' => 1, 'una' => 1, 'uno' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'media docena de' => 6, 'una docena de' => 12];

    /** Deja en cifras lo que se dice con palabras: «veintidós», «treinta y cinco», «2 docenas de». Recibe el texto en minúsculas y sin tildes. */
    public static function cifras($t) {
        $u = ['un' => 1, 'una' => 1, 'uno' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9];
        $d = ['diez' => 10, 'once' => 11, 'doce' => 12, 'trece' => 13, 'catorce' => 14, 'quince' => 15, 'veinte' => 20, 'veintiun' => 21, 'veintiuno' => 21, 'veintiuna' => 21, 'treinta' => 30, 'cuarenta' => 40, 'cincuenta' => 50, 'sesenta' => 60, 'setenta' => 70, 'ochenta' => 80, 'noventa' => 90];
        foreach (array_slice($u, 3, null, true) + ['dos' => 2] as $k => $v) {
            $d["veinti$k"] = 20 + $v;
            $v > 5 && $d["dieci$k"] = 10 + $v;
        }
        $c = ['cien' => 100, 'ciento' => 100, 'doscient[oa]s' => 200, 'trescient[oa]s' => 300, 'cuatrocient[oa]s' => 400, 'quinient[oa]s' => 500, 'seiscient[oa]s' => 600, 'setecient[oa]s' => 700, 'ochocient[oa]s' => 800, 'novecient[oa]s' => 900];
        $o = function ($a) { return implode('|', array_reverse(array_keys($a))); };
        $vale = function ($w, $a) {
            foreach ($a as $k => $v) {
                if (preg_match("/^(?:$k)$/", $w)) {
                    return $v;
                }
            }
            return 0;
        };
        // «treintaicinco», «ventidos», «dies»: como se escribe hablando rápido.
        $t = preg_replace(['/(?<![a-z])(treint|cuarent|cincuent|sesent|setent|ochent|novent)a?[iy](?=(?:un|dos|tres|cuatro|cinco|seis|siete|ocho|nueve))/', '/(?<![a-z])(?:b|v)[ei]*nti(?=[a-z])/', '/(?<![a-z])dies(?![a-z])/', '/(?<![a-z])die[sc]i(?=(?:seis|siete|ocho|nueve))/'], ['$1a y ', 'veinti', 'diez', 'dieci'], $t);
        $t = preg_replace_callback("/(?<![a-z\\d])(?<!por )(?:(ciento|cien|[a-z]+cient[oa]s|quinient[oa]s)(?: (?=(?:{$o($d)}|{$o($u)})(?![a-z])))?)?(?:({$o($d)})(?: y ({$o($u)}))?|({$o($u)}))?(?![a-z\\d])/", function ($m) use ($c, $d, $u, $vale) {
            $cien = $vale($m[1] ?? '', $c);
            $solo = $vale($m[4] ?? '', $u);
            // «un», «dos» sueltos pueden ser parte de un nombre: se dejan como están.
            return $m[0] === '' || (!$cien && empty($m[2])) ? $m[0] : (string) ($cien + $vale($m[2] ?? '', $d) + $vale($m[3] ?? '', $u) + $solo);
        }, $t);
        // «11 lucas y media», «2 mil 500», «una luca y media», «media luca»: el monto completo, para no botar la mitad.
        $t = preg_replace_callback("/(?<![a-z\\d.,])(?:(\\d{1,3}|{$o($u)}) )?(lucas?|lukas?|mil)(?: y (medi[oa])| (?:y |con )?(\\d{3})(?! ?" . LYB_Cambios::MEDIDAS . "))(?![a-z\\d.,]*\\d)(?![a-z])/", function ($m) use ($u) {
            return (string) (1000 * (($m[1] ?? '') === '' ? 1 : ($u[$m[1]] ?? (int) $m[1])) + (($m[3] ?? '') !== '' ? 500 : (int) $m[4]));
        }, $t);
        $t = preg_replace('/(?<![a-z\d])media lu[ck]as?(?![a-z])/', '500', $t);
        $n = "(\\d{1,3}|{$o($u)})";
        $cuanto = function ($w) use ($u) { return $u[$w] ?? (int) $w; };
        $t = preg_replace_callback("/(?<![a-z\\d])$n (medias docenas?|pares|par)(?: de)?(?![a-z])/", function ($m) use ($cuanto) { return (string) ($cuanto($m[1]) * ($m[2][0] === 'm' ? 6 : 2)); }, $t);
        $t = preg_replace('/(?<![a-z\d])media docena(?: de)?(?![a-z])/', '6', $t);
        $t = preg_replace_callback("/(?<![a-z\\d])$n docenas?( y media)?(?: de)?(?![a-z])/", function ($m) use ($cuanto) { return (string) (12 * $cuanto($m[1]) + (empty($m[2]) ? 0 : 6)); }, $t);
        return preg_replace(['/(?<![a-z\d])docena y media(?: de)?(?![a-z])/', '/(?<![a-z\d])docena(?: de)?(?![a-z])/'], ['18', '12'], $t);
    }

    /** «2 cajas de 12 filtros»: ¿son 2 o 24? Con el stock no se adivina. @return string la duda, o vacío */
    public static function por_caja($t) {
        $n = '(\d{1,3}|' . implode('|', array_reverse(array_keys(self::NUMEROS))) . ')';
        if (!preg_match("/(?<![a-z\\d])$n (cajas?|packs?|paquetes?|bolsas?|displays?|sacos?|bandejas?|sets?|kits?) (?:de |con |x ?)(\\d{1,3})(?! ?" . LYB_Cambios::MEDIDAS . ")(?: unidades)?(?: de)? ([a-z].*)$/", trim($t), $m)) {
            return '';
        }
        foreach (array_filter(array_map('wc_get_product', LYB_Buscador::buscar("$m[2] $m[3] $m[4]", 9))) as $p) {
            if (preg_match('/ (?:caja|pack|paquete|bolsa|display|saco|bandeja|set|kit)s? (?:\w+ ){0,3}' . $m[3] . ' /', ' ' . LYB_Buscador::normal($p->get_name()) . ' ')) {
                return ''; // el producto se llama así
            }
        }
        $total = (self::NUMEROS[$m[1]] ?? (int) $m[1]) * (int) $m[3];
        return "¿Son $total unidades en total? Escríbelo con el total. Ejemplo: «$total " . trim(preg_replace('/ (?:a|con|en|por) .*$/', '', $m[4])) . '».';
    }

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
            if ($p->is_type('variation') && (!self::vendible($p) || in_array('', $p->get_attributes(), true))) {
                return [];
            }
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

    /** «agrega 2 colombia», «saca el colombia», «vacía mi lista». @return array|null */
    public static function mover($n, $mensaje) {
        if (preg_match('/ (?:vacia|vaciar|borra|borrar|elimina|eliminar|limpia|quita|saca) (?:(?:toda )?(?:mi|la) lista|todo(?: (?:de|lo de) (?:mi|la) lista)?) (?:porfa |por favor )?$/', $n)) {
            return ['quitar' => 'todo'];
        }
        if (!preg_match('/ (?:(saca|sacar|sacame|quita|quitar|quitame|elimina|eliminar|borra|borrar)|agrega|agregar|agregame|anade|anadir|suma|sumame|ponme|echame) (?:me )?(.+)$/', $n, $m)) {
            return null;
        }
        $num = '\d{1,3}|' . implode('|', array_reverse(array_keys(self::NUMEROS)));
        $q = preg_match("/^ ?($num)(?! ?" . LYB_Cambios::MEDIDAS . ') (.+)$/', $m[2], $x) ? (self::NUMEROS[$x[1]] ?? (int) $x[1]) : 1;
        $nombre = preg_replace('/ (?:a|de|en) (?:mi|la) lista | (?:por favor|porfa) /', ' ', ' ' . ($x[2] ?? $m[2]) . ' ');
        $ps = array_values(array_filter(array_map(['LYB_Bot_Cliente', 'visible'], LYB_Buscador::buscar($nombre))));
        if (count($ps) > 1 && ($claro = self::claro($ps, $nombre))) {
            $ps = [$claro];
        }
        if (!$ps) {
            return null;
        }
        if ($m[1] !== '') {
            $v = count($ps) === 1 ? LYB_Bot_Cliente::variacion($ps[0], $nombre) : null;
            $ids = $v ? [$v->get_id()] : array_merge([$ps[0]->get_id()], $ps[0]->get_children());
            // «saca 1 etiopía» saca una unidad; «saca el etiopía» lo saca entero.
            return ['quitar' => array_map('intval', $ids)] + (isset($x[1]) ? ['q' => $q] : []);
        }
        $o = count($ps) === 1 && $q > 0 && LYB_Cambios::no_calza($ps[0], $nombre) === '' ? self::opciones(LYB_Bot_Cliente::variacion($ps[0], $nombre) ?: $ps[0]) : [];
        return count($o) === 1 ? ['texto' => "Puse $q × " . LYB_Stock::nombre(wc_get_product($o[0]['id'])) . ' en tu lista.', 'lista' => [['id' => $o[0]['id'], 'q' => $q]]] : null;
    }

    /** Entre varios parecidos, el único que tiene en su nombre todas las palabras que escribió. */
    private static function claro($ps, $dicho) {
        $claves = array_filter(LYB_Buscador::palabras(LYB_Buscador::con_te($dicho, true)), function ($w) { return strlen($w) > 2 && !preg_match('/\d/', $w); });
        $si = array_filter($ps, function ($p) use ($claves) {
            $suyas = LYB_Buscador::palabras(LYB_Buscador::con_te($p->get_name(), true));
            foreach ($claves as $c) {
                if (!array_filter($suyas, function ($s) use ($c) { return LYB_Buscador::parecidas($c, $s); })) {
                    return false;
                }
            }
            return (bool) $claves;
        });
        return count($si) === 1 ? reset($si) : null;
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
        $t = self::cifras($t);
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
            $o = count($ps) === 1 ? self::opciones(LYB_Bot_Cliente::variacion($ps[0], $nombre) ?: $ps[0]) : [];
            // «taza azul» y solo hay roja: se muestra, pero no entra sola a la lista.
            if ($o && count($ps) === 1 && ($no = LYB_Cambios::no_calza($ps[0], $nombre))) {
                $dudas[] = "No veo «{$no}» en " . $ps[0]->get_name() . '. Agrégalo solo si igual te sirve.';
                $tarjetas = array_merge($tarjetas, $ps);
            } elseif (count($o) === 1 && $q > 0) {
                $lista[] = ['id' => $o[0]['id'], 'q' => $q];
            } else {
                $dudas[] = !$ps ? "No encontré «{$nombre}»." : (count($ps) > 1 || $o ? "Elige cuál quieres de «{$nombre}»." : LYB_Stock::nombre($ps[0]) . ' no está disponible.');
                $tarjetas = array_merge($tarjetas, $ps);
            }
        }
        return $lista || $tarjetas ? ['lista' => $lista, 'dudas' => $dudas, 'productos' => array_slice($tarjetas, 0, 8)] : null;
    }
}
