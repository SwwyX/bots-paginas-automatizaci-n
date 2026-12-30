<?php
defined('ABSPATH') || exit;

class LYB_Telegram {
    /** @return true|string */
    public static function enviar($chat, $texto) {
        $token = LYB_Ajustes::ver('telegram_token');
        if ($token === '') {
            return 'Falta la clave del bot de Telegram.';
        }
        $r = wp_remote_post("https://api.telegram.org/bot$token/sendMessage", [
            'timeout' => 10,
            'body' => ['chat_id' => $chat, 'text' => mb_substr($texto, 0, 4000), 'disable_web_page_preview' => 'true'],
        ]);
        if (is_wp_error($r)) {
            // El mensaje de error puede traer la dirección con la clave adentro: se tapa.
            return str_replace($token, '***', $r->get_error_message());
        }
        $d = json_decode(wp_remote_retrieve_body($r), true);
        if (wp_remote_retrieve_response_code($r) === 200 && !empty($d['ok'])) {
            return true;
        }
        return 'Telegram respondió: ' . sanitize_text_field($d['description'] ?? 'error ' . wp_remote_retrieve_response_code($r));
    }
}
