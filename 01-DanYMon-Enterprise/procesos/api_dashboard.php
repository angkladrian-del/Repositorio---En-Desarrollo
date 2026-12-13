<?php
// procesos/api_dashboard.php — API en tiempo real para Dashboard Ejecutivo (RBAC revalidado + caché 3s + anti-caché HTTP)
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../auth/seguridad.php';
require_once __DIR__ . '/../auth/conexion.php';
exigirAccesoAdmin($conexion ?? null, true);

$cacheFile = __DIR__ . '/cache_dashboard.json';
$cacheTtl  = 3;

if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < $cacheTtl)) {
    $cached = @file_get_contents($cacheFile);
    if (!empty($cached)) {
        echo $cached;
        exit;
    }
}

require_once __DIR__ . '/dashboard_helper.php';
$response = obtenerDatosCompletosDashboard($conexion);

if (!empty($response) && ($response['success'] ?? false)) {
    @file_put_contents($cacheFile, json_encode($response, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
