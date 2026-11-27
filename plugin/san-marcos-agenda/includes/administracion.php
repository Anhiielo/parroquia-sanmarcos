<?php

namespace SanMarcos\Agenda;

use RuntimeException;

defined('ABSPATH') || exit;

const ADMIN_SLUG = 'san-marcos-agenda';

function registrar_menu() {
    add_menu_page('Agenda parroquial', 'Agenda parroquial', CAPABILITY, ADMIN_SLUG, __NAMESPACE__ . '\\mostrar_administracion', 'dashicons-calendar-alt', 28);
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


function guardar_cambio_admin() {
    if (!current_user_can(CAPABILITY)) {
        wp_die('Tu cuenta no tiene acceso a la agenda.', '', ['response' => 403]);
    }
    check_admin_referer('sanmarcos_agenda_guardar');
    $id = absint(campo_original($_POST, 'id'));
    $operacion = campo_original($_POST, 'operacion');
    if ($operacion === 'eliminar_actividad') {
        aviso_admin(eliminar_actividad($id), 'actividades', []);
    }
    if ($operacion !== 'guardar_actividad') {
        wp_die('La acción solicitada no existe.', '', ['response' => 400]);
    }
    $inicio = fecha_exacta(campo_original($_POST, 'inicio'), 'Y-m-d\TH:i');
    $fin = fecha_exacta(campo_original($_POST, 'fin'), 'Y-m-d\TH:i');
    $lugar = texto(campo_original($_POST, 'lugar'), 150);
    $titulo = texto(campo_original($_POST, 'titulo'), 150);
    $tipo = campo_original($_POST, 'tipo');
    $descripcion = texto(campo_original($_POST, 'descripcion'), 500, true);
    $resultado = error_agenda('actividad_invalida', 'Revisa el título, el tipo, las fechas y el lugar.');
    if ($titulo && isset(tipos_actividad()[$tipo]) && $inicio && $fin && $inicio < $fin && $lugar) {
        $resultado = guardar_actividad($id, [
            'inicio' => $inicio->format('Y-m-d H:i:s'), 'fin' => $fin->format('Y-m-d H:i:s'),
            'lugar' => $lugar, 'titulo' => $titulo, 'tipo' => $tipo, 'descripcion' => $descripcion,
        ]);
    }
    aviso_admin($resultado, 'actividades', $id && is_wp_error($resultado) ? ['editar' => $id] : []);
}

function mostrar_administracion() {
    if (!current_user_can(CAPABILITY)) {
        wp_die('Tu cuenta no tiene acceso a la agenda.', '', ['response' => 403]);
    }
    global $wpdb;
    echo '<div class="wrap"><h1>Agenda parroquial</h1><p>Horarios de Lima, Perú.</p>';
    $token = campo_original($_GET, 'aviso');
    if (preg_match('/\A[a-zA-Z0-9]{16}\z/', $token)) {
        $clave = 'sm_agenda_' . get_current_user_id() . '_' . $token;
        $aviso = get_transient($clave);
        if ($aviso) {
            printf('<div class="notice %s"><p>%s</p></div>', $aviso['error'] ? 'notice-error' : 'notice-success', esc_html($aviso['mensaje']));
            delete_transient($clave);
        }
    }
    try {
        formulario_intervalo('actividades', absint(campo_original($_GET, 'editar')));
        $tabla = tabla('actividades');
        $filas = verificar_bd($wpdb->get_results("SELECT * FROM $tabla ORDER BY inicio DESC, id DESC LIMIT 100", ARRAY_A));
        echo '<h2>Actividades registradas</h2><ul>';
        foreach ($filas as $fila) {
            $id = (int) $fila['id'];
            printf('<li><strong>%s</strong> · %s · %s <a class="button button-small" href="%s">Editar</a>',
                esc_html($fila['titulo']), esc_html(fecha_admin($fila['inicio'])), esc_html($fila['lugar']),
                esc_url(enlace_admin('actividades', ['editar' => $id])));
            echo '<details><summary>Eliminar</summary>';
            boton_accion_admin('eliminar_actividad', $id, 'Eliminar esta actividad');
            echo '</details></li>';
        }
        echo '</ul>';
    } catch (RuntimeException $error) {
        echo '<p>La agenda no está disponible por el momento.</p>';
    }
    echo '</div>';
}
