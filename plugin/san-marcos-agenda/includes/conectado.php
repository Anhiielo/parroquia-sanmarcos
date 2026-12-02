<?php

namespace SanMarcos\Agenda;

defined('ABSPATH') || exit;

const VERSION_CONSENTIMIENTO = 'smc-1';

function opciones_citas() {
    return [
        'para' => ['propia' => 'Para mí', 'familiar' => 'Para un familiar', 'otra' => 'Para otra persona'],
        'edad' => ['menor' => 'Menor de 18 años', '18-29' => '18 a 29 años', '30-59' => '30 a 59 años', '60+' => '60 años o más'],
        'primera' => ['si' => 'Sí', 'no' => 'No'],
        'canal' => ['telefono' => 'Llamada telefónica', 'whatsapp' => 'WhatsApp', 'correo' => 'Correo electrónico'],
    ];
}

function api_citas($peticion) {
    $datos = $peticion->get_json_params() ?: [];
    $tipo = $datos['tipo'] ?? '';
    $turno = filter_var($datos['turno_id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $fecha = $datos['fecha'] ?? '';
    $solicitud = $datos['solicitud'] ?? '';
    if (!empty($datos['sitio']) || !is_string($tipo) || !isset(servicios_cita()[$tipo]) || !$turno || !fecha_exacta($fecha, 'Y-m-d') || !is_string($solicitud) || !preg_match('/\A[a-f0-9]{32}\z/', $solicitud)) {
        return error_agenda('cita_invalida', 'Elige un servicio, una fecha y un turno válido.');
    }
    if (($datos['consentimiento'] ?? '') !== VERSION_CONSENTIMIENTO) {
        return error_agenda('consentimiento_requerido', 'Autoriza el uso de tus datos para coordinar la cita.');
    }
    $nombres = texto($datos['nombre'] ?? '', 49);
    $apellidos = texto($datos['apellidos'] ?? '', 50);
    $contacto = texto($datos['contacto'] ?? '', 150);
    $distrito = texto($datos['distrito'] ?? '', 80);
    $detalle = ['nombres' => $nombres, 'apellidos' => $apellidos, 'distrito' => $distrito, 'consentimiento' => VERSION_CONSENTIMIENTO];
    foreach (opciones_citas() as $campo => $opciones) {
        $valor = $datos[$campo] ?? '';
        $opcional = in_array($campo, ['edad', 'primera'], true);
        if (!is_string($valor) || (!isset($opciones[$valor]) && !($opcional && $valor === ''))) {
            return error_agenda('opcion_invalida', 'Revisa las opciones seleccionadas en el formulario.');
        }
        $detalle[$campo] = $valor;
    }
    $contacto_valido = $detalle['canal'] === 'correo' ? is_email($contacto) : telefono_valido($contacto);
    if (!$nombres || !$apellidos || !$contacto_valido) {
        return error_agenda('contacto_invalido', 'Revisa tus nombres, apellidos y el dato de contacto según el medio elegido.');
    }

    return respuesta_reserva(registrar_reserva([
        'tipo' => $tipo, 'turno_id' => $turno, 'nombre' => "$nombres $apellidos", 'contacto' => $contacto,
        'solicitud' => $solicitud, 'detalle_cita' => wp_json_encode($detalle),
    ], $fecha));
}

function categorias_necesidades() {
    return ['alimentos' => 'Alimentos no perecibles', 'utiles' => 'Útiles escolares y de escritorio'];
}

function panel_necesidades($mes) {
    return get_option('sm_agenda_necesidades_' . $mes, [
        'mes' => $mes, 'publicado' => false, 'actualizado' => '', 'nota' => '', 'items' => [],
    ]);
}

function api_necesidades($peticion) {
    $mes = $peticion->get_param('mes') ?? ahora()->format('Y-m');
    if (!fecha_exacta($mes, 'Y-m')) {
        return error_agenda('mes_invalido', 'Elige un mes válido.');
    }
    $panel = panel_necesidades($mes);
    return respuesta_publica($panel['publicado'] ? $panel : ['mes' => $mes, 'publicado' => false, 'items' => []]);
}

function mostrar_necesidades_admin() {
    if (!current_user_can(CAP_PASTORAL)) {
        wp_die('Tu cuenta no tiene acceso a este panel.', '', ['response' => 403]);
    }
    $mes = campo_original($_GET, 'mes');
    $mes = fecha_exacta($mes, 'Y-m') ? $mes : ahora()->format('Y-m');
    $panel = panel_necesidades($mes);
    $aviso = campo_original($_GET, 'resultado');
    echo '<div class="wrap"><h1>Necesidades del mes</h1><p>Publica la lista validada por Pastoral Social. Usa una línea por producto con el formato <code>Producto | Cantidad solicitada | Detalle opcional</code>.</p>';
    if (in_array($aviso, ['guardado', 'invalido'], true)) {
        printf('<div class="notice %s"><p>%s</p></div>', $aviso === 'guardado' ? 'notice-success' : 'notice-error', $aviso === 'guardado' ? 'Cambios guardados.' : 'Revisa el mes, la publicación y el formato de cada línea.');
    }
    ?>
    <form method="get"><input type="hidden" name="page" value="san-marcos-necesidades">
        <label>Mes para editar <input type="month" name="mes" value="<?php echo esc_attr($mes); ?>" required></label>
        <button type="submit" class="button">Abrir mes</button>
    </form>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="sanmarcos_necesidades">
        <input type="hidden" name="mes" value="<?php echo esc_attr($mes); ?>">
        <?php wp_nonce_field('sanmarcos_necesidades'); ?>
        <table class="form-table" role="presentation"><tbody>
        <?php foreach (categorias_necesidades() as $categoria => $nombre) :
            $lineas = [];
            foreach ($panel['items'] as $item) {
                if ($item['categoria'] === $categoria) {
                    $lineas[] = implode(' | ', array_filter([$item['nombre'], $item['cantidad'], $item['detalle']], 'strlen'));
                }
            }
            ?>
            <tr><th><label for="sm-<?php echo esc_attr($categoria); ?>"><?php echo esc_html($nombre); ?></label></th><td><textarea id="sm-<?php echo esc_attr($categoria); ?>" name="<?php echo esc_attr($categoria); ?>" class="large-text" rows="6" maxlength="6000"><?php echo esc_textarea(implode("\n", $lineas)); ?></textarea></td></tr>
        <?php endforeach; ?>
        <tr><th><label for="sm-necesidades-nota">Indicaciones públicas</label></th><td><textarea id="sm-necesidades-nota" name="nota" class="large-text" rows="3" maxlength="300"><?php echo esc_textarea($panel['nota']); ?></textarea></td></tr>
        <tr><th>Visibilidad</th><td><label><input type="checkbox" name="publicado" value="1" <?php checked($panel['publicado']); ?>> Publicar este mes</label></td></tr>
        </tbody></table>
        <?php submit_button('Guardar panel'); ?>
    </form></div>
    <?php
}

function guardar_necesidades_admin() {
    if (!current_user_can(CAP_PASTORAL)) {
        wp_die('Tu cuenta no tiene acceso a este panel.', '', ['response' => 403]);
    }
    check_admin_referer('sanmarcos_necesidades');
    $mes = campo_original($_POST, 'mes');
    $valido = (bool) fecha_exacta($mes, 'Y-m');
    $publicado = campo_original($_POST, 'publicado') === '1';
    $items = [];
    foreach (categorias_necesidades() as $categoria => $nombre_categoria) {
        $contenido = campo_original($_POST, $categoria);
        if (strlen($contenido) > 24000) {
            $valido = false;
            break;
        }
        foreach (preg_split('/\R/u', $contenido) ?: [] as $linea) {
            if (trim($linea) === '') continue;
            [$nombre, $cantidad, $detalle] = array_pad(explode('|', $linea, 3), 3, '');
            $nombre = texto($nombre, 100);
            $cantidad = texto($cantidad, 48);
            $detalle = texto(str_replace('|', ' ', $detalle), 150);
            $valido = $valido && $nombre !== '' && $cantidad !== '' && count($items) < 80;
            $items[] = ['categoria' => $categoria, 'nombre' => $nombre, 'cantidad' => $cantidad, 'detalle' => $detalle];
        }
    }
    $valido = $valido && (!$publicado || $items);
    if ($valido) {
        update_option('sm_agenda_necesidades_' . $mes, [
            'mes' => $mes, 'publicado' => $publicado, 'actualizado' => ahora()->format('Y-m-d'),
            'nota' => texto(campo_original($_POST, 'nota'), 300, true), 'items' => $items,
        ], false);
    }
    wp_safe_redirect(add_query_arg(['page' => 'san-marcos-necesidades', 'mes' => fecha_exacta($mes, 'Y-m') ? $mes : '', 'resultado' => $valido ? 'guardado' : 'invalido'], admin_url('admin.php')));
    exit;
}

function citas_para_registro($desde = '') {
    global $wpdb;
    $reservas = tabla('reservas');
    $turnos = tabla('turnos');
    [$a, $b, $c, $d] = array_keys(servicios_cita());
    return verificar_bd($wpdb->get_results($wpdb->prepare(
        "SELECT r.codigo, r.tipo, r.estado, r.nombre, r.contacto, r.creada, r.detalle_cita, t.inicio, t.fin, t.lugar
         FROM $reservas r INNER JOIN $turnos t ON t.id = r.turno_id
         WHERE r.tipo IN (%s, %s, %s, %s) AND (%s = '' OR r.creada >= %s)
         ORDER BY r.id DESC LIMIT 2000",
        $a, $b, $c, $d, $desde, $desde
    ), ARRAY_A));
}

function api_sincronizacion($peticion = null) {
    return leer_agenda(static function () use ($peticion) {
        $turnos = [];
        foreach (servicios_cita() as $tipo => $etiqueta) {
            foreach (turnos_disponibles($tipo) as $turno) {
                $turnos[] = para_navegador($turno + ['tipo' => $tipo]);
            }
        }
        $datos = ['servicios' => servicios_cita(), 'tipos_reserva' => tipos_reserva(), 'estados' => estados_reserva(),
            'opciones' => opciones_citas(), 'consentimiento' => VERSION_CONSENTIMIENTO, 'turnos' => $turnos];
        if (!$peticion || $peticion->get_param('solo_turnos') !== '1') {
            $datos['citas'] = array_map(__NAMESPACE__ . '\\para_navegador', citas_para_registro(ahora()->modify('-180 days')->format('Y-m-d H:i:s')));
        }
        return respuesta_publica($datos);
    });
}

function api_historial($peticion) {
    $cursor = $peticion->get_param('antes_de');
    $antes_de = $cursor === null ? null : filter_var($cursor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($antes_de === false) {
        return error_agenda('cursor_invalido', 'La referencia de página no es válida.');
    }

    return leer_agenda(static function () use ($antes_de) {
        global $wpdb;
        $reservas = tabla('reservas');
        $turnos = tabla('turnos');
        $pagina = 250;
        $filtro = $antes_de === null ? '' : $wpdb->prepare('WHERE r.id < %d', $antes_de);
        $filas = verificar_bd($wpdb->get_results($wpdb->prepare(
            "SELECT r.id, r.codigo, r.tipo, r.estado, r.nombre, r.contacto, r.creada, r.detalle_cita, t.inicio, t.fin, t.lugar
             FROM $reservas r INNER JOIN $turnos t ON t.id = r.turno_id $filtro
             ORDER BY r.id DESC LIMIT %d", $pagina + 1
        ), ARRAY_A));
        $siguiente = null;
        if (count($filas) > $pagina) {
            array_pop($filas);
            $siguiente = (string) end($filas)['id'];
        }
        return respuesta_publica(['solicitudes' => array_map(static function ($fila) {
            unset($fila['id']);
            return para_navegador($fila);
        }, $filas), 'siguiente' => $siguiente]);
    });
}

function descargar_citas_csv() {
    if (!current_user_can(CAPABILITY)) {
        wp_die('Tu cuenta no tiene acceso a las citas.', '', ['response' => 403]);
    }
    check_admin_referer('sanmarcos_citas_csv');
    $filas = citas_para_registro();
    nocache_headers();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="citas-san-marcos.csv"');
    $salida = fopen('php://output', 'w');
    fwrite($salida, "\xEF\xBB\xBF");
    fputcsv($salida, ['Código', 'Servicio', 'Estado', 'Nombre', 'Contacto', 'Medio', 'Inicio (Lima)', 'Fin (Lima)', 'Lugar', 'Solicitud (Lima)', 'Autorización'], ',', '"', '');
    foreach ($filas as $fila) {
        $detalle = json_decode($fila['detalle_cita'] ?? '', true) ?: [];
        $campos = [$fila['codigo'], servicios_cita()[$fila['tipo']], estados_reserva()[$fila['estado']], $fila['nombre'], $fila['contacto'], opciones_citas()['canal'][$detalle['canal'] ?? ''] ?? '', $fila['inicio'], $fila['fin'], $fila['lugar'], $fila['creada'], $detalle['consentimiento'] ?? ''];
        fputcsv($salida, array_map(static function ($campo) {
            return preg_match('/^\s*[=+\-@\t\r\n]/u', $campo) ? "'" . $campo : $campo;
        }, $campos), ',', '"', '');
    }
    fclose($salida);
    exit;
}
