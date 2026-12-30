<?php
defined('ABSPATH') || exit;

/** Freno contra abuso de los formularios públicos. No guarda la dirección IP, solo una huella. */
class LYB_Limite {
    public static function pasa($que, $maximo, $segundos, $por_visita = true) {
        global $wpdb;
        $t = LYB_BD::tabla('limites');
        $quien = '';
        if ($por_visita) {
            $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
            $quien = filter_var($ip, FILTER_VALIDATE_IP) ?: 'x';
        }
        $clave = hash_hmac('sha256', $que . '|' . $quien . '|' . intdiv(time(), $segundos), wp_salt('nonce'));
        $wpdb->query($wpdb->prepare("INSERT INTO $t (clave,cuenta,vence) VALUES (%s,1,%d) ON DUPLICATE KEY UPDATE cuenta=cuenta+1", $clave, time() + $segundos));
        return (int) $wpdb->get_var($wpdb->prepare("SELECT cuenta FROM $t WHERE clave=%s", $clave)) <= $maximo;
    }
}
