<?php
defined('ABSPATH') || exit;

/**
 * El dueño cambia precio o stock escribiendo. Entiende con reglas, sin IA.
 * Nada cambia sin confirmar: primero se propone, después se confirma, y todo queda anotado y se puede deshacer.
 */
class LYB_Cambios {
    const VALE = 15 * MINUTE_IN_SECONDS; // lo que dura una propuesta sin confirmar
    const CON_NO = 'Leí un «no» y prefiero no adivinar. Escribe cómo debe quedar. Ejemplo: «sube el café Colombia a 6.490» o «stock de filtros en 20».';
    const MEDIDAS = '(?:g|gr|grs|gramos?|kg|kilos?|ml|cc|l|lt|litros?|cm|mm|mts?|metros?|oz|w|v|gb|tb|pulgadas|años)\b';

    public static function iniciar() {
        add_action('rest_api_init', function () {
            foreach (['escribir', 'confirmar', 'deshacer'] as $que) {
                register_rest_route('lyb/v1', "/dueno/$que", [
                    'methods' => 'POST', 'permission_callback' => ['LYB_Bot_Dueno', 'puede'], 'callback' => function ($q) use ($que) {
                        $num = function ($k) use ($q) { return absint(is_scalar($q[$k]) ? $q[$k] : 0); };
                        $r = $que === 'escribir' ? self::escribir(is_scalar($q['texto']) ? (string) $q['texto'] : '', $num('producto')) : self::$que($num('id'));
                        $r = rest_ensure_response($r);
                        is_wp_error($r) || $r->header('Cache-Control', 'no-store, private');
                        return $r;
                    },
                ]);
            }
        });
        add_filter('lyb_preguntas_dueno', function ($p) {
            return $p + ['cambios' => 'Cambios hechos aquí'];
        }, 40);
        add_filter('lyb_respuesta_dueno', [__CLASS__, 'para_dueno'], 10, 3);
        add_action('lyb_cada_hora', function () {
            global $wpdb;
            $t = LYB_BD::tabla('cambios');
            $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE (estado='propuesto' AND creado < %d) OR creado < %d", time() - DAY_IN_SECONDS, time() - YEAR_IN_SECONDS));
        });
    }

    public static function decir($titulo, $lineas = [], $mas = []) {
        return $mas + ['titulo' => $titulo, 'lineas' => (array) $lineas, 'filas' => []];
    }

    const FALTAS = ['bend([ei]\\w*)' => 'vend$1', 'oy' => 'hoy', 'stok|estok|stoc|estock' => 'stock', 'acav(\\w+)' => 'acab$1', 'lukas?|luquitas?|luca' => 'lucas', 'q|ke|qe' => 'que', 'kuant(\\w+)' => 'cuant$1', 'xfa|xfavor|plis' => 'porfa', '(?<!\\d )(?<!\\d)mil pesos' => '1.000 pesos'];

    /** Lo que no es un cambio ni una venta: consultas, y pedidos que se hacen en otra parte. */
    private static function otra_cosa($texto) {
        $n = ' ' . LYB_Buscador::normal(LYB_Buscador::con_te($texto)) . ' ';
        $es = function ($p) use ($n) { return (bool) preg_match("/ (?:$p)/", $n); };
        if ($es('devolvi|devolver|devolucion|devuelve')) {
            return self::decir('Devoluciones', ['Si la venta la anotaste aquí, anúlala en «Cambios hechos aquí»: las unidades vuelven solas.', 'Si fue un pedido de la página, devuélvelo desde ese pedido en WooCommerce, para que cuadren el stock y las ventas.']);
        }
        if ($es('(?:anul|borr|elimin|deshac|deshag|cancel)\\w* (?:\\w+ ){0,3}(?:venta|cambio)|deshacer|me equivoque')) {
            return LYB_Bot_Dueno::responder('cambios');
        }
        if ($es('(?:borr|elimin|crea|crear|agreg|nuevo)\\w* ') && !$es('pedidos|cuant')) {
            return self::decir('Eso se hace en Productos', ['Crear o borrar productos se hace en el menú Productos de WordPress.', 'Si solo quieres dejar de vender uno, escribe por ejemplo «marca la prensa como agotada».']);
        }
        if ($es('(?:que|cual(?:es)?|en que) (?:es el |fue el )?(?:dia|hora|horario)') && $es('vend|venta')) {
            return self::decir('Todavía no comparo días ni horas', 'Pregúntame un día a la vez, por ejemplo «ventas del 24/12», o descarga tus pedidos en Excel al final de este cuadro: trae la fecha de cada uno.');
        }
        if ($es('descarg|export|excel')) {
            return self::decir('Tus pedidos en Excel', 'Usa el botón «Descargar», al final de este cuadro.');
        }
        if ($es('(?:vend|venta)') && $es('efectivo|tarjeta|transferencia|debito|credito')) {
            return self::decir('Todavía no separo las ventas por forma de pago', 'Descarga tus pedidos en Excel, al final de este cuadro: trae una columna con el pago.');
        }
        if ($es('(?:hola|buenas|gracias|ayuda|que puedes|que sabes|como funciona|ok|listo|dale) ')) {
            return self::decir('¿Qué necesitas?', ['Anotar una venta del local: «vendí 2 filtros».', 'Cambiar un precio: «sube el café Colombia a 6.490».', 'Cambiar el stock: «llegaron 10 filtros».', 'Preguntar: «cuánto vendí ayer» o «stock del Colombia».']);
        }
        if (LYB_Bot_Dueno::es_boton($n) || preg_match('/ (?:no se (?:vend|mueve)\w*|sin ventas?|menos vendid\w*|cuantos dias (?:me|dura|alcanza|queda)\w*|para cuant\w*|alcanza) /', $n)) {
            return null;
        }
        return LYB_Preguntas::ventas($n) ?? self::consulta($n) ?? ($es('(?:ventas?|vend\w+) ') ? LYB_Preguntas::no_seguro('No entendí toda la pregunta.') : null);
    }

    /** «stock del colombia», «a cuánto tengo el etiopía», «cuántos colombia vendí»: todo lo de ese producto. */
    private static function consulta($n) {
        if (LYB_Bot_Dueno::es_boton($n) || !preg_match('/ (?:stock|cuant\\w+|precio|quedan?|hay|tengo|vale|cuesta|vend\\w+|venta) /', $n)) {
            return null;
        }
        $n = preg_replace('/ (?:cuant\\w+|que|cual(?:es)?|como|vend\\w+|ventas?|tengo|tenemos|llevo|van|va|hoy|ayer|semana|mes|dias?|ultim\\w+|pasad\\w+|este|mas|menos|poco|falta\\w*|acab\\w+|unidad(?:es)?|total|\\d+)(?= )/', ' ', $n);
        $claves = array_filter(LYB_Buscador::palabras($n), function ($w) { return strlen($w) > 2 || $w === 'te'; });
        $ps = !$claves ? [] : array_filter(array_map('wc_get_product', LYB_Buscador::buscar($n, 21)), function ($p) use ($claves) {
            foreach (LYB_Buscador::palabras(LYB_Buscador::con_te($p->get_name(), true) . ' ' . $p->get_sku()) as $w) {
                foreach ($claves as $c) {
                    if (LYB_Buscador::parecidas($w, $c) || (strlen($c) >= 5 && levenshtein($w, $c) <= 1)) {
                        return true;
                    }
                }
            }
            return false;
        });
        if (!$ps) {
            return null;
        }
        $vendidos = [];
        $ventas = LYB_Informes::ventas(time() - 30 * DAY_IN_SECONDS, time() + 1);
        if (!$ventas['cuadra']) {
            return LYB_Preguntas::no_cuadra();
        }
        $mas = count($ps) > 20;
        $ps = array_slice($ps, 0, 20);
        foreach ($ventas['productos'] as $id => $v) {
            if (is_int($id)) {
                $vendidos[$id] = $v['cantidad'];
            }
        }
        $r = self::decir(count($ps) === 1 ? LYB_Stock::nombre(reset($ps)) : 'Esto encontré');
        foreach ($ps as $p) {
            foreach ($p->is_type('variable') ? array_slice(array_filter(array_map('wc_get_product', $p->get_children())), 0, 20) : [$p] as $x) {
                $hay = $x->managing_stock() ? ((int) $x->get_stock_quantity() > 0 ? 'quedan ' . (int) $x->get_stock_quantity() : 'agotado') : ($x->is_in_stock() ? 'disponible' : 'agotado');
                $r['filas'][] = LYB_Bot_Dueno::fila(LYB_Stock::nombre($x), LYB_Bot_Cliente::precio($x) . " · $hay · " . ($vendidos[$x->get_id()] ?? 0) . ' vendidos', admin_url('post.php?action=edit&post=' . $p->get_id()));
            }
        }
        $r['lineas'][] = 'Precio, stock de ahora y vendidos en los últimos 30 días.' . ($mas ? ' Hay más productos parecidos: escribe el nombre más completo.' : '');
        return $r;
    }

    /** Una frase del dueño: una pregunta que ya existe, o un cambio que se propone. */
    public static function escribir($texto, $producto = 0) {
        $texto = trim(mb_substr(wp_strip_all_tags($texto), 0, 300));
        foreach (self::FALTAS as $mal => $bien) {
            $texto = preg_replace("/(?<![\\p{L}\\d])(?:$mal)(?![\\p{L}\\d])/iu", $bien, $texto) ?? $texto;
        }
        $original = $texto;
        $texto = $producto ? $texto : self::nombrar($texto);
        if (!$producto && ($venta = LYB_Mostrador::leer($texto))) {
            return LYB_Mostrador::proponer($venta);
        }
        $o = self::entender($texto);
        if (isset($o['error'])) {
            return self::decir('No hice ningún cambio', $o['error']);
        }
        if (!$o) {
            $texto = preg_replace_callback('/(?<![\d\/-])(\d{1,2})[\/-](\d{1,2})(?:[\/-](\d{4}|\d{2}))?(?![\d\/-])/', function ($m) {
                $mes = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'][(int) $m[2]] ?? '';
                return $mes ? (int) $m[1] . " de $mes" . (empty($m[3]) ? '' : ' del ' . (strlen($m[3]) === 2 ? '20' : '') . $m[3]) : $m[0];
            }, $original);
            if ($x = self::otra_cosa($texto)) {
                return $x;
            }
            $q = LYB_Bot_Dueno::que_pregunta($texto);
            return $q ? LYB_Bot_Dueno::responder($q) : self::decir('No entendí', ['Escríbelo así: «vendí 2 filtros», «sube el café Colombia a 6.490», «llegaron 10 filtros» o «stock de la prensa en 5».', 'También puedes apretar una de las preguntas.']);
        }
        $p = self::elegir($o, $producto);
        return is_array($p) ? $p : self::proponer($p, $o);
    }

    /** 6.490 · $6.490 · 6 mil · 6,5 lucas. Devuelve null si no es claro. */
    public static function numero($n, $mult = '') {
        $n = rtrim($n, '.,');
        $miles = $mult !== '';
        if (preg_match('/^\d{1,3}(?:([.,])\d{3})(?:\1\d{3})*$/', $n) && !$miles) {
            $v = (float) preg_replace('/\D/', '', $n);
        } elseif (preg_match('/^\d+(?:[.,]\d{1,2})?$/', $n)) {
            $v = (float) str_replace(',', '.', $n);
        } else {
            return null;
        }
        return $v * ($miles ? 1000 : 1);
    }

    /** @return array [] si no es un cambio; error; o campo (precio|stock), modo (fijo|suma|porcentaje), valor, nombre */
    public static function entender($texto) {
        $t = ' ' . trim(preg_replace('/\s+/u', ' ', strtolower(remove_accents($texto)))) . ' ';
        $t = str_replace(['¿', '?', '¡', '!', '"', '«', '»', ';'], ' ', $t);
        $t = LYB_Lista::cifras($t);
        $t = preg_replace_callback('/ (llego|llegaron|recibi|repuse|ingresaron|ingrese|quedan|agrega|suma|quita|en|son) (' . implode('|', array_reverse(array_keys(array_slice(LYB_Lista::NUMEROS, 0, 12)))) . ') (?=[a-z]|$)/', function ($m) { return " $m[1] " . LYB_Lista::NUMEROS[$m[2]] . ' '; }, $t);
        $llego = '(?:llego|llegaron|repuse|recibi|ingresaron|ingrese|se rompi\w*|se quebr\w*|se venci\w*|se perdi\w*)';
        if (preg_match("/ $llego (?!\\d)/", $t) && preg_match("/ $llego .* (?:a|por|en) \\$? ?\\d|\\$|pesos|lucas| mil /", $t)) {
            return ['error' => 'No me quedó claro si es precio o unidades. Escríbelo así: «llegaron 20 filtros», y aparte «filtros a 6.490».'];
        }
        if (preg_match('/ (?:llego|llegaron|repuse|recibi|ingres\w*|agreg\w*|stock|vend\w*) /', $t) && ($duda = LYB_Lista::por_caja($t))) {
            return ['error' => $duda];
        }
        $t = preg_replace('/ (?:hola|por favor|porfa|porfavor|quiero|quisiera|necesito|puedes|podrias|me) (?=\S)/', ' ', $t);
        $num = '\$? ?(\d[\d.,]*) ?(mil|lucas?|k)?(?![\d\w])';
        $subir = '(?:sub[ei]\w*|aument\w*|increment\w*)';
        $bajar = '(?:baj[ae]\w*|rebaj\w*|disminu\w*|reduc\w*|descont\w*|descuent\w*)';
        $sumar = '(?:llego|llegaron|agreg\w*|sum[ae]\w*|repuse|repon\w*|recibi|ingres\w*|anad\w*)';
        $restar = '(?:quita\w*|rest[ae]\w*|saca\w*|descont\w*|descuent\w*|perdi|se rompi\w*|se perdi\w*|se quebr\w*|se venci\w*)';
        $poner = '(?:pon\w*|deja\w*|cambi\w*|actualiz\w*|fij\w*|que quede|quede|tiene|tenga|ajust\w*|corrig\w*|modific\w*)';
        // «se me quebró 1» y «quita 2 que se quebraron» bajan unidades, no el precio.
        $t = preg_replace('/ (?:(?:un|una|uno) )?(\d+ .*) que se (?:quebr|rompi|venci|perdi)\w* /', ' $1 se rompio ', $t);
        $t = preg_replace('/ (?:quita\w*|saca\w*|resta\w*) (\d+ .*) se rompio /', ' se rompio $1 ', $t);
        $de_stock = (bool) preg_match('/ (?:stock|unidad(?:es)?|uds?|inventario|existencias?|agotad[oa]s?|quedan?|hay) /', $t) || preg_match("/ (?:llego|llegaron|repuse|repon\w*|recibi|ingres\w*|agreg\w*|se rompi\w*|se quebr\w*|se venci\w*|se perdi\w*) \d/", $t) || preg_match("/ $llego .*\d/", $t);
        $orden = (bool) preg_match("/ (?:$subir|$bajar|$sumar|$restar|$poner|precio|stock|marca\w*) /", $t);
        $pregunta = (bool) preg_match('/^ (?:(?:y|a|hola) )*(?:que(?!.* (?:quede|valga|cueste|tenga) )|cual(?:es)?|como|quien) | cuant[oa]s? /', $t);
        // «colombia a 8.990» y «el colombia vale 8.990» también son una orden.
        $orden = $orden || (!$pregunta && !$de_stock && preg_match('/^ (?!ventas? )[a-z#].* (?:a|vale|cuesta|valga|cueste) \$? ?\d[\d.,]* ?(?:mil|lucas?|k|pesos)? $/', $t));
        if ($pregunta && !preg_match("/ (?:$subir|$bajar|$sumar|$restar|pon\w*|deja\w*|cambi\w*) /", $t)) {
            return []; // «a cuánto está el blend de 250»
        }
        // «stock de la prensa 600 ml» nombra un tamaño, no una cantidad: es una pregunta.
        if (!preg_match('/(?<![#\d.,])\d[\d.,]*(?![\d.,])(?! ?' . self::MEDIDAS . ')/', $t)) {
            if (preg_match('/ agotad[oa]s? /', $t) && preg_match("/ (?:marca\w*|$poner) /", $t)) {
                if (preg_match('/ (?:no|nunca|tampoco) /', $t)) {
                    return ['error' => self::CON_NO];
                }
                return self::listo('stock', 'fijo', 0.0, preg_replace("/ (?:marca\w*|$poner|agotad[oa]s?|como) /", ' ', str_replace(' ', '  ', $t)));
            }
            return $orden && preg_match("/ (?:$subir|$bajar|$poner) /", $t) ? ['error' => 'Falta el número. Ejemplo: «sube el café Colombia a 6.490».'] : [];
        }
        if (!$orden && !preg_match('/ (?:quedan?|hay) \d/', $t)) {
            return [];
        }
        if (preg_match('/ (?:no(?! mas )|nunca|jamas|tampoco|ni) /', $t)) {
            return ['error' => self::CON_NO];
        }
        if (preg_match('/ (?:menos|casi|aprox\w*|mas o menos) | y (?:medi[oa](?! (?:kilo|litro|kg))|pico|tant[oa]s?) /', $t)) {
            return ['error' => 'Escríbeme el número exacto. Ejemplo: «stock de filtros en 20» o «sube el café Colombia a 6.490».'];
        }
        if (preg_match('/ (?:ofertas?|promocion\w*|liquidacion|cupon\w*) /', $t)) {
            return ['error' => 'Las ofertas se cambian dentro del producto, para elegir también sus fechas. Aquí cambio el precio normal y el stock.'];
        }
        if (preg_match('/(?:^|[ $])-\d/', $t)) {
            return ['error' => 'No uso números negativos.'];
        }
        if (preg_match_all("/(?<!\d) (?:a|en|por) $num(?! ?" . self::MEDIDAS . ')/', $t) > 1 || ($de_stock && strpos($t, ' precio ') !== false)) {
            return ['error' => 'Hagámoslo de a un cambio. Escribe solo el primero.'];
        }
        if (preg_match("/ (?:$sumar|$restar|$subir|$bajar|$poner)(?: \w+){0,2} (?:todo|todos|todas) /", $t)) {
            return ['error' => 'Cambio de a un producto, para que revises cada uno antes de confirmar.'];
        }
        if ($de_stock && preg_match('/ \d[\d.]* .*[a-z].*(?:,| y) \d+(?! ?' . self::MEDIDAS . ') [a-z]/', $t)) {
            return ['error' => 'Hagámoslo de a un cambio. Escribe solo el primero.'];
        }
        if ($de_stock) {
            $n = '(\d[\d.]*)(?! ?' . self::MEDIDAS . ')(?![\d.,]*\d)';
            foreach (["/ (?:$sumar|$restar|$subir|$bajar|$poner|quedan?|hay) $n(?: (?:unidad(?:es)?|uds?))?(?: de(?: stock)?)?(?= )/", "/ $n (?:unidad(?:es)?|uds?|de stock)(?= )/", "/ (?:a|en|son|es) $n(?= $)/", "/ (?:a|en|son|es) $n(?= )/", "/ $n(?= $)/"] as $patron) {
                if (preg_match($patron, $t, $m)) {
                    $v = self::numero($m[1]);
                    if ($v === null || floor($v) !== $v) {
                        return ['error' => 'El stock va en unidades enteras.'];
                    }
                    $a = strpos($m[0], ' a ') === 0; // «a 20» es el total; «en 20» después de subir es la diferencia
                    $signo = !$a && preg_match("/ (?:$sumar|$subir) /", $t) ? 1 : (!$a && preg_match("/ (?:$restar|$bajar) /", $t) ? -1 : 0);
                    $resto = str_replace(' ', '  ', preg_replace('/' . preg_quote($m[0], '/') . '/', ' ', $t, 1));
                    $resto = preg_replace("/ (?:$sumar|$restar|$subir|$bajar|$poner|stock|inventario|existencias?|unidad(?:es)?|uds?|quedan?|hay|solo|ahora|en|mas|nuev[oa]s) /", ' ', $resto);
                    return self::listo('stock', $signo ? 'suma' : 'fijo', $signo ? $signo * $v : $v, $resto);
                }
            }
            return ['error' => 'No me quedó claro cuántas unidades. Ejemplo: «stock del café Colombia en 20».'];
        }
        $t = preg_replace('/ de \$? ?\d[\d.,]*(?= (?:a|por) \$? ?\d)/', ' ', $t); // «de 9.990 a 10.500»
        $signo = preg_match("/ $subir /", $t) ? 1 : (preg_match("/ $bajar /", $t) ? -1 : 0);
        if (preg_match('/ (?:en |un |el |a )?(\d[\d.,]*) ?(?:%|por ?ciento)/', $t, $m)) {
            $v = (float) str_replace(',', '.', $m[1]);
            if (!$signo || $v <= 0 || $v > 100 || ($signo < 0 && $v >= 100)) {
                return ['error' => 'Dime si subo o bajo ese porcentaje. Ejemplo: «sube el café Colombia un 10%».'];
            }
            return self::precio('porcentaje', $signo * $v, str_replace($m[0], ' ', $t), "$subir|$bajar|$poner");
        }
        $medida = '(?! ?' . self::MEDIDAS . ')';
        foreach (["/ (a|en|por) $num$medida(?: pesos)?(?= $)/", "/ (a|en|por) $num$medida(?: pesos)?(?= )/", "/ (?:$subir|$bajar)()  ?$num$medida(?: pesos)?(?= )/", "/ ()$num pesos(?= )/", "/ ()\\$ ?(\d[\d.,]*) ?(mil|lucas?|k)?(?= )/", "/ (?:$poner|precio|vale|cuesta|valga|cueste)() $num$medida(?= )/", "/ ()$num$medida(?= $)/"] as $patron) {
            if (preg_match($patron, $t, $m)) {
                $v = self::numero($m[2], $m[3] ?? '');
                if ($v === null || $v <= 0) {
                    return ['error' => 'Ese precio no me quedó claro. Escríbelo así: 6.490.'];
                }
                if (floor($v) !== $v && function_exists('wc_get_price_decimals') && wc_get_price_decimals() === 0) {
                    return ['error' => 'Tus precios no llevan decimales. ¿Quisiste decir ' . number_format($v * 1000, 0, ',', '.') . '? Escríbelo así, con los miles completos.'];
                }
                $fijo = $m[1] === 'a' || !$signo;
                // «descuenta 3 tazas» son unidades; «pon 9 perú» no es un precio de $9.
                $suelto = empty($m[3]) && !preg_match('/\$|pesos/', $m[0]);
                $chico = $v < 100 && function_exists('wc_get_price_decimals') && wc_get_price_decimals() === 0;
                $sigue = substr($t, strpos($t, $m[0]) + strlen($m[0])); // «sube 500 el colombia» es plata; «sube 500 colombia» no se sabe
                $de_que = preg_match("/^ (?:$subir|$bajar|$poner) /", $m[0]) && preg_match('/^ (?!(?:el|la|los|las|al|a|pesos) )[a-z#]/', $sigue);
                if ($suelto && ($chico || $de_que)) {
                    return ['error' => '¿Son unidades o pesos? Para el stock escribe «stock de filtros en 20» o «llegaron 5 filtros». Para el precio, el monto completo: «filtros a 6.490».'];
                }
                $r = self::precio($fijo ? 'fijo' : 'suma', $fijo ? $v : $signo * $v, preg_replace('/' . preg_quote($m[0], '/') . '/', ' ', $t, 1), "$subir|$bajar|$poner");
                return $r + ($fijo && $signo ? ['pidio' => $signo] : []);
            }
        }
        if (preg_match("/ $restar /", $t)) {
            return ['error' => 'Para bajar unidades, escribe cuántas quedan. Ejemplo: «stock del café Colombia en 20».'];
        }
        return ['error' => 'No me quedó claro el precio. Ejemplo: «sube el café Colombia a 6.490».'];
    }

    private static function precio($modo, $valor, $resto, $verbos) {
        return self::listo('precio', $modo, $valor, preg_replace("/ (?:$verbos|precios?|valor|pesos|cuesta|cueste|vale|valga|ahora|en|un) /", ' ', str_replace(' ', '  ', $resto)));
    }

    private static function listo($campo, $modo, $valor, $nombre) {
        $nombre = preg_replace('/^(?:(?:el|la|los|las|del?|al?|lo) )+/', '', trim(preg_replace('/\s+/', ' ', $nombre)) . ' ');
        return trim($nombre) === '' ? ['error' => 'Dime también qué producto.'] : ['campo' => $campo, 'modo' => $modo, 'valor' => $valor, 'nombre' => trim($nombre)];
    }

    /**
     * Cambia el nombre completo de un producto por su número interno. Así «Caja de regalo 6 cafés», «Café 100% arábica»
     * o «Taza 2 en 1» no se confunden con una cantidad, un descuento o un precio.
     */
    public static function nombrar($texto) {
        $t = strtolower(remove_accents($texto));
        $ps = array_filter(array_map('wc_get_product', LYB_Buscador::buscar(LYB_Buscador::con_te($texto, true), 30)), function ($p) {
            return $p && !$p->is_type(['variable', 'grouped']) && preg_match('/\d|%|regalo|promo|oferta|pack|descuento|gratis| y |,/', strtolower(remove_accents($p->get_name())));
        });
        usort($ps, function ($a, $b) { return strlen($b->get_name()) <=> strlen($a->get_name()); });
        foreach ($ps as $p) {
            $partes = array_filter(explode(' ', LYB_Buscador::normal($p->get_name())), 'strlen');
            if (count($partes) < 2) {
                continue;
            }
            $cada = array_map(function ($w) { return preg_quote(preg_replace('/(?<=[a-z]{3})s$/', '', $w), '/') . (ctype_alpha($w) && strlen($w) > 2 ? '(?:e?s)?' : ''); }, $partes);
            $t = preg_replace('/(?<![a-z\d#])' . implode('[^a-z\d#]+', $cada) . '%?(?![a-z\d%])/', '#' . $p->get_id(), $t) ?? $t;
        }
        return strpos($t, '#') === false ? $texto : $t;
    }

    /** ¿El mejor calce de este nombre tiene un número que ese producto no lleva? */
    public static function sobra_en($nombre) {
        $p = wc_get_product(LYB_Buscador::buscar(LYB_Buscador::con_te($nombre, true), 1)[0] ?? 0);
        return !$p || self::sobra($p, $nombre) !== '';
    }

    /** Palabras que no son de ese producto («azul», «orgánico») ni son de relleno, tolerando una falta de tipeo. */
    public static function extranas($p, $nombre) {
        $id = $p->get_parent_id() ?: $p->get_id();
        $papa = $p->get_parent_id() ? wc_get_product($id) : $p;
        $suyas = LYB_Buscador::palabras(LYB_Buscador::con_te($p->get_name() . ' ' . $papa->get_name() . ' ' . $p->get_sku(), true));
        $relleno = LYB_Buscador::palabras('cliente clienta señora señor vecino vecina amigo amiga local tienda mostrador recien venta boleta factura unidad unidades paquete bolsa caja sobre tarro frasco mas otro otra extra persona gente rato mañana normal clasico entrega retiro despacho mercado feria quebro quebraron rompio rompieron vencio vencieron perdio perdieron llego llegaron favor nuevo nueva solo todo ellos ella nomas');
        $sobran = array_filter(LYB_Buscador::ajenas($id, $nombre), function ($x) use ($suyas, $relleno) {
            if (in_array($x, $relleno, true)) {
                return false;
            }
            foreach ($suyas as $s) {
                if (LYB_Buscador::parecidas($x, $s) || (strlen($x) >= 5 && levenshtein($x, $s) <= (strlen($x) >= 7 ? 2 : 1))) {
                    return false;
                }
            }
            return true;
        });
        // El buscador guarda las palabras como suenan («asul»): se devuelven como las escribió la persona.
        return array_values(array_map(function ($x) use ($nombre) {
            foreach (explode(' ', LYB_Buscador::normal($nombre)) as $w) {
                if ((LYB_Buscador::palabras($w)[0] ?? '') === $x) {
                    return $w;
                }
            }
            return $x;
        }, $sobran));
    }

    /** Lo que se pidió y ese producto no tiene: un tamaño, un número o una característica. @return string vacío si calza */
    public static function no_calza($p, $dicho) {
        $x = self::sobra($p, $dicho);
        return $x !== '' ? $x : implode(' ', array_slice(self::extranas($p, $dicho), 0, 3));
    }

    /** Un número o tamaño que el dueño escribió y que ese producto no tiene. @return string vacío si todo calza */
    public static function sobra($p, $dicho) {
        $de = $p->get_name() . ' ' . $p->get_sku();
        foreach ($p->is_type('variable') ? array_filter(array_map('wc_get_product', $p->get_children())) : [$p] as $v) {
            $de .= ' ' . $v->get_sku() . ' ' . ($v->is_type('variation') ? wc_get_formatted_variation($v, true, false) : '');
        }
        foreach ($p->get_attributes() as $a) {
            $de .= ' ' . (is_object($a) ? implode(' ', $a->is_taxonomy() ? wp_list_pluck($a->get_terms() ?: [], 'name') : $a->get_options()) : $a);
        }
        $de = LYB_Bot_Cliente::medidas($de);
        // Los números pegados a letras («V60») son parte del nombre y los resuelve el buscador.
        preg_match_all('/(?<= )\d+(?:coma\d+)?(?: (?:kg|g|l|ml|cm|mm|oz|w|v|gb|tb))?(?= )/', LYB_Bot_Cliente::medidas($dicho), $m);
        foreach ($m[0] as $x) {
            if (!preg_match('/(?<![\da-z])' . preg_quote($x, '/') . '(?= |[a-z])/', $de)) {
                return str_replace('coma', ',', $x);
            }
        }
        return '';
    }

    /** @return WC_Product|array el producto, o la pregunta para elegir uno */
    public static function elegir($o, $id) {
        if (!$id && preg_match('/#(\d+)/', $o['nombre'], $x)) {
            $id = (int) $x[1];
        }
        $puede = function ($p) {
            return $p && in_array($p->get_status(), ['publish', 'private'], true) && current_user_can('edit_product', $p->get_parent_id() ?: $p->get_id());
        };
        if ($id) {
            $p = wc_get_product($id);
            if (!$puede($p)) {
                return self::decir('No hice ningún cambio', 'Ese producto no existe o no tienes permiso para cambiarlo.');
            }
        } else {
            $buscado = LYB_Buscador::con_te($o['nombre'], true);
            $lista = array_values(array_filter(array_map('wc_get_product', LYB_Buscador::buscar($buscado, 9)), $puede));
            // «blend 250 g»: el tamaño lo tienen varios, pero el nombre dice cuál es.
            $claves = array_filter(LYB_Buscador::palabras($buscado), function ($w) { return strlen($w) > 2 && !preg_match('/\d/', $w); });
            $con_nombre = array_values(array_filter($lista, function ($p) use ($claves) {
                foreach (LYB_Buscador::palabras(LYB_Buscador::con_te($p->get_name(), true)) as $w) {
                    foreach ($claves as $c) {
                        if (LYB_Buscador::parecidas($w, $c)) {
                            return true;
                        }
                    }
                }
                return false;
            }));
            $lista = $con_nombre ?: $lista;
            // «colombia de 1 kg» no es el de 250 g: si dice un tamaño que no existe, no se elige otro parecido.
            if ($lista && !($sin = array_values(array_filter($lista, function ($p) use ($o) { return self::sobra($p, $o['nombre']) === ''; })))) {
                $x = self::sobra($lista[0], $o['nombre']);
                $m = 'No tengo «' . LYB_Stock::nombre($lista[0]) . "» con «{$x}». Revisa el nombre, o escríbelo sin ese dato.";
                return self::decir('No hice ningún cambio', $m, ['motivo' => $m]);
            }
            $lista = $lista ? $sin : [];
            $exactos = array_values(array_filter($lista, function ($p) use ($buscado) {
                return LYB_Buscador::palabras(LYB_Buscador::con_te($p->get_name(), true)) === LYB_Buscador::palabras($buscado);
            }));
            $lista = count($exactos) === 1 ? $exactos : $lista;
            if (!$lista) {
                return self::decir('No hice ningún cambio', "No encontré «{$o['nombre']}» entre tus productos publicados." . LYB_Buscador::aun());
            }
            if (count($lista) > 1) {
                return self::cual($lista);
            }
            $p = $lista[0];
            if ($que = self::extranas($p, $o['nombre'])) {
                // «taza azul» y solo hay roja: se muestra la que hay y decide la persona.
                $r = self::cual([$p]);
                $r['titulo'] = '¿Es este?';
                $r['lineas'] = ['No veo «' . implode(' ', array_slice($que, 0, 3)) . '» en ese producto. Tócalo solo si es el correcto.'];
                return $r;
            }
        }
        if ($p->is_type('variable') && ($o['campo'] !== 'stock' || !$p->managing_stock())) {
            $hijos = array_values(array_filter(array_map('wc_get_product', $p->get_children()), $puede));
            $dicho = ' ' . LYB_Buscador::normal($o['nombre']) . ' ';
            $calzan = array_values(array_filter($hijos, function ($v) use ($dicho) {
                $a = array_filter(array_map(['LYB_Buscador', 'normal'], explode(',', wc_get_formatted_variation($v, true, false))));
                return $a && !array_filter($a, function ($x) use ($dicho) { return strpos($dicho, " $x ") === false; });
            }));
            // «blend 250» ya dice cuál es, aunque le falte la «g».
            $calzan = count($calzan) === 1 || !preg_match('/\d/', $o['nombre']) ? $calzan : array_values(array_filter($hijos, function ($v) use ($o) { return self::sobra($v, $o['nombre']) === ''; }));
            $clara = $calzan && count($calzan) === 1 ? $calzan[0] : LYB_Bot_Cliente::variacion($p, $o['nombre']);
            $hijos = $clara && $puede($clara) ? [$clara] : $hijos;
            return count($hijos) === 1 ? $hijos[0] : self::cual($hijos);
        }
        return $p;
    }

    private static function cual($lista) {
        return self::decir('¿Cuál de estos?', count($lista) > 8 ? 'Hay varios parecidos. Si no está aquí, escribe el nombre más completo.' : [], ['opciones' => array_map(function ($p) {
            return ['producto' => $p->get_id(), 'texto' => LYB_Stock::nombre($p)];
        }, array_slice($lista, 0, $lista && $lista[0]->is_type('variation') ? 30 : 8))]);
    }

    private static function proponer($p, $o) {
        global $wpdb;
        if ($o['campo'] === 'stock' && $p->is_type(['grouped', 'external'])) {
            return self::decir('No hice ningún cambio', 'Ese tipo de producto no lleva stock propio.');
        }
        if ($o['campo'] === 'precio' && $p->is_type('grouped')) {
            return self::decir('No hice ningún cambio', 'Ese producto agrupa otros. Cambia el precio de cada uno.');
        }
        if ($o['campo'] === 'stock' && $p->is_type('variation') && $p->managing_stock() === 'parent') {
            $p = wc_get_product($p->get_parent_id());
        }
        $r = $o['campo'] === 'precio' ? self::calcular_precio($p, $o) : self::calcular_stock($p, $o);
        if (isset($r['error'])) {
            return self::decir('No hice ningún cambio', $r['error']);
        }
        $wpdb->insert(LYB_BD::tabla('cambios'), ['usuario' => get_current_user_id(), 'producto' => $p->get_id(), 'campo' => $r['campo'], 'antes' => $r['antes'], 'despues' => $r['despues'], 'estado' => 'propuesto', 'creado' => time()]);
        if (!$wpdb->insert_id) {
            return new WP_Error('lyb_guardar', 'No pude preparar el cambio. Intenta de nuevo.', ['status' => 500]);
        }
        return self::decir(LYB_Stock::nombre($p), array_merge([self::frase($r['campo'], $r['antes'], $r['despues'])], $r['ojo'] ?? []), ['confirmar' => (int) $wpdb->insert_id]);
    }

    private static function frase($campo, $antes, $despues) {
        if ($campo === 'precio') {
            return 'Precio: de ' . ($antes === '' ? 'sin precio' : LYB_Informes::plata($antes)) . ' a ' . LYB_Informes::plata($despues) . '.';
        }
        return $campo === 'agotado' ? 'Quedará como agotado.' : ($campo === 'contar' ? "Hoy no cuenta unidades. Quedará con $despues y desde ahora las descontará en cada venta." : "Stock: de $antes a $despues.");
    }

    private static function calcular_precio($p, $o) {
        $antes = (string) $p->get_regular_price('edit');
        if ($antes === '' && $o['modo'] !== 'fijo') {
            return ['error' => 'Ese producto no tiene precio todavía. Escribe el precio completo.'];
        }
        $v = $o['modo'] === 'fijo' ? $o['valor'] : ($o['modo'] === 'suma' ? (float) $antes + $o['valor'] : (float) $antes * (1 + $o['valor'] / 100));
        $v = round($v, wc_get_price_decimals());
        if ($v <= 0 || $v > 999999999) {
            return ['error' => 'Ese precio no puede ser.'];
        }
        if ($antes !== '' && $v === (float) $antes) {
            return ['error' => 'Ya tiene ese precio: ' . LYB_Informes::plata($antes) . '.'];
        }
        $oferta = $p->get_sale_price('edit');
        if ($oferta !== '' && $v <= (float) $oferta) {
            return ['error' => 'Tiene un precio de oferta de ' . LYB_Informes::plata($oferta) . ', y el normal tiene que ser mayor. Cambia primero la oferta en el producto.'];
        }
        $ojo = [];
        if ($oferta !== '') {
            $ojo[] = 'Tiene una oferta de ' . LYB_Informes::plata($oferta) . ', que no cambia.';
        }
        if ($antes !== '' && !empty($o['pidio']) && ($v - (float) $antes) * $o['pidio'] < 0) {
            $ojo[] = 'Ojo: escribiste ' . ($o['pidio'] > 0 ? 'subir, pero esto lo baja.' : 'bajar, pero esto lo sube.');
        }
        if ((float) $antes > 0 && ($v > 2 * (float) $antes || $v < (float) $antes / 2)) {
            $ojo[] = 'Ojo: es un cambio grande. Revisa el número.';
        }
        return ['campo' => 'precio', 'antes' => $antes, 'despues' => wc_format_decimal($v), 'ojo' => $ojo];
    }

    private static function calcular_stock($p, $o) {
        if ($p->managing_stock() !== true) {
            if ($o['modo'] !== 'fijo') {
                return ['error' => 'Ese producto no cuenta unidades todavía. Dime cuántas hay en total. Ejemplo: «hay 20».'];
            }
            if ($o['valor'] == 0) {
                return $p->get_stock_status() === 'outofstock' ? ['error' => 'Ya está como agotado.'] : ['campo' => 'agotado', 'antes' => $p->get_stock_status(), 'despues' => 'outofstock'];
            }
            return $o['valor'] > 1000000 ? ['error' => 'Ese número es demasiado grande.'] : ['campo' => 'contar', 'antes' => $p->get_stock_status(), 'despues' => (string) (int) $o['valor']];
        }
        $antes = (int) $p->get_stock_quantity();
        $v = (int) ($o['modo'] === 'suma' ? $antes + $o['valor'] : $o['valor']);
        if ($v < 0) {
            return ['error' => "Solo quedan $antes. No puedo restar más que eso."];
        }
        if ($v > 1000000) {
            return ['error' => 'Ese número es demasiado grande.'];
        }
        return $v === $antes ? ['error' => "Ya tiene $antes en stock."] : ['campo' => 'stock', 'antes' => (string) $antes, 'despues' => (string) $v];
    }

    /** Toma el cambio una sola vez, aunque aprieten dos veces. */
    private static function tomar($id, $de, $a) {
        global $wpdb;
        $t = LYB_BD::tabla('cambios');
        $c = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d AND estado=%s", $id, $de));
        $venta = $c && $c->campo === 'venta';
        $p = $c && !$venta ? wc_get_product($c->producto) : null;
        if (!($venta ? LYB_Bot_Dueno::puede() : $p && current_user_can('edit_product', $p->get_parent_id() ?: $p->get_id()))
            || ($de === 'propuesto' && ((int) $c->usuario !== get_current_user_id() || $c->creado < time() - self::VALE))
            || !$wpdb->query($wpdb->prepare("UPDATE $t SET estado=%s, hecho=%d WHERE id=%d AND estado=%s", $a, time(), $id, $de))) {
            return null;
        }
        return [$c, $p];
    }

    private static function volver($id, $estado) {
        global $wpdb;
        $wpdb->update(LYB_BD::tabla('cambios'), ['estado' => $estado], ['id' => $id]);
    }

    public static function confirmar($id) {
        $x = self::tomar($id, 'propuesto', 'hecho');
        if (!$x) {
            return self::decir('No hice ningún cambio', 'Esa propuesta ya se usó o venció. Escríbela de nuevo.');
        }
        [$c, $p] = $x;
        if ($c->campo === 'venta') {
            [$error, $lineas, $pedido] = LYB_Mostrador::vender($c);
            if ($error) {
                self::volver($id, 'vencido');
                return self::decir('No anoté la venta', $error);
            }
            $GLOBALS['wpdb']->update(LYB_BD::tabla('cambios'), ['despues' => (string) $pedido], ['id' => $id]);
            return self::decir('Venta anotada', $lineas, ['deshacer' => (int) $id]);
        }
        $error = self::aplicar($p, $c->campo, $c->antes, $c->despues);
        if ($error) {
            self::volver($id, 'vencido');
            return self::decir('No hice ningún cambio', $error);
        }
        $lineas = [self::como_quedo($c)];
        if ($c->campo === 'stock' && (int) wc_get_product($c->producto)->get_stock_quantity() !== (int) $c->despues) {
            $lineas[] = "No quedó en {$c->despues} porque se movieron unidades antes de que confirmaras. Las sumé o resté para no perder esa venta o llegada.";
        }
        return self::decir('Listo: ' . LYB_Stock::nombre($p), $lineas, ['deshacer' => (int) $id]);
    }

    public static function deshacer($id) {
        $x = self::tomar($id, 'hecho', 'deshecho');
        if (!$x) {
            return self::decir('No hice ningún cambio', 'Ese cambio ya se había deshecho.');
        }
        [$c, $p] = $x;
        $error = $c->campo === 'venta' ? LYB_Mostrador::anular($c) : self::aplicar($p, $c->campo, $c->despues, $c->antes, true);
        if ($error) {
            self::volver($id, 'hecho');
            return self::decir('No lo deshice', $error);
        }
        if ($c->campo === 'venta') {
            return self::decir('Venta anulada', 'Las unidades volvieron al stock.');
        }
        return self::decir('Deshecho: ' . LYB_Stock::nombre($p), self::como_quedo($c));
    }

    private static function como_quedo($c) {
        $p = wc_get_product($c->producto);
        return $c->campo === 'precio' ? 'Precio: ' . LYB_Informes::plata($p->get_regular_price()) . '.'
            : ($p->managing_stock() ? 'Stock: ' . (int) $p->get_stock_quantity() . '.' : ($p->is_in_stock() ? 'Disponible, sin contar unidades.' : 'Agotado.'));
    }

    /** @return string vacío si resultó, o el motivo */
    private static function aplicar($p, $campo, $de, $a, $al_reves = false) {
        if ($campo === 'precio') {
            if ((string) $p->get_regular_price('edit') !== $de && (float) $p->get_regular_price('edit') !== (float) $de) {
                return 'El precio cambió mientras tanto: ahora es ' . LYB_Informes::plata($p->get_regular_price()) . '. Escríbelo de nuevo.';
            }
            $oferta = $p->get_sale_price('edit');
            if ($oferta !== '' && $a !== '' && (float) $a <= (float) $oferta) {
                return 'Ahora tiene una oferta de ' . LYB_Informes::plata($oferta) . ', y el precio normal tiene que ser mayor.';
            }
            $p->set_regular_price($a);
            $p->save();
            return '';
        }
        if ($campo === 'stock') {
            // Se mueve la diferencia, no el total: si alguien compró entre medio, su compra sigue descontada.
            $mover = (int) $a - (int) $de;
            if ($p->managing_stock() !== true) {
                return 'Ese producto ya no cuenta unidades.';
            }
            if ((int) $p->get_stock_quantity() + $mover < 0) {
                return 'Se vendieron unidades mientras tanto y ya no alcanza. Quedan ' . (int) $p->get_stock_quantity() . '.';
            }
            $queda = wc_update_product_stock($p, abs($mover), $mover > 0 ? 'increase' : 'decrease');
            if ($mover < 0 && $queda !== false && $queda < 0) { // alguien compró en el mismo instante: se devuelve lo descontado
                wc_update_product_stock($p, abs($mover), 'increase');
                return 'Se vendieron unidades mientras tanto y ya no alcanza. Quedan ' . (int) wc_get_product($p->get_id())->get_stock_quantity() . '.';
            }
            return '';
        }
        if ($campo === 'contar' && !$al_reves) {
            $p->set_manage_stock(true);
            $p->set_stock_quantity((int) $a);
        } else {
            if ($p->managing_stock() === true && $campo === 'agotado') {
                return 'Ese producto ahora cuenta unidades. Dime cuántas hay.';
            }
            $p->set_manage_stock(false);
            $p->set_stock_status($a);
        }
        $p->save();
        return '';
    }

    public static function para_dueno($r, $q, $base) {
        global $wpdb;
        if ($q !== 'cambios') {
            return $r;
        }
        foreach ($wpdb->get_results('SELECT * FROM ' . LYB_BD::tabla('cambios') . " WHERE estado IN ('hecho','deshecho') ORDER BY hecho DESC, id DESC LIMIT 30") as $c) {
            $venta = $c->campo === 'venta';
            $p = $venta ? null : wc_get_product($c->producto);
            $u = get_userdata($c->usuario);
            $f = LYB_Bot_Dueno::fila(($venta ? LYB_Mostrador::contar($c) . '.' : ($p ? LYB_Stock::nombre($p) : 'Producto borrado') . ' · ' . self::frase($c->campo, $c->antes, $c->despues)) . ($u ? " · $u->display_name" : ''),
                $c->estado === 'deshecho' ? 'Deshecho' : wp_date('d/m H:i', $c->hecho), '');
            $base['filas'][] = $f + (($p || $venta) && $c->estado === 'hecho' ? ['deshacer' => (int) $c->id] : []);
        }
        $base['lineas'][] = $base['filas'] ? 'Los más nuevos primero.' : 'Todavía no has anotado ni cambiado nada desde aquí.';
        return $base;
    }
}
