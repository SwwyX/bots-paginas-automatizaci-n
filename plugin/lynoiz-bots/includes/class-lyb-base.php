<?php
defined('ABSPATH') || exit;

/** Reutilizar la configuración: partir de una base lista, o copiar la de otra página. */
class LYB_Base {
    /** Esto es de cada negocio: nunca sale en la copia ni se cambia al cargar una. */
    const PROPIO = ['nombre', 'correo_dueno', 'whatsapp', 'direccion', 'google_calendario', 'planilla', 'comentario_url', 'correo_via', 'correo_tope', 'smtp_servidor', 'smtp_puerto', 'smtp_usuario', 'smtp_remitente', 'telegram_chat'];
    const TEXTOS = ['servicios', 'preguntas', 'horario', 'bot_saludo', 'agenda_horas'];

    /** @return array clave => [nombre, detalle, ajustes] */
    public static function listas() {
        $sale = [];
        foreach (glob(dirname(__DIR__) . '/bases/*.json') ?: [] as $f) {
            if ($b = self::leer((string) file_get_contents($f))) {
                $sale[basename($f, '.json')] = $b;
            }
        }
        return $sale;
    }

    public static function copia() {
        $a = array_diff_key(LYB_Ajustes::todo(), array_flip(array_merge(self::PROPIO, LYB_Ajustes::SECRETOS)));
        return wp_json_encode(['lynoiz_base' => 1, 'nombre' => 'Copia de otra página', 'detalle' => '', 'ajustes' => array_intersect_key($a, LYB_Ajustes::base())], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array|null null si no es una base nuestra */
    public static function leer($json) {
        $b = strlen($json) > 200000 ? null : json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $json), true);
        if (!is_array($b) || ($b['lynoiz_base'] ?? 0) !== 1 || !is_array($b['ajustes'] ?? null)) {
            return null;
        }
        $a = array_filter(array_intersect_key($b['ajustes'], LYB_Ajustes::base()), 'is_scalar');
        $a = array_diff_key($a, array_flip(array_merge(self::PROPIO, LYB_Ajustes::SECRETOS)));
        return $a ? ['nombre' => sanitize_text_field((string) ($b['nombre'] ?? '')), 'detalle' => sanitize_text_field((string) ($b['detalle'] ?? '')), 'ajustes' => $a] : null;
    }

    /** @param bool $respeta No pisa los textos que esta página ya tiene escritos. */
    public static function aplicar($base, $respeta) {
        $a = $base['ajustes'];
        foreach ($respeta ? self::TEXTOS : [] as $k) {
            if (!in_array(trim((string) LYB_Ajustes::ver($k)), ['', trim((string) LYB_Ajustes::base()[$k])], true)) {
                unset($a[$k]);
            }
        }
        update_option(LYB_Ajustes::OPCION, LYB_Ajustes::limpiar(array_map('strval', $a)), false);
    }

    /** Preguntas que la base dejó sin responder. El bot no las usa hasta que tengan respuesta. */
    public static function por_llenar() {
        return count(array_filter(preg_split('/\R/', (string) LYB_Ajustes::ver('preguntas')), function ($l) { return preg_match('/^[^=]+=\s*$/', $l); }));
    }

    public static function accion($que) {
        if ($que === 'copiar') {
            nocache_headers();
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="base-lynoiz-bots.json"');
            header('X-Content-Type-Options: nosniff');
            echo self::copia(); // phpcs:ignore -- es un archivo JSON
            exit;
        }
        if ($que === 'base') {
            $b = self::listas()[sanitize_file_name(wp_unslash($_POST['base'] ?? ''))] ?? null;
        } else {
            $f = $_FILES['archivo'] ?? [];
            $b = ($f['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) && $f['size'] <= 200000 ? self::leer((string) file_get_contents($f['tmp_name'])) : null;
        }
        if (!$b) {
            return 'base-no';
        }
        self::aplicar($b, $que === 'base');
        return 'base';
    }

    public static function aviso($res) {
        if ($res === 'base-no') {
            echo '<div class="notice notice-error"><p>Ese archivo no es una configuración de este plugin. No se cambió nada.</p></div>';
        } elseif ($res === 'base') {
            $n = self::por_llenar();
            echo '<div class="notice notice-success"><p>Configuración cargada. Revisa abajo los datos del negocio, los servicios, el saludo y las respuestas: el bot los dirá tal cual' . ($n ? " y responde las $n preguntas frecuentes que quedaron en blanco: el bot no las usa hasta entonces" : '') . '.</p></div>';
        }
    }

    public static function pantalla() {
        $abre = function ($que, $mas = '') {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:12px 0"' . $mas . '><input type="hidden" name="action" value="lyb_accion"><input type="hidden" name="que" value="' . esc_attr($que) . '">';
            wp_nonce_field('lyb_accion');
        };
        echo '<h2 id="bases">Reutilizar en otra página</h2><p>Los datos de contacto y las claves de cada negocio no se copian ni se cambian.</p>';
        $abre('base');
        echo '<label for="lyb_base">Partir desde una base</label> <select id="lyb_base" name="base" style="max-width:100%">';
        foreach (self::listas() as $k => $b) {
            echo '<option value="' . esc_attr($k) . '">' . esc_html($b['nombre']) . '</option>';
        }
        echo '</select> <button class="button">Usar esta base</button><p class="description">Cambia avisos, agenda y respaldo. Mantiene los servicios, preguntas y horarios que ya escribiste.</p></form>';
        $abre('copiar');
        echo '<button class="button">Descargar la configuración de esta página</button></form>';
        $abre('cargar', ' enctype="multipart/form-data"');
        echo '<label for="lyb_archivo">Cargar la de otra página</label> <input type="file" id="lyb_archivo" name="archivo" accept=".json,application/json" required style="max-width:100%"> <button class="button">Cargar</button><p class="description">Reemplaza también los servicios, el saludo y las preguntas de esta página. Usa solo archivos que hiciste tú: el bot dirá lo que traigan.</p></form>';
    }
}
