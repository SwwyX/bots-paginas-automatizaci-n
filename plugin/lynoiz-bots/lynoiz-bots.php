<?php
/**
 * Plugin Name:       Lynoiz Bots
 * Description:       Avisos, bots y automatizaciones para el negocio, con su propio nombre y colores.
 * Version:           0.3.8
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Lynoiz
 * License:           GPL-2.0-or-later
 * Text Domain:       lynoiz-bots
 * WC requires at least: 8.2
 * WC tested up to:     11.4
 */
defined('ABSPATH') || exit;

define('LYB_VERSION', '0.3.8');
define('LYB_ARCHIVO', __FILE__);
define('LYB_DIR', __DIR__ . '/');

foreach (['cripto', 'ajustes', 'bd', 'correo', 'telegram', 'avisos', 'panel', 'informes', 'pedidos', 'stock', 'resumen', 'bot-dueno', 'limite', 'buscador', 'temas', 'lista', 'cambios', 'exportar', 'clientes', 'bot-cliente', 'google', 'planilla', 'agenda', 'agenda-web', 'carro', 'respaldo', 'caja', 'mostrador', 'preguntas', 'privacidad', 'base', 'ganancia', 'tema-panel', 'vendedor'] as $lyb_clase) {
    require_once LYB_DIR . "includes/class-lyb-$lyb_clase.php";
}

register_activation_hook(__FILE__, ['LYB_BD', 'activar']);
register_deactivation_hook(__FILE__, ['LYB_BD', 'desactivar']);

// Compatible con el guardado rápido de pedidos (HPOS) y el checkout de bloques.
add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        foreach (['custom_order_tables', 'cart_checkout_blocks'] as $lyb_funcion) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility($lyb_funcion, LYB_ARCHIVO, true);
        }
    }
});

add_action('plugins_loaded', function () {
    LYB_BD::iniciar();
    LYB_Correo::iniciar();
    LYB_Avisos::iniciar();
    LYB_Bot_Dueno::iniciar();
    LYB_Bot_Cliente::iniciar();
    LYB_Temas::iniciar();
    LYB_Agenda::iniciar();
    LYB_Agenda_Web::iniciar();
    LYB_Respaldo::iniciar();
    LYB_Privacidad::iniciar();
    LYB_Panel::iniciar();
    LYB_Tema_Panel::iniciar();
    if (class_exists('WooCommerce')) {
        LYB_Pedidos::iniciar();
        LYB_Stock::iniciar();
        LYB_Resumen::iniciar();
        LYB_Buscador::iniciar();
        LYB_Carro::iniciar();
        LYB_Caja::iniciar();
        LYB_Lista::iniciar();
        LYB_Cambios::iniciar();
        LYB_Mostrador::iniciar();
        LYB_Vendedor::iniciar();
        LYB_Exportar::iniciar();
        LYB_Clientes::iniciar();
        LYB_Ganancia::iniciar();
    }
}, 20);
