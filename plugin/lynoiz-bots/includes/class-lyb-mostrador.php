<?php
defined('ABSPATH') || exit;

/**
 * La caja como bot: «vendí 2 colombia y 1 etiopía» anota una venta del local.
 * Queda como pedido completado de WooCommerce, así el stock baja, los avisos salen y los informes la suman.
 */
class LYB_Mostrador {
    const VIA = 'lyb-mostrador';
    const MAXIMO = 15; // productos distintos en una venta
    const PAGOS = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'debito' => 'Débito', 'credito' => 'Crédito', 'transferencia' => 'Transferencia', 'transbank' => 'Tarjeta'];
    const EJEMPLO = 'Ejemplo: «vendí 2 filtros y 1 prensa».';

    public static function iniciar() {
        // Quien anota la venta ya sabe que vendió: WooCommerce no necesita escribirle.
        foreach (['new_order', 'cancelled_order', 'customer_completed_order'] as $correo) {
            add_filter("woocommerce_email_enabled_$correo", function ($va, $pedido = null) {
                return $va && !($pedido instanceof WC_Order && $pedido->get_created_via() === self::VIA);
            }, 10, 2);
        }
    }

    /** @return array|null null si no es una venta; error; o lineas [[cantidad, nombre]] y pago */
    public static function leer($texto) {
        $num = '(?:\d{1,3}|un par de|' . implode('|', array_reverse(array_keys(LYB_Lista::NUMEROS))) . ')(?![\d.,]*\d)(?! ?' . LYB_Cambios::MEDIDAS . ')';
        $t = LYB_Lista::cifras(str_replace('×', 'x', strtolower(remove_accents(str_replace('×', 'x', $texto)))));
        $t = str_replace(['¿', '?', '¡', '!', '"', '«', '»', ':', '(', ')'], ' ', $t);
        $t = ' ' . trim(preg_replace('/\s+/u', ' ', $t), ' .,') . ' ';
        $t0 = $t;
        if (!preg_match('/^(.*?) (?:[vb]e?nd[ie]\w*|venta|se (?:me |nos )?(?:llev|fue)\w*|(?:me|nos) (?:llev|compr)(?:o|aron)|compraron|llevaron),? (.*)$/', $t, $m)) {
            // «salieron 2 filtros», «entregué una prensa»: puede ser una venta o un pedido de la página, que ya descontó.
            if (preg_match("/^ (?:hoy )?(?:salio|salieron|entregue|entregamos|despache|despachamos) ($num [a-z#][^,\d]*) $/", $t, $m)) {
                return ['error' => 'Si fue una venta del local, tócala aquí abajo o escribe «vendí» en vez de esa palabra. Si era un pedido de la página, ya está descontado.', 'frase' => 'vendí ' . trim($m[1])];
            }
            return null;
        }
        $antes = " $m[1] ";
        $t = " $m[2] ";
        if (preg_match('/ [vb]end(?:er\w+|iera\w*|iese\w*) /', $t0) || preg_match('/ (?:quiero|quisiera|queria|voy a|vamos a|van a|necesito|tengo que|hay que|pienso|puedo|podria|podemos|espero|falta|me gustaria|debo|deberia|si|por|sin|ojala) (?:poder )?(?:vender|vendo) /', $t0)) {
            return ['error' => 'Aquí se anotan ventas ya hechas. Cuando la vendas, escribe por ejemplo «vendí 2 filtros».'];
        }
        // «ayer vendí 2», «anoche vendí 2»: el día puede ir antes. «esta mañana» sí es de hoy.
        $dias = implode('|', LYB_Preguntas::DIAS);
        $otro_dia = "/ (?:ayer|anoche|anteayer|antier|antes de ayer|(?:el|este) (?:dia )?(?:$dias)(?: pasado)?|(?:el )?\\d{1,2} de (?:" . implode('|', LYB_Preguntas::MESES) . ')|en (?:' . implode('|', LYB_Preguntas::MESES) . ')|semana pasada|mes pasado)(?= )/';
        if (preg_match($otro_dia, $t0) && preg_match("/ $num /", $t) && !preg_match('/ (?:que|cuant\w+|como|cual(?:es)?) /', $t0)) {
            return ['error' => 'Aquí se anotan las ventas de este momento. ' . (LYB_Vendedor::soy() ? 'Una de otro día la agrega tu encargado.' : 'Una de otro día se agrega en WooCommerce → Pedidos, con su fecha.')];
        }
        if (preg_match('/ manana (?!que )/', preg_replace('/ (?:esta|la|de) manana /', ' ', $t0)) && preg_match("/ $num /", $t)) {
            return ['error' => 'Aquí se anotan ventas ya hechas. Cuando la vendas, escribe por ejemplo «vendí 2 filtros».'];
        }
        if (preg_match('/ (?:se rompio|llegaron|repuse) /', $antes)) { // «perdí 10 en la venta»
            return ['error' => 'No me quedó claro si es una venta. Escríbeme una cosa a la vez. ' . self::EJEMPLO];
        }
        // «se robaron 2 colombia y vendí 1 etiopía»: la primera parte también dice algo, y no se bota.
        if (preg_match("/ $num (?!" . LYB_Cambios::GENTE . ')[a-z#]/', preg_replace('/ a las? \d{1,2}(?:[ .]\d{2})?/', ' ', $antes)) && preg_match("/^ (?:\w+ )?$num [a-z#]/", $t)) {
            return ['error' => 'Son dos cosas distintas. Escríbeme una a la vez. ' . self::EJEMPLO];
        }
        if (preg_match('/ (?:quedan?|hay|faltan?|llegaron|tengo) (?:\w+ )?\d/', $antes)) {
            return ['error' => 'No me quedó claro si es una venta o lo que queda. Escribe «vendí 5 filtros» o «quedan 5 filtros».'];
        }
        if (preg_match('/ (?:casi|como|unos|unas|aprox\w*|mas o menos|(?:mas|menos|cerca|alrededor) de|al menos|por lo menos|minimo|maximo) (?=' . $num . ' )|^ *' . $num . '(?: y|,)? ' . $num . ' [a-z#]/', $t)) {
            return ['error' => 'Dime el número exacto que vendiste. ' . self::EJEMPLO];
        }
        if (preg_match('/ y medi[oa](?! (?:kilo|litro|kg|docena))(?= |$)/', $t)) {
            return ['error' => 'Las ventas van en unidades enteras, de 1 a 999. ' . self::EJEMPLO];
        }
        // «vendí hartos filtros», «vendí todos»: sin un número no se inventa uno.
        if (preg_match("/^ (?:(?:de |del )?(?:tod[oa]s?|vari[oa]s|hart[oa]s?|algun[oa]s?|much[oa]s?|poc[oa]s|un[oa]s|caleta|ene|cualquier cantidad|(?:l[oa]s )?ultim[oa]s|resto|casi)) (?!$num )/", $t) && LYB_Buscador::buscar(LYB_Buscador::con_te($t, true), 1)) {
            return ['error' => 'Dime el número exacto que vendiste. ' . self::EJEMPLO];
        }
        // «vendí 2 colombia y quedan 5 etiopía»: son dos productos, así que son dos cambios.
        if (preg_match('/ quedan? \d+ (?:de )?(?!unidad|en |no |y )[a-z#]/', $t)) {
            return ['error' => 'Son dos cosas distintas. Escríbeme una a la vez. ' . self::EJEMPLO];
        }
        // «vendí 2 y quedan 5»: esas 5 no se usan, y se dice.
        $quedan = preg_match('/ quedan? (\d+)/', $t, $x) ? (int) $x[1] : null;
        if (preg_match('/ (?:que|cual(?:es)?|como|no|nunca|tampoco|cuando|quien|dime|ver|\w*(?:anul|borr|elimin|deshac|deshag|cancel|devolv|devuel|corrig|correg)\w*) /', $antes) || preg_match('/ cuant[oa]s? /', $antes . $t)) {
            return null; // es una pregunta: «cuánto vendí hoy»
        }
        $t = preg_replace('/[,.]? (?:y )?(?:me |nos |solo |ahora )*quedan? .*$/', ' ', $t);
        $t = preg_replace('/ (?:hoy|recien|ahora|denuevo|por favor|porfa|gracias|en (?:el|la) (?:local|tienda|mostrador|caja)|hace (?:un )?(?:rato|ratito|poco|poquito)|hace \d+ (?:minutos?|min|horas?)|(?:en|esta|por) (?:la )?(?:manana|tarde|noche)|denantes?|endenantes?|ahorita|un total de|en total)(?= )/', ' ', $t);
        // A quién: «a un turista», «al vecino», «a don Pedro». Después de «a un» va una persona, no un producto.
        $t = preg_replace('/ (?:a (?:un|una|unos|unas|mi|mis|otr[oa]s?) [a-z]+|al? (?:la |el |l[oa]s )?' . LYB_Cambios::GENTE . '(?: \d+(?=\s*$|,| con | por ))?|a (?:don|dona) [a-z]+)(?=\s*$| (?:con |en |por |y |\d)|,)/', ' ', $t);
        $t = preg_replace('/ y (?:tambien|ademas|aparte)(?: de)? /', ' y ', preg_replace('/,? (?:junto (?:con|a)|ademas(?: de)?|tambien|aparte(?: de)?) (?=' . $num . ' )/', ' y ', $t));
        $t = preg_replace('/ (?:de )?(?:los|las) de (?=\d+(?: ?' . LYB_Cambios::MEDIDAS . ')?(?: |,))/', ' de ', $t);
        // «colombia 2 unidades»: la palabra «unidades» al final no es un producto.
        $t = preg_replace('/(?<=[a-z]) (\d{1,3}) unidad(?:es)?(?= ?(?:,|y | $|$))/', ' $1', $t);
        $pago = '';
        // Otras maneras de decir cómo pagó: «al contado», «redcompra», «por transfe», «por la maquinita».
        foreach ([
            '(?:al contado|(?:en |con )(?:cash|billetes?|plata|sencillo))' => 'en efectivo',
            '(?:con |por )?(?:la )?(?:redcompra|red compra|cuenta ?rut)' => 'con debito',
            '(?:con |por )(?:el |la |una )?(?:maquinita|maquina|webpay|pos|sumup|getnet|datafono|plastico)' => 'con tarjeta',
            '(?:y |,)? ?(?:me |nos )?(?:lo |la )?(?:transfirio|transfirieron|deposito|depositaron)(?=\s*$| ?,)|(?:y )?(?:me |nos )?(?:hizo|hicieron) (?:una )?transfer\w*|(?:con |por )(?:una )?(?:transfe|transf|deposito)(?:rencia)?(?: bancaria)?' => 'por transferencia',
            '(?:con |por )?tarjeta de (debito|credito)' => 'con $1',
        ] as $de => $a) {
            $t = preg_replace("/ (?:$de)(?= |,)/", " $a", $t);
        }
        // «en efectivo vendí 2 colombia».
        if (preg_match('/ (?:con|en|por) (' . implode('|', array_keys(self::PAGOS)) . ') /', $antes, $x)) {
            $pago = self::PAGOS[$x[1]];
            $antes = str_replace($x[0], ' ', $antes);
        }
        $t = preg_replace_callback('/,? (?:y )?(?:me |nos )?(?:(?:pag|cancel|abon)\w+ )?(?:con |en |por )?(' . implode('|', array_keys(self::PAGOS)) . ')(?= )/', function ($x) use (&$pago) {
            $pago = self::PAGOS[$x[1]];
            return ' ';
        }, $t);
        $t = trim(preg_replace('/\s+/', ' ', $t), ' ,.');
        $antes = trim(preg_replace('/ (?:hoy|recien|ahora|ya|hola|oye|se|me|yo) /', ' ', str_replace(' ', '  ', $antes)));
        if (preg_match("/^(?:$num)?$/", $t)) { // «colombia vendí 2»
            $t = trim("$t $antes");
        }
        $t = preg_replace('/^mil (?=[a-z#])/', '1000 ', $t);
        // «mesa 4», «boleta 123», «a las 17:30»: es de la venta, no del producto.
        $t = trim(preg_replace('/(?: a las? \d{1,2}(?:[ .:]\d{2})?(?: ?(?:hrs?|horas?|am|pm))?| (?:(?:al?|del?|la|el|para|en|con) )*(?:cliente|mesa|boleta|factura|ticket|folio)(?: (?:n|nro|numero))? ?\d+)(?= |$)/', ' ', $t));
        if (preg_match('/(?<![a-z\d])\d ?x ?\d(?!\d)|^\d+ ?[+\/] ?\d/', $t) || preg_match('/ (?:descuento|dcto|rebaja|rebajad[oa]s?|fiad[oa]s?|cortesia|mitad de precio|(?:pagaron|pago|cobre|abono) \$? ?\d[\d.]*|promo\w* de \d|(?<! caja )(?<! set )de regalo|regalad[oa]s?|gratis)(?=[ ,.])|\d ?(?:%|por ?ciento)/', " $t ")) {
            return ['error' => 'La venta se anota con el precio de la tienda: aquí no van descuentos, promociones, regalos ni fiados. Si cobraste otro monto, anótala en WooCommerce → Pedidos.'];
        }
        $t = preg_replace('/(^| )(\d+) ?(?:x|-) ?(?=[a-z#])/', '$1$2 ', $t);
        $t = preg_replace('/(^|,| y )\s*x ?(\d+) (?=[a-z#])/', '$1 $2 ', $t);
        $t = preg_replace('/(^|,| y )\s*([a-z#][^,]*?) x ?(\d+)(?=\s*(?:,| y |$))/', '$1 $3 $2', $t);
        $t = trim(preg_replace('/\s+/', ' ', $t));
        $hay_numero = preg_match("/(?:^| )$num [a-z#]/", $t);
        // «etiopia 3» y «filtros 4, prensa 1»: la cantidad va al final. «blend 250» no: 250 es el tamaño.
        if (preg_match('/^[a-z#].*(?:[^#\d])\d{1,3}$/', $t) && !preg_match("/^$num /", $t)) {
            $partes = preg_split('/(?:,| y )+ ?/', $t);
            $al_final = [];
            foreach ($partes as $x) {
                if (preg_match('/^(#\d+|[a-z]\D*(?:[a-z]\d+\D*)*) (\d{1,3})$/', trim($x), $y)) {
                    $p = $y[1][0] === '#' ? null : wc_get_product(LYB_Buscador::buscar(LYB_Buscador::con_te($y[1], true), 1)[0] ?? 0);
                    $al_final[] = $p && LYB_Cambios::sobra($p, $y[2]) === '' ? ((int) $y[2] < 100 ? '?' : "1 $y[1] $y[2]") : "$y[2] $y[1]";
                }
            }
            if (in_array('?', $al_final, true)) {
                return ['error' => 'Ese número también es parte del nombre del producto. Pon la cantidad primero. ' . self::EJEMPLO];
            }
            if (count($al_final) === count($partes)) {
                $t = implode(', ', $al_final);
                $hay_numero = true;
            } elseif ($hay_numero) {
                return ['error' => 'No me quedó clara la venta: pon la cantidad antes de cada producto. ' . self::EJEMPLO];
            }
        }
        if ($duda = LYB_Lista::por_caja($t)) {
            return ['error' => $duda];
        }
        if (preg_match('/ (?:ayer|anteayer|antier|semana|semanas|mes|dias)(?= )/', " $t ")) {
            return $hay_numero && !preg_match('/^\d+ (?:dias|semanas|mes)/', $t) ? ['error' => 'Aquí se anotan las ventas de este momento. ' . (LYB_Vendedor::soy() ? 'Una de otro día la agrega tu encargado.' : 'Una de otro día se agrega en WooCommerce → Pedidos, con su fecha.')] : null;
        }
        if (preg_match('/^-|^\d+[.,]\d|^\d{4}/', $t) || preg_match('/^0+ /', $t)) {
            return ['error' => 'Las ventas van en unidades enteras, de 1 a 999. ' . self::EJEMPLO];
        }
        if (preg_match('/^\S+ ?' . LYB_Cambios::MEDIDAS . '/', $t) && preg_match('/^(?:\d|un |una |medio )/', $t)) {
            return ['error' => 'Dime cuántas unidades, y el tamaño después. Ejemplo: «vendí 1 café de 1 kg».'];
        }
        if (preg_match('/ (?:(?:a|en|por) \$? ?(?:\d{3,}|\d{1,3}[.,]\d{3})|\$ ?\d|\d[\d.,]* ?(?:lucas?|mil|pesos)\b)/', " $t")) {
            return ['error' => 'La venta se anota con el precio de la tienda. Escríbela sin el precio. ' . self::EJEMPLO];
        }
        if (!$hay_numero) {
            // «vendí un colombia» y «vendí colombia» son una unidad, pero solo si de verdad es un producto.
            return $t !== '' && ($t[0] === '#' || LYB_Buscador::buscar(LYB_Buscador::con_te($t, true))) ? ['lineas' => [[1, self::nombre($t)]], 'pago' => $pago] : null;
        }
        // «vendí colombia y 2 filtros»: lo que va antes del primer número no se bota si es un producto.
        if (!preg_match("/^$num [a-z#]/", $t) && preg_match("/^(.+?)(?<![a-z\d])$num [a-z#]/", $t, $m) && LYB_Buscador::buscar(LYB_Buscador::con_te($m[1], true), 1)) {
            return ['error' => 'Dime cuántos de cada uno. ' . self::EJEMPLO];
        }
        $t = preg_replace("/^.*?(?=(?<![a-z\d])$num [a-z#])/", '', $t, 1);
        $lineas = [];
        foreach (preg_split("/(?:,| y | e | mas |\+|;| con )+ ?(?=$num [a-z#])/", $t) as $parte) {
            if (!preg_match("/^($num) (.+)$/", trim($parte), $m)) {
                return ['error' => 'No me quedó clara la venta. ' . self::EJEMPLO];
            }
            $q = $m[1] === 'un par de' ? 2 : (LYB_Lista::NUMEROS[$m[1]] ?? (int) $m[1]);
            if ($q < 1) {
                return ['error' => 'Las ventas van en unidades enteras, de 1 a 999. ' . self::EJEMPLO];
            }
            $lineas[] = [$q, self::nombre($m[2])];
        }
        return count($lineas) > self::MAXIMO ? ['error' => 'Son muchos productos juntos. Anótala en dos partes.'] : ['lineas' => $lineas, 'pago' => $pago, 'quedan' => $quedan];
    }

    private static function nombre($n) {
        return trim(preg_replace('/^(?:mas (?=de ))?(?:(?:unidad(?:es)?|bols(?:it)?as?|paquet(?:it[oe]|e)s?|caj(?:it)?as?|frasc?q?u?(?:it)?os?) (?=de ))?(?:(?:de|del|el|la|los|las) )*/', '', trim($n)), ' ,.');
    }

    private static function no($motivo) {
        return LYB_Cambios::decir('No anoté la venta', $motivo);
    }

    /** Muestra lo que entendió, con el total y el stock que quedará. No anota nada todavía. */
    public static function proponer($o) {
        global $wpdb;
        if (isset($o['error'])) {
            // Cuando falta solo confirmar qué fue, se ofrece la frase ya lista para tocar.
            return LYB_Cambios::decir('No anoté la venta', $o['error'], isset($o['frase']) ? ['opciones' => [['texto' => 'Fue una venta del local', 'frase' => $o['frase']]]] : []);
        }
        $cantidad = [];
        foreach ($o['lineas'] as $i => [$q, $nombre]) {
            $id = preg_match('/^#(\d+)$/', $nombre, $m) ? (int) $m[1] : 0;
            if (!$id && preg_match('/ \d{1,3} (?!' . LYB_Cambios::MEDIDAS . ')[a-z]{3,}/', $nombre) && LYB_Cambios::sobra_en($nombre)) {
                return self::no('Separa cada producto con una coma. ' . self::EJEMPLO);
            }
            $p = LYB_Cambios::elegir(['campo' => 'venta', 'nombre' => $nombre], $id);
            if (is_array($p)) {
                if (empty($p['opciones'])) {
                    return self::no($p['motivo'] ?? ($id ? 'Ese producto no existe o no tienes permiso para venderlo.' : "No encontré «{$nombre}» entre tus productos publicados." . LYB_Buscador::aun()));
                }
                if (preg_match('/ y |,/', $nombre)) {
                    return self::no('Dime cuántos de cada uno. ' . self::EJEMPLO);
                }
                // Cada opción repite la venta completa con ese producto ya elegido.
                foreach ($p['opciones'] as &$x) {
                    $l = $o['lineas'];
                    $l[$i][1] = "#{$x['producto']}";
                    $x = ['texto' => $x['texto'], 'frase' => 'vendí ' . implode(' y ', array_map(function ($y) { return "$y[0] $y[1]"; }, $l)) . ($o['pago'] ? " con {$o['pago']}" : '')];
                }
                unset($x);
                $p['titulo'] = count($o['lineas']) > 1 && !$id && count($p['opciones']) > 1 ? "¿Cuál «{$nombre}»?" : $p['titulo'];
                return $p;
            }
            $cantidad[$p->get_id()] = ($cantidad[$p->get_id()] ?? 0) + $q;
        }
        $v = self::mirar($cantidad);
        if (isset($v['error'])) {
            return self::no($v['error']);
        }
        $lineas = $v['lineas'];
        $lineas[] = 'Total: ' . LYB_Informes::plata($v['total']) . ($o['pago'] ? " · {$o['pago']}" : '') . '.';
        isset($o['quedan']) && $lineas[] = "Ojo: no usé el «quedan {$o['quedan']}». Si el stock de arriba no calza con lo que tienes, corrígelo aparte.";
        $detalle = self::guardar($cantidad, $o['pago']);
        $t = LYB_BD::tabla('cambios');
        if ($hace = (int) $wpdb->get_var($wpdb->prepare("SELECT hecho FROM $t WHERE campo='venta' AND estado='hecho' AND antes=%s AND hecho > %d ORDER BY hecho DESC LIMIT 1", $detalle, time() - 5 * MINUTE_IN_SECONDS))) {
            $lineas[] = 'Ojo: ya anotaste una venta igual a las ' . wp_date('H:i', $hace) . '. Confirma solo si es otra.';
        }
        $wpdb->insert($t, ['usuario' => get_current_user_id(), 'producto' => 0, 'campo' => 'venta', 'antes' => $detalle, 'despues' => wc_format_decimal($v['total']), 'estado' => 'propuesto', 'creado' => time()]);
        if (!$wpdb->insert_id) {
            return new WP_Error('lyb_guardar', 'No pude preparar la venta. Intenta de nuevo.', ['status' => 500]);
        }
        return LYB_Cambios::decir('Venta en el local', array_merge($lineas, $v['ojo']), ['confirmar' => (int) $wpdb->insert_id, 'boton' => 'Sí, anotar venta']);
    }

    private static function guardar($cantidad, $pago) {
        ksort($cantidad);
        return implode(',', array_map(function ($id, $q) { return "$id:$q"; }, array_keys($cantidad), $cantidad)) . "|$pago";
    }

    /** @return array [[producto => cantidad], pago] */
    private static function abrir($detalle) {
        [$lista, $pago] = explode('|', $detalle . '|');
        $cantidad = [];
        foreach (array_filter(explode(',', $lista)) as $x) {
            [$id, $q] = array_map('intval', explode(':', $x));
            $cantidad[$id] = $q;
        }
        return [$cantidad, $pago];
    }

    /** Revisa en la tienda, en este momento, precio y stock de cada producto. */
    private static function mirar($cantidad) {
        $lineas = $ojo = $quedan = [];
        $total = 0.0;
        foreach ($cantidad as $id => $q) {
            $p = wc_get_product($id);
            if (!$p || !in_array($p->get_status(), ['publish', 'private'], true)) {
                return ['error' => 'Uno de los productos ya no está en la tienda. Escríbela de nuevo.'];
            }
            $nombre = LYB_Stock::nombre($p);
            if ($p->is_type(['variable', 'grouped', 'external'])) {
                return ['error' => "$nombre no se puede vender así. Elige un producto con precio propio."];
            }
            if ($p->get_price() === '') {
                return ['error' => "$nombre no tiene precio. " . (LYB_Vendedor::soy() ? 'Avísale a tu encargado.' : 'Ponle uno primero.')];
            }
            $sub = (float) wc_get_price_including_tax($p, ['qty' => $q]);
            $total += $sub;
            $linea = "$q × $nombre · " . LYB_Informes::plata($sub) . '.';
            if ($p->managing_stock()) {
                $fuente = $p->get_stock_managed_by_id(); // dos variaciones pueden compartir stock
                $hay = $quedan[$fuente] ?? (int) $p->get_stock_quantity();
                $quedan[$fuente] = $hay - $q;
                if ($hay < $q && !$p->backorders_allowed()) {
                    return ['error' => ($hay > 0 ? "En la página quedan $hay de $nombre" : "En la página $nombre está agotado") . (LYB_Vendedor::soy() ? '. Si lo tienes en la mano, avísale a tu encargado para que corrija el stock.' : ". Si de verdad lo vendiste, corrige primero el stock. Ejemplo: «stock de $nombre en {$q}».")];
                }
                $linea .= $hay - $q > 0 ? ' Quedarán ' . ($hay - $q) . '.' : ' Quedará agotado.';
                $apartadas = (int) wc_get_held_stock_quantity($p);
                if ($apartadas > 0 && $hay - $q < $apartadas) {
                    $ojo[] = "Ojo: alguien está pagando $apartadas de $nombre en la web y podría no alcanzar.";
                }
            }
            $lineas[] = $linea;
        }
        return ['lineas' => $lineas, 'ojo' => $ojo, 'total' => $total];
    }

    /** @return array [error, líneas para mostrar, id del pedido] */
    public static function vender($c) {
        if (!LYB_Caja::candado()) {
            return ['Hay otra venta guardándose. Intenta de nuevo.', [], 0];
        }
        $pedido = null;
        try {
            [$cantidad, $pago] = self::abrir($c->antes);
            wp_cache_flush_runtime(); // otra caja pudo vender mientras esperábamos
            $v = self::mirar($cantidad);
            if (isset($v['error'])) {
                return [$v['error'], [], 0];
            }
            if (abs($v['total'] - (float) $c->despues) > 0.001) {
                return ['Un precio cambió mientras tanto. Escríbela de nuevo para ver el total correcto.', [], 0];
            }
            $pedido = wc_create_order(['status' => 'pending', 'created_via' => self::VIA]);
            if (is_wp_error($pedido)) {
                return ['No pude guardar la venta. Intenta de nuevo.', [], 0];
            }
            foreach ($cantidad as $id => $q) {
                $pedido->add_product(wc_get_product($id), $q);
            }
            $pedido->set_payment_method_title($pago ?: 'Venta en el local');
            $pedido->calculate_totals();
            $pedido->set_status('completed', 'Venta en el local anotada por ' . wp_get_current_user()->display_name . '.');
            $pedido->save();
            $lineas = ['Total: ' . LYB_Informes::plata($pedido->get_total()) . ($pago ? " · $pago" : '') . '.'];
            foreach (array_keys($cantidad) as $id) {
                $p = wc_get_product($id);
                if ($p->managing_stock()) {
                    $q = (int) $p->get_stock_quantity();
                    $lineas[] = LYB_Stock::nombre($p) . ': ' . ($q > 0 ? "quedan $q." : ($q < 0 && !$p->backorders_allowed() ? "quedó en $q. Se vendió a la vez en la web y falta para alguien: revisa los pedidos." : 'quedó agotado en la página.'));
                }
            }
            return ['', $lineas, $pedido->get_id()];
        } catch (\Throwable $e) {
            wc_get_logger()->error('Venta del local: ' . $e->getMessage(), ['source' => 'lynoiz-bots']);
            // Si alcanzó a quedar completada, la venta existe y ya descontó: no se borra ni se repite.
            $hecho = $pedido instanceof WC_Order ? wc_get_order($pedido->get_id()) : null;
            if ($hecho && $hecho->has_status('completed')) {
                return ['', ['La venta quedó anotada, pero revisa el stock.'], $hecho->get_id()];
            }
            $hecho && $hecho->delete(true);
            return ['No pude guardar la venta. Intenta de nuevo.', [], 0];
        } finally {
            LYB_Caja::soltar();
        }
    }

    /** @return string vacío si resultó, o el motivo */
    public static function anular($c) {
        $pedido = wc_get_order((int) $c->despues);
        if (!$pedido || $pedido->get_created_via() !== self::VIA) {
            return 'No encontré esa venta. Quizás la borraron en WooCommerce.';
        }
        if (!$pedido->has_status('completed') || (float) $pedido->get_total_refunded() > 0) {
            return 'Esa venta ya se cambió en WooCommerce. Revísala allá.';
        }
        $pedido->update_status('cancelled', 'Anulada por ' . wp_get_current_user()->display_name . '.');
        return '';
    }

    /** «2 × Colombia, 1 × Etiopía», para la lista de lo hecho. */
    public static function contar($c) {
        $s = [];
        foreach (self::abrir($c->antes)[0] as $id => $q) {
            $p = wc_get_product($id);
            $s[] = "$q × " . ($p ? LYB_Stock::nombre($p) : 'producto borrado');
        }
        return 'Venta en el local: ' . implode(', ', $s);
    }
}
