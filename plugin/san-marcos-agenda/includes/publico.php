<?php

namespace SanMarcos\Agenda;

use RuntimeException;
use WP_REST_Response;
use WP_REST_Server;

defined('ABSPATH') || exit;

function registrar_rutas() {
    foreach ([
        '/actividades' => [WP_REST_Server::READABLE, 'api_actividades'],
    ] as $ruta => [$metodo, $funcion]) {
        register_rest_route(REST_NAMESPACE, $ruta, [
            'methods' => $metodo,
            'callback' => __NAMESPACE__ . '\\' . $funcion,
            'permission_callback' => '__return_true',
        ]);
    }
}

function respuesta_publica($datos, $estado = 200) {
    $respuesta = new WP_REST_Response($datos, $estado);
    $respuesta->header('Cache-Control', 'no-store, max-age=0');
    return $respuesta;
}

function para_navegador($fila) {
    return array_merge($fila, [
        'inicio' => str_replace(' ', 'T', substr($fila['inicio'], 0, 16)),
        'fin' => str_replace(' ', 'T', substr($fila['fin'], 0, 16)),
    ]);
}

function leer_agenda($operacion) {
    global $wpdb;
    $suprimir = $wpdb->suppress_errors(true);
    try {
        return $operacion();
    } catch (RuntimeException $error) {
        return sin_conexion();
    } finally {
        $wpdb->suppress_errors($suprimir);
    }
}

function api_actividades($peticion) {
    $mes = fecha_exacta($peticion->get_param('mes'), 'Y-m');
    if (!$mes || (int) $mes->format('Y') < 1900 || (int) $mes->format('Y') > 2200) {
        return error_agenda('mes_invalido', 'Elige un mes válido.');
    }
    return leer_agenda(function () use ($mes) {
        $filas = actividades_en_intervalo($mes->format('Y-m-d H:i:s'), $mes->modify('+1 month')->format('Y-m-d H:i:s'));
        return respuesta_publica(['actividades' => array_map(__NAMESPACE__ . '\\para_navegador', $filas)]);
    });
}

function mostrar_agenda() {
    $base = plugins_url('assets/', dirname(__DIR__) . '/san-marcos-agenda.php');
    // Elementor puede procesar un shortcode después de que WordPress imprima la cabecera.
    wp_enqueue_style('san-marcos-agenda', $base . 'agenda.css', [], VERSION);
    wp_enqueue_script('san-marcos-agenda', $base . 'agenda.js', [], VERSION, true);
    $id = wp_unique_id('san-marcos-agenda-');
    $rutas = [];
    foreach (['actividades'] as $ruta) {
        $rutas[$ruta] = rest_url(REST_NAMESPACE . '/' . $ruta);
    }
    ob_start();
    require dirname(__DIR__) . '/templates/agenda.php';
    $contenido = ob_get_clean();
    if (did_action('wp_head') && !wp_style_is('san-marcos-agenda', 'done')) {
        ob_start();
        wp_print_styles('san-marcos-agenda');
        $contenido = ob_get_clean() . $contenido;
    }
    return $contenido;
}
