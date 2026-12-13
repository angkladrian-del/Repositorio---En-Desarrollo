<?php
// respaldos/ajax_sync.php — Controlador AJAX blindado para sincronización y respaldos (RBAC Root + Anti-Path Traversal)
require_once __DIR__ . '/../auth/seguridad.php';
require_once __DIR__ . '/sync_engine.php';
require_once __DIR__ . '/../logs/logger.php';

aplicarCabecerasAntiCacheDinamico();
iniciarSesionSegura();

$engine = new SyncEngine();
$cxValid = $engine->getConnection('local') ?: $engine->getConnection('cloud');
if ($cxValid) {
    if (!revalidarUsuarioSesion($cxValid)) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Sesión expirada o revocada.']);
        exit;
    }
    $cxValid->close();
}

if (!exigirAccesoAdmin(null, true)) {
    exit;
}

$rolActual = obtenerRolSesion();
$esRoot    = in_array($rolActual, ['root', 'superadmin', 'super_admin'], true);
$action    = trim((string)($_POST['action'] ?? ($_GET['action'] ?? '')));

// Acciones mutantes exigen POST + Sec-Fetch-Site + CSRF válido
$accionesMutantes     = ['sync', 'create_backup', 'restore', 'delete_backup', 'delete_multiple_backups', 'delete_all_backups'];
$accionesCriticasRoot = ['sync', 'restore', 'delete_backup', 'delete_multiple_backups', 'delete_all_backups'];

if (in_array($action, $accionesMutantes, true)) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Esta operación requiere método POST.']);
        exit;
    }
    validarFetchMetadataSegura(true);
    $tokenRecibido = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!validarTokenCSRF($tokenRecibido)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Token de seguridad CSRF inválido o expirado.']);
        exit;
    }
}

if (in_array($action, $accionesCriticasRoot, true) && !$esRoot) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Acción crítica reservada exclusivamente para Super Administrador (Root).']);
    exit;
}

$validarNombreBackup = static function (string $nombre) use ($engine): ?string {
    $base = basename(trim($nombre));
    if (!preg_match('/^[a-zA-Z0-9._-]+\.(sql|sql\.enc)$/', $base)) {
        return null;
    }
    $dirReal  = realpath($engine->historialDir);
    $fileReal = realpath($engine->historialDir . '/' . $base);
    if (!$dirReal || !$fileReal || !str_starts_with($fileReal, $dirReal . DIRECTORY_SEPARATOR)) {
        return null;
    }
    return $fileReal;
};

if ($action === 'download') {
    $file = (string)($_GET['file'] ?? '');
    $rutaSegura = $validarNombreBackup($file);
    if (!$rutaSegura || !is_file($rutaSegura)) {
        http_response_code(404);
        exit('Archivo de respaldo no encontrado.');
    }
    $nombreDesc = basename($rutaSegura);
    StockMasterLogger::admin('Respaldos y Sincronizacion', 'Descarga de archivo de respaldo', ['archivo' => $nombreDesc]);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $nombreDesc . '"');
    header('Content-Length: ' . filesize($rutaSegura));
    readfile($rutaSegura);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

try {
    switch ($action) {
        case 'get_status':
            $local = $engine->getStatus('local');
            $cloud = $engine->getStatus('cloud');

            $recomendacion = 'Las bases de datos están disponibles.';
            $direccionSugerida = 'none';

            if ($local['online'] && $cloud['online']) {
                if ($cloud['tablas'] === 0 && $local['tablas'] > 0) {
                    $recomendacion = 'La base en la nube está vacía. Se recomienda: Subir Local ➔ Nube.';
                    $direccionSugerida = 'local_to_cloud';
                } elseif ($local['tablas'] === 0 && $cloud['tablas'] > 0) {
                    $recomendacion = 'La base Local está vacía. Se recomienda: Descargar Nube ➔ Local.';
                    $direccionSugerida = 'cloud_to_local';
                } else {
                    $fechaLocal = strtotime((string)($local['ultima_modificacion'] ?? '2000-01-01'));
                    $fechaCloud = strtotime((string)($cloud['ultima_modificacion'] ?? '2000-01-01'));
                    if ($fechaCloud > $fechaLocal) {
                        $recomendacion = 'La Nube (Cloud) tiene la versión más reciente. Se recomienda: Descargar Nube ➔ Local.';
                        $direccionSugerida = 'cloud_to_local';
                    } elseif ($fechaLocal > $fechaCloud) {
                        $recomendacion = 'El servidor Local tiene la versión más reciente. Se recomienda: Subir Local ➔ Nube.';
                        $direccionSugerida = 'local_to_cloud';
                    } else {
                        $recomendacion = 'Ambas bases de datos están sincronizadas al mismo nivel.';
                        $direccionSugerida = 'synced';
                    }
                }
            } elseif (!$cloud['online']) {
                $recomendacion = 'No se puede conectar a la Nube (Cloud). Verifica tus credenciales TLS/SSL en .env.';
            } elseif (!$local['online']) {
                $recomendacion = esEntornoProduccion()
                    ? 'Estás viendo este panel desde un servidor en la nube. Para sincronizar con tu PC local, abre este módulo en tu entorno local.'
                    : 'No se puede conectar a MySQL local. Verifica que el servicio esté activo y las credenciales en .env sean correctas.';
            }

            echo json_encode([
                'success'            => true,
                'local'              => $local,
                'cloud'              => $cloud,
                'recomendacion'      => $recomendacion,
                'direccion_sugerida' => $direccionSugerida,
                'historial'          => $engine->getBackupsList(),
            ]);
            break;

        case 'sync':
            $direction = (string)($_POST['direction'] ?? 'local_to_cloud');
            if ($direction === 'auto') {
                $local = $engine->getStatus('local');
                $cloud = $engine->getStatus('cloud');
                $direction = (strtotime((string)($cloud['ultima_modificacion'] ?? '2000-01-01')) >= strtotime((string)($local['ultima_modificacion'] ?? '2000-01-01')) && $cloud['tablas'] > 0)
                    ? 'cloud_to_local'
                    : 'local_to_cloud';
            }
            if ($direction === 'local_to_cloud') {
                $res = $engine->synchronize('local', 'cloud');
                StockMasterLogger::admin('Respaldos y Sincronizacion', 'Sincronización: Local hacia Nube', ['archivo' => $res['archivo_sync'] ?? '']);
            } else {
                $res = $engine->synchronize('cloud', 'local');
                StockMasterLogger::admin('Respaldos y Sincronizacion', 'Sincronización: Nube hacia Local', ['archivo' => $res['archivo_sync'] ?? '']);
            }
            echo json_encode($res);
            break;

        case 'create_backup':
            $target = ($_POST['target'] ?? 'local') === 'cloud' ? 'cloud' : 'local';
            $res = $engine->dumpDatabase($target);
            StockMasterLogger::admin('Respaldos y Sincronizacion', "Respaldo manual de {$target}", ['archivo' => $res['filename']]);
            echo json_encode([
                'success'  => true,
                'filename' => $res['filename'],
                'tamano'   => $engine->formatBytes($res['size']),
                'mensaje'  => "Copia de seguridad de [{$target}] generada exitosamente.",
            ]);
            break;

        case 'restore':
            $target     = ($_POST['target'] ?? 'local') === 'cloud' ? 'cloud' : 'local';
            $rutaSegura = $validarNombreBackup((string)($_POST['filename'] ?? ''));
            if (!$rutaSegura) {
                throw new RuntimeException('Archivo de respaldo inválido o inexistente.');
            }
            $snap = $engine->dumpDatabase($target, "snapshot_previo_restauracion_{$target}_" . date('Y-m-d_H-i-s') . '.sql');
            $engine->importSQL($target, $rutaSegura);
            StockMasterLogger::admin('Respaldos y Sincronizacion', "Restauración ejecutada en {$target}", [
                'archivo'  => basename($rutaSegura),
                'snapshot' => $snap['filename'],
            ]);
            echo json_encode(['success' => true, 'mensaje' => "Respaldo restaurado exitosamente en [{$target}]."]);
            break;

        case 'delete_backup':
            $rutaSegura = $validarNombreBackup((string)($_POST['filename'] ?? ''));
            if (!$rutaSegura || !@unlink($rutaSegura)) {
                throw new RuntimeException('No se pudo eliminar el respaldo solicitado.');
            }
            StockMasterLogger::admin('Respaldos y Sincronizacion', 'Respaldo eliminado', ['archivo' => basename($rutaSegura)]);
            echo json_encode(['success' => true, 'mensaje' => 'Respaldo eliminado correctamente.']);
            break;

        case 'delete_multiple_backups':
            $archivos = json_decode((string)($_POST['filenames'] ?? '[]'), true);
            $eliminados = 0;
            if (is_array($archivos)) {
                foreach ($archivos as $arch) {
                    $ruta = $validarNombreBackup((string)$arch);
                    if ($ruta && @unlink($ruta)) {
                        $eliminados++;
                    }
                }
            }
            StockMasterLogger::admin('Respaldos y Sincronizacion', 'Eliminación múltiple de respaldos', ['eliminados' => $eliminados]);
            echo json_encode(['success' => true, 'mensaje' => "Se eliminaron {$eliminados} respaldo(s)."]);
            break;

        case 'delete_all_backups':
            $eliminados = 0;
            foreach ($engine->getBackupsList() as $item) {
                $ruta = $validarNombreBackup((string)($item['filename'] ?? ''));
                if ($ruta && @unlink($ruta)) {
                    $eliminados++;
                }
            }
            StockMasterLogger::admin('Respaldos y Sincronizacion', 'Historial vaciado por Root', ['eliminados' => $eliminados]);
            echo json_encode(['success' => true, 'mensaje' => "Historial limpiado ({$eliminados} archivos eliminados)."]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Acción no reconocida.']);
    }
} catch (Throwable $e) {
    $idErr = capturarExcepcionSegura($e, 'respaldos/ajax_sync');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => "Error interno al procesar la solicitud ({$idErr})."]);
}
