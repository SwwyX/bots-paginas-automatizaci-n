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
        $r = self::varias($mensaje, $contexto) ?? self::una($mensaje, $contexto);
        if (($r['productos'] || strpos($r['texto'], 'No encontré') === 0) && ($aun = LYB_Buscador::aun())) {
            $r['texto'] .= $aun;
        }
        return $r;
    }

    /** Como escribe la gente en el teléfono: «asen embios», «cuanto bale». Solo palabras que no se confunden con otra. */
    const FALTAS = ['asen|hasen|acen|aces' => 'hacen', 'e[mn][bv]i(os?|an?|ar)' => 'envi$1', 'bale(n?)' => 'vale$1', 'balor' => 'valor', 'q|k|ke|qe' => 'que', 'kiero|qiero|kero|quero' => 'quiero', 'komprar|conprar|konprar' => 'comprar', 'embio' => 'envio', 'kisiera' => 'quisiera',
        'k?uanto|cuato|qanto|kuanto|cuantoo+' => 'cuanto', 'kuesta|cuezta' => 'cuesta', 'aki' => 'aqui', 'a[sc]etan|aseptan|azeptan|hacetan' => 'aceptan', 'keda(n?)' => 'queda$1', 'habren|avren|habre' => 'abren', 'sierran|zierran' => 'cierran', 'orarios?' => 'horario', 'direc+ion|direxion|direcsion' => 'direccion', 'dnd|adonde|dond' => 'donde',
        'transferensia|tranferencia|trasferencia|transferecia' => 'transferencia', 'efectibo' => 'efectivo', 'targeta|tarjetas|targetas' => 'tarjeta', 'tenes|teni|tenis' => 'tienes', 'resib(\\w+)' => 'recib$1', 'desp?achos?|despaxo' => 'despacho', 'produc{2,}tos?|prodcutos?|porductos?|produtos?|produktos?|prodctos?|pruductos?' => 'productos', 'bende(s|n)?' => 'vende$1', 'ofrese(s|n)?' => 'ofrece$1', 'xfa|xfavor|pls|plis|porfis' => 'porfa', 'wsap|whats|watsap|wathsapp|whatsap' => 'whatsapp',
        'grax|grasias|grcs|grasia' => 'gracias', 'aonde|onde' => 'donde', 'asta' => 'hasta', 'ora' => 'hora', 'ablar' => 'hablar', 'fono|telefno|telfono' => 'telefono', 'cn' => 'con', 'aer|haber si|aver' => 'a ver', 'nesesito|nececito|nesecito' => 'necesito', 'tranferir|trasferir' => 'transferir',
        'retirarlo|retirarla|retirarlos' => 'retirar', 'catalago|katalogo|catalogos' => 'catalogo', 'presio|presios|prezio' => 'precio', 'promos?|promosion(?:es)?' => 'promocion', 'cotisar' => 'cotizar', 'resivo|resibo' => 'recibo', 'serbicios?' => 'servicios', 'tarde[sz]+' => 'tardes', 'nochess+' => 'noches', 'yins?|jins?|yeans' => 'jeans'];

    /** «¿qué tienes?», «muéstrame lo que venden», «menú»: la frase entera pide ver todo, sin nombrar nada en particular. */
    private static function pide_todo($n, $contexto) {
        $saludo = '(?:(?:hola|holi|ola|oye|oiga|mire|wenas?|buenas?|buenos|dias|tardes|noches|y|ya|pero|amig[oa]|a ver|entonces|que onda) )*'; // lo que se dice antes de preguntar
        $muestra = '(?:(?:me |nos )?(?:puedes? |podrias? )?(?:muestra\w*|mostrar\w*|mandas?|mandame|dime|dame|quiero (?:ver|saber)|quisiera (?:ver|saber)|ver) )?'; // «muéstrame», «quiero ver»
        $verbo = 'tienes|tienen|tengas|tengan|hay|ofrecer(?:me|nos)?|vendes?|venden|ofreces?|ofrecen|comercializan?|disponen|manejan|puedo comprar' . ($contexto ? '' : '|tiene'); // hablando de un producto, «qué tiene» es sobre ese producto
        $contexto || $verbo .= '|tiene (?:para|pa) (?:ofrecer|mostrar|vender)(?:me|nos)?';
        $final = '(?: (?:a la venta|(?:para|pa) (?:vender|ofrecer(?:me|nos)?|mostrar(?:me|nos)?|comprar|mi)|(?:en )?(?:la |tu |su )?(?:tienda|local|pagina|negocio|empresa)|disponibles?|(?:se )?encuentran? disponibles?|por (?:aqui|aca)|aqui|aca|hoy|ahora|porfa))*'; // adornos que no cambian la pregunta
        return preg_match("/^ $saludo$muestra(?:todo )?(?:es )?(?:lo )?que (?:es lo que )?(?:(?:productos?|variedades|categorias|lineas|mas|otras?|otros?|weas?|cosas?|prendas|tipo de|clase de|articulos?) )*(?:me |nos )?(?:(?:puedes?|pueden|podrias?) )?(?:$verbo)$final $/", $n)
            || preg_match("/^ $saludo$muestra(?:(?:el|la|las|los|tu|su|tienes|tienen|hay|una?) )*(?:menu|carta|categorias?|lista(?:do)? de (?:precios|productos)) $/", $n);
    }

    /** Quita las fórmulas de cortesía («Estimados, junto con saludar, ¿sería tan amable de indicarme…?») y deja solo la pregunta. */
    private static function sin_cortesia($n) {
        $decir = '(?:indicar|informar|decir|comentar|contar|detallar|describir|precisar|especificar|corroborar|facilitar|mostrar|explicar|senalar|confirmar|aclarar|orientar|proporcionar|compartir|brindar|saber|conocer|consultar|preguntar|averiguar)(?:me|nos|les?)?'; // lo que se pide que haga
        $dijera = '(?:informar|indicar|senalar|comentar|confirmar|explicar|aclarar|detallar|facilitar|dijer|mostrar)a[ns]?'; // «le agradecería me informara»
        $pedir = 'podri\w+|puedes?|pueden|pudiera\w*|(?:seria[ns]?|es) (?:tan )?(?:amables?|gentil(?:es)?|posible|factible|viable)(?: de| que)?|ha(?:ri\w+|ce[ns]?) (?:el|un) (?:gran )?favor de|tendri\w+ interes en|solicito|requiero|agradecere|(?:le|les|te) escribo para|tendri\w+ (?:la (?:gentileza|amabilidad|bondad) de|a bien)|agradeceria(?: mucho)?(?: si| que)?|quisiera|quiero|queria|deseo|desearia|necesito|gustaria'; // cómo se pide
        $adornos = 'estimad[oa]s?|junto con saludar\w*(?: cordialmente)?|(?:reciban? )?(?:un )?(?:muy )?cordial(?:es)? saludos?|(?:un )?gusto (?:en |de )?saludar\w*|disculp\w* que (?:le |te |les |los )?moleste|saludos(?: cordiales)?|por favor|disculp[ea]\w*(?: (?:las? )?(?:molestias?|hora|demora))?|perdone?n?(?: (?:por )?(?:las? )?(?:molestias?|hora|demora))?|de antemano|desde ya|ustede?s?|senor(?:es|as?|ita)?|quedo (?:muy )?(?:atent[oa]|a la espera)(?: (?:a|de) (?:sus?|tus?) (?:comentarios?|respuestas?|contacto))?|(?:un )?(?:afectuosos?|atentos?) saludos?|(?:un )?saludos? (?:afectuosos?|atentos?|cordial)|espero que (?:se encuentren?|este[ns]?|todo (?:este|vaya|marche)|le[s]? vaya|te encuentres) (?:muy )?bien|si (?:es|fuera|fuese) (?:tan amable|posible)|(?<! un )(?<! mi )(?<! una )(?<! para )(?<! el )(?<! la )(?:amig[oa]|compadre|compa|bro|hermano|weon|weona|wn|po|poh|pu)'; // no dicen nada de la pregunta
        // «cancelar con tarjeta» es pagar; «cancelar mi hora» sigue siendo anular.
        $n = preg_replace('/(?<= )cancel(?:ar|o|a)(?= (?:con (?:tarjeta|debito|credito|cheque|transferencia|efectivo|webpay|mercado)|en (?:efectivo|cuotas|linea|la entrega)|mediante |por transferencia|al (?:recibir|retirar)))/', 'pagar', $n);
        // «gracias por su atención» es solo gracias; no pregunta por el horario de atención.
        $n = preg_replace('/(?<= )gracias por (?:(?:su|tu|la|el|toda|todo|pronta|valios[oa]) ){1,3}(?:atencion|tiempo|ayuda|respuesta|informacion|paciencia|colaboracion|disposicion|amabilidad|gentileza|comprension|apoyo)(?= )/', 'gracias', $n);
        $n = preg_replace('/(?<= )((?:de que (?:forma|manera|modo)|como) (?:(?:se|puedo|puede|podria|debo) )+)cancelar $/', '$1pagar ', $n); // «¿cómo puedo cancelar?»
        $n = preg_replace("/(?<= )(?:$adornos)(?= )/", '', $n);
        // «oiga maestro», «hola vecina»: a quién le habla. Suelto podría ser parte de un producto.
        $n = preg_replace('/(?<= )(hola|oiga|oye|mire|buenas|dias?|tardes|noches|gracias) (?:maestr[oa]|vecin[oa]|joven|caballero|jef[ea]|lind[oa]|a tod[oa]s)(?= )/', '$1', preg_replace('/ +/', ' ', $n));
        // «¿me enviaría el catálogo?», «pásame la dirección»: pide un dato, no un despacho.
        $n = preg_replace('/(?<= )(?:me |nos )?(?:podri\w+ |pued\w+ |ha(?:ce[ns]?|ri\w+) (?:el|un) favor de )?(?:envi(?:ar|en?|as?|es|aran?|aria[ns]?)|mand(?:ar?|en?|as|es)|pas(?:ar?|en?|as)|dar|da[ns]?|tiras?|entregar)(?:me|nos)? (?:a conocer )?(?=(?:(?:el|la|los|las|su|sus|tu|un|una|mas) )*(?:catalogo|lista|listado|informacion|info|direccion|ubicacion|detalles?|horarios?|precios?|menu|carta|numero|telefono) )/', '', $n);
        // «¿qué venden además de café?»: lo que ya conoce no es lo que busca.
        $n = preg_replace('/(?<= )(?:ademas|aparte) del? (?:(?:vender|el|la|los|las) )*[a-z]+(?= )/', '', $n);
        $n = ' ' . trim(preg_replace('/ +/', ' ', $n)) . ' ';
        $n = preg_replace("/(?<= )(?:(?:me|nos|les?) )?(?:$pedir) (?:(?:que )?(?:me |nos )?(?:$decir|$dijera))(?= )/", '', $n);
        return ' ' . trim(preg_replace('/ +/', ' ', $n)) . ' ';
    }

    private static function saludar() {
        return ['charla' => true] + self::armar(LYB_Ajustes::ver('bot_saludo') ?: 'Hola, ¿en qué te ayudo?', [], array_map(function ($s) { return ['tipo' => 'enviar', 'texto' => $s]; }, self::sugerencias()));
    }

    private static function arreglar($n) {
        $n = preg_replace('/(?<=[a-z])([a-vyz])\1{2,}/', '$1', $n); // «holaaa», «buenassss»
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
        // «compré el Colombia y me llegó el Etiopía» es un solo reclamo, no dos productos.
        if (preg_match('/ (?:compre|pedi|encargue|pague)(?: \w+){1,8} (?:llego|mandaron|enviaron|entregaron|vino|y se|y no) /', ' ' . LYB_Buscador::normal($mensaje) . ' ')) {
            return null;
        }
        if (count($partes) < 2 || (class_exists('WooCommerce') && LYB_Lista::leer($mensaje))) {
            return null;
        }
        $rs = $clases = $temas = [];
        $cuento = false;
        foreach ($partes as $p) {
            // «despachan a Valdivia, cuánto sale»: después de otro tema, «cuánto sale» ya no habla del producto anterior.
            $r = self::una($p, $clases && !isset($clases['producto']) ? 0 : $contexto);
            $vio = LYB_Temas::vistos();
            $clase = !empty($r['charla']) ? 'charla' : ($r['productos'] ? 'producto' : explode(':', $vio[0] ?? '')[0]);
            // «soy nueva por acá, ¿dónde están?»: lo que cuenta de sí misma no es una pregunta sin responder.
            if ($clase === 'sin-respuesta' && strpos($r['texto'], 'No tengo esa información') === 0 && !preg_match('/ (?:que|cuals?|cuales|donde|cuando|cuant\w+|como|quien|tien\w+|hay|vend\w+|hac\w+|acept\w+|pued\w+|podri\w+|se puede|son|es|necesito|quiero|busco|quisiera) /', ' ' . LYB_Buscador::normal($p) . ' ')) {
                $cuento = true;
                continue;
            }
            if (!in_array($clase, ['charla', 'producto', 'servicio', 'pago', 'horario', 'direccion', 'envio', 'boleta', 'frecuente'], true)) {
                return null;
            }
            if ($clase === 'charla') {
                continue;
            }
            $clases[$clase === 'frecuente' ? $vio[0] : $clase] = true;
            $temas = array_merge($temas, $vio);
            $rs[] = $r + ['parte' => $p];
        }
        $varios = count($clases) === 1 && count($rs) > 1 && isset($clases['producto']) && self::distintos($rs);
        if (count($clases) < 2 && !$varios && !($cuento && array_intersect_key($clases, array_flip(['horario', 'direccion', 'pago', 'envio', 'boleta'])))) {
            return null; // una sola duda se entiende mejor leyendo la frase completa
        }
        // Los productos van al final: sus fotos se muestran debajo del texto.
        usort($rs, function ($a, $b) { return count($a['productos']) <=> count($b['productos']); });
        $sale = self::armar($varios ? 'Encontré estas opciones:' : implode("\n\n", array_unique(array_column($rs, 'texto'))));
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

    /** «los filtros y la prensa»: cada parte nombra, por sí sola, un producto distinto. */
    private static function distintos($rs) {
        $vistos = [];
        foreach ($rs as $r) {
            $ids = array_column($r['productos'], 'id');
            $dichos = [];
            foreach (LYB_Buscador::buscar($r['parte']) as $i) {
                $dichos[] = $i;
            }
            if (count($ids) > 2 || !in_array($r['producto'] ?: $ids[0], $dichos, true) || array_intersect($ids, $vistos)) {
                return false;
            }
            $vistos = array_merge($vistos, $ids);
        }
        return true;
    }

    private static function una($mensaje, $contexto) {
        LYB_Temas::empezar();
        $n = self::arreglar(' ' . LYB_Buscador::normal(LYB_Buscador::con_te($mensaje)) . ' ');
        $busca = $n;
        if (trim($n) === '') {
            if (preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $mensaje)) { // solo un «👍»
                return ['charla' => true] + self::armar('Aquí estoy. Si tienes otra pregunta, escríbela.');
            }
            return self::armar('Escríbeme tu pregunta y la busco.');
        }
        if (preg_match('/ (?:suicid\w+|(?:quitar|arrancar|sacar)me la vida|(?:quiero|quisiera|voy a|pienso en|ganas de|kiero) (?:morir|matar)me|(?:quiero|quisiera|prefiero|kiero) morir(?! de)|me (?:quiero|quisiera|voy a|vo a|pienso|gustaria|dan? ganas de|quero) (?:quitar la vida|suicidar|(?:matar|morir)(?! de (?:la |el )?(?:risa|hambre|sueno|calor|frio|sed|ganas|verguenza|amor|curiosidad) ))|(?:quitarme|sacarme|kitarme) la vida|no quiero (?:seguir )?(?:viviendo|vivir)(?! en| con| de)|acabar con mi vida|mi vida no tiene sentido) /', $n)) {
            return self::armar("Lamento mucho que estés pasando por esto. Yo soy un asistente automático y no puedo acompañarte como mereces, pero hay personas que sí.\n\nSi estás en Chile, llama ahora al *4141: es gratis y atienden psicólogos las 24 horas. Si estás en peligro, llama al 131 o pídele a alguien cercano que te acompañe.");
        }
        $n = $busca = self::sin_cortesia($n);
        // «el Colombia, ¿sirve para prensa francesa?»: habla del Colombia; la prensa es para qué lo quiere.
        if (preg_match('/^(.+?) (?:sirven?|funcionan?|quedan? bien|van? bien) (?:para|pa|con|en) /', $n, $x) && class_exists('WooCommerce') && LYB_Buscador::buscar($x[1], 1)) {
            $busca = "$x[1] ";
        }
        $hola = '(?:(?:hola|holi|ola|alo|wenas?|muy|buenas?|buenos?|dias?|tardes|noches|y) )*'; // el saludo que va antes
        if (trim($n) === '' || preg_match("/^ (?:hola|buen[ao]?s?|muy) $hola(?:a )?(?:tod[oa]s?|todo el equipo|equipo|lind[oa]|caballero|jef[ea]|maestr[oa]|vecin[oa]) $/", $n) || preg_match("/^ $hola(?:(?:como|que tal) (?:esta(?:n|s|mos)?|(?:te|se) encuentran?s?|(?:(?:te|le|les) )?va|anda(?:n|s|mos)?|todo)(?: (?:hoy|todo))? )?$/", $n)) {
            return self::saludar();
        }
        if (preg_match('/^ (?:(?:muchas )?gracias (?:y )?)?(?:hasta (?:luego|pronto|manana)|nos vemos|que (?:tengan?s?|este[ns]?|pasen?s?) (?:una? )?(?:muy )?(?:bien|buen[a]?|lind[oa]|excelente|bonit[oa])(?: (?:dia|tarde|noche|semana|jornada|fin de semana))?) $/', $n) || preg_match('/^ (?:(?:hola|chao|adios|bueno|ok|nos vemos|(?:muchas )?gracias) )*(?:(?:le|les|te) deseo |que (?:te|le|les)? ?(?:vaya|este[ns]?|tengan?s?) )(?:un |una )?(?:muy )?(?:bien|buen[a]?|lind[oa]|excelente|bonit[oa])(?: (?:dia|tarde|noche|semana|jornada|fin de semana))? $/', $n)) {
            return ['charla' => true] + self::armar('Hasta luego. Si necesitas algo más, escríbeme.');
        }
        $es = function ($patron) use ($n) {
            return (bool) preg_match("/ (?:$patron)/", $n);
        };
        $comprar = $es('comprar|(?<! quien )(?<! que )compro|compra |llevar|llevo|encargar|contratar|contrato|cotiza|presupuesto|me interesa|interesad|quiero (?:un|una|uno|el|la|los|las|\d+|ese|esa|este|esta|comprar|contratar|pedir) |pedir ');
        $precio = $es('precio|valor|cuanto (?:cuesta|vale|sale|es|esta)|cuesta|vale |valen |a como');
        $stock = $es('stock|qued|disponib|agotad|hay |tienen |(?<! me )tienes |tendran|tenis ');

        if (LYB_Ajustes::ver('agenda') && $es('(?:cancelar|anular|cancelo|anulo|cambiar|cambio|mover|reagendar)(?: \w+){0,3} (?:hora|cita|reserva|turno)')) {
            LYB_Temas::es('caso');
            return self::armar('En el correo de tu hora hay un enlace para cancelarla. Si quieres otra, cancélala y agenda de nuevo.', [], array_merge([['tipo' => 'enlace', 'texto' => 'Agendar una hora', 'url' => LYB_Agenda::url()]], self::contacto($mensaje, false)));
        }
        if ($es('(?:es|son|sera|seran|eres|sos)(?: \w+)? (?:estafa|confiables?|seguro (?:comprar|pagar)|reales)|estafan |estafadores|es de confianza')) {
            LYB_Temas::es('persona');
            return self::persona('Es normal querer confirmarlo antes de comprar. Mejor habla directo con el negocio.' . (LYB_Ajustes::ver('direccion') ? ' Dirección: ' . LYB_Ajustes::ver('direccion') . '.' : ''), $mensaje);
        }
        $destino = self::destino($n);
        if ($destino && ($hay = self::escrito('envio|envia|despach|delivery|reparto|domicilio|region')) !== null) {
            LYB_Temas::es('envio');
            return $hay === '' ? self::persona("No tengo confirmado si llegan a $destino.", $mensaje)
                : (self::cubre($hay, $destino) ? self::armar((self::falta_del_envio($n, $hay) ? 'No tengo confirmado ese detalle. ' : '') . "Esto dice el negocio:\n$hay", [], self::contacto($mensaje)) : self::persona("No tengo confirmado si llegan a $destino. Esto dice el negocio:\n$hay\n", $mensaje));
        }
        $caso = $es('te equivocaste|esta mal el precio|reclamo|reclamar|devolu|devolv(?!\w* (?:el |la |mi )?(?:llamad|mensaje))|reembols|garantia|cambiar un producto|cancelar|anular|(?:presenta|tiene|trae|vino con|llego con) (?:una |un )?(?:fallas?|defecto) |defectuos|cambio de producto|(?:realizar|hacer) un cambio (?!de (?!producto|talla|color|modelo|numero))|politica de cambios?|(?:aceptan|hacen|tienen|permiten) cambios? $|(?:me )?lleg\w+ (?:todo |muy )?(?:mal[oa]? |rot[oa]|danad|quebrad|abiert|equivocad|incomplet|otr[oa] )|vino (?:mal[oa]? |rot[oa]|danad|quebrad)'
            // Lo que cuenta quien ya compró y quedó con un problema.
            . '|problemas? con (?:mi|un|una|el|la|los|unos) (?:pedido|producto|compra|articulo|envio|despacho)|(?:pedido|producto|paquete) incomplet|sin recibir|malestar|indebid|en mal(?:as|isimo|as condiciones)? estado|(?<! correo )(?<! mail )no (?:me )?(?:funciona|sirve|sirvio|prende|enciende)(?! tu| su)|(?:dis|in)conform|no (?:quede|estoy|estamos|quedamos) (?:muy |nada )?(?:conforme|satisfech|content)|insatisfech|(?:molest|indignad|decepcionad)[oa]s? (?:por|con)|no correspond|(?:distint|diferente)[oas]* (?:al?|de|del|a lo) (?:que|lo que) (?:pedi|solicite|compre|encargue|pague)|(?:me|nos) (?:llego|llegaron) (?!(?:un|una|el|la|su) (?:correo|mensaje|publicidad|catalogo|informacion|invitacion|oferta|promocion|folleto|dato|recomendacion)|su )|(?:vino|vinieron|venia) (?:con|sin|manchad|suci)|(?:talla|producto|color|modelo|articulo) (?:equivocad|incorrect)|se (?:me |le )?(?:descosi|rompi|despeg|quebr|encogi|solto|destin)|(?:producto|caja|bolsa|paquete) (?:esta|estaba) (?:vaci|abiert)|falt(?:o|aba|a|an|aron) (?:\\w+ ){1,4}(?:mi|el) (?:pedido|compra)|me devuelven|rechaz|se me cobr|(?:mal[oa]|pesim[oa]|horrible)(?: la| el| su)? (?:atencion|servicio|experiencia)|(?:lo|la|los|las) (?:puedo|podria) (?:cambiar|devolver)|venia[n]? (?:mal|rot|abiert|vaci|danad|quebrad|equivocad)|no (?:es|era) (?:el|la|lo) que (?:pedi|compre|encargue|solicite)|(?:compre|pedi|encargue) (?:\\w+ ){1,5}(?:y|pero) (?:(?:me )?(?:llego|vino|salio|mandaron|enviaron)|se |no )|nadie (?:me |nos )?(?:responde|contesta|atiende)|siguen cobrando|(?:pague|cobraron|cobro)(?: \\w+){0,2} (?:dos|2) veces|(?:producto|articulo|cafe|que compre) esta (?:mal[oa] |rot|fallad|podrid)|(?:mandaron|enviaron|entregaron|trajeron) (?:otr[oa]s?|mal|equivocad)|devuelva[ns]? (?:la|mi|el)|(?:plata|dinero) de vuelta|vencid[oa]|efectiv[oa] (?:un|el|la|mi) (?:cambio|garantia|devoluc)|me (?:vendieron|cobraron|estafaron|robaron|enganaron)|(?:compre|recibi)(?: \\w+){0,2} (?:salio|vino|esta|llego|no) (?:mal|rot|vacio|abiert)|cambiar(?:lo|la) (?:por|de)|cambiar (?:(?:el|la|un|una|mi|este|ese|esta) )?(?:producto|articulo|regalo|compra|talla|prenda)|(?:me )?(?:dejaron|quedo|quede) (?:mal |pesimo|horrible|(?:con )?la misma)|misma falla|(?:modificar|corregir|cambiar) (?:(?:la|el|mi|un) )*(?:direccion (?:de|del) (?:mi |el )?)?pedido|no (?:me )?(?:funciona|deja|resulta|pasa) (?:el pago|pagar|la tarjeta)');
        // «nunca me llegó», «pagué y no he recibido nada»: es por su pedido.
        $espera = $es('(?:no|nunca)(?: (?:aun|todavia|me|nos|ha|han|he|hemos|lo|la)){1,4} (?:llega|llegan|llego|llegado|recib\w+)(?! (?:a|hasta|el correo|respuesta) )|no recib[io]|(?:pedido|paquete|compra|envio|despacho) (?:\w+ ){0,2}(?:no|nunca) (?:me )?(?:llega|llego|ha llegado)|esperando (?:mi|el) (?:pedido|paquete|compra)|(?:pague|transferi|deposite|compre|encargue|hice (?:una|la|mi|un) (?:compra|transferencia|pedido))(?: \w+){0,6} (?:y|pero) (?:(?:aun|todavia|sigo sin) )?(?:nada|no |nadie|sin )');
        // «¿los productos tienen garantía?»: si el negocio escribió cómo funciona, se muestra eso.
        if ($caso && !$espera && preg_match('/ (?:(garantia)|(devoluci|devolver)|(cambi(?:os?|ar\w*) ))/', $n, $x) && $es('que |cual|como|tiene|dan |hay |ofrec|acept|cuent|hace|se puede|puedo|podria|plazo') && !$es('lleg|vino|roto|mal|falla|defect|reclam|compre|mi ') && !self::frecuente($n)
            && ($escrito = self::escrito(count($x) === 2 ? 'garantia' : (count($x) === 3 ? 'devol|cambio' : 'cambio|devol')))) {
            LYB_Temas::es('frecuente:' . trim(end($x)));
            return self::armar(count($x) === 2 && !$es('plazo|cuanto') ? $escrito : "Esto dice el negocio:\n$escrito", [], self::contacto($mensaje));
        }
        $papel = $es('factura|boleta'); // «factura por mi compra» pregunta por la factura
        if (!$caso && !$papel && class_exists('WooCommerce') && ($espera || $es('mi pedido|mi compra|mi orden|pedido (?:n |nro |numero )?\d{2,}(?= $| correo | mail | a nombre )|(?:numero de )?seguimiento|estado (?:de|del) (?:mi |un |el )?(?:pedido|compra|orden)|(?:donde (?:esta|viene|va)|cuando llega) (?:el|mi) (?:pedido|paquete|compra)|mi paquete')) && !($f = self::frecuente($n))) {
            LYB_Temas::es('pedido');
            return self::armar('Para verlo necesito el número de pedido y el correo que usaste al comprar.', [], array_merge([['tipo' => 'pedido', 'texto' => 'Ver mi pedido']], self::contacto($mensaje, false)));
        }
        if (($caso || $espera || (!$papel && $es('mi pedido|mi compra|mi orden|seguimiento'))) && !($f = $f ?? self::frecuente($n))) {
            LYB_Temas::es('caso');
            return self::persona('Eso lo ve directamente el equipo, porque depende de tu caso.', $mensaje);
        }
        if ($f = $f ?? self::frecuente($n)) {
            LYB_Temas::es('frecuente:' . $f['pregunta']);
            return self::armar(self::con_cuidado($f['respuesta'], $f['pregunta'], $mensaje), [], self::contacto($mensaje));
        }
        $extra = apply_filters('lyb_respuesta_cliente', null, $n, $mensaje);
        if ($extra !== null) {
            return $extra;
        }
        if ($es('sin (?:pedir |reservar |tener |sacar )?(?:hora|cita|reserva|turno|agendar)') && ($f = self::escrito('sin (?:hora|cita|reserva|turno|agendar)|(?:orden|por) (?:de )?llegada'))) {
            LYB_Temas::es('horario');
            return self::armar($f, [], self::contacto($mensaje));
        }
        // Busca trabajo o viene a vender lo suyo: no es un cliente comprando.
        if ($es('curriculum|curriculo|(?:estan |andan )(?:contratando|buscando (?:gente|personal))|busco (?:pega|trabajo|empleo)|(?:les?|te) (?:ofrezco|ofrecemos|vendo)|(?:ofrecer(?:les?)?|ofrezco) mis? (?:servicios?|productos?)')) {
            LYB_Temas::es('sin-respuesta');
            return self::persona('Eso lo ve directamente el equipo.', $mensaje);
        }
        if (!$es('mandar a alguien|(?:ir|pasar) alguien') && $es('whatsapp|wsp|wasap|(?<! por )(?<! para una )(?<! para 1 )(?<! cada )(?:una |alguna )?persona |humano|ejecutiv|vendedor|alguien|telefono|llamar|llamen|contacto|contacten|contactar|(?:hablar|conversar) con |comuni(?:car|quen)\w* con|asesor(?:es|as?)? |encargad[oa] |representante|con quien (?:puedo |podria |tengo que )?(?:hablar|comunicarme|conversar)|(?:correo electronico|e ?mail) |(?:tienen|tienes|su|algun|un|a que|cual es el) (?:correo|mail) (?:de contacto |para |les |puedo |$)|(?:llamen|escriban|llame)me|(?:^|cual es|a que|algun|tienen|su) (?:el |su |tu |un |algun )*numero (?:$|puedo|de contacto|para)|que me (?:llamen|atiendan?|escriban)|(?:responder|contestar|escrib\w+) (?:\w+ )?(?:por|al) (?:correo|mail)|devolv\w* (?:el |la |mi )?llamad|^ (?:el|su|tu|un) numero $') || preg_match('/^ (?:(?:el|su|tu|un) )?numero $/', $n)) {
            LYB_Temas::es('persona');
            return self::persona('Claro, te comunico con una persona.', $mensaje);
        }

        $tienda = class_exists('WooCommerce');
        if ($es('hipertens|presion alta|(?:para|de) la presion|alergi|celiac|gluten|embaraz|diabet|intoleran|contraindic')) {
            LYB_Temas::es('sin-respuesta');
            return self::persona('Eso es importante y no puedo confirmarlo yo. Consúltalo con el negocio antes de comprar.', $mensaje);
        }
        if ($es('(?:al |por |x )(?:por |x )?mayor |por docenas? |revend|mayorista|grandes cantidades|precio si (?:compro|llevo)|hacen (?:buen )?precio |cuanto (?:\w+ ){0,3}si (?:llevo|compro|son|pido) \d{2,} |gran cantidad|precios? especial\w* (?:para|por)|precios? (?:para|a) (?:empresas|negocios|cafeterias|restaurant\w*|locales|distribuidor\w*|revende\w+)|(?:descuento|precio|rebaja) (?:por|para) (?:cantidad|volumen|empresa)')) {
            LYB_Temas::es('mayor');
            return self::persona('Las compras por mayor o por cantidad las ve directamente el equipo.', $mensaje);
        }
        if ($es('rebaja(?:me|rme|s )|(?:me )?(?:hace[ns]?|hacei|harian?|tienes?|tienen|ten[ei]s?|dan) (?:un |una |algun |alguna )?(?:descuento|rebaja|precio especial)|(?:me )?lo (?:deja|dejai|dejas|dejan|das|dai|dan) (?:en|a|por) |descuento (?:por|pa|para|si) ') && !$es('que descuentos|descuentos? (?:vigente|actual|disponible)')) {
            LYB_Temas::es('mayor');
            return self::persona('No puedo prometerte un descuento: eso lo ve directamente el equipo.', $mensaje);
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
        if ($tienda && LYB_Lista::activa() && ($x = LYB_Lista::mover($n, $mensaje))) {
            LYB_Temas::es('comprar');
            return $x + self::armar('Puedes cambiar tu lista con los botones + y −.');
        }
        if ($tienda && !$es('envi|despach|cuotas') && ($r = self::hasta($mensaje))) {
            return $r;
        }
        $a_casa = $es('(?:tra[ei]|llev[ae]|dej[ae]|mand[ae]|envi[aeo]|despach[aeo]|entreg[ae]|lleg[ae])\w* (?:a|hasta|en) (?:la |mi |tu )?(?:casa|domicilio)|a domicilio');
        // «¿atienden a domicilio?» pregunta si van ellos, no si despachan.
        if ($es('(?:atienden|van|vienen|trabajan|hacen el servicio|hacen (?:visitas|atencion)) (?:a|en) (?:(?:mi|la) )?(?:domicilio|casa)') && !($f = self::escrito('(?:atienden|van|servicio|visitas?|atencion) a domicilio'))) {
            LYB_Temas::es('sin-respuesta');
            return self::persona('No tengo confirmado si atienden a domicilio.', $mensaje);
        }
        // «cuánto se demora en llegar»: es el plazo del envío, no cómo llegar al local.
        $plazo = $tienda && $es('(?:tarda|demora)\w* (?:en llegar|la entrega|el (?:envio|despacho|pedido))|(?:en )?cuantos? (?:tiempo|dias?) (?:me |nos |se )?(?:llega|tarda|demora|recib)|cuanto (?:tiempo )?(?:se )?(?:tarda|demora)\w* (?:$|en (?:llegar|enviar|despachar))|(?:cuando|que dia) (?:(?:me|nos|lo|la) )*(?:llega|llegan|llegaria[n]?|recibo|recibiria) ');
        $del_hilo = $tienda && $contexto ? self::visible($contexto) : null;
        // «qué hay que hacer para comprar» pregunta por los pasos: no se busca «hacer» entre los productos.
        $pasos = $es('(?:hay que|tengo que|tendria que|debo) hacer (?:para|pa) (?:comprar|pedir|encargar|adquirir)|como (?:(?:puedo|podria|se|puede|hago|debo|para|pa|hacer|hace|procedo|realizar|realizo|efectuar|efectuo|la|mi) )+(?:compra|un pedido|una compra|pedir |encargar )|(?:pasos|procedimiento|proceso)(?: \w+){0,3} (?:compra|pedido)|de que (?:forma|manera|modo) (?:(?:puedo|podria|se|puede) )+(?:comprar|adquirir|obtener|pedir)|se puede comprar (?:en linea|online|por)|comprar (?:en linea|online|por (?:aqui|aca|internet|la (?:pagina|web)))');
        // «¿y el de 250?» después de hablar del blend: es ese mismo producto, en otro tamaño.
        $ids = $del_hilo && self::variacion($del_hilo, $mensaje) && !LYB_Buscador::ajenas($contexto, $n) ? [$contexto] : ($tienda && !$a_casa && !$destino && !($pasos && !LYB_Buscador::buscar($busca, 1)) ? LYB_Buscador::buscar($busca, 5, true) : []);
        // «¿dónde se encuentra la cafetería?» pregunta por el local, aunque arreglen cafeteras.
        $su_local = $es('donde (?:esta|queda|es|se (?:ubica|encuentra)) (?:el|la|su|tu) (?:local|tienda|negocio|oficina|consulta|clinica|peluqueria|cafeteria|restaurant)|donde (?:(?:me|lo|la|los|las|se) )?(?:puedo|podria|puede) (?:probar|ver|visitar|retirar)');
        // «¿es de comercio justo?», «¿son veganos?»: si ningún producto lo dice, mostrar productos sonaría a que sí.
        if ($tienda && preg_match('/ (vegan[oa]s?|vegetarian[oa]s?|comercio justo|cafeina|calorias|kosher|halal|certificad[oa]s?|certificacion|importad[oa]s?|reciclables?|sustentables?|biodegradables?|testead[oa]s?|vencimiento|registro sanitario) /', $n, $x) && !LYB_Buscador::buscar($x[1])) {
            LYB_Temas::es('sin-respuesta');
            return self::persona('No tengo esa información confirmada y prefiero no inventarte.', $mensaje);
        }
        $servicios = $su_local ? [] : self::servicios($busca);
        $ids = $su_local ? [] : $ids;
        // «¿arreglan ropa?» pregunta por un trabajo que hacen, no por lo que venden.
        if (!$servicios && $es('(?:arreglan|reparan|lavan|limpian|instalan|confeccionan|estampan|bordan|fabrican|restauran) ')) {
            LYB_Temas::es('sin-respuesta');
            return self::persona('No tengo confirmado si hacen eso.', $mensaje);
        }
        // «¿cuál es el café más barato?»: se ordenan por precio los que nombró.
        if ($ids && !$servicios && $es('mas (?:barat|economic|car[oa]s? )|(?:menor|mayor) (?:precio|valor)')) {
            return self::destacados($es('mas car|mayor') ? 'caro' : 'barato', $mensaje);
        }
        // «necesito hacer una consulta»: todavía no dice cuál. Si el negocio ofrece un servicio llamado así, manda el servicio.
        if (!$servicios && preg_match('/ (?:ayud|consult|pregunt|dudas?|orient|inquietud)/', $n) && preg_match("/^ $hola(?:(?:me|nos|les?|te|pued\\w+|podri\\w+|necesito|quisiera|quiero|tengo|hacer\\w*|realizar|formular|plantear|unas?|la|mi|su|algunas?|con|en|algo|ayud\\w+|colaborar|consultas?|preguntas?|dudas?|orientacion|orient\w+|que|inquietud(?:es)?) )+$/", $n)) {
            return self::saludar();
        }
        $enteros = array_values(array_filter($servicios, function ($s) use ($busca) {
            $claves = LYB_Buscador::palabras($s['nombre']);
            return count($claves) > 1 && !array_udiff($claves, LYB_Buscador::palabras($busca), function ($a, $b) { return LYB_Buscador::parecidas($a, $b) ? 0 : strcmp($a, $b); });
        }));
        if ($enteros || ($servicios && (!$ids || ($servicios = self::por_accion($servicios, $busca, $ids))))) {
            $servicios = $enteros ?: $servicios;
            $r = self::responder_servicios($servicios, $mensaje);
            if (!$enteros && ($no = self::otro_servicio($servicios, $n))) {
                $r['texto'] = "No tengo confirmado si hacen «{$no}». Esto es lo más parecido:\n$r[texto]";
            }
            return $r;
        }
        if (!$ids) {
            if ($es('pago|pagar|se paga |abonar|cheques? |tarjeta(?! de (?:regalo|presentacion|visita|cumple|memoria|video|navidad))|transferencia|transferir|transfiero|deposit|redcompra|maquinita|a que cuenta|cuenta (?:bancaria|corriente|rut)|efectivo|cuotas|webpay|medios de pago|debito|credito|mercado ?pago|khipu|paypal') && $tienda) {
                LYB_Temas::es('pago');
                $m = array_filter(array_map(function ($g) { return trim(wp_strip_all_tags($g->get_title())); }, WC()->payment_gateways()->get_available_payment_gateways()));
                return $m ? self::armar('Puedes pagar con: ' . implode(', ', $m) . '.' . ($es('cuotas') ? ' No tengo confirmado si hay cuotas.' : '') . ($es('(?:a que|numero de|que|la) cuenta|datos ') ? ' No tengo aquí los datos de la cuenta.' : ''), [], self::contacto($mensaje))
                    : self::persona('No tengo confirmados los medios de pago.', $mensaje);
            }
            // «atienden niños» no pregunta por el horario; «atienden los sábados», sí.
            $cuando = '(?:(?:este|esta|estos|los|las|el|la|en|de|por|solo|tambien) )*(?:hoy|manana|ahora|lunes|martes|miercoles|jueves|viernes|sabados?|domingos?|dias?|fin(?:es)?|feriados?|festivos?|navidad|ano nuevo|fiestas|semana|tarde|noche|publico|\\d{1,2} de|a esta hora)';
            $todo = $tienda && self::pide_todo($n, $contexto);
            $despacho = $es('(?:horarios?|hora|dias?)(?: \w+){0,2} (?:despach|entreg|repart|envian)'); // «¿en qué horario despachan?»
            foreach ($plazo || $a_casa || $todo || $despacho ? [] : ['horario' => "horario|(?:a|hasta|desde|de) que hora|que dias (?!abren)|hora abren|hora cierran|(?:abren|cierran|abrir|abriran|cerraran) (?:$cuando |$|a |hasta |desde |tipo |tarde|temprano|(?:el|la|su) (?:local|tienda|taller|negocio|salon))|(?:que dias?|cuando|si) (?:abren|cierran) $|abiert|cerrad|atienden (?:$cuando |$)|atendiendo (?:$cuando |$)|trabajan(?:do)? $cuando |atender (?:a )?publico|de corrido |horas? de funcionamiento|atencion", 'direccion' => 'direccion|senas de|de donde son|donde (?:estan|queda|se (?:ubica|encuentra)|es(?:ta|ta?n)? (?:ubicad|emplazad|(?:el|la|su|tu) (?:local|tienda|taller|salon|negocio|oficina|consulta|clinica|peluqueria|cafeteria|restaurant)))|donde (?:(?:me|los|las|se) )?(?:puedo |podria |puede )?(?:encontrar|encuentro|visitar|probar|ver|retirar|ir )|donde es $|domicilio comercial|google maps|waze |ubicacion|ubicad|emplazad|(?:tienen|tienes|poseen|cuentan con|hay|es|con) (?:(?:un|una|algun) )?local |local fisico|^ (?:su |el )?local $|(?:quedan?|estan) (?:cerca|lejos|en (?!stock|bodega|talla|color|oferta|promocion))|(?:ir a|pasar a|paso a) (?:la |su |el )(?:tienda|local)|(?:tienda|local|atencion) presencial|atienden (?:\w+ ){0,2}presencial|presencialmente|(?:visitar|conocer) (?:la |su |el )?(?:tienda|local)|tienen (?:una )?tienda (?:$|o |para |pa |donde |a la que )|(?:alguna|una) tienda (?:a la que|donde) |como (?:\w+ )?llegar|llegar (?:a|al|hasta) |como llego|(?:los|las) encuentro|en que (?:comuna|ciudad|parte|calle|sector|zona)|tienda fisica|sucursal'] as $k => $patron) {
                if ($es($patron)) {
                    LYB_Temas::es($k);
                    $v = LYB_Ajustes::ver($k);
                    $dia = $k === 'horario' && $v ? self::dia_que_falta($n, $v) : '';
                    return $v ? self::armar(($dia ? "No tengo confirmado si abren $dia. " : '') . ($k === 'horario' ? 'Horario: ' : 'Dirección: ') . $v, [], self::contacto($mensaje))
                        : self::persona($k === 'horario' ? 'No tengo confirmado el horario.' : 'No tengo confirmada la dirección.', $mensaje);
                }
            }
            if ($a_casa || $plazo || $es('envio|envia|despach|delivery|reparto|starken|chilexpress|correos de chile|blue ?express|courier|mandan|manden|mandar(?:lo|la|me)|(?:lo|la|los|las) (?:puede[ns]? |podrian? )?mandar |me (?:pueden|puedes|podrian?) mandar $|hacer(?:me|nos)? llegar (?:el |la |mi |los )?(?:pedido|producto|compra)|llega (?:hoy|manana|antes) |entregan (?:en|a|el|los|hoy|manana) |retir|(?:ir a|paso a|pasar a) buscar|entregas? |plazos? |llegan (?:a|hasta|pa|para) ')) {
                LYB_Temas::es('envio');
                if (($f = self::escrito($es('retir|buscar') ? 'retir|buscar' : 'envio|envia|despach|delivery|reparto|domicilio'))) {
                    return self::armar((self::falta_del_envio($n, $f) ? 'No tengo confirmado ese detalle. ' : '') . "Esto dice el negocio:\n$f", [], self::contacto($mensaje));
                }
                return self::persona('No tengo confirmados los detalles de envío o retiro.', $mensaje);
            }
            if ($es('boleta|factura|comprobante|documento tributario')) {
                LYB_Temas::es('boleta');
                if ($f = self::escrito('boleta|factura')) {
                    return self::armar(self::con_cuidado($f, '', $mensaje), [], self::contacto($mensaje));
                }
                return self::persona('No tengo confirmado cómo es la boleta o factura.', $mensaje);
            }
            if ($es('instagram|facebook|tiktok|redes sociales')) {
                LYB_Temas::es('sin-respuesta');
                return self::persona('No tengo confirmadas sus redes sociales.', $mensaje);
            }
            if ($tienda && ($pasos || $es('como (?:compro|adquiero|se compra|comprar|pido|encargo)|(?:hacer|hago|hacerles) (?:un pedido|una compra)'))) {
                LYB_Temas::es('comprar');
                return self::armar('Entra al producto, agrégalo al carro y paga ahí mismo.' . (LYB_Lista::activa() ? ' O dime qué quieres y cuántos, por ejemplo «2 de uno y 1 de otro», y armamos el pedido por WhatsApp.' : ''), [],
                    array_merge([['tipo' => 'enlace', 'texto' => 'Ver toda la tienda', 'url' => wc_get_page_permalink('shop')]], self::contacto($mensaje)));
            }
            if ($tienda && ($todo || $es('oferta de productos|en que se especializan|a que se dedican'))) {
                LYB_Temas::es('catalogo');
                return self::catalogo();
            }
            if ($tienda && ($como = $es('ofertas?|rebaja|promocion|liquidacion|descuent(?:o|ito)s?(?: (?:actual\w*|vigentes?|disponibles?|hoy))* $') ? 'oferta' : ($es('mas (?:barat|economic)') ? 'barato' : ($es('mas car') ? 'caro' : ($es('mas vendid|mas popular|recomiend') ? 'vendido' : ''))))) {
                return self::destacados($como, $mensaje);
            }
            // «¿tienen servicio de grúa?»: nombró uno que el negocio no escribió.
            if (preg_match('/ servicios? de (?!ustedes|atencion|calidad|post|la |el |los )([a-z]{4,})/', $n, $x)) {
                LYB_Temas::es('sin-respuesta');
                return self::persona("No tengo confirmado si hacen «{$x[1]}».", $mensaje);
            }
            if ($es('servicio|que (?:mas |otras cosas )?hacen $|agend|reserv|(?:una|un|pedir|tomar|tienen|agendar) (?:cita|turno) |disponibilidad (?:para|pa) (?:hoy|manana|el |la |esta )|coordinar una |solicitar una |(?:una|pedir|tomar|tienes|tienen|hay|quedan?) horas? ') && LYB_Ajustes::servicios()) {
                return self::responder_servicios(LYB_Ajustes::servicios(), $mensaje);
            }
            if (!$tienda && LYB_Ajustes::servicios() && self::pide_todo($n, 0)) { // sin tienda, lo que el negocio ofrece son sus servicios
                return self::responder_servicios(LYB_Ajustes::servicios(), $mensaje);
            }
            if ($tienda && !$es('(?:productos|articulos) (?:(?:para|pa) (?!vender|ofrecer|comprar|regal|mi |la |el )|son|vienen|estan|contienen|llevan|duran)') && ($es('que (?:venden|tienen|productos|hay|ofrecen)|productos|catalogo|tienda '))) {
                LYB_Temas::es('catalogo');
                return self::catalogo();
            }
            $p = $contexto && $tienda ? self::visible($contexto) : null;
            if ($p && !LYB_Buscador::ajenas($contexto, $n) && ($precio || $stock || $comprar || $es('cuanto|ese|esa|lo |la '))) {
                $ids = [$contexto];
            }
        }
        $productos = array_values(array_filter(array_map([__CLASS__, 'visible'], $ids)));
        if ($productos) {
            return self::con_mas(self::responder_productos(array_slice($productos, 0, 4), $comprar, $mensaje), count($productos) > 4);
        }
        if ($es('registrar(?:me|se)|crear (?:una )?cuenta|(?:minimo|minima) de compra|(?:compra|monto|pedido) minim')) { // pide una condición, no quiere comprar todavía
            LYB_Temas::es('sin-respuesta');
            return self::persona('No tengo confirmado ese detalle.', $mensaje);
        }
        if (preg_match('/^ (?:ya |ok |si )*vale(?: (?:ok|ya|bueno|gracias))* $/', $n)) { // «vale» solo es «de acuerdo», no un precio
            return ['charla' => true] + self::armar('Aquí estoy. Si tienes otra pregunta, escríbela.');
        }
        $dichas = array_diff(LYB_Buscador::palabras($n), ['oli', 'ola', 'wena', 'buena', 'buen', 'bena', 'ben', 'alo']);
        if ($tienda && !$dichas && ($precio || $es('cuanto'))) {
            return ['charla' => true] + self::armar('¿De qué producto? Escríbeme su nombre y te digo el precio.', [], [['tipo' => 'enviar', 'texto' => '¿Qué productos tienen?']]);
        }
        if ($comprar) {
            LYB_Temas::es('comprar');
            return self::armar('Qué bueno. Déjame tus datos y el negocio te contacta para verlo contigo.', [], array_merge([['tipo' => 'interesado', 'texto' => 'Que me contacten']], self::contacto($mensaje, false)));
        }
        if ($es('gracias|agradezco|agradecid|muy gentil|se agradece|se pasaron |muy amable|vale gracias|perfecto|listo |chao|adios')) {
            return ['charla' => true] + self::armar('De nada. Si necesitas algo más, escríbeme.');
        }
        if (preg_match("/^ $hola(?:(?:ya|ok|bueno) )*(?:(?:ok)+|oka+y?|ya|dale|bueno|bien|genial|super|no|si|sii+|(?:ja|je|ji)+j?|xd|nada|entiendo|claro|que tal|(?:un )?placer|un gusto|bendiciones|que descansen?|soy yo(?: (?:de nuevo|otra vez))?|(?:esta[ns]?|sigue[ns]?) ahi|(?:lo|la) (?:reviso|veo|pienso|converso)|(?:no )?eso no mas|igualmente|quedo atent[oa]|aqui|de acuerdo|oki+s?|okey|bacan|filete|excelente|entendido|comprendo|(?:(?:no|bueno|ya) )?(?:eso|es) (?:es|era|seria)? ?todo|(?:nada|eso) (?:mas|nomas)|todo bien|me escuchas?|que amables?|vuelvo (?:mas (?:rato|tarde)|luego|despues)|m+|a+h+(?: ya| ok)?|(?:estoy |muy )?bien(?: gracias)? y (?:tu|usted)|estoy bien|ahi (?:veo|vemos|te aviso)|(?:lo|la) (?:voy a|vamos a) pensar(?:lo)?|(?:despues|luego|mas tarde) (?:te|les?) (?:escribo|hablo|aviso)|(?:te|les?) aviso|feli(?:z|ces) (?:ano|navidad|fiestas|dia)(?: nuevo)?)(?: (?:ok|ya|dale|bueno|gracias|po|pu|(?:a|para) tod[oa]s))* $/", $n)) {
            return ['charla' => true] + self::armar('Aquí estoy. Si tienes otra pregunta, escríbela.');
        }
        if ($es('hola|ayuda $|ola |wena|buenas|buenos dias|buen dia|alo |holi') && !array_diff($dichas, ['ayuda', 'aiuda'])) {
            return self::saludar();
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
        $hora = '/ (?:(?:a|hasta|desde) que hora|horario) /'; // «¿hasta qué hora atienden?» no es «¿atienden sin hora?»
        $pide_hora = preg_match($hora, " $mensaje ");
        foreach (LYB_Ajustes::preguntas_frecuentes() as $f) {
            if ($pide_hora && !preg_match('/ (?:que hora|horario|abren|cierran) /', ' ' . LYB_Buscador::normal($f['pregunta']) . ' ')) {
                continue;
            }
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

    /** «cortarme el pelo», «que revisen los frenos»: el verbo y el nombre del servicio dicen lo mismo. */
    private static function raiz($p) {
        return preg_match('/^([a-z]{3,}?)(?:[aei]r(?:me|te|se|nos|l[aeo]s?)?|(?:a|ie)ran?)$/', $p, $x) ? $x[1] : '';
    }

    private static function nombra($clave, $dicha) {
        $r = self::raiz($dicha);
        // Las palabras llegan escritas como suenan: «limpieza» es «limpiesa» y «alineación», «alineasion».
        return LYB_Buscador::parecidas($clave, $dicha) || ($r !== '' && $r === preg_replace('/(?:asion|ion|ado|ada|ido|ida|ura|esa|aje|o|a|e)$/', '', $clave)) || LYB_Buscador::sinonimas($clave, $dicha);
    }

    /** Nombró la acción del servicio («corte de pelo») y ningún producto la tiene: habla del servicio, no de la cera para el pelo. */
    private static function por_accion($servicios, $mensaje, $ids) {
        return array_values(array_filter($servicios, function ($s) use ($mensaje, $ids) {
            $accion = LYB_Buscador::palabras($s['nombre'])[0] ?? '';
            foreach (LYB_Buscador::palabras($mensaje) as $d) {
                if ($accion !== '' && self::nombra($accion, $d) && !array_filter($ids, function ($i) use ($d) { return !LYB_Buscador::ajenas($i, $d); })) {
                    return true;
                }
            }
            return false;
        }));
    }

    /** «cambio de embrague» cuando solo hay cambio de aceite. @return string lo que pidió, o vacío si es lo mismo */
    private static function otro_servicio($servicios, $n) {
        $vacias = 'pelo|cabello|dama|damas|varon|varones|hombres?|mujer(?:es)?|ninos?|ninas?|autos?|vehiculos?|casas?|hoy|manana|ustedes';
        foreach ($servicios as $s) {
            $claves = LYB_Buscador::palabras($s['nombre']);
            if (count($claves) < 2 || !preg_match('/ ([a-z]{4,}) (?:de |del |a |al )?(?:(?:la|el|los|las|mi|su|un|una) )?([a-z]{4,}) /', self::desde_accion($claves[0], $n), $x) || preg_match("/^(?:$vacias)$/", $x[2]) || !LYB_Buscador::palabras($x[2])) {
                return '';
            }
            foreach ($claves as $i => $c) {
                foreach (LYB_Buscador::palabras($n) as $d) {
                    if ($i && self::nombra($c, $d)) {
                        return '';
                    }
                }
            }
        }
        return "$x[1] $x[2]" === '' ? '' : trim(preg_replace('/ +/', ' ', $x[0]));
    }

    private static function desde_accion($accion, $n) {
        $todas = explode(' ', trim($n));
        foreach ($todas as $i => $p) {
            $w = LYB_Buscador::palabras($p)[0] ?? '';
            if ($w !== '' && LYB_Buscador::parecidas($accion, $w)) {
                return ' ' . implode(' ', array_slice($todas, $i, 4)) . ' ';
            }
        }
        return '';
    }

    /** ¿Preguntan por el precio, el plazo, otro país o una empresa que el negocio no nombró al hablar de sus envíos? */
    private static function falta_del_envio($n, $escrito) {
        $e = ' ' . LYB_Buscador::normal($escrito) . ' ';
        foreach (['cuanto (?:cuesta|vale|sale|cobra|es |me sale|seria)|costo|valor|precio|gratis|gratuit|tarifa|incluid|cobran' => '/ (?:gratis|gratuit\w+|cost\w+|\d+ (?:mil|pesos|\d{3})|valor|precio|por pagar|segun|desde) /',
            'cuando|mismo dia|que dias|que horario|cuanto (?:tiempo|se demora|demora|tarda)|cuantos dias|plazo|tarda|demora|tiempo' => '/ (?:dias?|horas?|semanas?|manana|mismo dia) /', 'internacional|extranjero|fuera de(?:l)? (?:chile|pais)|otros? pais' => '/ (?:internacional\w*|extranjero|mundo|paises) /',
            'fin(?:es)? de semana|sabado|domingo|feriado' => '/ (?:fin(?:es)? de semana|sabados?|domingos?|todos los dias) /'] as $pide => $dice) {
            if (preg_match("/ (?:$pide)/", $n) && !preg_match($dice, $e)) {
                return true;
            }
        }
        return preg_match('/ (starken|chilexpress|correos de chile|blue ?express|dhl|fedex) /', $n, $x) && strpos($e, " $x[1] ") === false;
    }

    private static function servicios($mensaje) {
        $dichas = LYB_Buscador::palabras($mensaje);
        return array_values(array_filter(LYB_Ajustes::servicios(), function ($s) use ($dichas) {
            foreach ($claves = LYB_Buscador::palabras($s['nombre']) as $c) {
                foreach ($dichas as $d) {
                    // En una tienda de café, «café» no basta para hablar de la cata de café.
                    if (self::nombra($c, $d) && (count($claves) === 1 || !class_exists('WooCommerce') || !LYB_Buscador::comun($c))) {
                        return true;
                    }
                }
            }
            return false;
        }));
    }

    /**
     * «necesito factura» y el negocio solo escribió sobre boletas: su «Sí» no responde eso.
     * Si preguntan por algo que él no nombró, se dice, y se muestra lo que sí escribió.
     */
    private static function con_cuidado($respuesta, $pregunta, $mensaje) {
        $suyas = LYB_Buscador::palabras("$pregunta $respuesta");
        $relleno = LYB_Buscador::palabras('ustedes hacen hacer haceis tienen tienes hay dan dar das entregan entrega emiten aceptan acepta venden ofrecen ofrece trabajan realizan cuentan existe existen puedo puedes pueden podria podrian necesito quiero quisiera gustaria saber consulta consultar pregunta preguntar duda favor porfa porfavor hola buenas buenos dias tardes noches gracias oye amigo amiga algun alguna compra compras comprar compro producto productos pedido pedidos cosas tienda local pagina web negocio ahora hoy siempre tambien solo como donde cuando cuanto cual que son esta estan sera sirve funciona pasa caso mas entonces igual bien ok tipo opcion opciones posible seguro cobran cuesta vale sale precio valor costo plata pagar informacion info datos detalle detalles');
        $faltan = array_filter(LYB_Buscador::palabras($mensaje), function ($w) use ($suyas, $relleno) {
            if (strlen($w) < 3 && !ctype_digit($w)) {
                return false;
            }
            foreach (array_merge($suyas, $relleno) as $s) {
                if ($w === $s || (!ctype_digit($w) && (LYB_Buscador::parecidas($w, $s) || (strlen($w) >= 5 && levenshtein($w, $s) <= 1)))) {
                    return false;
                }
            }
            return true;
        });
        return $faltan ? "No tengo confirmado ese detalle. Esto dice el negocio:\n$respuesta" : $respuesta;
    }

    /** Lo que el negocio escribió sobre un tema en sus preguntas frecuentes. */
    private static function escrito($patron) {
        $r = [];
        foreach (LYB_Ajustes::preguntas_frecuentes() as $f) {
            if (preg_match("/ (?:$patron)/", ' ' . LYB_Buscador::normal($f['pregunta']) . ' ')) {
                $r[] = $f['respuesta'];
            }
        }
        return implode("\n", array_slice(array_unique($r), 0, 3));
    }

    /** «café por menos de 10 lucas»: solo lo que hay y cuesta eso o menos. */
    private static function hasta($mensaje) {
        global $wpdb;
        $mensaje = LYB_Lista::cifras(' ' . strtolower(remove_accents($mensaje)) . ' ');
        // «entre 10 y 12 lucas»: también hay un mínimo.
        $piso = 0.0;
        $mensaje = preg_replace_callback('/(?:entre|de|desde) (?:l[oa]s )?\$?\s*(\d{1,3}(?:\.\d{3})+|\d+) ?(lucas?|lukas?|mil|k)?(?: y | a | hasta )(?:l[oa]s )?(?=\$?\s*(?:(?:\d{1,3}(?:\.\d{3})+|\d{4,})(?!\d)|\d+ ?(?:lucas?|lukas?|mil|k)(?![a-z])))/', function ($x) use (&$piso) {
            $piso = (float) str_replace('.', '', $x[1]);
            $piso *= $piso < 1000 ? 1000 : 1;
            return 'hasta ';
        }, $mensaje);
        $con = '/(?:por )?(?:menos de|bajo|debajo de|hasta|m[aá]ximo(?: de)?|no m[aá]s de|presupuesto de|tengo)\s+(?:l[oa]s )?\$?\s*(\d{1,3}(?:\.\d{3})+|\d+)(?![\d.,]*\d)\s*(lucas?\b|lukas?\b|mil\b|k\b|pesos\b)?/iu';
        if (!preg_match($con, $mensaje, $m)) {
            return null;
        }
        $tope = (float) str_replace('.', '', $m[1]) * (preg_match('/^(?:lu|mil|k)/i', $m[2] ?? '') ? 1000 : 1);
        if ($tope < 500 && empty($m[2]) && strpos($m[0], '$') === false) {
            return null; // «hasta 5 personas» no es plata
        }
        $que = self::sin_orden(preg_replace([$con, '/ (?:que |para |lo que )*(?:me |nos )?(?:puedo|puede|podria|alcanza\w*|compro|comprar\w*|llevar\w*|llevo|hay|tienen)(?= )/'], ' ', $mensaje));
        $ids = LYB_Buscador::palabras($que) ? LYB_Buscador::buscar($que, 50, true, $tope)
            : $wpdb->get_col($wpdb->prepare("SELECT product_id FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN $wpdb->posts p ON p.ID=l.product_id WHERE p.post_type='product' AND p.post_status='publish' AND l.stock_status='instock' AND l.min_price > 0 AND l.min_price <= %f ORDER BY l.total_sales DESC, l.min_price DESC LIMIT 20", $tope));
        $ps = array_filter(array_map([__CLASS__, 'visible'], $ids), function ($p) use ($tope, $piso) {
            return $p && $p->is_in_stock() && ($c = self::desde($p, true)) > 0 && $c <= $tope && $c >= $piso;
        });
        $t = LYB_Informes::plata($tope);
        if (!$ps) {
            LYB_Temas::es('sin-producto');
            return self::persona($piso ? 'No encontré algo así disponible entre ' . LYB_Informes::plata($piso) . " y $t." : "No encontré algo así disponible por $t o menos.", $mensaje);
        }
        LYB_Temas::es('catalogo');
        $r = self::responder_productos(array_slice(array_values($ps), 0, 4), false, '');
        $r['texto'] = $piso ? 'Esto hay entre ' . LYB_Informes::plata($piso) . " y $t:" : "Esto hay por $t o menos:";
        return self::con_mas($r, count($ps) > 4);
    }

    private static function desde($p, $con_stock = false) {
        if ($con_stock && $p->is_type('variable')) {
            // El tamaño barato puede estar agotado: cuenta el más barato que sí hay.
            $hay = array_filter(array_map('wc_get_product', $p->get_children()), function ($v) { return $v && $v->is_in_stock() && $v->get_price() !== ''; });
            return $hay ? (float) min(array_map('wc_get_price_to_display', $hay)) : 0.0;
        }
        return (float) ($p->is_type('variable') ? $p->get_variation_price('min', true) : ($p->get_price() === '' ? 0 : wc_get_price_to_display($p)));
    }

    /** Quita «lo más barato», «me recomiendas» y deja de qué se habla. */
    private static function sin_orden($t) {
        return preg_replace('/ (?:mas|muy|algo|algun|mejor(?:es)?|barat\w*|economic\w*|car[oa]s?|vendid\w*|popular\w*|recomiend\w*|recomendacion\w*|cosas?|regalo|productos?|ofertas?|rebajad?[ao]?s?|descuentos?|promocion\w*|liquidacion|tienda|cuestan?|salgan?|valgan?)(?= )/', '', ' ' . LYB_Buscador::normal($t) . ' ');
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
        $que = self::sin_orden($mensaje);
        $de = $como !== 'oferta' && LYB_Buscador::palabras($que) ? LYB_Buscador::buscar($que, 50, true) : [];
        $o = ['status' => 'publish', 'stock_status' => 'instock', 'limit' => 12, 'visibility' => 'visible'];
        if ($como === 'oferta') {
            $ids = array_slice(array_unique(array_map(function ($i) { return wp_get_post_parent_id($i) ?: $i; }, wc_get_product_ids_on_sale())), 0, 50);
            $ps = array_filter(array_map([__CLASS__, 'visible'], $ids), function ($p) { return $p && $p->is_in_stock(); });
        } elseif ($de) {
            $ps = array_filter(array_map([__CLASS__, 'visible'], $de), function ($p) use ($como) { return $p && $p->is_in_stock() && ($como === 'vendido' ? $p->get_total_sales() > 0 : self::desde($p) > 0); });
            usort($ps, function ($a, $b) use ($como) { return $como === 'vendido' ? $b->get_total_sales() <=> $a->get_total_sales() : ($como === 'barato' ? 1 : -1) * (self::desde($a) <=> self::desde($b)); });
        } elseif ($como === 'vendido') {
            $ps = array_filter(wc_get_products($o + ['orderby' => 'meta_value_num', 'meta_key' => 'total_sales', 'order' => 'DESC']), function ($p) { return $p->get_total_sales() > 0; });
        } else {
            $ps = array_filter(wc_get_products($o + ['orderby' => 'meta_value_num', 'meta_key' => '_price', 'order' => $como === 'caro' ? 'DESC' : 'ASC']), function ($p) { return (float) $p->get_price() > 0; });
        }
        $ps = array_slice(array_values(array_filter($ps, function ($p) { return (bool) self::visible($p->get_id()); })), 0, 4);
        LYB_Temas::es($como === 'oferta' ? 'ofertas' : 'catalogo');
        if (!$ps) {
            return $como === 'oferta' ? self::persona('Ahora no veo productos en oferta.', $mensaje) : self::catalogo();
        }
        $r = self::responder_productos($ps, false, $mensaje);
        if ($de && $como !== 'vendido') { // «¿cuál es más barato, este o ese?»: solo se compararon esos
            $r['texto'] = $como === 'barato' ? 'De menor a mayor precio:' : 'De mayor a menor precio:';
            return $r;
        }
        $r['texto'] = ['oferta' => 'Esto está en oferta ahora:', 'vendido' => 'Esto es lo que más se ha vendido:', 'barato' => 'Esto es lo más barato que hay:', 'caro' => 'Esto es lo de mayor precio que hay:'][$como];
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

    /** Escribe igual «1kg», «un kilo» y «1 kg», para reconocer el tamaño que pide el cliente. */
    public static function medidas($t) {
        $t = ' ' . LYB_Buscador::normal(preg_replace('/(\d)[.,](\d)/', '$1coma$2', $t)) . ' ';
        return preg_replace(['/(?<=\d)(?=(?:kg|kilos?|g|grs?|gramos?|ml|cc|l|lts?|litros?|cm|mm) )/', '/ (?:kilos?|kilogramos?|kgs) /', '/ (?:gramos?|grs?) /', '/ (?:litros?|lts?) /', '/ cc /', '/ (?:medio|1 2) kg /', '/ (?:1 )?cuarto (?:de )?kg /', '/ (?:un|uno) (?=(?:kg|l) )/', '/ 1000 g /', '/ 1000 ml /'],
            [' ', ' kg ', ' g ', ' l ', ' ml ', ' 500 g ', ' 250 g ', ' 1 ', ' 1 kg ', ' 1 l '], $t);
    }

    /** La variación que el cliente nombró («el blend de 1 kg»), solo si es una y clara. */
    public static function variacion($p, $mensaje) {
        if (!$p->is_type('variable') || trim($mensaje) === '') {
            return null;
        }
        $m = self::medidas($mensaje);
        $mejor = [];
        $tope = 0;
        foreach ($p->get_children() as $h) {
            $v = wc_get_product($h);
            if (!$v || $v->get_status() !== 'publish') {
                continue;
            }
            $pts = 0;
            foreach (array_keys($v->get_attributes()) as $a) {
                $e = trim(self::medidas($v->get_attribute($a)));
                // «M», «S» o «38» sueltos pueden ser otra cosa: tienen que venir con «talla» o «número».
                $antes = strlen($e) < 3 || ctype_digit($e) ? ' (?:talla|tallas|numero|nro|size|tamano) ' : ' ';
                $pts += $e !== '' && preg_match("/$antes" . preg_quote($e, '/') . '(?:e?s)? /', $m) ? 1 : 0;
            }
            if ($pts > $tope) {
                $tope = $pts;
                $mejor = [];
            }
            if ($pts && $pts === $tope) {
                $mejor[] = $v;
            }
        }
        if (!$tope && preg_match('/(?<! menos de)(?<! bajo)(?<! hasta)(?<! por)(?<! en)(?<! tengo)(?<! a) (\d{2,4}(?:coma\d+)?) (?:porfa |por favor )?$/', $m, $x)) {
            // «blend 250»: el número solo, al final, si un único tamaño lo lleva.
            foreach (array_filter(array_map('wc_get_product', $p->get_children())) as $v) {
                foreach (array_keys($v->get_attributes()) as $a) {
                    if ($v->get_status() === 'publish' && preg_match('/^ ' . $x[1] . ' (?:g|ml|cc|cm|mm) $/', self::medidas($v->get_attribute($a)))) {
                        $mejor[] = $v;
                    }
                }
            }
        }
        return count($mejor) === 1 ? $mejor[0] : null;
    }

    /** «colombia de 1 kilo», «polera XL»: el tamaño pedido, si ese producto no lo tiene. */
    private static function tamano_que_no_hay($p, $mensaje) {
        $m = self::medidas($mensaje);
        if (!preg_match('/ (\d+(?:coma\d+)? (?:kg|g|l|ml)|(?:talla |numero )?(?:xs|xl|xxl|xxxl)|talla \w{1,4}) /', $m, $x)) {
            return '';
        }
        $de = $p->get_name() . ' ' . $p->get_short_description() . ' ' . $p->get_description();
        foreach ($p->get_attributes() as $a) {
            $de .= ' ' . (is_object($a) ? implode(' , ', $a->is_taxonomy() ? wp_list_pluck($a->get_terms() ?: [], 'name') : $a->get_options()) : $a);
        }
        $pide = preg_replace('/^(?:talla|numero) /', '', $x[1]);
        return strpos(self::medidas($de), " $pide ") !== false ? '' : str_replace('coma', ',', strlen($pide) < 5 && !preg_match('/\d /', $pide) ? 'talla ' . strtoupper($pide) : $pide);
    }

    /** «tazas azules», «colombia descafeinado», «colombia de 500»: un rasgo que ese producto no nombra. */
    private static function rasgo_que_no_hay($p, $mensaje) {
        $m = self::medidas($mensaje);
        if (preg_match('/ de (\d{2,4}) (?!' . LYB_Cambios::MEDIDAS . '|lucas?|mil |pesos)/', "$m ", $x) && LYB_Cambios::sobra($p, $x[1]) !== '') {
            return $x[1];
        }
        $rasgos = 'roj[oa]|azul|verde|negr[oa]|blanc[oa]|amarill[oa]|rosad[oa]|rosa|celeste|gris|cafe|morad[oa]|naranj[oa]|dorad[oa]|plateada|beige|xs|xl|xxl|descafeinad[oa]|capsula|organic[oa]|molid[oa]|grano|instantane[oa]|integral|vegan[oa]|sin azucar|light|electric[oa]|inalambric[oa]|cuero|madera|metal|acero|vidrio|plastico|algodon|lana';
        if (!preg_match_all("/ ($rasgos)(?:e?s)?(?= )/", $m, $x)) {
            return '';
        }
        $de = LYB_Buscador::palabras($p->get_name() . ' ' . $p->get_short_description() . ' ' . $p->get_description());
        foreach (array_intersect($x[1], array_merge(...array_map(function ($w) use ($p) { return LYB_Buscador::ajenas($p->get_id(), $w) || strlen($w) < 3 ? [$w] : []; }, $x[1]))) as $w) {
            $s = LYB_Buscador::palabras($w)[0] ?? '';
            if ($s !== '' && !array_filter($de, function ($d) use ($s) { return LYB_Buscador::parecidas($s, $d); }) && LYB_Cambios::sobra($p, $w) === '' && !self::variacion($p, $w)) {
                return $w;
            }
        }
        return '';
    }

    /** Lo que pide, si ninguno de los productos que se van a mostrar es eso. @return string vacío si alguno lo es */
    private static function cosa_que_no_hay($productos, $mensaje) {
        $n = self::sin_cortesia(self::arreglar(' ' . LYB_Buscador::normal($mensaje) . ' '));
        if (!preg_match('/ (?:tienen|tienes|venden|vendes|hay|busco|necesito|quiero|disponen de|cuentan con) (?:(?:un|una|unos|unas|algun|alguna) )?([a-z]{4,})(?: (de|en|sin|para|pa|pal) (?:(?:el|la) )?([a-z]{4,}))? $/', $n, $x)) {
            return '';
        }
        $genericas = '/^(?:tipos?|variedad\\w*|marcas?|bolsas?|cajas?|paquetes?|packs?|unidad\\w*|formatos?|kilos?|medio|cuarto|gramos|precios?|valor\\w*|clases?|algo|stock|existencias|disponib\\w*|saber|comprar|informacion|casa|hogar|oficina|pega|regal\\w*|manana|ustedes|tienda|local|venta|calidad|oferta|otr[oa]s?|mas|esos?|esas?|este|esta)$/';
        $nadie = function ($w, $solo_nombre = false) use ($productos, $genericas) {
            return $w !== '' && !preg_match($genericas, $w) && LYB_Buscador::palabras($w) && !array_filter($productos, function ($q) use ($w, $solo_nombre) {
                $id = $q->get_parent_id() ?: $q->get_id();
                return $solo_nombre ? LYB_Buscador::se_llama($id, $w) : !LYB_Buscador::ajenas($id, $w);
            });
        };
        if (empty($x[3])) {
            return $nadie($x[1], true) ? $x[1] : '';
        }
        return $nadie($x[1]) ? $x[1] : (in_array($x[2], ['de', 'en', 'sin'], true) && $nadie($x[3]) ? "$x[1] $x[2] $x[3]" : '');
    }

    /** Hay más de lo que cabe en la conversación: se dice y se ofrece la tienda completa. */
    private static function con_mas($r, $hay) {
        if ($hay) {
            $r['texto'] = rtrim($r['texto'], ':') . ', y hay más:';
            array_unshift($r['botones'], ['tipo' => 'enlace', 'texto' => 'Ver toda la tienda', 'url' => wc_get_page_permalink('shop')]);
        }
        return $r;
    }

    /** «despachan a Concepción»: el lugar por el que preguntan. @return string vacío si no nombra ninguno */
    private static function destino($n) {
        if (!preg_match('/ (?:envi(?:o|os|a|an|as|ar|arian|en)|despach\w*|delivery|reparto|reparten|mandan|llegan)(?: (?:cuanto|sale|es|cuesta|vale|tienen|hacen|el|un|gratis|hay|pedidos?|productos?))* (?:a|hasta|para) (?:la |el |las |los )?((?:[a-z]{3,} ?){1,4})/', $n, $m)) {
            return '';
        }
        $d = trim(preg_replace('/ (?:cuanto|cuando|cuesta|sale|vale|hay|tienen?|con|por|porfa|gratis|cuantos|demora|que|como|hoy|manana|en|el|los|las|si|y|o|gracias|hacen) .*$/', '', ' ' . trim($m[1]) . ' '));
        return preg_match('/^(?:mi|tu|su|casa|domicilio|todo|toda|que|donde|cual|cuanto|regalo|empresa|otra?s?|hoy|manana|el|una?|retir\w*|hora|tiempo)(?: |$)/', $d) && !preg_match('/^otras? (?:ciudad|region|comuna)/', $d) ? '' : ucwords($d);
    }

    /** ¿Lo que escribió el negocio nombra ese lugar, o dice que llega a todas partes? */
    private static function cubre($escrito, $destino) {
        $e = ' ' . LYB_Buscador::normal($escrito) . ' ';
        return (bool) preg_match('/ (?:todo (?:el )?(?:chile|pais)|(?:todas las |a )regiones|cualquier (?:parte|lugar|ciudad|comuna|region)|todas partes) /', $e) || strpos($e, ' ' . LYB_Buscador::normal($destino) . ' ') !== false;
    }

    /** El día por el que preguntan, si el horario escrito no lo nombra ni lo abarca. */
    private static function dia_que_falta($n, $horario) {
        if (preg_match('/ (?:feriados?|festivos?|navidad|ano nuevo|1 de enero|primero de enero|18 de septiembre|25 de diciembre) /', $n, $m)) {
            return preg_match('/ (?:feriados?|festivos?|navidad|ano nuevo) /', ' ' . LYB_Buscador::normal($horario) . ' ') ? '' : 'ese día';
        }
        $dias = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];
        if (!preg_match('/ (lunes|martes|miercoles|jueves|viernes|sabado|domingo)s? /', $n, $m)) {
            return '';
        }
        $h = preg_replace('/(sabado|domingo)s/', '$1', ' ' . LYB_Buscador::normal($horario) . ' ');
        $i = array_search($m[1], $dias, true);
        $si = strpos($h, " $m[1] ") !== false || preg_match('/ (?:todos los dias|24 7) /', $h);
        if (preg_match_all('/ (' . implode('|', $dias) . ') (?:a|al|hasta) (' . implode('|', $dias) . ') /', $h, $r, PREG_SET_ORDER)) {
            foreach ($r as $x) {
                [$a, $b] = [array_search($x[1], $dias, true), array_search($x[2], $dias, true)];
                $si = $si || ($a <= $b ? $i >= $a && $i <= $b : $i >= $a || $i <= $b);
            }
        }
        return $si ? '' : 'el ' . (['miercoles' => 'miércoles', 'sabado' => 'sábado'][$m[1]] ?? $m[1]);
    }

    private static function tarjeta($p) {
        $foto = $p->get_image_id() ? wp_get_attachment_image_url($p->get_image_id(), 'thumbnail') : '';
        return ['id' => $p->get_id(), 'nombre' => LYB_Stock::nombre($p), 'precio' => self::precio($p), 'stock' => self::disponibilidad($p), 'url' => $p->get_permalink(), 'foto' => $foto ?: '', 'agregar' => LYB_Lista::opciones($p)];
    }

    private static function responder_productos($productos, $comprar, $mensaje) {
        $uno = count($productos) === 1;
        $papa = $productos[0] ?? null;
        if ($uno && ($v = self::variacion($papa, $mensaje))) {
            $productos = [$v]; // pidió un tamaño o color: se responde por ese, no por el rango
        }
        $lista = array_map([__CLASS__, 'tarjeta'], $productos);
        $p = $productos[0] ?? null;
        $uno && LYB_Temas::es('producto:' . $papa->get_id());
        if ($uno) {
            $texto = $p->is_in_stock() ? ($comprar ? 'Puedes comprarlo ahora en la tienda.' : 'Esto es lo que encontré:') : 'Ese producto está agotado por ahora.';
            if ($p !== $papa && !$p->is_in_stock()) {
                $texto = "{$lista[0]['nombre']} está agotado por ahora." . ($papa->is_in_stock() ? "\nDe {$papa->get_name()}: " . self::disponibilidad($papa) . '.' : '');
            } elseif (preg_match('/ (?:quiero|quisiera|llevar|llevo|comprar|necesito|dame|pedir|encargar|tienen|tienes|hay|quedan) (\d{1,4}) (?!' . LYB_Cambios::MEDIDAS . '|lucas|mil |pesos|cuotas)/', ' ' . LYB_Buscador::normal($mensaje) . ' ', $m)
                && $p->is_in_stock() && !$p->is_type('variable') && $p->managing_stock() && !$p->backorders_allowed() && (int) $m[1] > (int) $p->get_stock_quantity()) {
                $texto = "No alcanza para {$m[1]} unidades. " . (preg_match('/\d/', $lista[0]['stock']) ? "{$lista[0]['stock']}." : 'Hay menos que eso.');
            }
            if ($p === $papa && $p->is_in_stock() && strpos($texto, 'No alcanza') !== 0 && ($no = self::tamano_que_no_hay($p, $mensaje))) {
                $texto = "No veo $no de ese producto. Esto es lo que hay:";
            } elseif (strpos($texto, 'Esto es lo') === 0 && ($no = self::rasgo_que_no_hay($papa, $mensaje))) {
                $texto = "No veo «{$no}» en ese producto. Esto es lo más parecido:";
            }
        } else {
            $texto = 'Encontré estas opciones:';
            // «café descafeinado»: se muestran los cafés, pero se dice que eso no está.
            $w = trim(LYB_Buscador::normal($mensaje));
            if (preg_match('/^(?:(?:hola|hay|tienen|tienes|venden|busco|quiero|algun|un|una) )*[a-z]{3,} ((?:de|des|sin|con)?[a-z]{6,})$/', $w, $x) && !preg_match('/^(?:recomiend|barat|economic|ric[oa]|buen|especial|disponib|porfa|favor|gracias|ustedes|tienen|venden|regalo|oferta|calidad)/', $x[1])) {
                $nadie = array_filter($productos, function ($q) use ($x) { return !LYB_Buscador::ajenas($q->get_id(), $x[1]); });
                if (!$nadie) {
                    $texto = "No veo «{$x[1]}» en la tienda. Esto es lo más parecido:";
                }
            }
        }
        // «secadores de pelo», «ropa de bebé», «cafeteras»: hay algo parecido, pero no eso. Se dice antes de mostrarlo.
        if (preg_match('/^(?:Encontré estas|Esto es lo que encontré)/u', $texto) && ($no = self::cosa_que_no_hay($productos, $mensaje)) !== '') {
            $texto = "No veo «{$no}» en la tienda. Esto es lo más parecido:";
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
        return self::armar($texto, $lista, $b, $uno ? $papa->get_id() : 0);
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
        if ($p->get_payment_method() === 'cod' || !$p->get_date_paid() || $p->get_created_via() === 'admin') {
            $estados['processing'] = 'El negocio lo está preparando.' . ($p->get_payment_method() === 'cod' ? ' Se paga al recibirlo.' : '');
        }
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
