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
        add_action('wp_mail_succeeded', [__CLASS__, 'contar']);
    }

    // ---- Cupo diario del servicio de correo. Se cuentan todos los que manda el sitio, también los de WooCommerce. ----

    private static function clave() {
        return hash('sha256', 'correos|' . wp_date('Y-m-d'));
    }

    /** @return int 0 si no hay tope que cuidar */
    public static function tope() {
        return LYB_Ajustes::ver('correo_via') === 'smtp' ? (int) LYB_Ajustes::ver('correo_tope') : 0;
    }

    public static function usados() {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT cuenta FROM ' . LYB_BD::tabla('limites') . ' WHERE clave=%s', self::clave()));
    }

    /** Desde aquí se guarda lo que queda para los pedidos y los avisos importantes. */
    public static function cupo_justo() {
        return self::tope() > 0 && self::usados() >= 0.7 * self::tope();
    }

    public static function manana() {
        return (new DateTimeImmutable('tomorrow', wp_timezone()))->setTime(8, 0)->getTimestamp();
    }

    public static function contar($correo) {
        global $wpdb;
        $n = max(1, count((array) ($correo['to'] ?? [])));
        $wpdb->query($wpdb->prepare('INSERT INTO ' . LYB_BD::tabla('limites') . ' (clave,cuenta,vence) VALUES (%s,%d,%d) ON DUPLICATE KEY UPDATE cuenta=cuenta+%d', self::clave(), $n, time() + 2 * DAY_IN_SECONDS, $n));
        $tope = self::tope();
        if (!$tope || ($van = self::usados()) < 0.8 * $tope) {
            return;
        }
        $hoy = wp_date('Y-m-d');
        $dias = array_values(array_filter((array) get_option('lyb_correo_justo', []), function ($d) { return $d > wp_date('Y-m-d', time() - 30 * DAY_IN_SECONDS); }));
        if (in_array($hoy, $dias, true)) {
            return;
        }
        $dias[] = $hoy;
        update_option('lyb_correo_justo', $dias, false);
        $veces = count($dias);
        $que = $veces >= 3 ? "Ya pasó $veces días en el último mes: conviene pasar a un plan de correo más grande." : 'Si pasa solo de vez en cuando, no tienes que hacer nada.';
        LYB_Avisos::dueno('correos', "correos-$hoy", "Hoy ya salieron $van de tus $tope correos", '<h2 style="margin:0 0 12px">Se están acabando los correos de hoy</h2><p>Tu página ya envió ' . "$van de los $tope" . ' correos que permite tu plan al día.</p>'
            . '<p>Tu página sigue vendiendo normal y los pedidos quedan guardados. Los recordatorios de carro y otros correos menos urgentes esperan hasta mañana, para dejar espacio a los pedidos.</p><p>' . esc_html($que) . '</p>', "Hoy ya salieron $van de tus $tope correos. Tu página sigue vendiendo normal. $que");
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
