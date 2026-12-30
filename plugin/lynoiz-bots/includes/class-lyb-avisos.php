<?php
defined('ABSPATH') || exit;

/**
 * Cola de avisos. El aviso se guarda al instante y se envía aparte, así una falla
 * del correo no frena una compra. Cada aviso se guarda una sola vez y se reintenta si falla.
 */
class LYB_Avisos {
    const ESPERAS = [60, 300, 900, 3600]; // segundos antes de cada reintento
    const GUARDAR_DIAS = 60;

    public static function iniciar() {
        add_action('lyb_cola', [__CLASS__, 'procesar']);
        add_action('lyb_cada_hora', [__CLASS__, 'limpiar']);
    }

    /**
     * @param string $tipo   Ej: pedido, agotado.
     * @param string $evento Identifica el hecho: el mismo evento nunca se avisa dos veces.
     * @param string $corto  Texto para Telegram, sin datos de contacto de clientes.
     */
    public static function dueno($tipo, $evento, $asunto, $html, $corto) {
        $puestos = 0;
        foreach (array_filter(array_map('trim', explode(',', LYB_Ajustes::ver('correo_dueno')))) as $correo) {
            $puestos += self::poner($tipo, $evento, 'correo', $correo, $asunto, $html);
        }
        $chat = LYB_Ajustes::ver('telegram_chat');
        if ($chat !== '' && LYB_Ajustes::ver('telegram_token') !== '') {
            $puestos += self::poner($tipo, $evento, 'telegram', $chat, $asunto, $corto);
        }
        return $puestos;
    }

    public static function poner($tipo, $evento, $canal, $destino, $asunto, $cuerpo) {
        global $wpdb;
        $t = LYB_BD::tabla('avisos');
        $asunto = mb_substr(trim(preg_replace('/\s+/u', ' ', $asunto)), 0, 250);
        $puesto = (int) $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO $t (tipo,unico,canal,destino,asunto,cuerpo,proximo,creado) VALUES (%s,%s,%s,%s,%s,%s,%d,%d)",
            $tipo, hash('sha256', "$evento|$canal|$destino"), $canal, $destino, $asunto, $cuerpo, time(), time()
        ));
        if ($puesto) {
            self::despertar();
        }
        return $puesto;
    }

    private static function despertar() {
        if (!wp_next_scheduled('lyb_cola', ['ya'])) {
            wp_schedule_single_event(time(), 'lyb_cola', ['ya']);
        }
    }

    /** Envía lo pendiente. Si dos procesos corren a la vez, cada aviso lo toma uno solo. */
    public static function procesar() {
        global $wpdb;
        $t = LYB_BD::tabla('avisos');
        $ahora = time();
        // Un proceso que murió a medio envío deja el aviso tomado: a los 10 minutos vuelve a la cola.
        $wpdb->query($wpdb->prepare("UPDATE $t SET estado='espera' WHERE estado='enviando' AND proximo < %d", $ahora - 600));
        $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM $t WHERE estado='espera' AND proximo <= %d ORDER BY id LIMIT 30", $ahora));
        $enviados = 0;
        foreach ($ids as $id) {
            if (!$wpdb->query($wpdb->prepare("UPDATE $t SET estado='enviando', intentos=intentos+1, proximo=%d WHERE id=%d AND estado='espera'", time(), $id))) {
                continue;
            }
            $a = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", $id));
            if ($a->canal === 'telegram') {
                $r = LYB_Telegram::enviar($a->destino, $a->cuerpo);
            } elseif ($a->canal === 'planilla') {
                $r = LYB_Planilla::enviar($a->destino, $a->cuerpo);
            } else {
                $r = LYB_Correo::enviar($a->destino, $a->asunto, $a->cuerpo);
            }
            if ($r === true) {
                $wpdb->update($t, ['estado' => 'enviado', 'error' => ''], ['id' => $id]);
                $enviados++;
                continue;
            }
            $quedan = $a->intentos <= count(self::ESPERAS);
            $wpdb->update($t, [
                'estado' => $quedan ? 'espera' : 'fallo',
                'proximo' => $quedan ? time() + self::ESPERAS[$a->intentos - 1] : 0,
                'error' => mb_substr((string) $r, 0, 250),
            ], ['id' => $id]);
        }
        return $enviados;
    }

    public static function reintentar_fallidos() {
        global $wpdb;
        $t = LYB_BD::tabla('avisos');
        $n = (int) $wpdb->query($wpdb->prepare("UPDATE $t SET estado='espera', intentos=0, proximo=%d WHERE estado='fallo'", time()));
        if ($n) {
            self::despertar();
        }
        return $n;
    }

    public static function limpiar() {
        global $wpdb;
        $t = LYB_BD::tabla('avisos');
        $wpdb->query($wpdb->prepare("DELETE FROM $t WHERE estado IN ('enviado','fallo') AND creado < %d", time() - self::GUARDAR_DIAS * DAY_IN_SECONDS));
    }
}
