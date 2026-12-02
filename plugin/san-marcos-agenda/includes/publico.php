<?php

namespace SanMarcos\Agenda;

use RuntimeException;
use WP_REST_Response;
use WP_REST_Server;

defined('ABSPATH') || exit;

function registrar_rutas() {
    foreach ([
        '/actividades' => [WP_REST_Server::READABLE, 'api_actividades'],
        '/turnos' => [WP_REST_Server::READABLE, 'api_turnos'],
        '/reservas' => [WP_REST_Server::CREATABLE, 'api_reservar'],
        '/citas' => [WP_REST_Server::CREATABLE, 'api_citas'],
        '/necesidades' => [WP_REST_Server::READABLE, 'api_necesidades'],
    ] as $ruta => [$metodo, $funcion]) {
        register_rest_route(REST_NAMESPACE, $ruta, [
            'methods' => $metodo,
            'callback' => __NAMESPACE__ . '\\' . $funcion,
            'permission_callback' => '__return_true',
        ]);
    }
    foreach (['/sincronizacion' => 'api_sincronizacion', '/historial' => 'api_historial'] as $ruta => $funcion) {
        register_rest_route(REST_NAMESPACE, $ruta, [
            'methods' => WP_REST_Server::READABLE,
            'callback' => __NAMESPACE__ . '\\' . $funcion,
            'permission_callback' => static function () { return current_user_can(CAP_SYNC); },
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

function api_turnos($peticion) {
    $tipo = $peticion->get_param('tipo');
    if (!is_string($tipo) || !isset(tipos_solicitud()[$tipo])) {
        return error_agenda('tipo_invalido', 'Elige un tipo de reserva válido.');
    }
    return leer_agenda(function () use ($tipo) {
        return respuesta_publica(['turnos' => array_map(__NAMESPACE__ . '\\para_navegador', turnos_disponibles($tipo))]);
    });
}

function api_reservar($peticion) {
    $datos = $peticion->get_json_params();
    $tipo = $datos['tipo'] ?? '';
    $turno = filter_var($datos['turno_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $nombre = texto($datos['nombre'] ?? '', 100);
    $contacto = texto($datos['contacto'] ?? '', 150);
    $solicitud = $datos['solicitud'] ?? '';
    if (!empty($datos['sitio']) || !is_string($tipo) || !isset(tipos_reserva()[$tipo]) || !$turno || !is_string($solicitud) || !preg_match('/\A[a-f0-9]{32}\z/', $solicitud)) {
        return error_agenda('reserva_invalida', 'Revisa el tipo de reserva y el horario seleccionado.');
    }
    if (!$nombre || !$contacto) {
        return error_agenda('contacto_incompleto', 'Escribe tu nombre y un medio de contacto.');
    }
    if (!telefono_valido($contacto) && !is_email($contacto)) {
        return error_agenda('contacto_invalido', 'Escribe un número de teléfono o un correo válido.');
    }
    $resultado = registrar_reserva([
        'turno_id' => $turno, 'tipo' => $tipo, 'nombre' => $nombre,
        'contacto' => $contacto, 'solicitud' => $solicitud,
    ]);
    return respuesta_reserva($resultado);
}

function telefono_valido($contacto) {
    $digitos = preg_replace('/\D/', '', $contacto);
    return preg_match('/\A\+?[\d ().-]+\z/', $contacto) && strlen($digitos) >= 7 && strlen($digitos) <= 15;
}

function respuesta_reserva($resultado) {
    if (is_wp_error($resultado)) {
        return $resultado;
    }
    return respuesta_publica(['reserva' => para_navegador(array_intersect_key($resultado, array_flip([
        'codigo', 'estado', 'tipo', 'inicio', 'fin', 'lugar',
    ])))], 201);
}

function mostrar_agenda() {
    $base = plugins_url('assets/', dirname(__DIR__) . '/san-marcos-agenda.php');
    // Elementor puede procesar un shortcode después de que WordPress imprima la cabecera.
    wp_enqueue_style('san-marcos-agenda', $base . 'agenda.css', [], VERSION);
    wp_enqueue_style('san-marcos-conectado', $base . 'conectado.css', ['san-marcos-agenda'], VERSION);
    wp_enqueue_script('san-marcos-qr', $base . 'qrcode.js', [], VERSION, true);
    wp_enqueue_script('san-marcos-agenda', $base . 'agenda.js', [], VERSION, true);
    $id = wp_unique_id('san-marcos-agenda-');
    $rutas = [];
    foreach (['actividades', 'turnos', 'reservas', 'citas', 'necesidades'] as $ruta) {
        $rutas[$ruta] = rest_url(REST_NAMESPACE . '/' . $ruta);
    }
    ob_start();
    require dirname(__DIR__) . '/templates/conectado.php';
    require dirname(__DIR__) . '/templates/agenda.php';
    $contenido = ob_get_clean();
    if (did_action('wp_head') && !wp_style_is('san-marcos-conectado', 'done')) {
        ob_start();
        wp_print_styles('san-marcos-conectado');
        $contenido = ob_get_clean() . $contenido;
    }
    return $contenido;
}
