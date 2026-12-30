<?php
defined('ABSPATH') || exit;

/** Google Calendar con cuenta de servicio. Toda falla se devuelve como WP_Error; nunca corta una reserva. */
class LYB_Google {
    const API = 'https://www.googleapis.com/calendar/v3/';

    /** @return array|null client_email y private_key */
    public static function leer_clave($json) {
        $d = json_decode((string) $json, true);
        if (!is_array($d) || !is_email($d['client_email'] ?? '') || strpos((string) ($d['private_key'] ?? ''), 'PRIVATE KEY') === false) {
            return null;
        }
        return ['client_email' => $d['client_email'], 'private_key' => $d['private_key']];
    }

    public static function correo_servicio() {
        return self::leer_clave(LYB_Ajustes::ver('google_clave'))['client_email'] ?? '';
    }

    public static function conectado() {
        return LYB_Ajustes::ver('google_calendario') !== '' && self::correo_servicio() !== '';
    }

    private static function token() {
        $guardado = LYB_Cripto::abrir(get_transient('lyb_google_token') ?: '');
        if ($guardado !== '') {
            return $guardado;
        }
        $c = self::leer_clave(LYB_Ajustes::ver('google_clave'));
        if (!$c) {
            return new WP_Error('lyb_google', 'La clave de Google no es válida.');
        }
        $b = function ($x) { return rtrim(strtr(base64_encode($x), '+/', '-_'), '='); };
        $ahora = time();
        $carta = $b('{"alg":"RS256","typ":"JWT"}') . '.' . $b(wp_json_encode(['iss' => $c['client_email'], 'scope' => 'https://www.googleapis.com/auth/calendar https://www.googleapis.com/auth/spreadsheets',
            'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $ahora - 30, 'exp' => $ahora + 3500]));
        $llave = openssl_pkey_get_private($c['private_key']);
        if (!$llave || !openssl_sign($carta, $firma, $llave, OPENSSL_ALGO_SHA256)) {
            return new WP_Error('lyb_google', 'La clave de Google está incompleta o dañada.');
        }
        $r = wp_remote_post('https://oauth2.googleapis.com/token', ['timeout' => 10, 'body' => ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => "$carta." . $b($firma)]]);
        $d = is_wp_error($r) ? [] : json_decode(wp_remote_retrieve_body($r), true);
        if (empty($d['access_token'])) {
            return new WP_Error('lyb_google', is_wp_error($r) ? 'Google no respondió.' : 'Google rechazó la clave: ' . sanitize_text_field($d['error_description'] ?? $d['error'] ?? 'sin detalle'));
        }
        set_transient('lyb_google_token', LYB_Cripto::cifrar($d['access_token']), max(60, min(3600, (int) ($d['expires_in'] ?? 3600)) - 120));
        return $d['access_token'];
    }

    /** @param string $que calendario (ruta corta) o planilla (dirección completa) */
    public static function pedir($metodo, $ruta, $cuerpo = null, $que = 'calendario', $repite = true) {
        $t = self::token();
        if (is_wp_error($t)) {
            return $t;
        }
        $a = ['method' => $metodo, 'timeout' => 10, 'headers' => ['Authorization' => "Bearer $t", 'Content-Type' => 'application/json']];
        if ($cuerpo !== null) {
            $a['body'] = wp_json_encode($cuerpo);
        }
        $r = wp_remote_request($que === 'planilla' ? $ruta : self::API . $ruta, $a);
        if (is_wp_error($r)) {
            return new WP_Error('lyb_google', 'Google no respondió.', ['codigo' => 0]);
        }
        $c = (int) wp_remote_retrieve_response_code($r);
        if ($c === 401 && $repite) {
            delete_transient('lyb_google_token');
            return self::pedir($metodo, $ruta, $cuerpo, $que, false);
        }
        $d = json_decode(wp_remote_retrieve_body($r), true);
        if ($c >= 300) {
            if ($que === 'planilla' && in_array($c, [403, 404], true)) {
                return new WP_Error('lyb_google', $c === 404 ? 'No encuentro esa planilla. Revisa la dirección.' : 'Falta permiso: comparte la planilla con ' . self::correo_servicio() . ' como Editor, y habilita Google Sheets API en tu proyecto. Detalle: ' . sanitize_text_field($d['error']['message'] ?? ''), ['codigo' => $c]);
            }
            $msj = $c === 404 ? 'No encuentro ese calendario. Revisa el ID y que esté compartido con ' . self::correo_servicio() . '.'
                : ($c === 403 ? 'Falta permiso: comparte el calendario con ' . self::correo_servicio() . ' y elige "Hacer cambios en eventos". Detalle: ' : "Google respondió $c: ") . sanitize_text_field($d['error']['message'] ?? '');
            return new WP_Error('lyb_google', $c === 404 ? $msj : trim($msj), ['codigo' => $c]);
        }
        return is_array($d) ? $d : [];
    }

    private static function calendario() {
        return 'calendars/' . rawurlencode(LYB_Ajustes::ver('google_calendario')) . '/events';
    }

    /** @return array|WP_Error lista de [inicio, fin] ocupados */
    public static function ocupado($desde, $hasta) {
        $id = LYB_Ajustes::ver('google_calendario');
        $r = self::pedir('POST', 'freeBusy', ['timeMin' => gmdate('c', $desde), 'timeMax' => gmdate('c', $hasta), 'items' => [['id' => $id]]]);
        if (is_wp_error($r)) {
            return $r;
        }
        $c = $r['calendars'][$id] ?? null;
        if (!$c || !empty($c['errors'])) {
            return new WP_Error('lyb_google', 'No puedo ver ese calendario. Revisa el ID y que esté compartido con ' . self::correo_servicio() . '.', ['codigo' => 404]);
        }
        return array_map(function ($b) { return [strtotime($b['start']), strtotime($b['end'])]; }, $c['busy'] ?? []);
    }

    /** El id lo elegimos nosotros: si un reintento repite la creación, Google responde 409 y no se duplica. */
    public static function crear($id, $titulo, $detalle, $inicio, $fin) {
        $r = self::pedir('POST', self::calendario(), ['id' => $id, 'summary' => $titulo, 'description' => $detalle,
            'start' => ['dateTime' => gmdate('c', $inicio)], 'end' => ['dateTime' => gmdate('c', $fin)]]);
        return is_wp_error($r) && ($r->get_error_data()['codigo'] ?? 0) === 409 ? ['id' => $id] : $r;
    }

    public static function borrar($id) {
        $r = self::pedir('DELETE', self::calendario() . '/' . rawurlencode($id));
        return is_wp_error($r) && in_array($r->get_error_data()['codigo'] ?? 0, [404, 410], true) ? [] : $r;
    }

    /** Eventos tocados desde cierta hora, incluidos los borrados. */
    public static function cambios($desde) {
        $todo = [];
        $pagina = '';
        do {
            $r = self::pedir('GET', self::calendario() . '?' . http_build_query(['updatedMin' => gmdate('Y-m-d\TH:i:s\Z', $desde), 'showDeleted' => 'true', 'singleEvents' => 'true', 'maxResults' => 250] + ($pagina ? ['pageToken' => $pagina] : [])));
            if (is_wp_error($r)) {
                return $r;
            }
            $todo = array_merge($todo, $r['items'] ?? []);
            $pagina = $r['nextPageToken'] ?? '';
        } while ($pagina && count($todo) < 5000);
        return $todo;
    }
}
