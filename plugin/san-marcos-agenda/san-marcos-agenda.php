<?php
/**
 * Plugin Name: Agenda Parroquial San Marcos
 * Description: Calendario público y reservas de misas con gestión desde WordPress.
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

namespace SanMarcos\Agenda;

defined('ABSPATH') || exit;

const VERSION = '1.0.0';
const DB_VERSION = '1';
const CAPABILITY = 'gestionar_agenda_san_marcos';
const REST_NAMESPACE = 'san-marcos-agenda/v1';

require_once __DIR__ . '/includes/almacenamiento.php';
require_once __DIR__ . '/includes/publico.php';
require_once __DIR__ . '/includes/administracion.php';

register_activation_hook(__FILE__, __NAMESPACE__ . '\\instalar');
add_action('admin_init', __NAMESPACE__ . '\\actualizar_estructura');
add_action('rest_api_init', __NAMESPACE__ . '\\registrar_rutas');
add_action('admin_menu', __NAMESPACE__ . '\\registrar_menu');
add_action('admin_post_sanmarcos_agenda_guardar', __NAMESPACE__ . '\\guardar_cambio_admin');
add_shortcode('san_marcos_agenda', __NAMESPACE__ . '\\mostrar_agenda');
