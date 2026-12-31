<?php
defined('ABSPATH') || exit;

/** Índice de productos para que el bot encuentre rápido, con tildes, plurales y errores de tipeo. */
class LYB_Buscador {
    const VACIAS = ['a', 'al', 'algun', 'alguna', 'algo', 'and', 'busco', 'buenas', 'buenos', 'como', 'con', 'cual', 'cuale', 'cuando', 'cuanto', 'cuanta', 'cuesta', 'cuestan', 'dame', 'de', 'del', 'dia', 'disponible', 'donde',
        'el', 'ella', 'en', 'e', 'es', 'esa', 'ese', 'eso', 'esta', 'estan', 'este', 'esto', 'favor', 'gracia', 'gustaria', 'hay', 'hola', 'info', 'informacion', 'la', 'le', 'lo', 'los', 'me', 'mi', 'mucho', 'muy', 'necesito', 'no', 'nos', 'o',
        'pa', 'pal', 'para', 'pero', 'por', 'porfa', 'porfavor', 'precio', 'producto', 'puede', 'puedo', 'que', 'queda', 'quedan', 'quiero', 'quisiera', 'saber', 'se', 'si', 'sin', 'sobre', 'son', 'stock', 'su', 'su', 'tal', 'tarde', 'te', 'tendran', 'tendria', 'tiene',
        'tienen', 'tenis', 'tienes', 'todavia', 'tu', 'u', 'un', 'una', 'uno', 'uste', 'ustede', 'vale', 'valen', 'valor', 'venden', 'vende', 'y', 'ya', 'yo', 'comprar', 'compro', 'llevar', 'cotizar', 'ver', 'q', 'x', 'k', 'kiero', 'consulta', 'pregunta', 'duda', 'agotado', 'noche'];

    public static function iniciar() {
        foreach (['woocommerce_new_product', 'woocommerce_update_product'] as $g) {
            add_action($g, [__CLASS__, 'indexar']);
        }
        add_action('transition_post_status', function ($nuevo, $viejo, $post) {
            if ($post->post_type === 'product' && $nuevo !== $viejo) {
                self::indexar($post->ID);
            }
        }, 20, 3);
        add_action('deleted_post', [__CLASS__, 'sacar']);
        add_action('lyb_cola', [__CLASS__, 'tanda']);
    }

    /**
     * «té» se escribe igual que «te» sin tilde. Aquí se marca cuando es la bebida, para no perderlo entre las palabras vacías.
     * @param bool $nombre El texto es el nombre de un producto: ahí «te» siempre es la bebida.
     */
    public static function con_te($t, $nombre = false) {
        $t = html_entity_decode((string) $t, ENT_QUOTES, 'UTF-8');
        $t = preg_replace('/(?<!\p{L})t[éÉ]s?(?!\p{L})/iu', 'tte', $t) ?? $t;
        $antes = $nombre ? '' : '(?:^\s*|(?<!\p{L})(?:tienen|tienes|tenis|hay|venden|vende|quedan?|del|de|el|un|unos|los|algun|busco|quiero|necesito|cajas?|bolsas?|sobres?)\s+)\K';
        $despues = $nombre ? '' : '(?=\s*(?:$|[?!.,]|(?:verde|negro|rojo|blanco|chai|matcha|helado|de|en|con|y|a granel|frutal|organico|orgánico)(?!\p{L})))';
        return preg_replace("/$antes(?<!\\p{L})tes?(?!\\p{L})$despues/iu", 'tte', $t) ?? $t;
    }

    public static function normal($t) {
        $t = strtolower(remove_accents(html_entity_decode(wp_strip_all_tags((string) $t), ENT_QUOTES, 'UTF-8')));
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $t));
    }

    /** Escribe la palabra como suena, para que "kafe", "prenza" o "vlend" calcen igual. */
    public static function sonido($p) {
        $p = preg_replace(['/(?<!c)h/', '/v/', '/(?:cc|sc|xc|c)(?=[ei])|z/', '/qu(?=[ei])|k/', '/ll/', '/([a-z])\\1+/'], ['', 'b', 's', 'c', 'y', '$1'], $p);
        return $p;
    }

    /** @return string[] palabras con sentido, en singular simple */
    public static function palabras($t) {
        $sale = [];
        foreach (explode(' ', self::normal($t)) as $p) {
            $entera = $p;
            $p = strlen($p) > 3 && !ctype_digit($p) ? preg_replace('/s$/', '', $p) : $p;
            if ($p !== '' && !in_array($p, self::VACIAS, true) && !in_array($entera, self::VACIAS, true)) {
                $sale[self::sonido($p)] = true;
            }
        }
        return array_map('strval', array_keys($sale));
    }

    /** Misma palabra o misma raíz: envían y envíos, regalo y regalar. */
    public static function parecidas($a, $b) {
        if ($a === $b) {
            return true;
        }
        $igual = strspn($a ^ $b, "\0");
        return min(strlen($a), strlen($b)) >= 5 && $igual >= 4 && $igual >= 0.66 * max(strlen($a), strlen($b));
    }

    public static function sacar($id) {
        global $wpdb;
        $wpdb->delete(LYB_BD::tabla('indice'), ['producto' => (int) $id]);
    }

    public static function indexar($id) {
        global $wpdb;
        $p = wc_get_product($id);
        if (!$p || $p->is_type('variation') || $p->get_status() !== 'publish' || !in_array($p->get_catalog_visibility(), ['visible', 'search', 'catalog'], true) || get_post_field('post_password', $id)) {
            self::sacar($id);
            return;
        }
        $cats = implode(' ', wp_list_pluck(get_the_terms($id, 'product_cat') ?: [], 'name')) . ' ' . implode(' ', wp_list_pluck(get_the_terms($id, 'product_tag') ?: [], 'name'));
        $atributos = '';
        foreach ($p->get_attributes() as $a) {
            $atributos .= ' ' . (is_object($a) ? implode(' ', $a->is_taxonomy() ? wp_list_pluck($a->get_terms() ?: [], 'name') : $a->get_options()) : $a);
        }
        $nombre = ' ' . implode(' ', self::palabras(self::con_te($p->get_name(), true) . ' ' . $p->get_sku())) . ' ';
        $resto = ' ' . implode(' ', self::palabras(self::con_te("$cats $atributos ", true) . self::con_te(mb_substr(wp_strip_all_tags($p->get_short_description() . ' ' . $p->get_description()), 0, 1500)))) . ' ';
        $wpdb->replace(LYB_BD::tabla('indice'), ['producto' => $id, 'nombre' => mb_substr($nombre, 0, 250), 'resto' => $resto]);
    }

    /** Recorre el catálogo de a poco; así una tienda grande no se pega al instalar. */
    public static function tanda($cuantos = 0) {
        global $wpdb;
        $cuantos = (int) $cuantos ?: 300;
        $desde = (int) get_option('lyb_indice_va', 0);
        $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE post_type='product' AND post_status='publish' AND ID > %d ORDER BY ID LIMIT %d", $desde, $cuantos));
        array_map([__CLASS__, 'indexar'], $ids);
        $fin = count($ids) < $cuantos;
        update_option('lyb_indice_va', $fin ? 0 : (int) end($ids), false);
        if ($fin) {
            update_option('lyb_indice_listo', time(), false);
        }
        return count($ids);
    }

    /** @return int[] ids de producto, del más parecido al menos */
    public static function buscar($texto, $limite = 4) {
        global $wpdb;
        $t = LYB_BD::tabla('indice');
        if (!get_option('lyb_indice_listo')) {
            self::tanda(300);
        }
        $texto = self::con_te($texto);
        // «para mi casa» dice dónde se va a usar, no qué producto es.
        $sin_lugar = preg_replace('/(?<!\p{L})(?:para|pa|pal) (?:(?:mi|la|el|una?|nuestra|tu) )?(?:casa|kasa|hogar|oficina|pega|trabajo|depto|departamento)(?!\p{L})/iu', ' ', $texto) ?? $texto;
        $palabras = array_slice(self::palabras($sin_lugar) ?: self::palabras($texto), 0, 12);
        if (!$palabras) {
            return [];
        }
        $filas = self::candidatos($palabras);
        $r = self::puntuar($filas, $palabras);
        if (!$r) {
            $corregidas = self::corregir($palabras);
            if ($corregidas && $corregidas !== $palabras) {
                // Una palabra larga que se corrige con una letra es clara por sí sola: «cafetra pa mi casa grande».
                $clara = false;
                foreach ($corregidas as $i => $c) {
                    $clara = $clara || (strlen($c) >= 6 && $c !== $palabras[$i] && levenshtein($c, $palabras[$i]) === 1);
                }
                $r = self::puntuar(self::candidatos($corregidas), $corregidas, $clara ? 0.0 : 0.5);
            }
        } elseif ($raras = self::sin_calce($palabras, $filas)) {
            // «cafetra verde»: el color calza, pero falta corregir la otra palabra.
            // Si hay varias palabras parecidas («blanza»: blanca o balanza), sirve la que calza con el resto.
            $base = array_replace($palabras, self::corregir($raras, $opciones));
            $pruebas = [$base];
            foreach ($opciones as $i => $lista) {
                foreach (array_slice($lista, 0, 5) as $v) {
                    $pruebas[] = array_replace($base, [$i => $v]);
                }
            }
            foreach (array_slice(array_unique($pruebas, SORT_REGULAR), 0, 8) as $corregidas) {
                if ($corregidas !== $palabras && ($mejor = self::puntuar(self::candidatos($corregidas), $corregidas, 1.0))) {
                    $r = $mejor;
                    break;
                }
            }
        }
        return array_slice($r, 0, $limite);
    }

    /** Palabras que no aparecen en ninguno de los productos encontrados, con su posición. */
    private static function sin_calce($palabras, $filas) {
        $todas = [];
        foreach ($filas as $f) {
            $todas += array_flip(explode(' ', trim("$f->nombre $f->resto")));
        }
        return array_filter($palabras, function ($p) use ($todas) {
            foreach ($todas as $q => $_) {
                if (self::calza($p, (string) $q)) {
                    return false;
                }
            }
            return !ctype_digit($p) && strlen($p) >= 5;
        });
    }

    private static function candidatos($palabras) {
        global $wpdb;
        $t = LYB_BD::tabla('indice');
        $o = [];
        foreach ($palabras as $p) {
            $l = '% ' . $wpdb->esc_like(strlen($p) >= 5 ? substr($p, 0, max(4, strlen($p) - 1)) : $p) . (strlen($p) < 4 ? ' %' : '%');
            $o[] = $wpdb->prepare('(nombre LIKE %s)*3 + (resto LIKE %s)', $l, $l);
        }
        return $wpdb->get_results("SELECT * FROM (SELECT producto, nombre, resto, (" . implode(' + ', $o) . ") AS pts FROM $t) x WHERE pts > 0 ORDER BY pts DESC, producto LIMIT 100");
    }

    private static function calza($p, $q) {
        if ($p === $q) {
            return 1.0;
        }
        $corta = min(strlen($p), strlen($q));
        return $corta >= 4 && !ctype_digit($p) && strncmp($p, $q, $corta) === 0 && abs(strlen($p) - strlen($q)) <= 3 ? 0.8 : 0.0;
    }

    private static function puntuar($filas, $palabras, $minimo = 0.0) {
        $pts = [];
        foreach ($filas as $f) {
            $suma = 0.0;
            $halladas = 0;
            $en_nombre = 0;
            $nombre = explode(' ', trim($f->nombre));
            $resto = explode(' ', trim($f->resto));
            foreach ($palabras as $p) {
                $n = max(array_map(function ($q) use ($p) { return self::calza($p, $q); }, $nombre));
                $r = max(array_map(function ($q) use ($p) { return self::calza($p, $q); }, $resto));
                $suma += max($n * 3, $r);
                $halladas += $n || $r ? 1 : 0;
                $en_nombre += $n && !ctype_digit($p) ? 1 : 0;
            }
            // Con una palabra suelta de la descripción no basta: mostraría cosas que nadie pidió.
            if ($halladas / count($palabras) >= max($minimo, 0.01) && ($en_nombre || $halladas >= max(1, ceil(count($palabras) * 0.6)))) {
                $pts[(int) $f->producto] = $suma + $halladas / count($palabras) - count($nombre) * 0.01;
            }
        }
        arsort($pts);
        $mejor = $pts ? reset($pts) : 0;
        return array_keys(array_filter($pts, function ($x) use ($mejor) { return $x >= $mejor * 0.6; }));
    }

    /** @param array $opciones Queda con todas las palabras igual de parecidas, por posición. */
    private static function corregir($palabras, &$opciones = null) {
        $opciones = [];
        global $wpdb;
        $vocabulario = [];
        foreach ($wpdb->get_col('SELECT nombre FROM ' . LYB_BD::tabla('indice') . ' LIMIT 20000') as $n) {
            foreach (explode(' ', trim($n)) as $v) {
                $vocabulario[$v] = true;
            }
        }
        $sale = [];
        foreach ($palabras as $i => $p) {
            $mejor = null;
            $dist = strlen($p) >= 8 ? 3 : (strlen($p) >= 5 ? 2 : 0); // se acepta algo menor a esto
            if (!ctype_digit($p)) {
                foreach ($vocabulario as $v => $_) {
                    $v = (string) $v;
                    if (strlen($v) >= 4 && abs(strlen($v) - strlen($p)) <= $dist && ($d = levenshtein($p, $v)) <= $dist) {
                        if ($d < $dist) {
                            $dist = $d;
                            $mejor = $v;
                            $opciones[$i] = [];
                        }
                        if ($mejor !== null) {
                            $opciones[$i][] = $v;
                        }
                    }
                }
            }
            $sale[$i] = $mejor ?? $p;
        }
        return $sale;
    }
}
