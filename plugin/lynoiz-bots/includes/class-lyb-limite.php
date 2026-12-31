<?php
defined('ABSPATH') || exit;

/** Freno contra abuso de los formularios públicos. No guarda la dirección IP, solo una huella. */
class LYB_Limite {
    const CLOUDFLARE = ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32'];

    /** Quién visita, creyendo solo lo que escribió un servidor conocido y no el visitante. */
    public static function visita() {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (filter_var($ip, FILTER_VALIDATE_IP) && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            // El hosting recibe con un servidor interno: él agrega la dirección real al final de la lista.
            $lista = explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
            $ultima = trim(end($lista));
            $ip = filter_var($ultima, FILTER_VALIDATE_IP) ? $ultima : $ip;
        }
        $cf = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
        if (filter_var($cf, FILTER_VALIDATE_IP) && self::de_cloudflare($ip)) {
            $ip = $cf;
        }
        $b = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : false;
        // Una casa con IPv6 tiene millones de direcciones, todas con el mismo comienzo.
        return $b === false ? 'x' : (strlen($b) === 16 ? bin2hex(substr($b, 0, 8)) : $ip);
    }

    private static function de_cloudflare($ip) {
        $b = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : '';
        foreach (self::CLOUDFLARE as $red) {
            [$base, $bits] = explode('/', $red);
            $r = inet_pton($base);
            if (strlen($r) !== strlen($b)) {
                continue;
            }
            $n = intdiv((int) $bits, 8);
            $m = 0xFF << (8 - $bits % 8) & 0xFF;
            if (strncmp($r, $b, $n) === 0 && ($bits % 8 === 0 || (ord($r[$n]) & $m) === (ord($b[$n]) & $m))) {
                return true;
            }
        }
        return false;
    }

    public static function pasa($que, $maximo, $segundos, $por_visita = true) {
        global $wpdb;
        $t = LYB_BD::tabla('limites');
        $quien = $por_visita ? self::visita() : '';
        $clave = hash_hmac('sha256', $que . '|' . $quien . '|' . intdiv(time(), $segundos), wp_salt('nonce'));
        $wpdb->query($wpdb->prepare("INSERT INTO $t (clave,cuenta,vence) VALUES (%s,1,%d) ON DUPLICATE KEY UPDATE cuenta=cuenta+1", $clave, time() + $segundos));
        return (int) $wpdb->get_var($wpdb->prepare("SELECT cuenta FROM $t WHERE clave=%s", $clave)) <= $maximo;
    }
}
