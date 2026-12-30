<?php
defined('ABSPATH') || exit;

/**
 * Las copias las hace UpdraftPlus (gratis). Esta clase las programa y vigila que de verdad existan:
 * avisa al dueño si fallan, si dejan de hacerse o si el archivo ya no está.
 */
class LYB_Respaldo {
    const HOLGURA = 6 * HOUR_IN_SECONDS; // en un sitio con pocas visitas la copia puede partir tarde

    public static function iniciar() {
        add_action('lyb_cada_hora', [__CLASS__, 'vigilar']);
        add_action('updraftplus_restore_completed', [__CLASS__, 'restaurado']);
        add_filter('lyb_preguntas_dueno', function ($p) {
            return $p + ['respaldo' => '¿Mi sitio está respaldado?'];
        }, 40);
        add_filter('lyb_respuesta_dueno', [__CLASS__, 'para_dueno'], 10, 3);
    }

    public static function activo() {
        return class_exists('UpdraftPlus') && class_exists('UpdraftPlus_Options');
    }

    private static function plazo($que) {
        return ($que === 'db' && LYB_Ajustes::ver('respaldo') === '4horas' ? 4 : 24) * HOUR_IN_SECONDS + self::HOLGURA;
    }

    /** Última copia utilizable de la base de datos y de los archivos. 0 si no hay. */
    public static function ultimas() {
        $u = ['db' => 0, 'archivos' => 0];
        if (!self::activo()) {
            return $u;
        }
        global $updraftplus;
        $dir = trailingslashit($updraftplus->backups_dir_location());
        foreach ((array) UpdraftPlus_Options::get_updraft_option('updraft_backup_history', []) as $cuando => $c) {
            if (!is_array($c)) {
                continue;
            }
            $fuera = array_filter((array) ($c['service'] ?? []), function ($s) {
                return $s && $s !== 'none' && $s !== 'email';
            });
            $esta = function ($que) use ($c, $dir, $fuera) { // guardada afuera, o con todos sus archivos aquí
                if (empty($c[$que])) {
                    return false;
                }
                foreach ($fuera ? [] : (array) $c[$que] as $f) {
                    if (!is_string($f) || !is_file($dir . basename($f)) || !filesize($dir . basename($f))) {
                        return false;
                    }
                }
                return true;
            };
            if ($esta('db')) {
                $u['db'] = max($u['db'], (int) $cuando);
            }
            if ($esta('uploads') && $esta('plugins') && $esta('themes')) {
                $u['archivos'] = max($u['archivos'], (int) $cuando);
            }
        }
        return $u;
    }

    /** @return string vacío si está todo bien; si no, el problema en palabras del dueño. */
    public static function problema($ahora = null) {
        $ahora = $ahora ?: time();
        if (!self::activo()) {
            return 'Falta el plugin que hace las copias (UpdraftPlus, gratis).';
        }
        $u = self::ultimas();
        $ultimo = UpdraftPlus_Options::get_updraft_option('updraft_last_backup', []);
        if (is_array($ultimo) && isset($ultimo['success']) && !$ultimo['success'] && (int) ($ultimo['backup_time'] ?? 0) >= $u['db']) {
            return 'La última copia terminó con errores.';
        }
        if (!$u['db']) {
            return 'Todavía no hay ninguna copia guardada.';
        }
        if ($ahora - $u['db'] > self::plazo('db')) {
            return 'La última copia de los datos es del ' . wp_date('d/m/Y H:i', $u['db']) . '. Ya debería haber una más nueva.';
        }
        if (!$u['archivos'] || $ahora - $u['archivos'] > self::plazo('archivos')) {
            return $u['archivos'] ? 'La última copia de los archivos es del ' . wp_date('d/m/Y H:i', $u['archivos']) . '.' : 'Falta una copia completa de los archivos (fotos, tema y plugins).';
        }
        return '';
    }

    /** ¿Se guardan también fuera del hosting? */
    public static function afuera() {
        return self::activo() && (bool) array_diff(array_filter((array) UpdraftPlus_Options::get_updraft_option('updraft_service', [])), ['none', 'email']);
    }

    /** Un aviso cuando empieza el problema, otro cada 7 días si sigue y uno cuando se arregla. */
    public static function vigilar($ahora = null) {
        if (LYB_Ajustes::ver('respaldo') === 'no') {
            delete_option('lyb_respaldo');
            return '';
        }
        $ahora = is_int($ahora) ? $ahora : time();
        $e = get_option('lyb_respaldo') ?: ['partio' => $ahora, 'mal' => 0];
        $p = self::problema($ahora);
        $gracia = $ahora - $e['partio'] < DAY_IN_SECONDS + self::HOLGURA && !(self::activo() && UpdraftPlus_Options::get_updraft_option('updraft_last_backup'));
        if ($p !== '' && !$gracia) {
            $e['mal'] = $e['mal'] ?: $ahora;
            $semana = intdiv($ahora - $e['mal'], WEEK_IN_SECONDS);
            LYB_Avisos::dueno('respaldo', "respaldo-mal-{$e['mal']}-$semana", 'Tu sitio no tiene un respaldo al día',
                '<h2>Revisa el respaldo</h2><p>' . esc_html($p) . '</p><p>Mientras no se arregle, si algo falla podrías perder pedidos, reservas o cambios recientes.</p>' . LYB_Correo::boton(self::enlace(), 'Revisar respaldos'),
                "Revisa el respaldo de tu sitio. $p");
        } elseif ($p === '' && $e['mal']) {
            LYB_Avisos::dueno('respaldo', "respaldo-bien-{$e['mal']}", 'El respaldo de tu sitio volvió a funcionar', '<h2>El respaldo está al día</h2><p>Ya hay una copia nueva guardada. No tienes que hacer nada.</p>', 'El respaldo de tu sitio volvió a funcionar.');
            $e['mal'] = 0;
        }
        update_option('lyb_respaldo', $e, false);
        return $p;
    }

    private static function enlace() {
        return admin_url(self::activo() ? 'options-general.php?page=updraftplus' : 'plugin-install.php?s=updraftplus&tab=search&type=term');
    }

    /**
     * Datos cada 4 o 24 horas y archivos una vez al día: pedidos y stock viven en los datos, y copiar
     * todas las fotos cada 4 horas llenaría el hosting. Se guardan 7 días de datos y 3 de archivos.
     */
    public static function programar() {
        $cada = LYB_Ajustes::ver('respaldo');
        if (!self::activo() || $cada === 'no') {
            return false;
        }
        global $updraftplus;
        $datos = $cada === '4horas' ? 'every4hours' : 'daily';
        foreach (['updraft_interval' => $updraftplus->schedule_backup('daily'), 'updraft_interval_database' => $updraftplus->schedule_backup_database($datos),
            'updraft_retain' => 3, 'updraft_retain_db' => $cada === '4horas' ? 42 : 7,
            'updraft_include_plugins' => 1, 'updraft_include_themes' => 1, 'updraft_include_uploads' => 1, 'updraft_include_others' => 1] as $k => $v) {
            UpdraftPlus_Options::update_updraft_option($k, $v);
        }
        return wp_next_scheduled('updraft_backup') && wp_next_scheduled('updraft_backup_database') && wp_get_schedule('updraft_backup_database') === $datos;
    }

    /** Al volver a una copia antigua, los mensajes que estaban en espera en ese momento no deben salir de nuevo. */
    public static function restaurado() {
        global $wpdb;
        $wpdb->query('UPDATE ' . LYB_BD::tabla('avisos') . " SET estado='fallo', error='Era de antes de recuperar el sitio' WHERE estado IN ('espera','enviando')");
        $wpdb->query('UPDATE ' . LYB_BD::tabla('carros') . " SET estado='vencido' WHERE estado='abierto'");
        delete_option('lyb_respaldo');
    }

    public static function para_dueno($r, $q, $base) {
        if ($q !== 'respaldo') {
            return $r;
        }
        $p = self::problema();
        $u = self::ultimas();
        $base['lineas'][] = $p === '' ? 'Sí, tu sitio está respaldado.' : "Atención: $p";
        if ($u['db']) {
            $base['filas'][] = LYB_Bot_Dueno::fila('Pedidos, reservas y textos', wp_date('d/m/Y H:i', $u['db']), '');
        }
        if ($u['archivos']) {
            $base['filas'][] = LYB_Bot_Dueno::fila('Fotos, tema y plugins', wp_date('d/m/Y H:i', $u['archivos']), '');
        }
        if (self::activo() && !self::afuera()) {
            $base['lineas'][] = 'Las copias están solo en tu hosting. Conéctalas a Google Drive (gratis) para no perderlas si el hosting falla.';
        }
        if (current_user_can('manage_options')) {
            $base['filas'][] = LYB_Bot_Dueno::fila(self::activo() ? 'Abrir respaldos' : 'Instalar UpdraftPlus', '', self::enlace());
        }
        return $base;
    }
}
