<?php
// Google Calendar simulado: revisa la firma de la clave, guarda eventos y puede fallar a pedido.
class GoogleFalso {
    public static $eventos = [], $ocupado = [], $falla = null, $pedidos = 0, $tokens = 0, $sirve = null, $pub, $json, $cal = 'dueno@ejemplo.test', $hoja = [], $pierde = 0, $idhoja = '1AbCdEfGhIjKlMnOpQrStUvWxYz_-012345';
    public static function armar() {
        $k = openssl_pkey_new(['private_key_bits' => 2048]); openssl_pkey_export($k, $pem); self::$pub = openssl_pkey_get_details($k)['key'];
        self::$json = json_encode(['type' => 'service_account', 'client_email' => 'bot@proyecto.iam.gserviceaccount.com', 'private_key' => $pem], JSON_PRETTY_PRINT);
        add_filter('pre_http_request', [__CLASS__, 'atender'], 10, 3);
    }
    public static function reset() { self::$eventos = self::$ocupado = []; self::$falla = null; self::$pedidos = self::$tokens = 0; self::$sirve = null; delete_transient('lyb_google_token'); delete_option('lyb_google_visto'); delete_option('lyb_google_error'); }
    static function r($c, $d) { return ['response' => ['code' => $c], 'body' => $d === null ? '' : json_encode($d), 'headers' => [], 'cookies' => []]; }
    public static function atender($n, $a, $u) {
        if (strpos($u, 'googleapis.com') === false) return $n;
        self::$pedidos++;
        if (self::$falla === 'red') return new WP_Error('http', 'timeout');
        if (strpos($u, 'oauth2') !== false) {
            [$h, $c, $f] = explode('.', $a['body']['assertion']); $d = function ($x) { return base64_decode(strtr($x, '-_', '+/')); }; $j = json_decode($d($c), true);
            if (openssl_verify("$h.$c", $d($f), self::$pub, OPENSSL_ALGO_SHA256) !== 1 || $j['iss'] !== 'bot@proyecto.iam.gserviceaccount.com' || $j['exp'] - $j['iat'] > 3600) return self::r(400, ['error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.']);
            return self::r(200, ['access_token' => self::$sirve = 'tok' . ++self::$tokens, 'expires_in' => 3600]);
        }
        if (($a['headers']['Authorization'] ?? '') !== 'Bearer ' . self::$sirve) return self::r(401, ['error' => ['message' => 'Invalid Credentials']]);
        if (is_int(self::$falla)) return self::r(self::$falla, ['error' => ['message' => 'falla de prueba']]);
        $b = json_decode($a['body'] ?? '', true); $m = $a['method'];
        if (strpos($u, 'https://sheets.googleapis.com/v4/spreadsheets/') === 0) {
            if (strpos($u, '/' . self::$idhoja . '/values/') === false) return self::r(404, ['error' => ['message' => 'Requested entity was not found.']]);
            if ($m === 'GET') return self::r(200, ['range' => 'A:A', 'majorDimension' => 'COLUMNS'] + (self::$hoja ? ['values' => [array_map(function ($f) { return (string) $f[0]; }, self::$hoja)]] : []));
            if (strpos($u, 'valueInputOption=RAW') === false || !strpos($u, ':append')) return self::r(400, ['error' => ['message' => 'mal pedido']]);
            foreach ($b['values'] as $f) self::$hoja[] = $f;
            return self::$pierde-- > 0 ? new WP_Error('http', 'timeout') : self::r(200, ['updates' => ['updatedRows' => count($b['values'])]]);
        }
        if (strpos($u, 'freeBusy')) {
            if ($b['items'][0]['id'] !== self::$cal) return self::r(200, ['calendars' => [$b['items'][0]['id'] => ['errors' => [['reason' => 'notFound']], 'busy' => []]]]);
            $o = self::$ocupado; foreach (self::$eventos as $e) if ($e['status'] !== 'cancelled') $o[] = [strtotime($e['start']['dateTime']), strtotime($e['end']['dateTime'])];
            $o = array_filter($o, function ($x) use ($b) { return $x[0] < strtotime($b['timeMax']) && $x[1] > strtotime($b['timeMin']); });
            return self::r(200, ['calendars' => [self::$cal => ['busy' => array_values(array_map(function ($x) { return ['start' => gmdate('c', $x[0]), 'end' => gmdate('c', $x[1])]; }, $o))]]]);
        }
        if (strpos($u, 'calendars/' . rawurlencode(self::$cal) . '/events') === false) return self::r(404, ['error' => ['message' => 'Not Found']]);
        if ($m === 'POST') { if (!preg_match('/^[a-v0-9]{5,1024}$/', $b['id'])) return self::r(400, ['error' => ['message' => 'Invalid resource id value.']]); if (isset(self::$eventos[$b['id']])) return self::r(409, ['error' => ['message' => 'duplicate']]); return self::r(200, self::$eventos[$b['id']] = $b + ['status' => 'confirmed']); }
        if ($m === 'DELETE') { $i = basename($u); if (!isset(self::$eventos[$i])) return self::r(404, []); if (self::$eventos[$i]['status'] === 'cancelled') return self::r(410, []); self::$eventos[$i]['status'] = 'cancelled'; return self::r(204, null); }
        return self::r(200, ['items' => array_values(self::$eventos)]);
    }
}
