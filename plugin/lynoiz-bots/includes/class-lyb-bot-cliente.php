<?php
defined('ABSPATH') || exit;

/**
 * Bot para los visitantes. Solo responde con datos del sitio (productos, servicios y lo que
 * escribió el dueño). Si no sabe, lo dice y ofrece una persona. No usa IA ni envía datos afuera.
 */
class LYB_Bot_Cliente {
    public static function iniciar() {
        add_action('rest_api_init', [__CLASS__, 'rutas']);
        add_action('wp_enqueue_scripts', function () {
            if (LYB_Ajustes::ver('bot_cliente') && !is_admin()) {
                wp_enqueue_script('lyb-bot', plugins_url('assets/bot.js', LYB_ARCHIVO), [], LYB_VERSION, ['in_footer' => true, 'strategy' => 'defer']);
                wp_add_inline_script('lyb-bot', 'window.lybBot=' . wp_json_encode(self::config(), JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
            }
        });
        add_filter('lyb_preguntas_dueno', function ($p) {
            return ['interesados' => 'Quién quiere comprar o contratar'] + $p;
        });
        add_filter('lyb_respuesta_dueno', [__CLASS__, 'para_dueno'], 10, 3);
        add_action('lyb_cada_hora', function () {
            global $wpdb;
            $wpdb->query($wpdb->prepare('DELETE FROM ' . LYB_BD::tabla('interesados') . ' WHERE creado < %d', time() - YEAR_IN_SECONDS));
            $wpdb->query($wpdb->prepare('DELETE FROM ' . LYB_BD::tabla('limites') . ' WHERE vence < %d', time()));
        });
    }

    public static function config() {
        $a = LYB_Ajustes::todo();
        return apply_filters('lyb_config_bot', [
            'api' => rest_url('lyb/v1/'),
            'nombre' => $a['nombre'],
            'color' => $a['color'],
            'colorTexto' => $a['color_texto'],
            'lado' => $a['bot_lado'],
            'saludo' => $a['bot_saludo'] ?: 'Hola, ¿en qué te ayudo?',
            'whatsapp' => self::whatsapp('Hola, tengo una consulta.'),
            'privacidad' => get_privacy_policy_url(),
            'lista' => class_exists('WooCommerce') && LYB_Lista::activa(),
            'sugerencias' => self::sugerencias(),
        ]);
    }

    private static function sugerencias() {
        $s = [];
        if (class_exists('WooCommerce')) {
            $s[] = '¿Qué productos tienen?';
            $s[] = '¿Cómo puedo pagar?';
        }
        if (LYB_Ajustes::servicios()) {
            $s[] = '¿Qué servicios ofrecen?';
        }
        foreach (array_slice(LYB_Ajustes::preguntas_frecuentes(), 0, 2) as $f) {
            $s[] = $f['pregunta'];
        }
        return array_slice($s, 0, 4);
    }

    public static function rutas() {
        register_rest_route('lyb/v1', '/bot', [
            ['methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function () {
                return LYB_Ajustes::ver('bot_cliente') ? self::config() : new WP_Error('lyb_apagado', 'El bot está apagado.', ['status' => 404]);
            }],
            ['methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function ($q) {
                if (!LYB_Limite::pasa('bot', 40, 60)) {
                    return new WP_Error('lyb_limite', 'Vas muy rápido. Espera un minuto e intenta de nuevo.', ['status' => 429]);
                }
                $m = $q['mensaje'];
                $r = self::responder(is_scalar($m) ? (string) $m : '', absint(is_scalar($q['producto']) ? $q['producto'] : 0));
                LYB_Temas::contar();
                return $r;
            }],
        ]);
        if (class_exists('WooCommerce')) {
            register_rest_route('lyb/v1', '/pedido', [
                'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function ($q) {
                    $t = function ($k) use ($q) { return is_scalar($q[$k]) ? trim((string) $q[$k]) : ''; };
                    $r = rest_ensure_response(self::pedido($t('numero'), $t('correo')));
                    is_wp_error($r) || $r->header('Cache-Control', 'no-store, private');
                    return $r;
                },
            ]);
        }
        register_rest_route('lyb/v1', '/interesado', [
            'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function ($q) {
                return self::interesado($q->get_params());
            },
        ]);
    }

    public static function whatsapp($texto) {
        $n = LYB_Ajustes::ver('whatsapp');
        return $n ? "https://wa.me/$n?text=" . rawurlencode($texto) : '';
    }

    /** @return array texto, productos[], botones[], producto (el que queda en la conversación) */
    public static function responder($mensaje, $contexto = 0) {
        $mensaje = trim(mb_substr(wp_strip_all_tags($mensaje), 0, 500));
        return self::varias($mensaje, $contexto) ?? self::una($mensaje, $contexto);
    }

    /** Como escribe la gente en el teléfono: «asen embios», «cuanto bale». Solo palabras que no se confunden con otra. */
    const FALTAS = ['asen|hasen|acen|aces' => 'hacen', 'e[mn][bv]i(os?|an?|ar)' => 'envi$1', 'bale(n?)' => 'vale$1', 'balor' => 'valor', 'q|k|ke|qe' => 'que', 'kiero|qiero|kero|quero' => 'quiero', 'kisiera' => 'quisiera',
        'k?uanto|cuato|qanto|kuanto|cuantoo+' => 'cuanto', 'kuesta|cuezta' => 'cuesta', 'aki' => 'aqui', 'a[sc]etan|aseptan|azeptan|hacetan' => 'aceptan', 'keda(n?)' => 'queda$1', 'habren|avren|habre' => 'abren', 'sierran|zierran' => 'cierran', 'orarios?' => 'horario', 'direc+ion|direxion|direcsion' => 'direccion', 'dnd|adonde|dond' => 'donde',
        'transferensia|tranferencia|trasferencia|transferecia' => 'transferencia', 'efectibo' => 'efectivo', 'targeta|tarjetas|targetas' => 'tarjeta', 'tenes|teni|tenis' => 'tienes', 'resib(\\w+)' => 'recib$1', 'desp?achos?|despaxo' => 'despacho', 'xfa|xfavor|pls|plis|porfis' => 'porfa', 'wsap|whats|watsap|wathsapp|whatsap' => 'whatsapp'];

    private static function arreglar($n) {
        foreach (self::FALTAS as $mal => $bien) {
            $n = preg_replace("/(?<= )(?:$mal)(?= )/", $bien, $n);
        }
        return $n;
    }

    /** «¿Cuánto cuesta el Colombia y hacen envíos?»: responde las dos, solo si entiende bien cada una. */
    private static function varias($mensaje, $contexto) {
        $partes = array_values(array_filter(array_map('trim', preg_split('/[?¿!.;\n]+(?=\s|$|\S)|,\s|\s(?:y|e|pero|ademas|además|tambien|también)\s/u', $mensaje, 6) ?: []), function ($p) {
            return LYB_Buscador::normal($p) !== '';
        }));
        if (count($partes) < 2 || (class_exists('WooCommerce') && LYB_Lista::leer($mensaje))) {
            return null;
        }
        $rs = $clases = $temas = [];
        foreach ($partes as $p) {
            $r = self::una($p, $contexto);
            $vio = LYB_Temas::vistos();
            $clase = !empty($r['charla']) ? 'charla' : ($r['productos'] ? 'producto' : explode(':', $vio[0] ?? '')[0]);
            if (!in_array($clase, ['charla', 'producto', 'servicio', 'pago', 'horario', 'direccion', 'envio', 'boleta', 'frecuente'], true)) {
                return null;
            }
            if ($clase === 'charla') {
                continue;
            }
            $clases[$clase === 'frecuente' ? $vio[0] : $clase] = true;
            $temas = array_merge($temas, $vio);
            $rs[] = $r;
        }
        if (count($clases) < 2) {
            return null; // una sola duda se entiende mejor leyendo la frase completa
        }
        // Los productos van al final: sus fotos se muestran debajo del texto.
        usort($rs, function ($a, $b) { return count($a['productos']) <=> count($b['productos']); });
        $sale = self::armar(implode("\n\n", array_unique(array_column($rs, 'texto'))));
        $botones = [];
        foreach ($rs as $r) {
            foreach ($r['productos'] as $p) {
                $sale['productos'][$p['id']] = $p;
            }
            foreach ($r['botones'] as $b) {
                $botones[$b['texto']] = $botones[$b['texto']] ?? $b;
            }
        }
        foreach (self::contacto($mensaje, false) as $b) {
            $botones[$b['texto']] = $b; // que por WhatsApp llegue la pregunta entera
        }
        $sale['productos'] = array_values($sale['productos']);
        $sale['producto'] = count($sale['productos']) === 1 ? $sale['productos'][0]['id'] : 0;
        $sale['botones'] = array_values($botones);
        LYB_Temas::empezar();
        array_map(['LYB_Temas', 'es'], $temas);
        return $sale;
    }

    private static function una($mensaje, $contexto) {
        LYB_Temas::empezar();
        $n = self::arreglar(' ' . LYB_Buscador::normal(LYB_Buscador::con_te($mensaje)) . ' ');
        $busca = $n;
        if (trim($n) === '') {
            return self::armar('Escríbeme tu pregunta y la busco.');
        }
        if (preg_match('/ (?:suicid\w+|(?:quitar|arrancar|sacar)me la vida|(?:quiero|quisiera|voy a|pienso en|ganas de|kiero) (?:morir|matar)me|(?:quiero|quisiera|prefiero|kiero) morir(?! de)|me (?:quiero|quisiera|voy a|vo a|pienso|gustaria|dan? ganas de|quero) (?:quitar la vida|suicidar|(?:matar|morir)(?! de (?:la |el )?(?:risa|hambre|sueno|calor|frio|sed|ganas|verguenza|amor|curiosidad) ))|(?:quitarme|sacarme|kitarme) la vida|no quiero (?:seguir )?(?:viviendo|vivir)(?! en| con| de)|acabar con mi vida|mi vida no tiene sentido) /', $n)) {
            return self::armar("Lamento mucho que estés pasando por esto. Yo soy un asistente automático y no puedo acompañarte como mereces, pero hay personas que sí.\n\nSi estás en Chile, llama ahora al *4141: es gratis y atienden psicólogos las 24 horas. Si estás en peligro, llama al 131 o pídele a alguien cercano que te acompañe.");
        }
        $es = function ($patron) use ($n) {
            return (bool) preg_match("/ (?:$patron)/", $n);
        };
        $comprar = $es('comprar|compro|compra |llevar|llevo|encargar|contratar|contrato|cotiza|presupuesto|me interesa|interesad|quiero (?:un|una|uno|el|la|los|las|\d+|ese|esa|este|esta|comprar|contratar|pedir) |pedir ');
        $precio = $es('precio|valor|cuanto (?:cuesta|vale|sale|es|esta)|cuesta|vale |valen |a como');
        $stock = $es('stock|qued|disponib|agotad|hay |tienen |tienes |tendran|tenis ');

        $caso = $es('reclamo|reclamar|devolu|devolv|reembols|garantia|cambiar un producto|cancelar|anular|(?:me )?lleg\w+ (?:todo |muy )?(?:mal[oa]? |rot[oa]|danad|quebrad|abiert|equivocad|incomplet|otr[oa] )|vino (?:mal[oa]? |rot[oa]|danad|quebrad)');
        if (!$caso && class_exists('WooCommerce') && $es('mi pedido|mi compra|mi orden|(?:numero de )?seguimiento|estado (?:de|del) (?:mi |un |el )?(?:pedido|compra|orden)|(?:donde (?:esta|viene|va)|cuando llega) (?:el|mi) (?:pedido|paquete|compra)|mi paquete') && !($f = self::frecuente($n))) {
            LYB_Temas::es('pedido');
            return self::armar('Para verlo necesito el número de pedido y el correo que usaste al comprar.', [], array_merge([['tipo' => 'pedido', 'texto' => 'Ver mi pedido']], self::contacto($mensaje, false)));
        }
        if (($caso || $es('mi pedido|mi compra|mi orden|seguimiento')) && !($f = $f ?? self::frecuente($n))) {
            LYB_Temas::es('caso');
            return self::persona('Eso lo ve directamente el equipo, porque depende de tu caso.', $mensaje);
        }
        if ($f = $f ?? self::frecuente($n)) {
            LYB_Temas::es('frecuente:' . $f['pregunta']);
            return self::armar($f['respuesta'], [], self::contacto($mensaje));
        }
        $extra = apply_filters('lyb_respuesta_cliente', null, $n, $mensaje);
        if ($extra !== null) {
            return $extra;
        }
        if ($es('whatsapp|wsp|wasap|persona|humano|ejecutiv|vendedor|alguien|telefono|llamar|llamen|contacto|contacten|contactar')) {
            LYB_Temas::es('persona');
            return self::persona('Claro, te comunico con una persona.', $mensaje);
        }

        $tienda = class_exists('WooCommerce');
        if ($es('alergi|celiac|gluten|embaraz|diabet|intoleran|contraindic')) {
            LYB_Temas::es('sin-respuesta');
            return self::persona('Eso es importante y no puedo confirmarlo yo. Consúltalo con el negocio antes de comprar.', $mensaje);
        }
        if ($es('(?:al |por )(?:por )?mayor |mayorista|(?:descuento|precio|rebaja) (?:por|para) (?:cantidad|volumen|empresa)')) {
            LYB_Temas::es('mayor');
            return self::persona('Las compras por mayor o por cantidad las ve directamente el equipo.', $mensaje);
        }
        if ($es('(?:eres|sos|es|hablo con) (?:un |una )?(?:robot|bot |maquina|ia |persona)|con quien hablo|quien eres')) {
            return ['charla' => true] + self::armar('Soy el asistente automático de ' . LYB_Ajustes::ver('nombre') . '. Respondo con los datos del negocio y, si no sé algo, te comunico con una persona.', [], self::contacto($mensaje));
        }
        if ($tienda && ($x = LYB_Lista::leer($mensaje))) {
            LYB_Temas::es('comprar');
            $r = self::responder_productos($x['productos'], false, $mensaje);
            $r['texto'] = trim(($x['lista'] ? 'Lo puse en tu lista. ' : '') . implode(' ', $x['dudas']));
            return ['lista' => $x['lista']] + $r;
        }
        $a_casa = $es('(?:traer|traen|llevar|llevan|dejar|dejan|mandar|enviar|despachar|entregan?)\w* (?:a|hasta|en) (?:la |mi |tu )?(?:casa|domicilio)|a domicilio');
        $ids = $tienda && !$a_casa ? LYB_Buscador::buscar($busca) : [];
        $servicios = self::servicios($busca);
        if ($servicios && !$ids) {
            return self::responder_servicios($servicios, $mensaje);
        }
        if (!$ids) {
            if ($es('pago|pagar|tarjeta|transferencia|efectivo|cuotas|webpay|medios de pago|debito|credito|mercado ?pago|khipu|paypal') && $tienda) {
                LYB_Temas::es('pago');
                $m = array_filter(array_map(function ($g) { return trim(wp_strip_all_tags($g->get_title())); }, WC()->payment_gateways()->get_available_payment_gateways()));
                return $m ? self::armar('Puedes pagar con: ' . implode(', ', $m) . '.' . ($es('cuotas') ? ' No tengo confirmado si hay cuotas.' : ''), [], self::contacto($mensaje))
                    : self::persona('No tengo confirmados los medios de pago.', $mensaje);
            }
            foreach (['horario' => 'horario|hora abren|hora cierran|abren|cierran|abiert|atienden|atencion', 'direccion' => 'direccion|donde (?:estan|queda|se ubican)|ubicacion|ubicad|local |llegar|como llego|(?:los|las) encuentro|en que (?:comuna|ciudad|parte|calle)|tienda fisica|sucursal'] as $k => $patron) {
                if ($es($patron)) {
                    LYB_Temas::es($k);
                    $v = LYB_Ajustes::ver($k);
                    return $v ? self::armar(($k === 'horario' ? 'Horario: ' : 'Dirección: ') . $v, [], self::contacto($mensaje))
                        : self::persona($k === 'horario' ? 'No tengo confirmado el horario.' : 'No tengo confirmada la dirección.', $mensaje);
                }
            }
            if ($a_casa || $es('envio|envia|despach|delivery|reparto|mandan|retir|(?:ir a|paso a|pasar a) buscar|llegan (?:a|hasta) ')) {
                LYB_Temas::es('envio');
                return self::persona('No tengo confirmados los detalles de envío o retiro.', $mensaje);
            }
            if ($es('boleta|factura')) {
                LYB_Temas::es('boleta');
                return self::persona('No tengo confirmado cómo es la boleta o factura.', $mensaje);
            }
            if ($es('instagram|facebook|tiktok|redes sociales')) {
                LYB_Temas::es('sin-respuesta');
                return self::persona('No tengo confirmadas sus redes sociales.', $mensaje);
            }
            if ($tienda && $es('como (?:compro|se compra|comprar|pido|encargo)|(?:hacer|hago|hacerles) (?:un pedido|una compra)')) {
                LYB_Temas::es('comprar');
                return self::armar('Entra al producto, agrégalo al carro y paga ahí mismo.' . (LYB_Lista::activa() ? ' O dime qué quieres y cuántos, por ejemplo «2 de uno y 1 de otro», y armamos el pedido por WhatsApp.' : ''), [],
                    array_merge([['tipo' => 'enlace', 'texto' => 'Ver toda la tienda', 'url' => wc_get_page_permalink('shop')]], self::contacto($mensaje)));
            }
            if ($tienda && ($como = $es('ofertas?|rebaja|promocion|liquidacion|descuentos? $') ? 'oferta' : ($es('mas (?:barat|economic)') ? 'barato' : ($es('mas vendid|mas popular|recomiend') ? 'vendido' : '')))) {
                return self::destacados($como, $mensaje);
            }
            if ($es('servicio|agend|reserv|(?:una|pedir|tomar) hora ') && LYB_Ajustes::servicios()) {
                return self::responder_servicios(LYB_Ajustes::servicios(), $mensaje);
            }
            if ($tienda && $es('que (?:venden|tienen|productos|hay|ofrecen)|productos|catalogo|tienda ')) {
                LYB_Temas::es('catalogo');
                return self::catalogo();
            }
            $p = $contexto && $tienda ? self::visible($contexto) : null;
            if ($p && ($precio || $stock || $comprar || $es('cuanto|ese|esa|lo |la '))) {
                $ids = [$contexto];
            }
        }
        $productos = array_values(array_filter(array_map([__CLASS__, 'visible'], $ids)));
        if ($productos) {
            return self::responder_productos($productos, $comprar, $mensaje);
        }
        $dichas = array_diff(LYB_Buscador::palabras($n), ['oli', 'ola', 'wena', 'buena', 'buen', 'bena', 'ben', 'alo']);
        if ($tienda && !$dichas && ($precio || $es('cuanto'))) {
            return ['charla' => true] + self::armar('¿De qué producto? Escríbeme su nombre y te digo el precio.', [], [['tipo' => 'enviar', 'texto' => '¿Qué productos tienen?']]);
        }
        if ($comprar) {
            LYB_Temas::es('comprar');
            return self::armar('Qué bueno. Déjame tus datos y el negocio te contacta para verlo contigo.', [], array_merge([['tipo' => 'interesado', 'texto' => 'Que me contacten']], self::contacto($mensaje, false)));
        }
        if ($es('gracias|vale gracias|perfecto|listo |chao|adios')) {
            return ['charla' => true] + self::armar('De nada. Si necesitas algo más, escríbeme.');
        }
        if (preg_match('/^ (?:ok|oka+y?|ya|dale|bueno|bien|genial|super|no|si|sii+|(?:ja|je|ji)+j?|xd|nada|entiendo|claro|que tal|aqui|de acuerdo)(?: (?:ok|ya|dale|bueno|gracias|po|pu))* $/', $n)) {
            return ['charla' => true] + self::armar('Aquí estoy. Si tienes otra pregunta, escríbela.');
        }
        if ($es('hola|ayuda $|ola |wena|buenas|buenos dias|buen dia|alo |holi') && !array_diff($dichas, ['ayuda', 'aiuda'])) {
            return ['charla' => true] + self::armar(LYB_Ajustes::ver('bot_saludo') ?: 'Hola, ¿en qué te ayudo?', [], array_map(function ($s) { return ['tipo' => 'enviar', 'texto' => $s]; }, self::sugerencias()));
        }
        LYB_Temas::es($tienda && ($stock || $precio) ? 'sin-producto' : 'sin-respuesta');
        return self::persona($tienda && ($stock || $precio) ? 'No encontré ese producto en la tienda.' : 'No tengo esa información confirmada y prefiero no inventarte.', $mensaje);
    }

    private static function armar($texto, $productos = [], $botones = [], $producto = 0) {
        return ['texto' => $texto, 'productos' => $productos, 'botones' => array_values($botones), 'producto' => $producto];
    }

    private static function contacto($mensaje, $con_formulario = true) {
        $b = [];
        if ($w = self::whatsapp("Hola, tengo una consulta: $mensaje")) {
            $b[] = ['tipo' => 'enlace', 'texto' => 'Hablar por WhatsApp', 'url' => $w];
        }
        if ($con_formulario) {
            $b[] = ['tipo' => 'interesado', 'texto' => 'Que me contacten'];
        }
        return $b;
    }

    private static function persona($texto, $mensaje) {
        return self::armar("$texto " . (LYB_Ajustes::ver('whatsapp') ? 'Escríbenos por WhatsApp o deja tus datos y te contactan.' : 'Deja tus datos y te contactan.'), [], self::contacto($mensaje));
    }

    private static function frecuente($mensaje) {
        $dichas = LYB_Buscador::palabras($mensaje);
        $mejor = null;
        $tope = 0.59;
        foreach (LYB_Ajustes::preguntas_frecuentes() as $f) {
            $claves = LYB_Buscador::palabras($f['pregunta']);
            if (!$claves || !$dichas) {
                if (LYB_Buscador::normal($f['pregunta']) === LYB_Buscador::normal($mensaje)) {
                    return $f;
                }
                continue;
            }
            $iguales = count(array_filter($claves, function ($c) use ($dichas) {
                foreach ($dichas as $d) {
                    if (LYB_Buscador::parecidas($c, $d)) {
                        return true;
                    }
                }
                return false;
            }));
            $parte = $iguales / count($claves);
            if ($parte > $tope) {
                $tope = $parte;
                $mejor = $f;
            }
        }
        return $mejor;
    }

    private static function servicios($mensaje) {
        $dichas = LYB_Buscador::palabras($mensaje);
        return array_values(array_filter(LYB_Ajustes::servicios(), function ($s) use ($dichas) {
            foreach (LYB_Buscador::palabras($s['nombre']) as $c) {
                foreach ($dichas as $d) {
                    if (LYB_Buscador::parecidas($c, $d)) {
                        return true;
                    }
                }
            }
            return false;
        }));
    }

    private static function responder_servicios($lista, $mensaje) {
        count($lista) === 1 && LYB_Temas::es('servicio:' . $lista[0]['nombre']);
        $l = array_map(function ($s) {
            return $s['nombre'] . ': ' . ($s['precio'] !== '' ? $s['precio'] : 'precio a consultar') . ($s['minutos'] ? ", {$s['minutos']} minutos" : '') . ($s['detalle'] ? ". {$s['detalle']}" : '');
        }, array_slice($lista, 0, 8));
        $b = apply_filters('lyb_botones_servicio', [['tipo' => 'interesado', 'texto' => 'Quiero contratar', 'sobre' => count($lista) === 1 ? $lista[0]['nombre'] : '']], $lista);
        return self::armar(implode("\n", $l), [], array_merge($b, self::contacto($mensaje, false)));
    }

    private static function catalogo() {
        $c = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => true, 'parent' => 0, 'number' => 8, 'orderby' => 'count', 'order' => 'DESC']);
        $b = [];
        foreach (is_array($c) ? $c : [] as $t) {
            if ($t->slug !== 'uncategorized' && $t->term_id !== (int) get_option('default_product_cat')) {
                $b[] = ['tipo' => 'enviar', 'texto' => html_entity_decode($t->name, ENT_QUOTES, 'UTF-8')];
            }
        }
        $b[] = ['tipo' => 'enlace', 'texto' => 'Ver toda la tienda', 'url' => wc_get_page_permalink('shop')];
        return self::armar(count($b) > 1 ? 'Tenemos estas categorías. ¿Cuál quieres ver?' : 'Puedes ver todo en la tienda, o dime qué buscas.', [], $b);
    }

    /** Ofertas, lo más vendido o lo más barato: siempre desde la tienda, y solo lo que hay. */
    private static function destacados($como, $mensaje) {
        $o = ['status' => 'publish', 'stock_status' => 'instock', 'limit' => 12, 'visibility' => 'visible'];
        if ($como === 'oferta') {
            $ids = array_slice(array_unique(array_map(function ($i) { return wp_get_post_parent_id($i) ?: $i; }, wc_get_product_ids_on_sale())), 0, 50);
            $ps = array_filter(array_map([__CLASS__, 'visible'], $ids), function ($p) { return $p && $p->is_in_stock(); });
        } elseif ($como === 'vendido') {
            $ps = array_filter(wc_get_products($o + ['orderby' => 'meta_value_num', 'meta_key' => 'total_sales', 'order' => 'DESC']), function ($p) { return $p->get_total_sales() > 0; });
        } else {
            $ps = array_filter(wc_get_products($o + ['orderby' => 'meta_value_num', 'meta_key' => '_price', 'order' => 'ASC']), function ($p) { return (float) $p->get_price() > 0; });
        }
        $ps = array_slice(array_values(array_filter($ps, function ($p) { return (bool) self::visible($p->get_id()); })), 0, 4);
        LYB_Temas::es($como === 'oferta' ? 'ofertas' : 'catalogo');
        if (!$ps) {
            return $como === 'oferta' ? self::persona('Ahora no veo productos en oferta.', $mensaje) : self::catalogo();
        }
        $r = self::responder_productos($ps, false, $mensaje);
        $r['texto'] = ['oferta' => 'Esto está en oferta ahora:', 'vendido' => 'Esto es lo que más se ha vendido:', 'barato' => 'Esto es lo más barato que hay:'][$como];
        return $r;
    }

    public static function visible($id) {
        $p = wc_get_product($id);
        return $p && $p->get_status() === 'publish' && $p->get_catalog_visibility() !== 'hidden' && !get_post_field('post_password', $p->get_id()) ? $p : null;
    }

    private static function plata($p, $monto) {
        return LYB_Informes::plata(wc_get_price_to_display($p, ['price' => $monto]));
    }

    public static function precio($p) {
        if ($p->is_type('variable')) {
            $min = $p->get_variation_price('min', true);
            $max = $p->get_variation_price('max', true);
            return $min === '' || $min === false || $min === null ? 'Precio a consultar' : ($min === $max ? LYB_Informes::plata($min) : 'Desde ' . LYB_Informes::plata($min) . ' hasta ' . LYB_Informes::plata($max));
        }
        if ($p->get_price() === '') {
            return 'Precio a consultar';
        }
        return self::plata($p, $p->get_price()) . ($p->is_on_sale() && $p->get_regular_price() !== '' ? ' (antes ' . self::plata($p, $p->get_regular_price()) . ')' : '');
    }

    /** Respeta la opción de WooCommerce sobre mostrar o no las cantidades. */
    public static function disponibilidad($p) {
        if (!$p->is_in_stock()) {
            return 'Agotado';
        }
        if ($p->is_type('variable') && !$p->managing_stock()) {
            $hay = $no = [];
            foreach ($p->get_children() as $h) {
                $v = wc_get_product($h);
                if ($v && $v->get_status() === 'publish') {
                    $etiqueta = html_entity_decode(wp_strip_all_tags(wc_get_formatted_variation($v, true, false)), ENT_QUOTES, 'UTF-8');
                    $v->is_in_stock() ? $hay[] = $etiqueta : $no[] = $etiqueta;
                }
            }
            return $no && $hay ? 'Disponible en ' . implode(', ', $hay) . '. Agotado en ' . implode(', ', $no) : 'Disponible';
        }
        if (!$p->managing_stock()) {
            return 'Disponible';
        }
        $q = (int) $p->get_stock_quantity();
        if ($q <= 0) {
            return 'Se puede encargar';
        }
        $ver = get_option('woocommerce_stock_format', '');
        $poco = $q <= (int) wc_get_low_stock_amount($p);
        if ($ver === 'no_amount' || ($ver === 'low_amount' && !$poco)) {
            return 'Disponible';
        }
        return ($poco ? ($q === 1 ? 'Queda ' : 'Quedan ') : 'Disponible: ') . $q . ($q === 1 ? ' unidad' : ' unidades');
    }

    private static function responder_productos($productos, $comprar, $mensaje) {
        $lista = array_map(function ($p) {
            $foto = $p->get_image_id() ? wp_get_attachment_image_url($p->get_image_id(), 'thumbnail') : '';
            return ['id' => $p->get_id(), 'nombre' => LYB_Stock::nombre($p), 'precio' => self::precio($p), 'stock' => self::disponibilidad($p), 'url' => $p->get_permalink(), 'foto' => $foto ?: '', 'agregar' => LYB_Lista::opciones($p)];
        }, $productos);
        $p = $productos[0] ?? null;
        $uno = count($productos) === 1;
        $uno && LYB_Temas::es('producto:' . $p->get_id());
        if ($uno) {
            $texto = $p->is_in_stock() ? ($comprar ? 'Puedes comprarlo ahora en la tienda.' : 'Esto es lo que encontré:') : 'Ese producto está agotado por ahora.';
        } else {
            $texto = 'Encontré estas opciones:';
        }
        $b = [];
        if ($uno && !$p->is_in_stock() && LYB_Ajustes::ver('avisame')) {
            $b[] = ['tipo' => 'avisame', 'texto' => 'Avísame cuando vuelva', 'producto' => $p->get_id()];
        }
        if ($comprar || ($uno && !$p->is_in_stock())) {
            $b[] = ['tipo' => 'interesado', 'texto' => 'Que me contacten', 'sobre' => $uno ? $lista[0]['nombre'] : ''];
        }
        if ($w = self::whatsapp($uno ? "Hola, me interesa {$lista[0]['nombre']}: {$lista[0]['url']}" : "Hola, tengo una consulta: $mensaje")) {
            $b[] = ['tipo' => 'enlace', 'texto' => 'Hablar por WhatsApp', 'url' => $w];
        }
        // Si pregunta cómo es, se lee la descripción corta que escribió el negocio, sin agregar nada.
        $corta = $uno ? trim(html_entity_decode(wp_strip_all_tags($p->get_short_description()), ENT_QUOTES, 'UTF-8')) : '';
        if ($corta !== '' && preg_match('/ (?:trae|incluye|contiene|es|son|sirve|como|que tipo|material|medidas?|mide|pesa|gramos|molido|grano|descripcion|detalles?|caracteristicas?|sabor|notas) /', ' ' . LYB_Buscador::normal($mensaje) . ' ')) {
            $texto .= "\n" . mb_substr($corta, 0, 300);
        }
        return self::armar($texto, $lista, $b, $uno ? $lista[0]['id'] : 0);
    }

    /** Estado de un pedido. Exige número y correo, y no dice cuál de los dos falló, para no revelar pedidos ajenos. */
    public static function pedido($numero, $correo) {
        $numero = ltrim(mb_substr(sanitize_text_field($numero), 0, 40), '# ');
        if ($numero === '' || !is_email($correo)) {
            return new WP_Error('lyb_pedido', 'Escribe el número de pedido y el correo con que compraste.', ['status' => 400]);
        }
        if (!LYB_Limite::pasa('pedido', 10, HOUR_IN_SECONDS)) {
            return new WP_Error('lyb_limite', 'Son muchos intentos. Espera un rato o escríbenos por WhatsApp.', ['status' => 429]);
        }
        // El filtro es el de WooCommerce: lo usan los plugins que cambian la numeración.
        $p = wc_get_order(absint(apply_filters('woocommerce_shortcode_order_tracking_order_id', $numero)));
        $suyo = $p && $p->get_type() === 'shop_order' && (string) $p->get_order_number() === $numero && $p->get_billing_email() !== ''
            && !in_array($p->get_status(), ['checkout-draft', 'trash', 'auto-draft'], true) && hash_equals(strtolower($p->get_billing_email()), strtolower($correo));
        if (!$suyo) {
            return new WP_Error('lyb_pedido', 'No encontré un pedido con ese número y ese correo. Revisa el correo de confirmación.', ['status' => 404]);
        }
        $estados = ['pending' => 'Falta el pago.', 'on-hold' => 'Lo recibimos y falta confirmar el pago.', 'processing' => 'Pago recibido. El negocio lo está preparando.',
            'completed' => 'Está completado.', 'cancelled' => 'Está cancelado.', 'refunded' => 'Fue devuelto el pago.', 'failed' => 'El pago no resultó.'];
        $texto = "Pedido #$numero" . ($p->get_date_created() ? ' del ' . wp_date('d/m/Y', $p->get_date_created()->getTimestamp()) : '') . "\n"
            . ($estados[$p->get_status()] ?? 'Estado: ' . wc_get_order_status_name($p->get_status()) . '.');
        $notas = $p->get_customer_order_notes();
        if ($notas) {
            $texto .= "\nÚltimo mensaje del negocio: " . mb_substr(trim(html_entity_decode(wp_strip_all_tags($notas[0]->comment_content), ENT_QUOTES, 'UTF-8')), 0, 500);
        }
        return ['texto' => $texto];
    }

    /** Alguien quiere comprar o contratar: se guarda y se avisa al dueño al tiro. */
    public static function interesado($d) {
        global $wpdb;
        $t = function ($k, $largo) use ($d) {
            return isset($d[$k]) && is_scalar($d[$k]) ? mb_substr(trim(sanitize_textarea_field((string) $d[$k])), 0, $largo) : '';
        };
        if ($t('sitio_web', 50) !== '') {
            return ['ok' => true]; // casilla trampa que solo llenan los robots
        }
        $nombre = str_replace("\n", ' ', $t('nombre', 80));
        $contacto = str_replace("\n", ' ', $t('contacto', 120));
        $correo = is_email($contacto) ? $contacto : '';
        $fono = $correo ? '' : LYB_Ajustes::whatsapp($contacto);
        if (mb_strlen($nombre) < 2) {
            return new WP_Error('lyb_nombre', 'Escribe tu nombre.', ['status' => 400]);
        }
        if (!$correo && !$fono) {
            return new WP_Error('lyb_contacto', 'Escribe un teléfono o un correo válido.', ['status' => 400]);
        }
        if (!LYB_Limite::pasa('interesado', 5, HOUR_IN_SECONDS) || !LYB_Limite::pasa('interesados-total', 100, HOUR_IN_SECONDS, false)) {
            return new WP_Error('lyb_limite', 'Ya recibimos varias solicitudes. Espera un rato o escríbenos por WhatsApp.', ['status' => 429]);
        }
        $sobre = str_replace("\n", ' ', $t('sobre', 200));
        $mensaje = $t('mensaje', 1000);
        $pagina = esc_url_raw($t('pagina', 300), ['http', 'https']);
        $wpdb->insert(LYB_BD::tabla('interesados'), ['nombre' => $nombre, 'contacto' => $correo ?: "+$fono", 'sobre' => $sobre, 'mensaje' => $mensaje, 'pagina' => $pagina, 'creado' => time()]);
        $id = $wpdb->insert_id;
        if (!$id) {
            return new WP_Error('lyb_guardar', 'No pudimos guardar tus datos. Escríbenos por WhatsApp.', ['status' => 500]);
        }
        $titulo = 'Alguien quiere ' . ($sobre ? "saber de: $sobre" : 'comprar o contratar');
        $html = '<h2 style="margin:0 0 12px">' . esc_html($titulo) . '</h2><p>Nombre: ' . esc_html($nombre) . '<br>Contacto: ' . esc_html($correo ?: "+$fono")
            . ($mensaje ? '<br>Mensaje: ' . nl2br(esc_html($mensaje)) : '') . ($pagina ? '<br>Página: ' . esc_html($pagina) : '') . '</p>'
            . LYB_Correo::boton($correo ? "mailto:$correo" : "https://wa.me/$fono", $correo ? 'Responder por correo' : 'Responder por WhatsApp');
        // Los datos siempre quedan en el panel. El tope es solo para no gastar los correos del día si alguien molesta.
        if (LYB_Limite::pasa('interesados-correo', 20, HOUR_IN_SECONDS, false) && LYB_Limite::pasa('interesados-correo-dia', 80, DAY_IN_SECONDS, false)) {
            LYB_Avisos::dueno('interesado', "interesado-$id", $titulo, $html, "$titulo\nVer los datos: " . admin_url('admin.php?page=lyb-asistente'));
        } else {
            LYB_Avisos::dueno('interesado', 'interesado-tope-' . wp_date('Y-m-d'), 'Están llegando muchos interesados', '<p>Hoy llegaron más de lo normal. Para no llenarte el correo, los siguientes quedan solo en tu panel, en «Quién quiere comprar o contratar».</p>', 'Están llegando muchos interesados. Los siguientes quedan solo en tu panel.');
        }
        return ['ok' => true, 'texto' => 'Listo. El negocio ya recibió tus datos y te va a contactar.'];
    }

    public static function para_dueno($r, $q, $base) {
        global $wpdb;
        if ($q !== 'interesados') {
            return $r;
        }
        $filas = $wpdb->get_results('SELECT * FROM ' . LYB_BD::tabla('interesados') . ' ORDER BY id DESC LIMIT 30');
        foreach ($filas as $f) {
            $base['filas'][] = LYB_Bot_Dueno::fila($f->nombre . ' · ' . $f->contacto . ($f->sobre ? " · $f->sobre" : '') . ($f->mensaje ? " · $f->mensaje" : ''), wp_date('d/m H:i', $f->creado),
                is_email($f->contacto) ? "mailto:$f->contacto" : 'https://wa.me/' . ltrim($f->contacto, '+'));
        }
        $base['lineas'][] = $filas ? 'Los más nuevos primero.' : 'Todavía nadie dejó sus datos.';
        return $base;
    }
}
