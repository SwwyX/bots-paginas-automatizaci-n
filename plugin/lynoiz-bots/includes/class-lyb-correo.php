<?php
defined('ABSPATH') || exit;

/** Correos con la marca del negocio, y salida por SMTP (Brevo, Gmail u otro) si se configura. */
class LYB_Correo {
    private static $texto_plano = '';
    private static $ultimo_error = '';

    public static function iniciar() {
        add_action('phpmailer_init', [__CLASS__, 'preparar'], 99);
        add_action('wp_mail_failed', function ($e) {
            self::$ultimo_error = $e->get_error_message();
        });
    }

    public static function preparar($mail) {
        if (self::$texto_plano !== '') {
            $mail->AltBody = self::$texto_plano;
        }
        if (LYB_Ajustes::ver('correo_via') !== 'smtp' || LYB_Ajustes::ver('smtp_servidor') === '') {
            return;
        }
        $mail->isSMTP();
        $mail->Host = LYB_Ajustes::ver('smtp_servidor');
        $mail->Port = (int) LYB_Ajustes::ver('smtp_puerto');
        $mail->Timeout = 15;
        $mail->SMTPSecure = $mail->Port === 465 ? 'ssl' : ($mail->Port === 25 ? '' : 'tls');
        $mail = apply_filters('lyb_smtp', $mail);
        $mail->SMTPAuth = LYB_Ajustes::ver('smtp_usuario') !== '';
        $mail->Username = LYB_Ajustes::ver('smtp_usuario');
        $mail->Password = LYB_Ajustes::ver('smtp_clave');
        $de = LYB_Ajustes::ver('smtp_remitente');
        if ($de) {
            $mail->setFrom($de, LYB_Ajustes::ver('nombre'), false);
        }
    }

    /** @return true|string true si el servidor lo aceptó; si no, el motivo. */
    public static function enviar($para, $asunto, $html) {
        self::$ultimo_error = '';
        self::$texto_plano = self::a_texto($html);
        try {
            $ok = wp_mail($para, $asunto, self::plantilla($html), ['Content-Type: text/html; charset=UTF-8']);
        } catch (\Throwable $e) {
            $ok = false;
            self::$ultimo_error = $e->getMessage();
        }
        self::$texto_plano = '';
        return $ok ? true : (self::$ultimo_error ?: 'WordPress no pudo enviar el correo.');
    }

    public static function a_texto($html) {
        $t = preg_replace('/<a [^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/s', '$2: $1', $html);
        $t = preg_replace(['/<li[^>]*>/', '/<\/(p|h\d|li|tr|ul)>|<br\s*\/?>/', '/<\/td>/'], ['- ', "\n", ' '], $t);
        return trim(html_entity_decode(wp_strip_all_tags($t), ENT_QUOTES, 'UTF-8'));
    }

    public static function plantilla($html) {
        $a = LYB_Ajustes::todo();
        return '<!doctype html><html lang="es"><body style="margin:0;background:#f4f4f2;padding:24px 12px;font-family:Arial,sans-serif;color:#222;font-size:16px;line-height:1.5">'
            . '<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden">'
            . '<div style="background:' . esc_attr($a['color']) . ';color:' . esc_attr($a['color_texto']) . ';padding:18px 24px;font-size:18px;font-weight:bold">'
            . esc_html($a['nombre']) . '</div><div style="padding:24px">' . $html . '</div></div></body></html>';
    }

    public static function boton($url, $texto) {
        $a = LYB_Ajustes::todo();
        return '<p style="margin:24px 0 0"><a href="' . esc_url($url) . '" style="display:inline-block;background:' . esc_attr($a['color'])
            . ';color:' . esc_attr($a['color_texto']) . ';padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold">' . esc_html($texto) . '</a></p>';
    }
}
