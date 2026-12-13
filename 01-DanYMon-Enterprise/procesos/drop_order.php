<?php
// procesos/drop_order.php - Script de persistencia del ordenamiento Drag & Drop en StockMaster POS.
// Recibe un array JSON con los IDs de productos y el ID del contenedor (grid), y lo guarda en MySQL y en orden_grids.json.

// Paso 1: Iniciar sesión segura para verificar permisos del usuario
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Configurar encabezados HTTP para respuesta en formato JSON UTF-8
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Método no permitido."]);
    exit();
}

validarFetchMetadataSegura(true);

// Paso 3: Incluir la conexión central a la base de datos MySQL
require_once __DIR__ . '/../auth/conexion.php';

// Paso 4: Validación estricta de seguridad (revalidada contra BD)
exigirAccesoAdmin($conexion ?? null, true);

// Paso 5: Leer el cuerpo de la petición HTTP (payload JSON enviado por fetch)
$rawInput = file_get_contents("php://input");
// Decodificar el JSON a un array asociativo PHP
$datos = json_decode($rawInput, true);

// Validación de Token CSRF
// Filtrar campos autorizados mediante DTO (Anti-BOPLA / OWASP API3:2023)
if (is_array($datos)) {
    $datos = filtrarParametrosDTO($datos, ['csrf_token', 'orden', 'grid']);
} else {
    $datos = [];
}

// Validación de Token CSRF
$tokenCsrf = $datos['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!validarTokenCSRF($tokenCsrf)) {
    http_response_code(403);
    echo json_encode(["status" => "error", "message" => "Token de seguridad CSRF no válido o expirado."]);
    exit();
}

// Paso 6: Validar que el array de orden exista y no esté vacío
if (!isset($datos['orden']) || !is_array($datos['orden']) || empty($datos['orden'])) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "No se recibieron datos de ordenamiento válidos."]);
    exit();
}

// Normalizar el array de IDs a cadenas de texto
$nuevoOrden = array_values(array_map('strval', $datos['orden']));
// Validar estrictamente el identificador del grid contenedor (Anti-SQLi y Directory Traversal)
$gridRaw = isset($datos['grid']) && is_string($datos['grid']) ? trim($datos['grid']) : 'grid-promociones';
$grid = (preg_match('/^[a-zA-Z0-9_\-]{1,50}$/', $gridRaw)) ? $gridRaw : 'grid-promociones';

// Paso 7: Guardar en la Base de Datos MySQL (si la conexión está disponible)
$guardadoMySQL = false;
if (isset($conexion) && !$conexion->connect_error) {
    // Asegurar la existencia de la tabla `orden_grids`
    @$conexion->query("CREATE TABLE IF NOT EXISTS `orden_grids` (
        `grid_id` VARCHAR(100) NOT NULL PRIMARY KEY,
        `orden_json` LONGTEXT NOT NULL,
        `fecha_actualizacion` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // Codificar el array a formato JSON limpio
    $ordenJson = json_encode($nuevoOrden, JSON_UNESCAPED_UNICODE);
    // Preparar sentencia de inserción o actualización (UPSERT)
    $stmt = @$conexion->prepare("INSERT INTO orden_grids (grid_id, orden_json, fecha_actualizacion) 
        VALUES (?, ?, NOW()) 
        ON DUPLICATE KEY UPDATE orden_json = VALUES(orden_json), fecha_actualizacion = NOW()");
    
    if ($stmt) {
        // Vincular parámetros de grid y contenido JSON
        $stmt->bind_param("ss", $grid, $ordenJson);
        // Ejecutar consulta preparada
        $stmt->execute();
        // Cerrar statement
        $stmt->close();
        $guardadoMySQL = true; // Marcar bandera de éxito en MySQL
    }

    // Actualizar también la columna `orden` en la tabla `productos` si los IDs son numéricos
    foreach ($nuevoOrden as $posicion => $idProducto) {
        if (is_numeric($idProducto)) {
            $stmtProd = @$conexion->prepare("UPDATE productos SET orden = ? WHERE id_producto = ?");
            if ($stmtProd) {
                $stmtProd->bind_param("ii", $posicion, $idProducto);
                $stmtProd->execute();
                $stmtProd->close();
            }
        }
    }
}

// Paso 8: Guardar en archivo local JSON como respaldo/fallback rápido ante caídas de MySQL
$fallbackFile = __DIR__ . '/orden_grids.json';
$allGrids = [];
if (file_exists($fallbackFile)) {
    // Leer contenido previo del archivo de respaldo eliminando comentarios si existen
    $rawPrev = @file_get_contents($fallbackFile);
    $cleanPrev = preg_replace('!/\*.*?\*/!s', '', $rawPrev);
    $cleanPrev = preg_replace('![ \t]*//.*$!m', '', $cleanPrev);
    $existing = json_decode($cleanPrev, true);
    if (is_array($existing)) {
        $allGrids = $existing;
    }
}
// Asignar el nuevo orden para el contenedor actual
$allGrids[$grid] = $nuevoOrden;

// Guardar en el archivo de respaldo en formato JSON estándar válido y legible
@file_put_contents($fallbackFile, json_encode($allGrids, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

// Paso 9: Devolver respuesta JSON de confirmación al cliente
echo json_encode([
    "status" => "success",
    "message" => "Orden guardado correctamente" . ($guardadoMySQL ? " en MySQL y archivo de respaldo." : " en archivo de respaldo."),
    "grid" => $grid,
    "mysql" => $guardadoMySQL,
    "orden" => $nuevoOrden
]);
