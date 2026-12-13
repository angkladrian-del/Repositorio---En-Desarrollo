<?php
/**
 * 01-DanYMon-Enterprise/src-samples/controllers/dashboard_kpi_sample.php
 * Muestra de Lógica Analítica: Agregación SQL Consolidada con WITH ROLLUP (PHP 8.3)
 *
 * Consolida KPIs de inventario en una sola consulta SQL de solo lectura (idempotente),
 * eliminando consultas N+1 hacia bases de datos distribuidas en la nube.
 */

declare(strict_types=1);

namespace StockMaster\Architecture\Controllers;

class DashboardAnalytics
{
    public static function calcularKPIs(\mysqli $conn): array
    {
        $kpis = [
            'total_productos'     => 0,
            'total_piezas_stock'  => 0,
            'valor_inventario'    => 0.00,
            'ganancia_proyectada' => 0.00,
            'productos_criticos'  => 0,
            'departamentos'       => [
                'papeleria' => ['items' => 0, 'stock' => 0, 'valor' => 0.00],
                'juguetes'  => ['items' => 0, 'stock' => 0, 'valor' => 0.00],
                'helados'   => ['items' => 0, 'stock' => 0, 'valor' => 0.00],
            ],
        ];

        $sql = "SELECT
                    departamento,
                    COUNT(*) AS items,
                    COALESCE(SUM(stock), 0) AS total_stock,
                    COALESCE(SUM(stock * precio), 0) AS valor_venta,
                    COALESCE(SUM(stock * GREATEST(precio - costo, 0)), 0) AS ganancia_proyectada,
                    COALESCE(SUM(CASE WHEN stock <= COALESCE(punto_reorden, 5) THEN 1 ELSE 0 END), 0) AS criticos
                FROM productos
                WHERE estado = 'activo'
                GROUP BY departamento WITH ROLLUP";

        $result = @$conn->query($sql);
        if (!$result) {
            return $kpis;
        }

        while ($row = $result->fetch_assoc()) {
            if ($row['departamento'] === null) {
                $kpis['total_productos']     = intval($row['items']);
                $kpis['total_piezas_stock']  = intval($row['total_stock']);
                $kpis['valor_inventario']    = round(floatval($row['valor_venta']), 2);
                $kpis['ganancia_proyectada'] = round(floatval($row['ganancia_proyectada']), 2);
                $kpis['productos_criticos']  = intval($row['criticos']);
                continue;
            }

            $depto = strtolower((string)$row['departamento']);
            if (isset($kpis['departamentos'][$depto])) {
                $kpis['departamentos'][$depto] = [
                    'items' => intval($row['items']),
                    'stock' => intval($row['total_stock']),
                    'valor' => round(floatval($row['valor_venta']), 2),
                ];
            }
        }

        return $kpis;
    }
}
