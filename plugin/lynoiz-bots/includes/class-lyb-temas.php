<?php
defined('ABSPATH') || exit;

/** Cuenta de qué preguntan los visitantes. Solo guarda el tema y el día: ni la frase ni quién la escribió. */
class LYB_Temas {
    const NOMBRES = ['pago' => 'Medios de pago', 'horario' => 'Horario', 'direccion' => 'Dirección', 'envio' => 'Envío o retiro', 'persona' => 'Hablar con una persona', 'pedido' => 'Estado de su pedido',
        'caso' => 'Reclamos, cambios y devoluciones', 'catalogo' => 'Qué productos tienen', 'boleta' => 'Boleta o factura', 'mayor' => 'Compras por mayor', 'ofertas' => 'Ofertas', 'comprar' => 'Comprar o contratar', 'sin-producto' => 'Un producto que no encontré', 'sin-respuesta' => 'Algo que no supe responder'];
    private static $temas = [];

    public static function iniciar() {
        add_filter('lyb_preguntas_dueno', function ($p) {
            return $p + ['preguntan' => 'Lo que más preguntan (30 días)'];
        }, 25);
        add_filter('lyb_respuesta_dueno', function ($r, $q, $base) {
            if ($q !== 'preguntan') {
                return $r;
            }
            foreach (self::mas(30, 20) as $t) {
                $base['filas'][] = LYB_Bot_Dueno::fila($t['nombre'], $t['veces'] === 1 ? '1 vez' : "{$t['veces']} veces", $t['url']);
            }
            $base['lineas'][] = $base['filas'] ? 'Lo que preguntan tus clientes en el chat. No se guarda lo que escriben ni quién fue.' : 'Todavía no hay preguntas en el chat.';
            return $base;
        }, 10, 3);
        add_action('lyb_cada_hora', function () {
            global $wpdb;
            $wpdb->query($wpdb->prepare('DELETE FROM ' . LYB_BD::tabla('temas') . ' WHERE dia < %d', self::dia() - 90));
        });
    }

    private static function dia() {
        return intdiv(time() + (int) wp_date('Z'), DAY_IN_SECONDS);
    }

    public static function empezar() {
        self::$temas = [];
    }

    public static function es($tema) {
        self::$temas[mb_substr((string) $tema, 0, 150)] = true;
    }

    /** @return string[] temas de la última respuesta */
    public static function vistos() {
        return array_map('strval', array_keys(self::$temas));
    }

    /** Lo que se detectó en la última respuesta pasa a la cuenta. */
    public static function contar() {
        global $wpdb;
        foreach (array_slice(array_keys(self::$temas), 0, 4) as $t) {
            $wpdb->query($wpdb->prepare('INSERT INTO ' . LYB_BD::tabla('temas') . ' (dia,tema,n) VALUES (%d,%s,1) ON DUPLICATE KEY UPDATE n=n+1', self::dia(), (string) $t));
        }
        self::$temas = [];
    }

    public static function mas($dias, $cuantos) {
        global $wpdb;
        $sale = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT tema, SUM(n) v FROM ' . LYB_BD::tabla('temas') . ' WHERE dia > %d GROUP BY tema ORDER BY v DESC, tema LIMIT %d', self::dia() - $dias, $cuantos * 2)) as $f) {
            [$que, $cual] = explode(':', $f->tema, 2) + ['', ''];
            $url = '';
            if ($que === 'producto') {
                $p = function_exists('wc_get_product') ? wc_get_product((int) $cual) : null;
                if (!$p) {
                    continue;
                }
                $nombre = LYB_Stock::nombre($p) . ($p->is_in_stock() ? '' : ' (agotado)');
                $url = admin_url('post.php?action=edit&post=' . $p->get_id());
            } else {
                $nombre = $cual !== '' ? $cual : (self::NOMBRES[$que] ?? $que);
            }
            $sale[] = ['nombre' => $nombre, 'veces' => (int) $f->v, 'url' => $url];
        }
        return array_slice($sale, 0, $cuantos);
    }
}
