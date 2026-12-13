<?php
/**
 * procesos/webhook_mercadopago.php — Receptor Asíncrono Blindado de Webhooks de Pasarela de Pagos
 * StockMaster Enterprise — Seguridad E-Commerce:
 *   • Fail-Closed (503 si MP_WEBHOOK_SECRET no está configurado en entorno)
 *   • Verificación HMAC-SHA256 oficial (`x-signature`: ts=...,v1=...) con ventana anti-replay de 300s
 *   • Idempotencia estricta en base de datos (`verificarIdempotenciaWebhook`)
 *   • Verificación Server-to-Server (Anti-SSRF + DNS Pinning) sin confiar jamás en el cuerpo entrante
 */

declare(strict_types=1);

require_once __DIR__ . '/../auth/entorno.php';
require_once __DIR__ . '/../auth/seguridad.php';
require_once __DIR__ . '/../logs/logger.php';

aplicarCabecerasAntiCacheDinamico();
header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
    exit;
}

// 1. Fail-Closed: exigir secreto oficial de webhook configurado en entorno
$webhookSecret = trim((string)leerVariableEntorno('MP_WEBHOOK_SECRET', ''));
if ($webhookSecret === '' || esValorCredencialInvalido($webhookSecret)) {
    StockMasterLogger::app('WARNING', 'Webhook Pagos', 'Rechazado (Fail-Closed): MP_WEBHOOK_SECRET no configurado');
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Webhook de pasarela deshabilitado en modo demostración (Fail-Closed).']);
    exit;
}

// 2. Leer carga útil acotada (máx. 256 KB) y cabeceras oficiales de firma
$rawBody = (string)file_get_contents('php://input', false, null, 0, 262144);
$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Payload JSON inválido.']);
    exit;
}

$xSignature = trim((string)($_SERVER['HTTP_X_SIGNATURE'] ?? ''));
$xRequestId = trim((string)($_SERVER['HTTP_X_REQUEST_ID'] ?? ''));
$dataId     = trim((string)($_GET['data_id'] ?? ($_GET['data.id'] ?? ($payload['data']['id'] ?? ''))));
$tipoEvento = strtolower(trim((string)($payload['type'] ?? ($_GET['type'] ?? ($payload['topic'] ?? '')))));
$accionEv   = strtolower(trim((string)($payload['action'] ?? 'payment.updated')));

// 3. Validación criptográfica HMAC-SHA256 oficial + ventana anti-replay (300s)
if (!validarFirmaWebhookMercadoPago($xSignature, $xRequestId, $dataId, $webhookSecret, 300)) {
    StockMasterLogger::app('WARNING', 'Webhook Pagos', 'Firma HMAC-SHA256 x-signature inválida o expirada', [
        'ip'         => obtenerIpCliente(),
        'request_id' => $xRequestId,
        'data_id'    => $dataId,
    ]);
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Firma de webhook inválida.']);
    exit;
}

if ($tipoEvento !== '' && !in_array($tipoEvento, ['payment', 'payments'], true)) {
    http_response_code(200);
    echo json_encode(['ok' => true, 'ignorado' => true]);
    exit;
}

$paymentId = preg_replace('/[^0-9]/', '', $dataId) ?? '';
if ($paymentId === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Identificador de pago ausente.']);
    exit;
}

// 4. Conectar BD y aplicar idempotencia estricta Fail-Closed
require_once __DIR__ . '/../auth/conexion.php';
if (!isset($conexion) || !($conexion instanceof mysqli) || $conexion->connect_error) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Base de datos temporalmente no disponible.']);
    exit;
}

$eventoIdUnico = 'mp_' . $paymentId . '_' . ($xRequestId !== '' ? substr(hash('sha256', $xRequestId), 0, 24) : $accionEv);
if (!verificarIdempotenciaWebhook($conexion, $eventoIdUnico, 'mercadopago')) {
    http_response_code(200);
    echo json_encode(['ok' => true, 'duplicado' => true]);
    exit;
}

// 5. Verificación Server-to-Server contra API oficial (Anti-SSRF con DNS Pinning)
$accessToken = trim((string)leerVariableEntorno('MP_ACCESS_TOKEN', ''));
if ($accessToken === '' || esValorCredencialInvalido($accessToken)) {
    http_response_code(202);
    echo json_encode(['ok' => true, 'modo' => 'verificacion_firma_ok_sin_token_s2s', 'payment_id' => $paymentId]);
    exit;
}

$urlApi = 'https://api.mercadopago.com/v1/payments/' . rawurlencode($paymentId);
$respApi = ejecutarPeticionHttpSegura($urlApi, [
    'method'  => 'GET',
    'timeout' => 8,
    'headers' => [
        'Authorization: Bearer ' . $accessToken,
        'Accept: application/json',
    ],
]);

if ($respApi === null) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'No se pudo verificar el estado del pago con el proveedor.']);
    exit;
}

$pago = json_decode($respApi, true);
if (!is_array($pago) || empty($pago['status'])) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'Respuesta de verificación S2S inválida.']);
    exit;
}

StockMasterLogger::app('INFO', 'Webhook Pagos', 'Evento verificado S2S correctamente', [
    'payment_id' => $paymentId,
    'status'     => (string)$pago['status'],
    'reference'  => (string)($pago['external_reference'] ?? ''),
]);

http_response_code(200);
echo json_encode([
    'ok'         => true,
    'payment_id' => $paymentId,
    'status'     => (string)$pago['status'],
], JSON_UNESCAPED_UNICODE);
