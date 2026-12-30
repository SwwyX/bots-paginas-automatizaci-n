<?php
defined('ABSPATH') || exit;

/** Tablas propias, activación y tareas programadas. */
class LYB_BD {
    const VERSION = 2;

    public static function tabla($nombre) {
        global $wpdb;
        return $wpdb->prefix . 'lyb_' . $nombre;
    }

    public static function iniciar() {
        add_filter('cron_schedules', [__CLASS__, 'intervalos']);
        add_action('init', function () {
            if ((int) get_option('lyb_bd') !== self::VERSION) {
                self::activar();
            }
            self::programar();
        });
    }

    public static function intervalos($i) {
        $i['lyb_5min'] = ['interval' => 300, 'display' => 'Cada 5 minutos (Lynoiz Bots)'];
        return $i;
    }

    private static function programar() {
        foreach (['lyb_cola' => 'lyb_5min', 'lyb_cada_hora' => 'hourly'] as $gancho => $cada) {
            if (!wp_next_scheduled($gancho)) {
                wp_schedule_event(time() + 60, $cada, $gancho);
            }
        }
    }

    public static function activar() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $juego = $wpdb->get_charset_collate();
        $avisos = self::tabla('avisos');
        $stock = self::tabla('stock');
        dbDelta("CREATE TABLE $avisos (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  tipo varchar(40) NOT NULL,
  unico char(64) NOT NULL,
  canal varchar(20) NOT NULL,
  destino varchar(191) NOT NULL,
  asunto varchar(255) NOT NULL,
  cuerpo longtext NOT NULL,
  estado varchar(12) NOT NULL DEFAULT 'espera',
  intentos tinyint(3) unsigned NOT NULL DEFAULT 0,
  proximo bigint(20) unsigned NOT NULL DEFAULT 0,
  error varchar(255) NOT NULL DEFAULT '',
  creado bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY unico (unico),
  KEY pendientes (estado,proximo)
) $juego;");
        dbDelta("CREATE TABLE $stock (
  producto bigint(20) unsigned NOT NULL,
  estado varchar(8) NOT NULL,
  cambio bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (producto)
) $juego;");
        dbDelta("CREATE TABLE " . self::tabla('indice') . " (
  producto bigint(20) unsigned NOT NULL,
  nombre varchar(255) NOT NULL,
  resto text NOT NULL,
  PRIMARY KEY  (producto)
) $juego;");
        dbDelta("CREATE TABLE " . self::tabla('limites') . " (
  clave char(64) NOT NULL,
  cuenta int(10) unsigned NOT NULL,
  vence bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (clave),
  KEY vence (vence)
) $juego;");
        dbDelta("CREATE TABLE " . self::tabla('interesados') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  nombre varchar(100) NOT NULL,
  contacto varchar(150) NOT NULL,
  sobre varchar(255) NOT NULL,
  mensaje text NOT NULL,
  pagina varchar(400) NOT NULL,
  creado bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (id),
  KEY creado (creado)
) $juego;");
        update_option('lyb_bd', self::VERSION);
    }

    public static function desactivar() {
        foreach (['lyb_cola', 'lyb_cada_hora'] as $gancho) {
            wp_clear_scheduled_hook($gancho);
        }
    }
}
