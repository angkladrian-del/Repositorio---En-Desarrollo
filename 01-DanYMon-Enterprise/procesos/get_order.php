<?php
// procesos/get_order.php - Script de lectura segura de ordenamiento Drag & Drop en StockMaster POS.
// Devuelve el orden registrado en MySQL o en el archivo fallback JSON para el grid solicitado.

// Paso 1: Incluir la conexión a la base de datos MySQL
require_once __DIR__ . '/../auth/conexion.php';

// Paso 2: Configurar encabezados HTTP para JSON y deshabilitar caché de respuestas
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
}

try {
    // Paso 3: Capturar y validar el identificador del grid desde GET
    $gridRaw = isset($_GET['grid']) && is_string($_GET['grid']) ? trim($_GET['grid']) : 'grid-promociones';
    $grid = (preg_match('/^[a-zA-Z0-9_\-]{1,50}$/', $gridRaw)) ? $gridRaw : 'grid-promociones';
    $orden = [];

    // Paso 4: Intentar consultar el orden desde la tabla MySQL `orden_grids`
    if (isset($conexion) && !$conexion->connect_error) {
        // Asegurar que la tabla exista para evitar excepciones
        @$conexion->query("CREATE TABLE IF NOT EXISTS `orden_grids` (
            `grid_id` VARCHAR(100) NOT NULL PRIMARY KEY,
            `orden_json` LONGTEXT NOT NULL,
            `fecha_actualizacion` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Preparar consulta de selección por grid_id
        $stmt = @$conexion->prepare("SELECT orden_json FROM orden_grids WHERE grid_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $grid);
            $stmt->execute();
            $res = $stmt->get_result();
            // Si existe un registro con orden guardado
            if ($row = $res->fetch_assoc()) {
                $dec = json_decode($row['orden_json'], true);
                if (is_array($dec) && !empty($dec)) {
                    $orden = array_values(array_map('strval', $dec));
                    // Responder con éxito y fuente MySQL
                    echo json_encode([
                        "status" => "success",
                        "grid" => $grid,
                        "orden" => $orden,
                        "source" => "mysql"
                    ]);
                    $stmt->close();
                    exit();
                }
            }
            $stmt->close();
        }
    }

    // Paso 5: Si no hay registro en MySQL o falló la conexión, consultar el archivo de respaldo JSON
    $fallbackFile = __DIR__ . '/orden_grids.json';
    if (file_exists($fallbackFile)) {
        $rawJson = @file_get_contents($fallbackFile);
        // Limpiar comentarios /* ... */ y // para compatibilidad con json_decode
        $cleanJson = preg_replace('!/\*.*?\*/!s', '', $rawJson);
        $cleanJson = preg_replace('![ \t]*//.*$!m', '', $cleanJson);
        $fileData = json_decode($cleanJson, true);
        if (is_array($fileData) && isset($fileData[$grid]) && is_array($fileData[$grid]) && !empty($fileData[$grid])) {
            $orden = array_values(array_map('strval', $fileData[$grid]));
            // Responder con éxito y fuente archivo de respaldo
            echo json_encode([
                "status" => "success",
                "grid" => $grid,
                "orden" => $orden,
                "source" => "fallback_file"
            ]);
            exit();
        }
    }

    // Paso 6: Si no hay orden personalizado para este grid, responder estado vacío
    echo json_encode([
        "status" => "empty",
        "grid" => $grid,
        "orden" => [],
        "message" => "Sin orden personalizado registrado para este contenedor."
    ]);

} catch (Throwable $e) {
    // Paso 7: Manejo seguro de errores sin fuga de excepciones internas
    error_log('[Plantilla get_order] Error: ' . $e->getMessage());
    echo json_encode([
        "status" => "error",
        "grid" => $grid ?? 'unknown',
        "orden" => [],
        "message" => "Ocurrió un error al consultar el ordenamiento."
    ]);
}
