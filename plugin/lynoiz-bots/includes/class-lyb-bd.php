<?php
defined('ABSPATH') || exit;

/** Tablas propias, activación y tareas programadas. */
class LYB_BD {
    const VERSION = 10;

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

    /** Primera vez: revisa el catálogo de corrido, por ratos cortos que un hosting aguanta, hasta terminarlo. Después, una tanda cada vez. */
    public static function de_corrido($tanda, $listo) {
        $fin = time() + 15;
        do {
            $n = $tanda();
        } while ($n && !get_option($listo) && time() < $fin);
        if (!get_option($listo) && !wp_next_scheduled('lyb_cola', ['sigue'])) {
            wp_schedule_single_event(time(), 'lyb_cola', ['sigue']);
        }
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
        dbDelta("CREATE TABLE " . self::tabla('reservas') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  servicio varchar(200) NOT NULL,
  inicio bigint(20) unsigned NOT NULL,
  fin bigint(20) unsigned NOT NULL,
  nombre varchar(100) NOT NULL,
  correo varchar(150) NOT NULL,
  telefono varchar(30) NOT NULL,
  nota varchar(600) NOT NULL,
  estado varchar(12) NOT NULL,
  codigo char(32) NOT NULL,
  recordada tinyint(1) unsigned NOT NULL DEFAULT 0,
  google varchar(8) NOT NULL DEFAULT 'no',
  google_id varchar(60) NOT NULL,
  intentos tinyint(3) unsigned NOT NULL DEFAULT 0,
  proximo bigint(20) unsigned NOT NULL DEFAULT 0,
  creado bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY codigo (codigo),
  UNIQUE KEY google_id (google_id),
  KEY cuando (estado,inicio),
  KEY pendiente (google,proximo),
  KEY correo (correo)
) $juego;");
        dbDelta("CREATE TABLE " . self::tabla('celdas') . " (
  celda bigint(20) unsigned NOT NULL,
  reserva bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (celda),
  KEY reserva (reserva)
) ENGINE=InnoDB $juego;");
        dbDelta("CREATE TABLE " . self::tabla('carros') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  sesion char(64) NOT NULL,
  correo varchar(150) NOT NULL,
  contenido longtext NOT NULL,
  total decimal(19,4) NOT NULL DEFAULT 0,
  estado varchar(12) NOT NULL,
  codigo char(32) NOT NULL,
  pedido bigint(20) unsigned NOT NULL DEFAULT 0,
  creado bigint(20) unsigned NOT NULL,
  actualizado bigint(20) unsigned NOT NULL,
  avisado bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY codigo (codigo),
  KEY sesion (sesion),
  KEY correo (correo),
  KEY espera (estado,actualizado)
) $juego;");
        dbDelta("CREATE TABLE " . self::tabla('bajas') . " (
  huella char(64) NOT NULL,
  PRIMARY KEY  (huella)
) $juego;");
        dbDelta("CREATE TABLE " . self::tabla('cambios') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  usuario bigint(20) unsigned NOT NULL,
  producto bigint(20) unsigned NOT NULL,
  campo varchar(12) NOT NULL,
  antes varchar(255) NOT NULL,
  despues varchar(40) NOT NULL,
  estado varchar(12) NOT NULL,
  creado bigint(20) unsigned NOT NULL,
  hecho bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY estado (estado,hecho)
) $juego;");
        dbDelta("CREATE TABLE " . self::tabla('temas') . " (
  dia int(10) unsigned NOT NULL,
  tema varchar(150) NOT NULL,
  n int(10) unsigned NOT NULL,
  PRIMARY KEY  (dia,tema)
) $juego;");
        dbDelta("CREATE TABLE " . self::tabla('esperas') . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  producto bigint(20) unsigned NOT NULL,
  correo varchar(120) NOT NULL,
  creado bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uno (producto,correo),
  KEY correo (correo)
) $juego;");
        dbDelta("CREATE TABLE " . self::tabla('comentarios') . " (
  pedido bigint(20) unsigned NOT NULL,
  huella char(64) NOT NULL,
  cuando bigint(20) unsigned NOT NULL,
  estado varchar(8) NOT NULL,
  PRIMARY KEY  (pedido),
  KEY pendiente (estado,cuando),
  KEY huella (huella)
) $juego;");
        delete_option('lyb_indice_listo'); // el índice se rehace si cambió la forma de buscar
        if (function_exists('wp_set_option_autoload')) {
            wp_set_option_autoload('lyb_stock_base', true); // se mira en cada visita: que venga con las demás opciones y no cueste una consulta
        }
        LYB_Vendedor::rol();
        update_option('lyb_bd', self::VERSION);
    }

    public static function desactivar() {
        foreach (['lyb_cola', 'lyb_cada_hora'] as $gancho) {
            wp_unschedule_hook($gancho); // también las de una sola vez
        }
    }
}
