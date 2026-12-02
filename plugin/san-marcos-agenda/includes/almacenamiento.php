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
    $turnos = tabla('turnos');
    $reservas = tabla('reservas');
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

    dbDelta("CREATE TABLE $turnos (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        tipo varchar(24) NOT NULL,
        inicio datetime NOT NULL,
        fin datetime NOT NULL,
        lugar varchar(150) NOT NULL,
        habilitado tinyint(1) NOT NULL DEFAULT 1,
        PRIMARY KEY  (id),
        KEY inicio (inicio)
    ) ENGINE=InnoDB $collation;");

    dbDelta("CREATE TABLE $reservas (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        turno_id bigint(20) unsigned NOT NULL,
        turno_activo bigint(20) unsigned DEFAULT NULL,
        tipo varchar(24) NOT NULL,
        nombre varchar(100) NOT NULL,
        contacto varchar(150) NOT NULL,
        detalle_cita text NULL,
        codigo varchar(24) NOT NULL,
        solicitud char(32) NOT NULL,
        estado varchar(16) NOT NULL,
        creada datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY turno_activo (turno_activo),
        UNIQUE KEY codigo (codigo),
        UNIQUE KEY solicitud (solicitud),
        KEY turno_id (turno_id)
    ) ENGINE=InnoDB $collation;");

    foreach ([$actividades, $turnos, $reservas] as $tabla) {
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($tabla))) !== $tabla) {
            wp_die('No se pudo crear el almacenamiento de la agenda. Revisa los permisos de la base de datos.');
        }
    }
    if (!$wpdb->get_var("SHOW COLUMNS FROM $reservas LIKE 'detalle_cita'")) {
        wp_die('No se pudo actualizar el registro de citas. Revisa los permisos de la base de datos.');
    }

    add_role('secretaria_san_marcos', 'Secretaría parroquial', ['read' => true, CAPABILITY => true]);
    add_role('pastoral_social_san_marcos', 'Pastoral Social', ['read' => true, CAP_PASTORAL => true]);
    add_role('integracion_san_marcos', 'Integración de citas San Marcos', ['read' => true, CAP_SYNC => true]);
    $administrador = get_role('administrator');
    if ($administrador) {
        $administrador->add_cap(CAPABILITY);
        $administrador->add_cap(CAP_PASTORAL);
        $administrador->add_cap(CAP_SYNC);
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

function tipos_reserva() {
    return ['individual' => 'Misa individual', 'grupal' => 'Misa o actividad grupal'];
}

function servicios_cita() {
    return ['psicologica' => 'Atención psicológica', 'juridica' => 'Orientación jurídica', 'pastoral' => 'Acompañamiento pastoral', 'familiar' => 'Orientación familiar'];
}

function tipos_solicitud() {
    return tipos_reserva() + servicios_cita();
}

function tipos_turno() {
    return ['ambos' => 'Misa individual o grupal'] + tipos_solicitud();
}

function estados_reserva() {
    return ['pendiente' => 'Pendiente de confirmación', 'confirmada' => 'Confirmada', 'cancelada' => 'Cancelada'];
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
    // Las reservas y los cambios de Secretaría comparten el bloqueo de esta agenda.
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

function turnos_disponibles($tipo, $id = 0) {
    global $wpdb;
    $turnos = tabla('turnos');
    $actividades = tabla('actividades');
    $reservas = tabla('reservas');
    $ahora = ahora();
    return verificar_bd($wpdb->get_results($wpdb->prepare(
        "SELECT t.id, t.inicio, t.fin, t.lugar
         FROM $turnos t
         WHERE t.habilitado = 1 AND t.inicio > %s AND t.inicio < %s
           AND t.tipo IN (%s, %s) AND (%d = 0 OR t.id = %d)
           AND NOT EXISTS (SELECT 1 FROM $reservas r WHERE r.turno_activo = t.id)
           AND NOT EXISTS (SELECT 1 FROM $actividades a WHERE a.bloquea = 1 AND a.inicio < t.fin AND a.fin > t.inicio)
         ORDER BY t.inicio, t.id",
        $ahora->format('Y-m-d H:i:s'),
        $ahora->modify('+120 days')->format('Y-m-d H:i:s'),
        $tipo,
        isset(tipos_reserva()[$tipo]) ? 'ambos' : $tipo,
        $id,
        $id
    ), ARRAY_A));
}

function turno_en_conflicto($id, $datos) {
    global $wpdb;
    $tabla = tabla('turnos');
    $tipos = isset(servicios_cita()[$datos['tipo']]) ? array_fill(0, 3, $datos['tipo']) : ['individual', 'grupal', 'ambos'];
    return verificar_bd($wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $tabla WHERE habilitado = 1 AND id <> %d AND inicio < %s AND fin > %s AND tipo IN (%s, %s, %s) LIMIT 1",
        $id, $datos['fin'], $datos['inicio'], ...$tipos
    )));
}

function guardar_actividad($id, $datos) {
    global $wpdb;
    $tabla = tabla('actividades');
    $turnos = tabla('turnos');
    $reservas = tabla('reservas');
    return escribir_agenda(function () use ($wpdb, $tabla, $turnos, $reservas, $id, $datos) {
        if ($datos['bloquea']) {
            $cruce = verificar_bd($wpdb->get_var($wpdb->prepare(
                "SELECT t.id FROM $turnos t INNER JOIN $reservas r ON r.turno_activo = t.id
                 WHERE t.inicio < %s AND t.fin > %s AND t.fin > %s LIMIT 1",
                $datos['fin'],
                $datos['inicio'],
                ahora()->format('Y-m-d H:i:s')
            )));
            if ($cruce) {
                return error_agenda('actividad_con_reserva', 'La actividad cruza una reserva. Reprograma esa reserva antes de bloquear el horario.', 409);
            }
        }
        return guardar_fila($tabla, $id, $datos);
    });
}

function guardar_turno($id, $datos) {
    global $wpdb;
    $tabla = tabla('turnos');
    $reservas = tabla('reservas');
    return escribir_agenda(function () use ($wpdb, $tabla, $reservas, $id, $datos) {
        if ($id && verificar_bd($wpdb->get_var($wpdb->prepare("SELECT id FROM $reservas WHERE turno_id = %d LIMIT 1", $id)))) {
            return error_agenda('turno_con_historial', 'Este turno tiene historial. Para cambiar una reserva, ve a la sección Reservas.', 409);
        }
        if ($datos['habilitado'] && turno_en_conflicto($id, $datos)) {
            return error_agenda('turno_cruzado', 'Ya hay un turno habilitado para este servicio en ese horario. Elige otro intervalo.', 409);
        }
        return guardar_fila($tabla, $id, $datos);
    });
}

function habilitar_turno($id, $habilitado) {
    global $wpdb;
    $turnos = tabla('turnos');
    $reservas = tabla('reservas');
    return escribir_agenda(function () use ($wpdb, $turnos, $reservas, $id, $habilitado) {
        $turno = buscar_fila($turnos, $id);
        if (!$turno || $turno['inicio'] <= ahora()->format('Y-m-d H:i:s')) {
            return error_agenda('turno_vencido', 'El turno debe existir y estar en el futuro.');
        }
        if (verificar_bd($wpdb->get_var($wpdb->prepare("SELECT id FROM $reservas WHERE turno_activo = %d", $id)))) {
            return error_agenda('turno_reservado', 'Gestiona la reserva antes de cambiar la disponibilidad de este turno.', 409);
        }
        if ($habilitado && turno_en_conflicto($id, $turno)) {
            return error_agenda('turno_cruzado', 'Ya hay un turno habilitado para este servicio en ese horario. Elige otro intervalo.', 409);
        }
        return guardar_fila($turnos, $id, ['habilitado' => (int) $habilitado]);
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

function registrar_reserva($datos, $fecha = '') {
    global $wpdb;
    $reservas = tabla('reservas');
    $turnos = tabla('turnos');
    return escribir_agenda(function () use ($wpdb, $reservas, $turnos, $datos, $fecha) {
        $existente = verificar_bd($wpdb->get_row($wpdb->prepare(
            "SELECT r.*, t.inicio, t.fin, t.lugar FROM $reservas r INNER JOIN $turnos t ON t.id = r.turno_id WHERE r.solicitud = %s",
            $datos['solicitud']
        ), ARRAY_A));
        if ($existente) {
            if ($existente['tipo'] !== $datos['tipo'] || $existente['nombre'] !== $datos['nombre'] || $existente['contacto'] !== $datos['contacto']) {
                return error_agenda('solicitud_duplicada', 'Vuelve a elegir un horario para enviar una nueva solicitud.', 409);
            }
            return $existente;
        }

        $disponibles = turnos_disponibles($datos['tipo'], $datos['turno_id']);
        if (!$disponibles || ($fecha && substr($disponibles[0]['inicio'], 0, 10) !== $fecha)) {
            return error_agenda('turno_no_disponible', 'Ese horario ya no está disponible. Elige otro horario.', 409);
        }
        $reserva = $datos + [
            'turno_activo' => $datos['turno_id'],
            'codigo' => 'SM-' . strtoupper(bin2hex(random_bytes(6))),
            'estado' => 'pendiente',
            'creada' => ahora()->format('Y-m-d H:i:s'),
        ];
        verificar_bd($wpdb->insert($reservas, $reserva));
        return $reserva + $disponibles[0];
    });
}

function cambiar_reserva($id, $accion, $turno_id) {
    $tabla = tabla('reservas');
    return escribir_agenda(function () use ($tabla, $id, $accion, $turno_id) {
        $reserva = buscar_fila($tabla, $id);
        if (!$reserva || $reserva['estado'] === 'cancelada') {
            return error_agenda('reserva_inactiva', 'La reserva ya no está activa.', 409);
        }
        if ($accion === 'cancelar') {
            return guardar_fila($tabla, $id, ['estado' => 'cancelada', 'turno_activo' => null]);
        }
        $turno = buscar_fila(tabla('turnos'), (int) $reserva['turno_id']);
        if (!$turno || $turno['inicio'] <= ahora()->format('Y-m-d H:i:s')) {
            return error_agenda('reserva_vencida', 'El horario de la reserva ya pasó.');
        }
        if ($accion === 'confirmar') {
            return guardar_fila($tabla, $id, ['estado' => 'confirmada']);
        }
        if (!$turno_id || !turnos_disponibles($reserva['tipo'], $turno_id)) {
            return error_agenda('turno_no_disponible', 'El nuevo horario ya no está disponible. Elige otro horario.', 409);
        }
        return guardar_fila($tabla, $id, ['turno_id' => $turno_id, 'turno_activo' => $turno_id, 'estado' => 'pendiente']);
    });
}

function retirar_contacto($id) {
    $tabla = tabla('reservas');
    return escribir_agenda(function () use ($tabla, $id) {
        $reserva = buscar_fila($tabla, $id);
        $turno = $reserva ? buscar_fila(tabla('turnos'), (int) $reserva['turno_id']) : null;
        if (!$turno || ($reserva['estado'] !== 'cancelada' && $turno['fin'] > ahora()->format('Y-m-d H:i:s'))) {
            return error_agenda('reserva_en_curso', 'Puedes retirar los datos después de que termine el turno o se cancele la reserva.');
        }
        return guardar_fila($tabla, $id, ['nombre' => '', 'contacto' => '', 'detalle_cita' => null]);
    });
}
