<?php
defined('ABSPATH') || exit;

/**
 * Preguntas del dueño sobre ventas. Con estos números se toman decisiones: cada palabra tiene que
 * calzar con algo. Si sobra una sola, no se responde otra cosa parecida: se dice qué no se entendió.
 */
class LYB_Preguntas {
    const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    const DIAS = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];
    const RELLENO = 'a|al|cuant[oa]s?|que|como|cual(?:es)?|es|son|fue|fueron|el|la|los|las|lo|de|del|en|un|una|por|para|mi|mis|me|se|he|hemos|ha|han|hice|hicimos|hizo|tuve|tuvimos|hay|hubo|va|van|vamos|ya|y|plata|dinero|monto|valor|dime|ver|muestra\w*|quiero|saber|necesito|hola|porfa|por favor|favor|porfavor|resumen|informe|reporte|tienda|negocio|unidad(?:es)?|hasta ahora|dia|mes|vende|venden|producto|productos|articulos?|detalle|total(?:es)?|durante|nos|ido|estado|estuvo|estuvieron|solicito|podria\w*|puede\w*|indic\w+|indiqueme|entregue\w*|muestr\w*|ascienden?|asciende|actual\w*|por ciento|hoy|entonces|po|tal';

    /** Otras maneras de preguntar por lo vendido, además de «venta» y «vender». */
    const VERBOS = 'gan(?:e|o|amos|ancias?|ando|ado)|utilidad(?:es)?|margen|ingres\w+|factur\w+|recaud\w+|entro|llevo|llevamos|voy|vamos|top \d+|ranking|estrellas?|(?:lo |el |los |la |las )?(?:que )?mas (?:sale|salen|piden|pedid[oa]s?|compran|comprad[oa]s?|se (?:lleva|llevan))';

    /** Medianoche. El día del cambio de hora en Chile no hay 00:00, y «un día antes» quedaría a la 01:00. */
    private static function dia(DateTimeImmutable $d, $salto = '') {
        return ($salto ? $d->modify($salto) : $d)->setTime(0, 0);
    }

    /** @return array [desde, hasta, desde anterior, hasta anterior, contra qué se compara] */
    public static function tramo($q, DateTimeImmutable $ahora) {
        $hoy = self::dia($ahora);
        $lunes = self::dia($hoy, '-' . ($hoy->format('N') - 1) . ' days');
        $mes = self::dia($hoy, 'first day of this month');
        // Cada período se compara con un tramo anterior de igual avance, para no comparar medio mes con un mes entero.
        $avance = function ($desde, $salto) use ($ahora) {
            return min($ahora->modify($salto), $desde);
        };
        // «-1 month» desde el 31 cae en el mismo mes: se cuenta desde el día 1 y se topa con su largo.
        $mes_antes = self::dia($mes, '-1 month');
        $a_esta_altura = min($mes, $mes_antes->modify('+' . ($ahora->format('j') - 1) . ' days')->setTime((int) $ahora->format('G'), (int) $ahora->format('i'), (int) $ahora->format('s')));
        return [
            'ventas-hoy' => [$hoy, $ahora, self::dia($hoy, '-1 day'), $avance($hoy, '-1 day'), 'ayer a esta hora'],
            'ventas-ayer' => [self::dia($hoy, '-1 day'), $hoy, self::dia($hoy, '-2 days'), self::dia($hoy, '-1 day'), 'el día anterior'],
            'ventas-semana' => [$lunes, $ahora, self::dia($lunes, '-7 days'), $avance($lunes, '-7 days'), 'la semana pasada a esta altura'],
            'ventas-mes' => [$mes, $ahora, $mes_antes, $a_esta_altura, 'el mes pasado a esta altura'],
            'ventas-mes-pasado' => [$mes_antes, $mes, self::dia($mes, '-2 months'), $mes_antes, 'el mes anterior a ese'],
        ][$q];
    }

    /** Saca los períodos de la frase. @return array [frase sin ellos, lista de [q|null, desde, hasta, nombre]] */
    private static function periodos($n, DateTimeImmutable $ahora) {
        $hoy = self::dia($ahora);
        $sale = [];
        $m_ = implode('|', self::MESES) . '|setiembre';
        $fecha = function ($dia, $mes, $ano) use ($hoy) {
            $m = $mes === 'setiembre' ? 9 : array_search($mes, self::MESES, true) + 1;
            $a = (int) $ano ?: (int) $hoy->format('Y');
            if (!checkdate($m, (int) $dia ?: 1, $a)) {
                return null;
            }
            $d = self::dia($hoy->setDate($a, $m, (int) $dia ?: 1));
            if ($d > $hoy && !$ano) { // en marzo, «diciembre» es el del año pasado
                return checkdate($m, (int) $dia ?: 1, $a - 1) ? self::dia($hoy->setDate($a - 1, $m, (int) $dia ?: 1)) : null;
            }
            return $d;
        };
        $fijo = function ($q, $nombre) use ($ahora) {
            return function () use ($q, $nombre, $ahora) {
                [$d, $h] = self::tramo($q, $ahora);
                return [$q, $d, $h, $nombre];
            };
        };
        $ultimos = function ($d) use ($hoy, $ahora) {
            return $d >= 1 && $d <= 366 ? [null, self::dia($hoy, '-' . ($d - 1) . ' days'), $ahora, $d === 1 ? 'hoy' : "los últimos $d días"] : null;
        };
        $n = preg_replace(['/ (?:primero|1ro|1ero) de (?=' . $m_ . ')/', '/ (?:el |al |del )?dia de (?=hoy|ayer|anteayer)/', '/ (?:lo que va|lo que llevo|lo que llevamos|en lo que va) (?=del? )/'], [' 1 de ', ' ', ' '], $n);
        // «los últimos siete días», «hace tres días»: el número puede venir con palabras.
        $n = preg_replace_callback('/ (dos|tres|cuatro|cinco|seis|siete|ocho|nueve)(?= (?:ultimos )?dias )/', function ($m) { return ' ' . LYB_Lista::NUMEROS[$m[1]]; }, LYB_Lista::cifras($n));
        foreach ([
            // «del 20 de noviembre al 5 de diciembre».
            "(?:entre el|desde el|del|el) (\\d{1,2}) de ($m_)(?: del? (20\\d\\d))? (?:y el|y|al|hasta el|hasta) (\\d{1,2}) de ($m_)(?: del? (20\\d\\d))?" => function ($m) use ($fecha, $hoy) {
                $b = $fecha($m[4], $m[5], $m[6] ?? 0);
                $a = $fecha($m[1], $m[2], $m[3] ?: ($m[6] ?? 0));
                if ($a && $b && $a > $b && !$m[3]) { // «del 20 de diciembre al 5 de enero» empezó el año anterior
                    $a = $fecha($m[1], $m[2], (int) $b->format('Y') - 1);
                }
                $mes = function ($d) { return self::MESES[$d->format('n') - 1]; };
                return $a && $b && $a <= $b ? [null, $a, self::dia($b, '+1 day'), "el {$m[1]}" . ($a->format('Yn') === $b->format('Yn') ? '' : ' de ' . $mes($a) . ($a->format('Y') === $b->format('Y') ? '' : $a->format(' \d\e Y'))) . " al {$m[4]} de " . $mes($b) . $b->format(' \d\e Y')] : null;
            },
            "(?:entre el|desde el|del|el) (\\d{1,2}) (?:y el|y|al|hasta el|hasta) (\\d{1,2}) de ($m_)(?: del? (20\\d\\d))?" => function ($m) use ($fecha) {
                $a = $fecha($m[1], $m[3], $m[4] ?? 0);
                $b = $fecha($m[2], $m[3], $m[4] ?? 0);
                return $a && $b && $a <= $b ? [null, $a, self::dia($b, '+1 day'), "el {$m[1]} al {$m[2]} de " . self::MESES[$a->format('n') - 1] . $a->format(' \d\e Y')] : null;
            },
            "(?:el |del )?(\\d{1,2}) de ($m_)(?: del? (20\\d\\d))?" => function ($m) use ($fecha) {
                $a = $fecha($m[1], $m[2], $m[3] ?? 0);
                return $a ? [null, $a, self::dia($a, '+1 day'), "el {$m[1]} de " . self::MESES[$a->format('n') - 1] . $a->format(' \d\e Y')] : null;
            },
            "($m_)(?: (?:del? )?(20\\d\\d))?" => function ($m) use ($fecha) {
                $a = $fecha(0, $m[1], $m[2] ?? 0);
                return $a ? [null, $a, self::dia($a, '+1 month'), self::MESES[$a->format('n') - 1] . $a->format(' \d\e Y')] : null;
            },
            '(?:ano |el )?(20\d\d)' => function ($m) use ($hoy) {
                return [null, self::dia($hoy->setDate((int) $m[1], 1, 1)), self::dia($hoy->setDate((int) $m[1] + 1, 1, 1)), $m[1]];
            },
            '(?:este|el) ano(?! pasado| anterior)' => function () use ($hoy, $ahora) {
                return [null, self::dia($hoy->setDate((int) $hoy->format('Y'), 1, 1)), $ahora, 'este año'];
            },
            'ano (?:pasado|anterior)' => function () use ($hoy) {
                $a = (int) $hoy->format('Y') - 1;
                return [null, self::dia($hoy->setDate($a, 1, 1)), self::dia($hoy->setDate($a + 1, 1, 1)), (string) $a];
            },
            // «hace 3 días» es ese día, no los últimos tres.
            'hace (\d{1,3}) dias?' => function ($m) use ($hoy) {
                $d = self::dia($hoy, "-{$m[1]} days");
                return $m[1] >= 1 && $m[1] <= 366 ? [null, $d, self::dia($d, '+1 day'), 'el ' . $d->format('d/m/Y')] : null;
            },
            '(?:ultim[oa]s |en )?(\d{1,3}) (?:ultimos )?dias' => function ($m) use ($ultimos) {
                return $ultimos((int) $m[1]);
            },
            'ultima semana' => function () use ($ultimos) { return $ultimos(7); },
            'ultimo mes' => function () use ($ultimos) { return $ultimos(30); },
            'semana (?:pasada|anterior)' => function () use ($hoy) {
                $l = self::dia($hoy, '-' . ($hoy->format('N') - 1) . ' days');
                return [null, self::dia($l, '-7 days'), $l, 'la semana pasada'];
            },
            'mes (?:pasado|anterior)' => $fijo('ventas-mes-pasado', 'el mes pasado'),
            // El fin de semana más reciente que ya empezó.
            '(?:este |el |del )?(?:fin de semana|finde)( pasado)?' => function ($m) use ($hoy, $ahora) {
                $s = self::dia($hoy, '-' . (((int) $hoy->format('N') + 1) % 7) . ' days');
                $s = !empty($m[1]) && (int) $hoy->format('N') >= 6 ? self::dia($s, '-7 days') : $s;
                return [null, $s, min($ahora, self::dia($s, '+2 days')), 'el fin de semana del ' . $s->format('d/m')];
            },
            '(?:esta |la |de la )semana' => $fijo('ventas-semana', 'esta semana'),
            '(?:este|el|del|en el) mes' => $fijo('ventas-mes', 'este mes'),
            '(?:antes de ayer|anteayer|antier|antes ayer)' => function () use ($hoy) {
                return [null, self::dia($hoy, '-2 days'), self::dia($hoy, '-1 day'), 'anteayer'];
            },
            'ayer' => $fijo('ventas-ayer', 'ayer'),
            'hoy(?: dia)?' => $fijo('ventas-hoy', 'hoy'),
            '(?:este |el |del )?(' . implode('|', self::DIAS) . ')( pasado)?' => function ($m) use ($hoy) {
                $atras = ((int) $hoy->format('N') - 1 - array_search($m[1], self::DIAS, true) + 7) % 7;
                $d = self::dia($hoy, '-' . (!$atras && !empty($m[2]) ? 7 : $atras) . ' days');
                return [null, $d, self::dia($d, '+1 day'), 'el ' . str_replace(['miercoles', 'sabado'], ['miércoles', 'sábado'], $m[1]) . $d->format(' d/m')];
            },
            // «cuánto vendí el 24»: el de este mes, si ya pasó.
            '(?:el|del) (?:dia )?(\d{1,2})(?= $)' => function ($m) use ($hoy) {
                return (int) $m[1] >= 1 && (int) $m[1] <= (int) $hoy->format('j') ? [null, $d = self::dia($hoy->setDate((int) $hoy->format('Y'), (int) $hoy->format('n'), (int) $m[1])), self::dia($d, '+1 day'), "el {$m[1]} de " . self::MESES[$hoy->format('n') - 1] . $hoy->format(' \d\e Y')] : null;
            },
            '(?:el|del) dia' => $fijo('ventas-hoy', 'hoy'),
        ] as $patron => $hacer) {
            while (preg_match("/ (?:$patron)(?= )/", $n, $m)) {
                $n = preg_replace('/' . preg_quote($m[0], '/') . '(?= )/', ' ·', $n, 1);
                $sale[] = $hacer($m);
            }
        }
        return [str_replace(' ·', '', $n), $sale];
    }

    /** @return array|null la respuesta, o null si no pregunta por ventas */
    public static function ventas($n, $ahora = null) {
        $ahora = $ahora ?: new DateTimeImmutable('now', wp_timezone());
        $n = ' ' . trim($n) . ' ';
        [$queda, $periodos] = self::periodos($n, $ahora);
        $pedidos = $periodos && preg_match('/ pedidos? /', $n) && ($periodos[0][0] ?? '') !== 'ventas-hoy';
        if (preg_match('/ (?:cierre|cuadratura|arqueo)(?: de(?: la)?)? caja /', $n) && !$periodos) {
            [$queda, $periodos] = self::periodos(preg_replace('/ (?:cierre|cuadratura|arqueo)(?: de(?: la)?)? caja /', ' ventas de hoy ', $n), $ahora);
            $n = ' ventas ';
        }
        // «cuánto hice ayer», «cómo nos fue el lunes», «lo de ayer», «y ayer?»: sin la palabra venta, sirven solo
        // con una fecha y si no sobra ninguna otra palabra. «agenda de hoy» o «quién vino ayer» no entran.
        $suelta = false;
        if (!$pedidos && !preg_match('/ (?:ventas?|vend\w+|' . self::VERBOS . ') /', $n)) {
            $suelta = $periodos && (preg_match('/^ (?:(?:y|a|lo|de|del|el|la|que|tal) )*$/', preg_replace('/ +/', ' ', " $queda "))
                || (preg_match('/ (?:hice|hicimos|hizo|hecho|fue|ido|plata|dinero|recaud\w+|caja|total(?:es)?|estuvo|resultado\w*|balance|como (?:va|van|estuvo|ha estado|estamos)) /', " $n ") && !preg_match('/ (?:que|quien) (?:dia|fue|hora|fecha) /', $n)
                    && trim(preg_replace('/ (?:' . self::RELLENO . '|hecho|recaud\w+|caja|resultado\w*|balance|estamos|entrado)(?= )/', ' ', $queda)) === ''));
            if (!$suelta) {
                return null;
            }
            $queda = ' ';
        }
        if (count($periodos) > 1) {
            return self::no_seguro('Son dos fechas distintas. Pregúntame por una a la vez.');
        }
        if ($periodos && !$periodos[0]) {
            return self::no_seguro('Esa fecha no existe o no la entendí.');
        }
        $ganancia = (bool) preg_match('/ (?:gan(?:e|o|amos|ancias?|ando|ado)|utilidad(?:es)?|margen) /', $n);
        $mas = 0;
        $queda = preg_replace('/ (?:top \d+|ranking|(?:con )?(?:mayor|mas) (?:ventas?|salida|rotacion)|(?:que )?mas (?:sale|salen|piden|pedid[oa]s?|compran|comprad[oa]s?)|que mas se (?:lleva|llevan|vende)|sale mas|mas vend\w+|mas se vend\w+|se vend\w+ mas|vend[oi] mas(?! que)|top|estrellas?|mejor(?:es)? productos?)(?= )/', ' ', $queda, -1, $mas);
        $canal = 0;
        $queda = preg_replace('/ (?:local|web|pagina|online|internet)(?= )/', ' ', $queda, -1, $canal);
        $queda = preg_replace('/ (?:ventas?|vend\w+|' . self::VERBOS .
            '|recaud\w+|caja' . ($pedidos ? '|pedidos?' : '') . ')(?= )/', ' ', $queda);
        $queda = trim(preg_replace('/\s+/', ' ', preg_replace('/ (?:' . self::RELLENO . ')(?= )/', ' ', $queda)));
        if ($queda !== '' && !$periodos && !$mas) {
            return null; // «cuántos colombia vendí», sin fecha: lo responde la consulta del producto
        }
        if ($periodos && $periodos[0][1] > $ahora) {
            return self::no_seguro('Esa fecha todavía no llega.');
        }
        [$q, $desde, $hasta, $nombre] = $periodos[0] ?? ($mas ? [null, self::dia($ahora, '-29 days'), $ahora, 'los últimos 30 días'] : array_merge(['ventas-hoy'], array_slice(self::tramo('ventas-hoy', $ahora), 0, 2), ['hoy']));
        $de = preg_replace('/^de el /', 'del ', "de $nombre");
        if ($queda !== '') {
            return $mas ? self::no_seguro("No entendí «{$queda}».") : self::de_producto($queda, $desde, $hasta, $de, $ahora);
        }
        if ($mas) {
            return LYB_Bot_Dueno::mas_vendido(['titulo' => "Lo más vendido $de", 'lineas' => [], 'filas' => []], $desde, $hasta);
        }
        if ($ganancia) {
            return LYB_Ganancia::responder("Ganancia $de", $desde, $hasta, $ahora);
        }
        $r = LYB_Bot_Dueno::ventas($q, $ahora, ['titulo' => "Ventas $de", 'lineas' => [], 'filas' => []], [$desde, $hasta], (bool) $canal);
        return $r;
    }

    /** Unidades vendidas de un producto en un período. Sale de las ventas mismas, así que no se queda corto. */
    private static function de_producto($queda, $desde, $hasta, $de, $ahora) {
        $claves = [];
        foreach (explode(' ', $queda) as $t) {
            $w = LYB_Buscador::palabras(LYB_Buscador::con_te($t, true));
            if (!$w) {
                return self::no_seguro("No entendí «{$t}».");
            }
            $claves[] = $w[0];
        }
        $calza = function ($texto) use ($claves) {
            $tiene = LYB_Buscador::palabras(LYB_Buscador::con_te($texto, true));
            foreach ($claves as $c) {
                if (!array_filter($tiene, function ($w) use ($c) { return LYB_Buscador::parecidas($w, $c); })) {
                    return false;
                }
            }
            return true;
        };
        $v = LYB_Informes::ventas($desde->getTimestamp(), $hasta->getTimestamp() + ($hasta == $ahora ? 1 : 0));
        if (!$v['cuadra']) {
            return self::no_cuadra();
        }
        $filas = [];
        $unidades = $total = 0;
        foreach ($v['productos'] as $id => $x) {
            $p = is_int($id) ? wc_get_product($id) : null;
            if ($calza($x['nombre'] . ' ' . ($p ? $p->get_name() . ' ' . $p->get_sku() : ''))) {
                $unidades += $x['cantidad'];
                $total += $x['total'];
                $filas[] = LYB_Bot_Dueno::fila($x['nombre'], "{$x['cantidad']} · " . LYB_Informes::plata($x['total']), '');
            }
        }
        if (!$filas) {
            foreach (array_filter(array_map('wc_get_product', LYB_Buscador::buscar(LYB_Buscador::con_te($queda, true), 10))) as $p) {
                if ($calza($p->get_name() . ' ' . $p->get_sku())) {
                    return LYB_Cambios::decir(LYB_Stock::nombre($p) . ': ventas ' . $de, ['No se vendió ninguno.', LYB_Bot_Dueno::cuenta($desde, $hasta)]);
                }
            }
            return self::no_seguro("No entendí «{$queda}», y no es un producto que haya encontrado.");
        }
        $r = LYB_Cambios::decir('Ventas ' . $de, [$unidades . ($unidades === 1 ? ' unidad' : ' unidades') . ' por ' . LYB_Informes::plata($total) . (count($filas) > 1 ? ', sumando ' . count($filas) . ' productos que calzan.' : '.')], ['filas' => $filas]);
        $r['lineas'] = array_merge($r['lineas'], LYB_Bot_Dueno::ojos($v), [LYB_Bot_Dueno::cuenta($desde, $hasta, false)]);
        return $r;
    }

    public static function no_seguro($por_que) {
        return LYB_Cambios::decir('No quiero darte un número equivocado', [$por_que, 'Elige una de estas, o escribe por ejemplo «ventas del 5 de marzo» o «cuántos Colombia vendí ayer».'],
            ['opciones' => array_map(function ($t) { return ['texto' => $t, 'frase' => $t]; }, ['Ventas de hoy', 'Ventas de ayer', 'Ventas de esta semana', 'Ventas de este mes'])]);
    }

    public static function no_cuadra() {
        return LYB_Cambios::decir('No te doy ese número', ['Lo conté de dos maneras y no dio lo mismo, así que prefiero no mostrarlo.', 'Prueba de nuevo en un minuto. Si sigue igual, usa el informe de WooCommerce y avísale a quien mantiene tu página.']);
    }
}
