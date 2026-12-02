<?php

namespace SanMarcos\Agenda;

use RuntimeException;

defined('ABSPATH') || exit;

const ADMIN_SLUG = 'san-marcos-agenda';
const ADMIN_PAGE_SIZE = 20;

function registrar_menu() {
    add_menu_page('Agenda parroquial', 'Agenda parroquial', CAPABILITY, ADMIN_SLUG, __NAMESPACE__ . '\\mostrar_administracion', 'dashicons-calendar-alt', 28);
    add_menu_page('Necesidades del mes', 'Necesidades del mes', CAP_PASTORAL, 'san-marcos-necesidades', __NAMESPACE__ . '\\mostrar_necesidades_admin', 'dashicons-heart', 29);
}

function enlace_admin($vista, $extras = []) {
    return add_query_arg(['page' => ADMIN_SLUG, 'vista' => $vista] + $extras, admin_url('admin.php'));
}

function campo_original($origen, $campo, $por_defecto = '') {
    return isset($origen[$campo]) && is_string($origen[$campo]) ? wp_unslash($origen[$campo]) : $por_defecto;
}

function aviso_admin($resultado, $vista, $extras) {
    $token = wp_generate_password(16, false);
    set_transient('sm_agenda_' . get_current_user_id() . '_' . $token, [
        'error' => is_wp_error($resultado),
        'mensaje' => is_wp_error($resultado) ? $resultado->get_error_message() : 'Los cambios se guardaron.',
    ], 90);
    wp_safe_redirect(enlace_admin($vista, $extras + ['aviso' => $token]));
    exit;
}

function guardar_cambio_admin() {
    if (!current_user_can(CAPABILITY)) {
        wp_die('Tu cuenta no tiene acceso a la agenda.', '', ['response' => 403]);
    }
    check_admin_referer('sanmarcos_agenda_guardar');
    $operacion = campo_original($_POST, 'operacion');
    $id = absint(campo_original($_POST, 'id'));
    $vistas = [
        'guardar_actividad' => 'actividades', 'eliminar_actividad' => 'actividades',
        'guardar_turno' => 'turnos', 'habilitar' => 'turnos', 'deshabilitar' => 'turnos',
        'confirmar' => 'reservas', 'cancelar' => 'reservas', 'reprogramar' => 'reservas', 'retirar_contacto' => 'reservas',
    ];
    if (!isset($vistas[$operacion])) {
        wp_die('La acción solicitada no existe.', '', ['response' => 400]);
    }
    $vista = $vistas[$operacion];
    if ($operacion === 'eliminar_actividad') {
        $resultado = eliminar_actividad($id);
    } elseif ($operacion === 'habilitar' || $operacion === 'deshabilitar') {
        $resultado = habilitar_turno($id, $operacion === 'habilitar');
    } elseif ($operacion === 'retirar_contacto') {
        $resultado = retirar_contacto($id);
    } elseif ($vista === 'reservas') {
        $resultado = cambiar_reserva($id, $operacion, absint(campo_original($_POST, 'turno_nuevo')));
    } else {
        $resultado = procesar_intervalo_admin($vista, $id);
    }
    $volver = [];
    if (is_wp_error($resultado) && $id) {
        if ($operacion === 'reprogramar') $volver['reprogramar'] = $id;
        if ($operacion === 'guardar_actividad' || $operacion === 'guardar_turno') $volver['editar'] = $id;
    }
    aviso_admin($resultado, $vista, $volver);
}

function procesar_intervalo_admin($vista, $id) {
    $inicio = fecha_exacta(campo_original($_POST, 'inicio'), 'Y-m-d\TH:i');
    $fin = fecha_exacta(campo_original($_POST, 'fin'), 'Y-m-d\TH:i');
    $lugar = texto(campo_original($_POST, 'lugar'), 150);
    $tipo = campo_original($_POST, 'tipo');
    if (!$inicio || !$fin || $fin <= $inicio || (int) $inicio->format('Y') < 1900 || (int) $fin->format('Y') > 2200 || !$lugar) {
        return error_agenda('intervalo_invalido', 'Indica el lugar y un intervalo válido. El fin debe ser posterior al inicio.');
    }
    $datos = ['inicio' => $inicio->format('Y-m-d H:i:s'), 'fin' => $fin->format('Y-m-d H:i:s'), 'lugar' => $lugar, 'tipo' => $tipo];
    if ($vista === 'turnos') {
        if (!isset(tipos_turno()[$tipo]) || $inicio <= ahora() || $inicio >= ahora()->modify('+120 days') || $inicio->format('Y-m-d') !== $fin->format('Y-m-d')) {
            return error_agenda('turno_invalido', 'El turno debe comenzar y terminar el mismo día, dentro de los próximos 120 días.');
        }
        return guardar_turno($id, $datos + ['habilitado' => (int) isset($_POST['habilitado'])]);
    }
    $titulo = texto(campo_original($_POST, 'titulo'), 150);
    $descripcion_original = campo_original($_POST, 'descripcion');
    $descripcion = texto($descripcion_original, 500, true);
    if (!isset(tipos_actividad()[$tipo]) || !$titulo || ($descripcion_original !== '' && $descripcion === '')) {
        return error_agenda('actividad_invalida', 'Revisa el título, el tipo y la descripción de la actividad.');
    }
    return guardar_actividad($id, $datos + [
        'titulo' => $titulo, 'descripcion' => $descripcion, 'bloquea' => (int) isset($_POST['bloquea']),
    ]);
}

function inicio_formulario_admin($accion, $id = 0, $clase = '') {
    printf('<form method="post" action="%s" class="%s">', esc_url(admin_url('admin-post.php')), esc_attr($clase));
    echo '<input type="hidden" name="action" value="sanmarcos_agenda_guardar">';
    printf('<input type="hidden" name="operacion" value="%s"><input type="hidden" name="id" value="%d">', esc_attr($accion), (int) $id);
    wp_nonce_field('sanmarcos_agenda_guardar');
}

function seleccionar_admin($valores, $seleccion) {
    foreach ($valores as $clave => $etiqueta) {
        printf('<option value="%s" %s>%s</option>', esc_attr($clave), selected($seleccion, $clave, false), esc_html($etiqueta));
    }
}

function formulario_intervalo($vista, $id) {
    $actividad = $vista === 'actividades';
    $fila = $id ? buscar_fila(tabla($vista), $id) : null;
    if ($id && !$fila) {
        echo '<p>Este registro ya no está disponible.</p>';
        return;
    }
    $objeto = $actividad ? 'actividad' : 'turno';
    printf('<h2>%s</h2>', esc_html($id ? "Editar $objeto" : ($actividad ? 'Agregar actividad' : 'Abrir turno')));
    inicio_formulario_admin($actividad ? 'guardar_actividad' : 'guardar_turno', $id);
    ?>
    <table class="form-table" role="presentation"><tbody>
    <?php if ($actividad) : ?>
        <tr><th><label for="sm-titulo">Título</label></th><td><input id="sm-titulo" name="titulo" class="regular-text" maxlength="150" required value="<?php echo esc_attr($fila['titulo'] ?? ''); ?>"></td></tr>
    <?php endif; ?>
    <tr><th><label for="sm-tipo">Tipo</label></th><td><select id="sm-tipo" name="tipo" required>
        <?php seleccionar_admin($actividad ? tipos_actividad() : tipos_turno(), $fila['tipo'] ?? ''); ?>
    </select></td></tr>
    <?php foreach (['inicio' => 'Inicio', 'fin' => 'Fin'] as $campo => $label) : ?>
        <tr><th><label for="sm-<?php echo esc_attr($campo); ?>"><?php echo esc_html($label); ?></label></th><td>
            <input type="datetime-local" id="sm-<?php echo esc_attr($campo); ?>" name="<?php echo esc_attr($campo); ?>" required value="<?php echo esc_attr(str_replace(' ', 'T', substr($fila[$campo] ?? '', 0, 16))); ?>">
        </td></tr>
    <?php endforeach; ?>
    <tr><th><label for="sm-lugar">Lugar</label></th><td><input id="sm-lugar" name="lugar" class="regular-text" maxlength="150" required value="<?php echo esc_attr($fila['lugar'] ?? ''); ?>"></td></tr>
    <?php if ($actividad) : ?>
        <tr><th><label for="sm-descripcion">Descripción breve</label></th><td><textarea id="sm-descripcion" name="descripcion" class="large-text" rows="3" maxlength="500"><?php echo esc_textarea($fila['descripcion'] ?? ''); ?></textarea></td></tr>
        <tr><th>Disponibilidad</th><td><label><input type="checkbox" name="bloquea" value="1" <?php checked($fila['bloquea'] ?? 0, 1); ?>> Bloquear las reservas que coincidan con esta actividad</label></td></tr>
    <?php else : ?>
        <tr><th>Disponibilidad</th><td><label><input type="checkbox" name="habilitado" value="1" <?php checked($fila['habilitado'] ?? 1, 1); ?>> Ofrecer este turno en el formulario público</label></td></tr>
    <?php endif; ?>
    </tbody></table>
    <?php
    submit_button($actividad ? 'Guardar actividad' : 'Guardar turno', 'primary', 'submit', false);
    if ($id) printf(' <a class="button" href="%s">Salir de la edición</a>', esc_url(enlace_admin($vista)));
    echo '</form>';
}

function boton_accion_admin($accion, $id, $nombre) {
    inicio_formulario_admin($accion, $id, 'sm-agenda-inline');
    printf('<button type="submit" class="button button-small">%s</button></form>', esc_html($nombre));
}

function fecha_admin($fecha) {
    $valor = fecha_exacta($fecha, 'Y-m-d H:i:s');
    return $valor ? $valor->format('d/m/Y H:i') : '';
}

function filas_admin($vista, $pagina, $estado) {
    global $wpdb;
    $tabla = tabla($vista);
    $reservas = tabla('reservas');
    $turnos = tabla('turnos');
    $actividades = tabla('actividades');
    $cantidad = ADMIN_PAGE_SIZE + 1;
    $salto = ($pagina - 1) * ADMIN_PAGE_SIZE;
    if ($vista === 'reservas') {
        return verificar_bd($wpdb->get_results($wpdb->prepare(
            "SELECT r.*, t.inicio, t.fin, t.lugar FROM $reservas r INNER JOIN $turnos t ON t.id = r.turno_id
             WHERE (%s = '' OR r.estado = %s) ORDER BY r.id DESC LIMIT %d OFFSET %d",
            $estado, $estado, $cantidad, $salto
        ), ARRAY_A));
    }
    $ahora = ahora()->format('Y-m-d H:i:s');
    $select = $vista === 'turnos' ? "a.*,
        EXISTS (SELECT 1 FROM $reservas r WHERE r.turno_id = a.id) AS historial,
        EXISTS (SELECT 1 FROM $reservas r WHERE r.turno_activo = a.id) AS reservado,
        EXISTS (SELECT 1 FROM $actividades e WHERE e.bloquea = 1 AND e.inicio < a.fin AND e.fin > a.inicio) AS bloqueado" : 'a.*';
    return verificar_bd($wpdb->get_results($wpdb->prepare(
        "SELECT $select FROM $tabla a
         ORDER BY a.fin >= %s DESC, CASE WHEN a.fin >= %s THEN a.inicio END ASC, a.inicio DESC, a.id DESC LIMIT %d OFFSET %d",
        $ahora, $ahora, $cantidad, $salto
    ), ARRAY_A));
}

function formulario_reprogramar($id) {
    $reserva = buscar_fila(tabla('reservas'), $id);
    if (!$reserva || $reserva['estado'] === 'cancelada') {
        echo '<p>La reserva ya no está activa.</p>';
        return;
    }
    $turnos = turnos_disponibles($reserva['tipo']);
    echo '<h2>Reprogramar reserva</h2>';
    if (!$turnos) {
        echo '<p>No hay otro turno disponible. Abre un horario en la pestaña Turnos.</p>';
        return;
    }
    inicio_formulario_admin('reprogramar', $id);
    printf('<p>Código <strong>%s</strong>. El nuevo horario quedará pendiente de confirmación.</p>', esc_html($reserva['codigo']));
    echo '<p><label for="sm-turno-nuevo">Nuevo horario</label> <select id="sm-turno-nuevo" name="turno_nuevo" required><option value="">Elige el horario</option>';
    $opciones = [];
    foreach ($turnos as $turno) {
        $opciones[$turno['id']] = fecha_admin($turno['inicio']) . ' · ' . $turno['lugar'];
    }
    seleccionar_admin($opciones, '');
    echo '</select></p>';
    submit_button('Guardar nuevo horario', 'primary', 'submit', false);
    printf(' <a class="button" href="%s">Volver a las reservas</a></form>', esc_url(enlace_admin('reservas')));
}

function lista_administracion($vista) {
    $pagina = max(1, min(10000, absint(campo_original($_GET, 'pagina'))));
    $estado = campo_original($_GET, 'estado');
    $estado = isset(estados_reserva()[$estado]) ? $estado : '';
    $filas = filas_admin($vista, $pagina, $estado);
    $siguiente = count($filas) > ADMIN_PAGE_SIZE;
    $ahora = ahora()->format('Y-m-d H:i:s');
    $titulos = ['actividades' => 'Actividades registradas', 'turnos' => 'Turnos registrados', 'reservas' => 'Solicitudes de reserva'];
    printf('<h2>%s</h2>', esc_html($titulos[$vista]));
    if ($vista === 'reservas') : ?>
        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
            <input type="hidden" name="page" value="<?php echo esc_attr(ADMIN_SLUG); ?>"><input type="hidden" name="vista" value="reservas">
            <p><label for="sm-estado">Estado</label> <select id="sm-estado" name="estado">
                <?php seleccionar_admin(['' => 'Todos'] + estados_reserva(), $estado); ?>
            </select> <button type="submit" class="button">Filtrar</button></p>
        </form>
    <?php endif;
    if (!$filas) {
        echo '<p>No hay registros para mostrar.</p>';
    } else {
        ?>
        <div class="sm-agenda-admin-table" tabindex="0" role="region" aria-label="Registros de la agenda">
            <table class="widefat striped"><thead><tr>
                <th scope="col"><?php echo $vista === 'reservas' ? 'Solicitud' : 'Actividad o turno'; ?></th>
                <th scope="col">Fecha y lugar</th><th scope="col">Estado</th><th scope="col">Acciones</th>
            </tr></thead><tbody>
            <?php foreach (array_slice($filas, 0, ADMIN_PAGE_SIZE) as $fila) :
                $id = (int) $fila['id'];
                $futuro = $fila['inicio'] > $ahora;
                ?>
                <tr>
                    <td><?php if ($vista === 'actividades') : ?>
                        <strong><?php echo esc_html($fila['titulo']); ?></strong><br><?php echo esc_html(tipos_actividad()[$fila['tipo']] ?? ''); ?>
                    <?php elseif ($vista === 'turnos') : ?>
                        <strong><?php echo esc_html(tipos_turno()[$fila['tipo']] ?? ''); ?></strong>
                    <?php else : ?>
                        <strong><?php echo esc_html($fila['codigo']); ?></strong> · <?php echo esc_html(tipos_solicitud()[$fila['tipo']] ?? ''); ?><br>
                        <?php if ($fila['contacto']) : ?>
                            <?php echo esc_html($fila['nombre']); ?><br><?php echo esc_html($fila['contacto']); ?>
                            <?php if (!empty($fila['detalle_cita'])) :
                                $detalle = json_decode($fila['detalle_cita'], true) ?: [];
                                $campos = ['para' => 'Solicitada para', 'edad' => 'Rango de edad', 'primera' => 'Primera cita', 'canal' => 'Medio de contacto'];
                                ?>
                                <details><summary>Datos de la cita</summary><ul>
                                <?php foreach (opciones_citas() as $campo => $opciones) :
                                    $valor = $opciones[$detalle[$campo] ?? ''] ?? '';
                                    if ($valor) printf('<li>%s: %s</li>', esc_html($campos[$campo]), esc_html($valor));
                                endforeach; ?>
                                <?php if (!empty($detalle['distrito'])) printf('<li>Distrito: %s</li>', esc_html($detalle['distrito'])); ?>
                                <?php if (!empty($detalle['consentimiento'])) printf('<li>Autorización registrada al recibir la solicitud (%s).</li>', esc_html($detalle['consentimiento'])); ?>
                                </ul></details>
                            <?php endif; ?>
                        <?php else : ?>
                            Datos de contacto retirados.
                        <?php endif; ?>
                    <?php endif; ?></td>
                    <td><?php echo esc_html(fecha_admin($fila['inicio']) . ' — ' . fecha_admin($fila['fin'])); ?><br><?php echo esc_html($fila['lugar']); ?></td>
                    <td><?php if ($vista === 'actividades') : ?>
                        <?php echo $fila['bloquea'] ? 'Bloquea reservas' : 'Publicada'; ?>
                    <?php elseif ($vista === 'turnos') : ?>
                        <?php if (!$futuro) : ?>Pasado
                        <?php elseif ($fila['reservado']) : ?>Ocupado
                        <?php elseif (!$fila['habilitado']) : ?>Deshabilitado
                        <?php elseif ($fila['bloqueado']) : ?>Bloqueado por actividad
                        <?php else : ?>Disponible
                        <?php endif; ?>
                    <?php else : ?>
                        <?php echo esc_html(estados_reserva()[$fila['estado']] ?? ''); ?>
                    <?php endif; ?></td>
                    <td><?php if ($vista === 'actividades' || ($vista === 'turnos' && !$fila['historial'] && $futuro)) : ?>
                        <a class="button button-small" href="<?php echo esc_url(enlace_admin($vista, ['editar' => $id])); ?>">Editar</a>
                    <?php endif;
                    if ($vista === 'actividades') {
                        echo '<details class="sm-agenda-inline"><summary>Eliminar</summary>';
                        boton_accion_admin('eliminar_actividad', $id, 'Eliminar esta actividad');
                        echo '</details>';
                    } elseif ($vista === 'turnos' && !$fila['reservado'] && $futuro) {
                        boton_accion_admin($fila['habilitado'] ? 'deshabilitar' : 'habilitar', $id, $fila['habilitado'] ? 'Deshabilitar' : 'Habilitar');
                    } elseif ($vista === 'reservas' && $fila['estado'] !== 'cancelada') {
                        if ($futuro) {
                            if ($fila['estado'] === 'pendiente') boton_accion_admin('confirmar', $id, 'Confirmar');
                            printf('<a class="button button-small" href="%s">Reprogramar</a> ', esc_url(enlace_admin($vista, ['reprogramar' => $id])));
                        }
                        echo '<details class="sm-agenda-inline"><summary>Cancelar</summary>';
                        boton_accion_admin('cancelar', $id, 'Cancelar la reserva');
                        echo '</details>';
                    }
                    if ($vista === 'reservas' && $fila['contacto'] && ($fila['estado'] === 'cancelada' || $fila['fin'] <= $ahora)) {
                        echo '<details class="sm-agenda-inline"><summary>Retirar datos de contacto</summary>';
                        boton_accion_admin('retirar_contacto', $id, 'Retirar nombre y contacto');
                        echo '</details>';
                    } ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>
        <?php
    }
    if ($pagina > 1 || $siguiente) {
        echo '<p>';
        if ($pagina > 1) printf('<a class="button" href="%s">Página anterior</a> ', esc_url(enlace_admin($vista, ['pagina' => $pagina - 1, 'estado' => $estado])));
        if ($siguiente) printf('<a class="button" href="%s">Página siguiente</a>', esc_url(enlace_admin($vista, ['pagina' => $pagina + 1, 'estado' => $estado])));
        echo '</p>';
    }
}

function mostrar_administracion() {
    if (!current_user_can(CAPABILITY)) {
        wp_die('Tu cuenta no tiene acceso a la agenda.', '', ['response' => 403]);
    }
    global $wpdb;
    $suprimir = $wpdb->suppress_errors(true);
    $vistas = ['actividades' => 'Actividades', 'turnos' => 'Turnos', 'reservas' => 'Reservas'];
    $vista = campo_original($_GET, 'vista');
    $vista = isset($vistas[$vista]) ? $vista : 'actividades';
    echo '<div class="wrap"><h1>Agenda parroquial</h1><style>.sm-agenda-admin-table{overflow-x:auto}.sm-agenda-inline{display:inline-block;vertical-align:top;margin:0 3px 6px}.sm-agenda-inline summary{color:#2271b1;cursor:pointer}.sm-agenda-admin-table td{min-width:9rem}</style>';
    $token = campo_original($_GET, 'aviso');
    if (preg_match('/\A[a-zA-Z0-9]{16}\z/', $token)) {
        $clave = 'sm_agenda_' . get_current_user_id() . '_' . $token;
        $aviso = get_transient($clave);
        if ($aviso) {
            printf('<div class="notice %s"><p>%s</p></div>', $aviso['error'] ? 'notice-error' : 'notice-success', esc_html($aviso['mensaje']));
            delete_transient($clave);
        }
    }
    echo '<nav class="nav-tab-wrapper" aria-label="Gestión de agenda">';
    foreach ($vistas as $clave => $etiqueta) {
        printf('<a href="%s" class="nav-tab%s"%s>%s</a>', esc_url(enlace_admin($clave)), $clave === $vista ? ' nav-tab-active' : '', $clave === $vista ? ' aria-current="page"' : '', esc_html($etiqueta));
    }
    echo '</nav><p>Horarios de Lima, Perú.</p>';
    if ($vista === 'reservas') {
        printf('<p><a class="button" href="%s">Descargar citas para Google Sheets (CSV)</a></p>', esc_url(wp_nonce_url(admin_url('admin-post.php?action=sanmarcos_citas_csv'), 'sanmarcos_citas_csv')));
    }
    try {
        if ($vista !== 'reservas') {
            formulario_intervalo($vista, absint(campo_original($_GET, 'editar')));
        } elseif ($id = absint(campo_original($_GET, 'reprogramar'))) {
            formulario_reprogramar($id);
        }
        lista_administracion($vista);
    } catch (RuntimeException $error) {
        echo '<div class="notice notice-error"><p>La agenda no está disponible por el momento.</p></div>';
    } finally {
        $wpdb->suppress_errors($suprimir);
    }
    echo '</div>';
}
