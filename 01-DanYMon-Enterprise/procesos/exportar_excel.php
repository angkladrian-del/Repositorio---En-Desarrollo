<?php
// procesos/exportar_excel.php — Exportador XLSX seguro (RBAC + CWE-1236 Anti-Formula Injection)
require_once __DIR__ . '/../auth/seguridad.php';
require_once __DIR__ . '/../auth/conexion.php';
exigirAdminExportacion($conexion ?? null);

require_once __DIR__ . '/xlsx_engine.php';

$columnas = [
    'Código SKU',
    'Nombre del Artículo',
    'Marca / Proveedor',
    'Categoría',
    'Costo Unitario ($)',
    'Precio Venta Público ($)',
    'Stock Restante (Existencias)',
    'Estado de Salud del Stock',
];

$filas = [];
if (isset($conexion) && $conexion && !$conexion->connect_error) {
    $queryResult = @$conexion->query("SELECT id_producto, sku, nombre, marca, categoria, costo, precio, stock FROM productos ORDER BY id_producto ASC");
    if ($queryResult && $queryResult->num_rows > 0) {
        while ($row = $queryResult->fetch_assoc()) {
            $idVal  = intval($row['id_producto'] ?? 0);
            $sku    = !empty($row['sku']) ? (string)$row['sku'] : ('SKU-' . str_pad((string)$idVal, 3, '0', STR_PAD_LEFT));
            $nombre = (string)($row['nombre'] ?? 'Sin Nombre');
            $marca  = (string)($row['marca'] ?? 'General');
            $cat    = (string)($row['categoria'] ?? 'General');
            $precio = floatval($row['precio'] ?? 0);
            $costo  = floatval($row['costo'] ?? 0);
            $stock  = intval($row['stock'] ?? 0);
            $salud  = ($stock <= 5) ? 'Agotado / Crítico' : (($stock <= 15) ? 'Atención / Stock Bajo' : 'Saludable');

            $filas[] = [$sku, $nombre, $marca, $cat, $costo, $precio, $stock, $salud];
        }
    }
}

$nombreArchivo = 'Inventario_StockMaster_' . date('Y-m-d_H-i-s') . '.xlsx';
XLSXEngine::exportar($nombreArchivo, 'REPORTE GENERAL DE INVENTARIO Y STOCK - StockMaster POS', $columnas, $filas);
