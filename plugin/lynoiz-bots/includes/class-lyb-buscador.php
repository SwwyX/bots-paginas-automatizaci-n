<?php
defined('ABSPATH') || exit;

/** Índice de productos para que el bot encuentre rápido, con tildes, plurales y errores de tipeo. */
class LYB_Buscador {
    const VACIAS = ['a', 'al', 'algun', 'alguna', 'algo', 'and', 'busco', 'buenas', 'buenos', 'como', 'con', 'cual', 'cuale', 'cuando', 'cuanto', 'cuanta', 'cuesta', 'cuestan', 'dame', 'de', 'del', 'dia', 'disponible', 'donde',
        'el', 'ella', 'en', 'e', 'es', 'esa', 'ese', 'eso', 'esta', 'estan', 'este', 'esto', 'favor', 'gracia', 'gustaria', 'hacer', 'realizar', 'hay', 'hola', 'info', 'informacion', 'la', 'le', 'lo', 'los', 'me', 'mi', 'mucho', 'muy', 'necesito', 'no', 'nos', 'o',
        'pa', 'pal', 'para', 'pero', 'por', 'porfa', 'porfavor', 'precio', 'producto', 'puede', 'puedo', 'que', 'queda', 'quedan', 'quiero', 'quisiera', 'saber', 'se', 'si', 'sin', 'sobre', 'son', 'stock', 'su', 'su', 'tal', 'tarde', 'te', 'tendran', 'tendria', 'tiene',
        'tienen', 'tenis', 'tienes', 'todavia', 'tu', 'u', 'un', 'una', 'uno', 'uste', 'ustede', 'vale', 'valen', 'valor', 'venden', 'vende', 'y', 'ya', 'yo', 'comprar', 'compro', 'llevar', 'cotizar', 'ver', 'q', 'x', 'k', 'kiero', 'consulta', 'pregunta', 'duda', 'agotado', 'noche'];

    /** Dos nombres para lo mismo, tal como suenan (ver sonido()). Solo iguales de verdad: aquí un parecido mostraría otra cosa. */
    const SINONIMOS = ['shampoo champu', 'polera camiseta remera playera', 'lentes anteojos gafas', 'audifonos auriculares', 'celular smartphone', 'computador computadora ordenador', 'notebook laptop', 'aros aretes pendientes', 'frutilla fresa', 'palta aguacate', 'poroto frijol', 'choclo maiz', 'mani cacahuate', 'chaqueta casaca', 'sueter sweater', 'jeans bluyin vaqueros',
        'labial rouge pintalabios', 'refrigerador nevera heladera', 'frazada cobija', 'basurero papelero', 'bencina gasolina', 'boligrafo lapicera', 'manicure manicura', 'tintura tinte coloracion tenir tenirme', 'escaner scanner', 'torta tarta', 'cojin almohadon'];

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
        add_action('lyb_cola', function () { LYB_BD::de_corrido([__CLASS__, 'tanda'], 'lyb_indice_listo'); });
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

    /** @return string[] los otros nombres de esa palabra */
    private static function otros_nombres($p) {
        static $de = null;
        if ($de === null) {
            $de = [];
            foreach (self::SINONIMOS as $grupo) {
                $g = self::palabras($grupo);
                foreach ($g as $x) {
                    $de[$x] = array_values(array_diff($g, [$x]));
                }
            }
        }
        return $de[$p] ?? [];
    }

    public static function sinonimas($a, $b) {
        return in_array($b, self::otros_nombres($a), true);
    }

    /** @return bool si la palabra aparece en varios productos: sola no dice de cuál servicio se habla */
    public static function comun($p) {
        global $wpdb;
        $l = '% ' . $wpdb->esc_like($p) . ' %';
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM (SELECT 1 FROM ' . LYB_BD::tabla('indice') . ' WHERE nombre LIKE %s OR resto LIKE %s LIMIT 3) x', $l, $l)) > 2;
    }

    /** @return string[] palabras del mensaje que no hablan de este producto: con alguna, el cliente ya cambió de tema */
    public static function ajenas($id, $mensaje) {
        global $wpdb;
        $de = explode(' ', trim((string) $wpdb->get_var($wpdb->prepare("SELECT CONCAT(nombre,' ',resto) FROM " . self::tabla() . ' WHERE producto=%d', $id))));
        $neutras = self::palabras('entonces ahora aun tambien unidad cobran costaria costo sale salen sera seria son total cada oferta descuento color talla tamaño medida trae incluye grande chico hoy mañana bien gracias oye ok ah dime decir saber interesa interesado reservar reserva pedir encargar uso foto fotos kg kilo gramos comprarlo comprarla llevarlo llevarla llevo quedo quedara volver vuelve llega cuanto stock tiene hartos hartas mas menos otro otra');
        return array_values(array_filter(self::palabras($mensaje), function ($p) use ($de, $neutras) {
            if (ctype_digit($p[0]) || strlen($p) < 3 || in_array($p, $neutras, true)) {
                return false;
            }
            foreach ($de as $d) {
                if (self::calza($p, $d) || self::parecidas($p, $d)) {
                    return false;
                }
            }
            return true;
        }));
    }

    /** @return bool si la palabra está en el nombre o la categoría: el producto ES eso, no solo lo menciona su descripción */
    public static function se_llama($id, $palabra) {
        global $wpdb;
        $es = explode(' ', trim((string) $wpdb->get_var($wpdb->prepare("SELECT CONCAT(nombre,' ',SUBSTRING_INDEX(resto,'.',1)) FROM " . self::tabla() . ' WHERE producto=%d', $id))));
        foreach (self::palabras($palabra) as $p) {
            foreach ($es as $q) {
                // Con una letra cambiada sigue siendo la misma palabra: «prensas», «cafetra».
                if (self::calza($p, $q) || self::parecidas($p, $q) || self::sinonimas($p, $q) || (strlen($p) >= 5 && levenshtein($p, $q) <= 2)) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function tabla() {
        return LYB_BD::tabla('indice');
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
        $cats = implode(' ', wp_list_pluck(array_filter(get_the_terms($id, 'product_cat') ?: [], function ($c) { return $c->term_id !== (int) get_option('default_product_cat'); }), 'name'));
        $marcas = implode(' ', wp_list_pluck(get_the_terms($id, 'product_tag') ?: [], 'name'));
        $atributos = '';
        foreach ($p->get_attributes() as $a) {
            $atributos .= ' ' . (is_object($a) ? implode(' ', $a->is_taxonomy() ? wp_list_pluck($a->get_terms() ?: [], 'name') : $a->get_options()) : $a);
        }
        $nombre = ' ' . implode(' ', self::palabras(self::con_te($p->get_name(), true) . ' ' . $p->get_sku())) . ' ';
        // Antes del punto van las categorías: dicen qué es el producto, no solo de qué habla.
        $resto = ' ' . implode(' ', self::palabras(self::con_te($cats, true))) . ' . ' . implode(' ', self::palabras(self::con_te("$marcas $atributos ", true) . self::con_te(mb_substr(wp_strip_all_tags($p->get_short_description() . ' ' . $p->get_description()), 0, 1500)))) . ' ';
        $wpdb->replace(LYB_BD::tabla('indice'), ['producto' => $id, 'nombre' => mb_substr($nombre, 0, 250), 'resto' => $resto]);
    }

    /** Recién instalado, el bot todavía no conoce todo el catálogo: se dice, para que nadie crea que un producto no existe. */
    public static function aun() {
        return class_exists('WooCommerce') && !get_option('lyb_indice_listo') ? ' Todavía estoy aprendiendo el catálogo: si no aparece lo que buscas, pregúntame de nuevo en unos minutos.' : '';
    }

    /** Recorre el catálogo de a poco; así una tienda grande no se pega al instalar. */
    public static function tanda($cuantos = 0) {
        global $wpdb;
        $cuantos = (int) $cuantos ?: 300;
        $desde = (int) get_option('lyb_indice_va', 0);
        $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM $wpdb->posts WHERE post_type='product' AND post_status='publish' AND ID > %d ORDER BY ID LIMIT %d", $desde, $cuantos));
        _prime_post_caches($ids);
        array_map([__CLASS__, 'indexar'], $ids);
        $fin = count($ids) < $cuantos;
        update_option('lyb_indice_va', $fin ? 0 : (int) end($ids), false);
        if ($fin) {
            update_option('lyb_indice_listo', time(), false);
        }
        return count($ids);
    }

    /**
     * @param bool  $categoria La categoría vale tanto como el nombre: «café» encuentra todo lo que está en Café, aunque no lo diga el nombre.
     * @param float $tope      Solo lo que hay y cuesta esto o menos.
     * @return int[] ids de producto, del más parecido al menos
     */
    public static function buscar($texto, $limite = 4, $categoria = false, $tope = 0.0) {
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
        $filas = self::candidatos($palabras, $categoria, $tope);
        // «champú» en una tienda que escribió «shampoo»: se prueba con el otro nombre solo si el dicho no está.
        foreach (self::sin_calce($palabras, $filas, 4) as $i => $p) {
            foreach (self::otros_nombres($p) as $otro) {
                if (self::candidatos([$otro], $categoria, $tope)) {
                    $palabras[$i] = $otro;
                    $filas = self::candidatos($palabras, $categoria, $tope);
                    break;
                }
            }
        }
        $r = self::puntuar($filas, $palabras, 0.0, $categoria);
        if (!$r) {
            $corregidas = self::corregir($palabras);
            if ($corregidas && $corregidas !== $palabras) {
                // Una palabra larga que se corrige con una letra es clara por sí sola: «cafetra pa mi casa grande».
                $clara = false;
                foreach ($corregidas as $i => $c) {
                    $clara = $clara || (strlen($c) >= 6 && $c !== $palabras[$i] && levenshtein($c, $palabras[$i]) === 1);
                }
                $r = self::puntuar(self::candidatos($corregidas, $categoria, $tope), $corregidas, $clara ? 0.0 : 0.5, $categoria);
            }
        } elseif ($raras = self::sin_calce($palabras, $filas)) {
            // «cafetra verde»: el color calza, pero falta corregir la otra palabra.
            // Si hay varias palabras parecidas («blanza»: blanca o balanza), sirve la que calza con el resto.
            // Lo que no se encuentra ni se corrige («ola», «tenes») no cuenta en contra.
            $arreglo = self::corregir($raras, $opciones);
            $sobran = array_filter(self::sin_calce($palabras, $filas, 1), function ($p, $i) use ($arreglo) { return ($arreglo[$i] ?? $p) === $p; }, ARRAY_FILTER_USE_BOTH);
            $base = array_replace($palabras, $arreglo);
            $pruebas = [$base];
            foreach ($opciones as $i => $lista) {
                foreach (array_slice($lista, 0, 5) as $v) {
                    $pruebas[] = array_replace($base, [$i => $v]);
                }
            }
            foreach (array_slice(array_unique($pruebas, SORT_REGULAR), 0, 8) as $corregidas) {
                $utiles = array_values(array_diff_key($corregidas, $sobran));
                if ($corregidas !== $palabras && preg_grep('/^(?!(?:[ck]g|ml|cm|mm)$)[a-z]{2}/', $utiles) && ($mejor = self::puntuar(self::candidatos($utiles, $categoria, $tope), $utiles, 1.0, $categoria))) {
                    $r = $mejor;
                    break;
                }
            }
        }
        return array_slice($r, 0, $limite);
    }

    /** Palabras que no aparecen en ninguno de los productos encontrados, con su posición. */
    private static function sin_calce($palabras, $filas, $largo = 5) {
        $todas = [];
        foreach ($filas as $f) {
            $todas += array_flip(explode(' ', trim("$f->nombre $f->resto")));
        }
        return array_filter($palabras, function ($p) use ($todas, $largo) {
            foreach ($todas as $q => $_) {
                if (self::calza($p, (string) $q)) {
                    return false;
                }
            }
            return !ctype_digit($p) && strlen($p) >= $largo;
        });
    }

    private static function candidatos($palabras, $categoria = false, $tope = 0.0) {
        global $wpdb;
        $t = LYB_BD::tabla('indice');
        $o = [];
        foreach ($palabras as $p) {
            $l = '% ' . $wpdb->esc_like(strlen($p) >= 5 ? substr($p, 0, max(4, strlen($p) - 1)) : $p) . (strlen($p) < 4 ? ' %' : '%');
            $o[] = $wpdb->prepare('(nombre LIKE %s)*3 + (resto LIKE %s)', $l, $l) . ($categoria ? $wpdb->prepare(" + (SUBSTRING_INDEX(resto,'.',1) LIKE %s)*3", $l) : '');
        }
        $donde = $tope > 0 ? $wpdb->prepare(" WHERE producto IN (SELECT product_id FROM {$wpdb->prefix}wc_product_meta_lookup WHERE stock_status='instock' AND min_price <= %f)", $tope) : '';
        return $wpdb->get_results("SELECT * FROM (SELECT producto, nombre, resto, (" . implode(' + ', $o) . ") AS pts FROM $t$donde) x WHERE pts > 0 ORDER BY pts DESC, producto LIMIT 100");
    }

    private static function calza($p, $q) {
        if ($p === $q) {
            return 1.0;
        }
        $corta = min(strlen($p), strlen($q));
        return $corta >= 4 && !ctype_digit($p) && strncmp($p, $q, $corta) === 0 && abs(strlen($p) - strlen($q)) <= ($corta >= 6 ? 3 : 2) ? 0.8 : 0.0;
    }

    private static function puntuar($filas, $palabras, $minimo = 0.0, $categoria = false) {
        $pts = [];
        $con_letras = array_filter($palabras, function ($p) { return !preg_match('/^\d|^[a-z]$|^(?:[ck]g|ml|cm|mm)$/', $p); });
        foreach ($filas as $f) {
            $suma = 0.0;
            $halladas = 0;
            $en_nombre = 0;
            $con_sentido = !$con_letras;
            $es = $categoria && strpos($f->resto, '.') ? explode(' ', trim(strstr($f->resto, '.', true))) : [];
            $nombre = explode(' ', trim($f->nombre));
            $resto = explode(' ', trim($f->resto));
            foreach ($palabras as $p) {
                $n = max(array_map(function ($q) use ($p) { return self::calza($p, $q); }, $nombre));
                $r = max(array_map(function ($q) use ($p) { return self::calza($p, $q); }, $resto));
                $c = $es ? max(array_map(function ($q) use ($p) { return self::calza($p, $q); }, $es)) : 0;
                $n = max($n, $c * 1.05); // lo que está en Café va antes que una caja que nombra cafés
                $suma += max($n * 3, $r);
                $halladas += $n || $r ? 1 : 0;
                $con_sentido = $con_sentido || (($n || $r) && in_array($p, $con_letras, true));
                $en_nombre += $n && !ctype_digit($p) && strlen($p) > 1 ? 1 : 0; // la «g» de «250 g» no nombra a nadie
            }
            // Con una palabra suelta de la descripción no basta: mostraría cosas que nadie pidió.
            // Y «blend de 250 g» no es cualquier cosa de 250 g.
            if ($con_sentido && $halladas / count($palabras) >= max($minimo, 0.01) && ($en_nombre || $halladas >= max(1, ceil(count($palabras) * 0.6)))) {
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
        foreach ($wpdb->get_col('SELECT nombre FROM ' . LYB_BD::tabla('indice') . ' LIMIT 60000') as $n) {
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
