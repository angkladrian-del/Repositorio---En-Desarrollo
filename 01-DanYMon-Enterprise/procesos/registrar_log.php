<?php
// procesos/registrar_log.php - Endpoint AJAX para registrar clics y eventos de interfaz en logs
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

require_once __DIR__ . '/../logs/logger.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido.']);
    exit;
}

validarFetchMetadataSegura(true);

// Requerir sesión autenticada para evitar inundación de logs por bots anónimos
if (!isset($_SESSION['usuario'])) {
    http_response_code(204);
    exit;
}

// Rate limiting elemental en sesión para prevenir inundación de disco (DoS)
$ahora = time();
if (!isset($_SESSION['log_rate_contador'])) {
    $_SESSION['log_rate_contador'] = 0;
    $_SESSION['log_rate_ventana']  = $ahora;
}

if ($ahora - $_SESSION['log_rate_ventana'] > 60) {
    $_SESSION['log_rate_contador'] = 0;
    $_SESSION['log_rate_ventana']  = $ahora;
}

$_SESSION['log_rate_contador']++;
if ($_SESSION['log_rate_contador'] > 40) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Demasiadas solicitudes de registro.']);
    exit;
}

// Permitir peticiones POST JSON o form-data
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

// Sanitizar y limitar longitud de campos para evitar inyecciones o desbordamiento de disco
$seccion = mb_substr(strip_tags(trim($input['seccion'] ?? 'General')), 0, 80);
$boton   = mb_substr(strip_tags(trim($input['boton'] ?? 'Clic')), 0, 80);
$detallesCrudos = $input['detalles'] ?? [];

$detalles = [];
if (is_array($detallesCrudos)) {
    $contador = 0;
    foreach ($detallesCrudos as $k => $v) {
        if ($contador++ >= 15) break; // Limitar número de claves
        $kLimpio = mb_substr(strip_tags((string)$k), 0, 50);
        $vLimpio = is_scalar($v) ? mb_substr(strip_tags((string)$v), 0, 200) : '[Estructura compleja]';
        $detalles[$kLimpio] = $vLimpio;
    }
}

$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));

// Seguridad estricta: Solo sesiones autenticadas de Administrador pueden escribir en los logs administrativos
if ($esAdmin) {
    StockMasterLogger::admin($seccion, $boton, $detalles);
} else {
    StockMasterLogger::user($seccion, $boton, $detalles);
}

echo json_encode(['success' => true]);
