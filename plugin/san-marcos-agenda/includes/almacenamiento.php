<?php

namespace SanMarcos\Agenda;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use WP_Error;

defined('ABSPATH') || exit;

function tabla($nombre) {
    global $wpdb;
    return $wpdb->prefix . 'sm_agenda_' . $nombre;
}

function instalar() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $actividades = tabla('actividades');
    $collation = $wpdb->get_charset_collate();

    dbDelta("CREATE TABLE $actividades (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        titulo varchar(150) NOT NULL,
        tipo varchar(24) NOT NULL,
        inicio datetime NOT NULL,
        fin datetime NOT NULL,
        lugar varchar(150) NOT NULL,
        descripcion text NOT NULL,
        bloquea tinyint(1) NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY inicio (inicio)
    ) ENGINE=InnoDB $collation;");

    foreach ([$actividades] as $tabla) {
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($tabla))) !== $tabla) {
            wp_die('No se pudo crear el almacenamiento de la agenda. Revisa los permisos de la base de datos.');
        }
    }

    add_role('secretaria_san_marcos', 'Secretaría parroquial', ['read' => true, CAPABILITY => true]);
    $administrador = get_role('administrator');
    if ($administrador) {
        $administrador->add_cap(CAPABILITY);
    }
    update_option('sm_agenda_db_version', DB_VERSION, true);
}

function actualizar_estructura() {
    if (current_user_can('activate_plugins') && get_option('sm_agenda_db_version') !== DB_VERSION) {
        instalar();
    }
}

function tipos_actividad() {
    return [
        'misa' => 'Misa', 'reunion' => 'Reunión', 'taller' => 'Taller',
        'campana' => 'Campaña de acopio o donación', 'otra' => 'Otra actividad',
    ];
}

function zona_lima() {
    return new DateTimeZone('America/Lima');
}

function ahora() {
    return new DateTimeImmutable('now', zona_lima());
}

function fecha_exacta($valor, $formato) {
    if (!is_string($valor)) {
        return null;
    }
    $fecha = DateTimeImmutable::createFromFormat('!' . $formato, $valor, zona_lima());
    return $fecha && $fecha->format($formato) === $valor ? $fecha : null;
}

function texto($valor, $maximo, $multilinea = false) {
    if (!is_string($valor)) {
        return '';
    }
    $limpio = $multilinea ? sanitize_textarea_field($valor) : sanitize_text_field($valor);
    return strlen($limpio) <= $maximo * 4 && preg_match('/^.{0,' . $maximo . '}$/us', $limpio) ? $limpio : '';
}

function error_agenda($codigo, $mensaje, $estado = 400) {
    return new WP_Error($codigo, $mensaje, ['status' => $estado]);
}

function verificar_bd($resultado) {
    global $wpdb;
    if ($resultado === false || $wpdb->last_error) {
        throw new RuntimeException('Error en la base de datos de la agenda.');
    }
    return $resultado;
}

function sin_conexion() {
    return error_agenda('agenda_no_disponible', 'La agenda no está disponible por el momento. Inténtalo nuevamente.', 503);
}

function escribir_agenda($operacion) {
    global $wpdb;
    $nombre = 'sm_agenda_' . sha1(DB_NAME . ':' . $wpdb->prefix);
    $suprimir = $wpdb->suppress_errors(true);
    $bloqueado = false;
    try {
        $bloqueado = '1' === (string) verificar_bd($wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $nombre)));
        return $bloqueado ? $operacion() : sin_conexion();
    } catch (RuntimeException $error) {
        return sin_conexion();
    } finally {
        if ($bloqueado) {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $nombre));
        }
        $wpdb->suppress_errors($suprimir);
    }
}

function actividades_en_intervalo($desde, $hasta) {
    global $wpdb;
    $tabla = tabla('actividades');
    return verificar_bd($wpdb->get_results($wpdb->prepare(
        "SELECT id, titulo, tipo, inicio, fin, lugar, descripcion FROM $tabla WHERE inicio < %s AND fin > %s ORDER BY inicio, id",
        $hasta,
        $desde
    ), ARRAY_A));
}

function guardar_actividad($id, $datos) {
    global $wpdb;
    $tabla = tabla('actividades');
    return escribir_agenda(function () use ($tabla, $id, $datos) {
        return guardar_fila($tabla, $id, $datos);
    });
}

function buscar_fila($tabla, $id) {
    global $wpdb;
    return verificar_bd($wpdb->get_row($wpdb->prepare("SELECT * FROM $tabla WHERE id = %d", $id), ARRAY_A));
}

function guardar_fila($tabla, $id, $datos) {
    global $wpdb;
    if ($id) {
        if (!buscar_fila($tabla, $id)) {
            return error_agenda('registro_no_encontrado', 'El registro ya no está disponible.', 404);
        }
        verificar_bd($wpdb->update($tabla, $datos, ['id' => $id]));
        return $id;
    }
    verificar_bd($wpdb->insert($tabla, $datos));
    return (int) $wpdb->insert_id;
}

function eliminar_actividad($id) {
    global $wpdb;
    return escribir_agenda(function () use ($wpdb, $id) {
        return verificar_bd($wpdb->delete(tabla('actividades'), ['id' => $id]));
    });
}
