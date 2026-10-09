<?php
/**
 * 01-DanYMon-Enterprise/src-samples/controllers/dashboard_kpi_sample.php
 * Muestra de Lógica Analítica: Motor de Cálculo y Agregación de KPIs Comerciales
 *
 * Consolida métricas de 3 líneas de negocio (Papelería, Juguetería, Heladería):
 * - Existencias totales y valorización de inventario a costo y a precio venta
 * - Margen de beneficio proyectado y ganancias brutas unitarias
 * - Detección de productos en punto crítico de reorden
 * - Distribución porcentual departamental para series de datos Chart.js
 */

namespace DanYMon\Architecture\Controllers;

class DashboardAnalytics {

    /**
     * Procesa y estructura las métricas clave para el Dashboard Ejecutivo
     */
    public static function calcularKPIs(\mysqli $conn): array {
        $kpis = [
            'total_productos'     => 0,
            'total_piezas_stock'  => 0,
            'valor_inventario'    => 0.00,
            'ganancia_proyectada' => 0.00,
            'productos_criticos'  => 0,
            'departamentos'       => [
                'papeleria' => ['items' => 0, 'stock' => 0, 'valor' => 0.00],
                'juguetes'  => ['items' => 0, 'stock' => 0, 'valor' => 0.00],
                'helados'   => ['items' => 0, 'stock' => 0, 'valor' => 0.00]
            ]
        ];

        $query = "SELECT 
                    id_producto, departamento, stock, precio, costo, punto_reorden 
                  FROM productos 
                  WHERE estado = 'activo'";

        $result = $conn->query($query);
        if (!$result) {
            return $kpis;
        }

        while ($row = $result->fetch_assoc()) {
            $depto = strtolower($row['departamento'] ?? 'papeleria');
            $stock = intval($row['stock'] ?? 0);
            $precio = floatval($row['precio'] ?? 0);
            $costo = floatval($row['costo'] ?? 0);
            $reorden = intval($row['punto_reorden'] ?? 5);

            $valorProd = $stock * $precio;
            $gananciaProd = $stock * max(0, $precio - $costo);

            $kpis['total_productos']++;
            $kpis['total_piezas_stock'] += $stock;
            $kpis['valor_inventario'] += $valorProd;
            $kpis['ganancia_proyectada'] += $gananciaProd;

            if ($stock <= $reorden) {
                $kpis['productos_criticos']++;
            }

            if (isset($kpis['departamentos'][$depto])) {
                $kpis['departamentos'][$depto]['items']++;
                $kpis['departamentos'][$depto]['stock'] += $stock;
                $kpis['departamentos'][$depto]['valor'] += $valorProd;
            }
        }

        return $kpis;
    }
}
