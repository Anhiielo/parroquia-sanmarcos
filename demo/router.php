<?php

namespace SanMarcos\VistaLocal;

if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

const WEBSITE = '/www.psanmarcos.com';
const AGENDA = WEBSITE . '/agenda-digital/index.html';
const API = '/_agenda/api/';
const INTEGRATION = '/_agenda/';

header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

function salida($status, $text) {
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $text;
    exit;
}

function ruta_wordpress() {
    $folder = getenv('SAN_MARCOS_WORDPRESS');
    if (!$folder || !is_file($folder . '/wp-load.php')) {
        salida(503, 'Indica la carpeta del WordPress de prueba en SAN_MARCOS_WORDPRESS.');
    }
    return $folder . '/wp-load.php';
}

function verificar_wordpress() {
    $hosts = ['localhost', '127.0.0.1', '::1', '[::1]'];
    if (!in_array(wp_parse_url(home_url(), PHP_URL_HOST), $hosts, true) || !in_array(wp_parse_url(site_url(), PHP_URL_HOST), $hosts, true)) {
        salida(503, 'Usa una instalación de WordPress local para esta vista.');
    }
    if (!function_exists('SanMarcos\\Agenda\\tipos_actividad')) {
        salida(503, 'Activa el plugin Agenda Parroquial San Marcos en el WordPress de prueba.');
    }
}

function modulo() {
    $id = 'calendario-y-reservas';
    $rutas = [];
    foreach (['actividades', 'turnos', 'reservas'] as $nombre) {
        $rutas[$nombre] = API . $nombre;
    }
    ob_start();
    require __DIR__ . '/../plugin/san-marcos-agenda/templates/agenda.php';
    return '<div id="calendario-y-reservas">' . ob_get_clean() . '</div>';
}

function insertar($html, $marca, $fragmento) {
    $posicion = strpos($html, $marca);
    if ($posicion === false) {
        salida(500, 'La estructura de la página no coincide con la captura de referencia.');
    }
    return substr_replace($html, $fragmento . "\n", $posicion, 0);
}

function html_del_sitio($file, $path) {
    $html = file_get_contents($file);
    // Los formularios archivados usan la configuración de Elementor del sitio oficial.
    $html = str_replace([
        'https:\/\/www.psanmarcos.com\/wp-admin\/admin-ajax.php',
        'https:\/\/www.parroquiasanmarcos.com\/wp-admin\/admin-ajax.php',
        'https://www.psanmarcos.com/wp-admin/admin-ajax.php',
        'https://www.parroquiasanmarcos.com/wp-admin/admin-ajax.php',
        '/wp-admin/admin-ajax.php',
    ], '/_agenda/formulario-copia', $html);

    if ($path === WEBSITE . '/index.html') {
        $href = AGENDA . '#calendario-y-reservas';
        $acceso = '<section class="sm-demo-acceso" aria-label="Calendario y reservas">'
            . '<div><strong>Calendario y reservas</strong><p>Consulta las actividades y solicita un turno de misa.</p></div>'
            . '<a href="' . $href . '">Abrir Agenda Digital</a></section>';
        $html = insertar($html, '</head>', '<link rel="stylesheet" href="/_agenda/acceso.css">');
        return insertar($html, '<section class="elementor-section elementor-top-section elementor-element elementor-element-cdcea60', $acceso);
    }
    if ($path === AGENDA) {
        $html = insertar($html, '</head>', '<link rel="stylesheet" href="/_agenda/agenda.css"><script src="/_agenda/agenda.js" defer></script>');
        return insertar($html, '</div><!-- .entry-content .clear -->', modulo());
    }
    return $html;
}

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
if ($path === '/') {
    header('Location: ' . WEBSITE . '/', true, 302);
    exit;
}

$es_api = preg_match('~^' . API . '(actividades|turnos|reservas)$~D', $path, $ruta_api);
if ($es_api || in_array($path, [AGENDA, WEBSITE . '/agenda-digital/'], true)) {
    require_once ruta_wordpress();
    verificar_wordpress();
}
if ($es_api) {
    $GLOBALS['wp']->query_vars['rest_route'] = '/' . \SanMarcos\Agenda\REST_NAMESPACE . '/' . $ruta_api[1];
    rest_api_loaded();
    salida(404, 'No se encontró la ruta de la agenda.');
}

if ($path === INTEGRATION . 'formulario-copia') {
    http_response_code(400);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['success' => false, 'data' => ['message' => 'El formulario original está desactivado en la vista local.']], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    salida(405, 'Esta dirección solo muestra contenido de la copia.');
}

$assets = [
    INTEGRATION . 'acceso.css' => __DIR__ . '/acceso.css',
    INTEGRATION . 'agenda.css' => __DIR__ . '/../plugin/san-marcos-agenda/assets/agenda.css',
    INTEGRATION . 'agenda.js' => __DIR__ . '/../plugin/san-marcos-agenda/assets/agenda.js',
];
if (isset($assets[$path])) {
    header('Content-Type: ' . (substr($path, -3) === '.js' ? 'application/javascript' : 'text/css') . '; charset=UTF-8');
    readfile($assets[$path]);
    exit;
}

$parts = explode('/', substr($path, 1));
if (!in_array($parts[0], ['www.psanmarcos.com', 'static.addtoany.com'], true) || in_array('..', $parts, true) || strpos($path, '\\') !== false || strpos($path, "\0") !== false) {
    salida(404, 'Esta página no está en la captura.');
}
$base = realpath(getenv('SAN_MARCOS_BASE') ?: __DIR__ . '/../base-httrack');
if (!$base) {
    salida(503, 'No se encontró la captura de la web base.');
}
$candidate = $base . $path;
if (is_dir($candidate)) {
    if (substr($path, -1) !== '/') {
        header('Location: ' . str_replace('%2F', '/', rawurlencode($path)) . '/', true, 302);
        exit;
    }
    $path .= 'index.html';
    $candidate .= 'index.html';
}
$file = realpath($candidate);
if (!$file || !is_file($file) || strpos($file, $base . DIRECTORY_SEPARATOR) !== 0) {
    salida(404, 'Esta página no está en la captura.');
}

$types = [
    'html' => 'text/html; charset=UTF-8', 'css' => 'text/css; charset=UTF-8', 'js' => 'application/javascript; charset=UTF-8',
    'json' => 'application/json; charset=UTF-8', 'svg' => 'image/svg+xml', 'png' => 'image/png',
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
    'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'eot' => 'application/vnd.ms-fontobject',
];
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
if (!isset($types[$ext])) {
    salida(404, 'Este archivo no forma parte de la vista previa.');
}
header('Content-Type: ' . $types[$ext]);
if ($ext === 'html') {
    echo html_del_sitio($file, $path);
} else {
    readfile($file);
}
