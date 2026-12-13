<?php
// procesos/dashboard_helper.php - Lógica unificada y cálculos reales del Dashboard Ejecutivo para StockMaster POS.
// Utilizado tanto por dashboard.php (carga inicial) como por procesos/api_dashboard.php (polling en segundo plano).

/**
 * Obtiene todas las métricas, KPIs, distribución, movimientos y series de ventas 100% reales desde la base de datos MySQL.
 *
 * @param mysqli $conexion Objeto de conexión activa a MySQL
 * @return array Conjunto de datos consolidado
 */
function obtenerDatosCompletosDashboard($conexion) {
    $datos = [
        'success' => true,
        'timestamp' => date('H:i:s'),
        'total_stock' => 0,
        'total_productos' => 0,
        'total_criticos' => 0,
        'total_saludables' => 0,
        'total_ganancias' => 0.0,
        'total_ventas' => 0.0,
        'total_unidades_vendidas' => 0,
        'deptos' => [
            'juguetes' => ['nombre' => 'Juguetes', 'icono' => '🧸', 'stock' => 0, 'pct' => 0, 'productos' => 0, 'criticos' => 0, 'saludables' => 0, 'unidades_vendidas' => 0, 'ganancia' => 0.0, 'color' => '#a855f7'],
            'helados' => ['nombre' => 'Helados', 'icono' => '🍦', 'stock' => 0, 'pct' => 0, 'productos' => 0, 'criticos' => 0, 'saludables' => 0, 'unidades_vendidas' => 0, 'ganancia' => 0.0, 'color' => '#3b82f6'],
            'papeleria' => ['nombre' => 'Papelería', 'icono' => '✏️', 'stock' => 0, 'pct' => 0, 'productos' => 0, 'criticos' => 0, 'saludables' => 0, 'unidades_vendidas' => 0, 'ganancia' => 0.0, 'color' => '#f59e0b']
        ],
        'chart_labels' => [],
        'chart_data' => [],
        'chart_colors' => ['#a855f7', '#3b82f6', '#f59e0b'],
        'kpis' => [
            'catalogo_activo' => 0,
            'promos_vigentes' => 0,
            'alertas_stock' => 0,
            'usuarios_registrados' => 0
        ],
        'ultimos_movimientos' => [],
        'ventas_series' => [
            'dia' => ['labels' => ['00:00', '04:00', '08:00', '12:00', '16:00', '20:00'], 'data' => [0.0, 0.0, 0.0, 0.0, 0.0, 0.0]],
            'semana' => ['labels' => [], 'data' => []],
            'mes' => ['labels' => ['Semana 1', 'Semana 2', 'Semana 3', 'Semana 4'], 'data' => [0.0, 0.0, 0.0, 0.0]],
            'anio' => ['labels' => ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'], 'data' => array_fill(0, 12, 0.0)]
        ]
    ];

    if (!$conexion || $conexion->connect_error) {
        $datos['success'] = false;
        $datos['error'] = 'Sin conexión a base de datos';
        return $datos;
    }

    // ─── 1. MÚLTIPLES MÉTRICAS DE PRODUCTOS Y DEPARTAMENTOS EN UNA SOLA CONSULTA (WITH ROLLUP) ───
    $sqlDeptos = "
        SELECT 
            p.departamento,
            COUNT(*) as total_prods,
            COALESCE(SUM(CASE WHEN p.estado = 'activo' THEN 1 ELSE 0 END), 0) as total_prods_activos,
            COALESCE(SUM(p.stock), 0) as total_stock,
            COALESCE(SUM(CASE WHEN p.stock <= 5 THEN 1 ELSE 0 END), 0) as criticos,
            COALESCE(SUM(CASE WHEN p.stock > 5 THEN 1 ELSE 0 END), 0) as saludables,
            COALESCE(SUM(CASE WHEN p.stock <= 20 AND p.estado = 'activo' THEN 1 ELSE 0 END), 0) as alertas_stock_kpi,
            COALESCE(SUM(p.unidades_vendidas), 0) as total_vendidas,
            COALESCE(SUM(p.unidades_vendidas * (p.precio - p.costo)), 0) as ganancia_depto,
            COALESCE(SUM(p.unidades_vendidas * p.precio), 0) as venta_depto
        FROM productos p
        GROUP BY p.departamento WITH ROLLUP
    ";
    $resD = @$conexion->query($sqlDeptos);
    if ($resD) {
        while ($r = $resD->fetch_assoc()) {
            if ($r['departamento'] === null) {
                // Fila agregada global (ROLLUP)
                $datos['total_stock'] = intval($r['total_stock']);
                $datos['total_productos'] = intval($r['total_prods_activos']); // Mostrar activos reales en catálogo
                $datos['total_criticos'] = intval($r['criticos']);
                $datos['total_saludables'] = intval($r['saludables']);
                $datos['total_unidades_vendidas'] = intval($r['total_vendidas']);
                $datos['total_ganancias'] = floatval($r['ganancia_depto']);
                $datos['total_ventas'] = floatval($r['venta_depto']);
                $datos['kpis']['catalogo_activo'] = intval($r['total_prods_activos']);
                $datos['kpis']['alertas_stock'] = intval($r['alertas_stock_kpi']);
            } else {
                $k = strtolower($r['departamento']);
                if (isset($datos['deptos'][$k])) {
                    $datos['deptos'][$k]['stock'] = intval($r['total_stock']);
                    $datos['deptos'][$k]['productos'] = intval($r['total_prods']);
                    $datos['deptos'][$k]['criticos'] = intval($r['criticos']);
                    $datos['deptos'][$k]['saludables'] = intval($r['saludables']);
                    $datos['deptos'][$k]['unidades_vendidas'] = intval($r['total_vendidas']);
                    $datos['deptos'][$k]['ganancia'] = floatval($r['ganancia_depto']);
                }
            }
        }
    }

    // Calcular porcentajes departamentales y etiquetas de dona
    foreach (['juguetes', 'helados', 'papeleria'] as $k) {
        $stk = $datos['deptos'][$k]['stock'];
        $pct = ($datos['total_stock'] > 0) ? round(($stk / $datos['total_stock']) * 100, 1) : 0;
        $datos['deptos'][$k]['pct'] = $pct;

        $nom = $datos['deptos'][$k]['nombre'];
        $ico = $datos['deptos'][$k]['icono'];
        $datos['chart_labels'][] = "$ico $nom: $stk pzs ($pct%)";
        $datos['chart_data'][] = $stk;
    }

    // ─── 2. KPIS DE PROMOCIONES Y USUARIOS REGISTRADOS EN BD ───
    $resKpis = @$conexion->query("SELECT 
        (SELECT COUNT(*) FROM promociones WHERE activo = 1 AND fecha_inicio <= NOW() AND (fecha_fin IS NULL OR fecha_fin >= NOW())) as promos_count,
        (SELECT COUNT(*) FROM usuarios) as usuarios_count");
    if ($resKpis && $rowK = $resKpis->fetch_assoc()) {
        $datos['kpis']['promos_vigentes'] = intval($rowK['promos_count'] ?? 0);
        $datos['kpis']['usuarios_registrados'] = intval($rowK['usuarios_count'] ?? 0);
    }

    // ─── 3. ÚLTIMOS MOVIMIENTOS REALES DEL KARDEX (AUDITORÍA BD) ───
    $sqlMovs = "
        SELECT 
            k.id_movimiento,
            k.fecha,
            k.id_producto,
            k.tipo_movimiento,
            k.cantidad,
            k.motivo_ref,
            COALESCE(p.nombre, CONCAT('Producto #', k.id_producto)) as prod_nombre
        FROM kardex_movimientos k
        LEFT JOIN productos p ON k.id_producto = p.id_producto
        ORDER BY k.id_movimiento DESC
        LIMIT 8
    ";
    $resMovs = @$conexion->query($sqlMovs);
    if ($resMovs) {
        while ($m = $resMovs->fetch_assoc()) {
            $datos['ultimos_movimientos'][] = [
                'id' => intval($m['id_movimiento']),
                'fecha' => date('d/m/Y H:i', strtotime($m['fecha'])),
                'producto' => $m['prod_nombre'],
                'tipo' => strtolower($m['tipo_movimiento']),
                'cantidad' => intval($m['cantidad']),
                'motivo' => $m['motivo_ref'] ?: 'N/D'
            ];
        }
    }

    // ─── 4. SERIES TEMPORALES DE VENTAS REALES DESDE LA BASE DE DATOS (Kardex salidas) ───
    $sqlSales = "
        SELECT 
            DATE(k.fecha) as fecha_dia,
            HOUR(k.fecha) as hora,
            DAY(k.fecha) as dia_mes,
            MONTH(k.fecha) as mes,
            YEAR(k.fecha) as anio,
            SUM(k.cantidad * COALESCE(p.ganancia_unitaria, (p.precio - p.costo), 0)) as ganancia_salida,
            SUM(k.cantidad * p.precio) as venta_salida
        FROM kardex_movimientos k
        INNER JOIN productos p ON k.id_producto = p.id_producto
        WHERE k.tipo_movimiento = 'salida'
        GROUP BY DATE(k.fecha), HOUR(k.fecha), DAY(k.fecha), MONTH(k.fecha), YEAR(k.fecha)
    ";
    $resSales = @$conexion->query($sqlSales);
    $salesRows = [];
    if ($resSales) {
        while ($sr = $resSales->fetch_assoc()) {
            $salesRows[] = $sr;
        }
    }

    $hoy = date('Y-m-d');
    $anioActual = intval(date('Y'));
    $ahoraTs = time();

    // A) DÍA (Hoy agrupado en bloques de 4 horas: 00:00, 04:00, 08:00, 12:00, 16:00, 20:00)
    foreach ($salesRows as $sr) {
        if ($sr['fecha_dia'] === $hoy) {
            $h = intval($sr['hora']);
            $idx = min(5, intval(floor($h / 4)));
            $datos['ventas_series']['dia']['data'][$idx] += floatval($sr['ganancia_salida']);
        }
    }
    $datos['ventas_series']['dia']['data'] = array_map(function($v) { return round($v, 2); }, $datos['ventas_series']['dia']['data']);

    // B) SEMANA (Últimos 7 días con fecha real)
    $diasNombres = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
    for ($i = 6; $i >= 0; $i--) {
        $f = date('Y-m-d', strtotime("-$i days", $ahoraTs));
        $diaSemNum = intval(date('w', strtotime($f)));
        $diaMesStr = date('d/m', strtotime($f));
        $etiquetaDia = ($i === 0) ? 'Hoy (' . $diasNombres[$diaSemNum] . ')' : $diasNombres[$diaSemNum] . ' ' . $diaMesStr;
        $datos['ventas_series']['semana']['labels'][] = $etiquetaDia;

        $g = 0.0;
        foreach ($salesRows as $sr) {
            if ($sr['fecha_dia'] === $f) {
                $g += floatval($sr['ganancia_salida']);
            }
        }
        $datos['ventas_series']['semana']['data'][] = round($g, 2);
    }

    // C) MES (Últimas 4 semanas completas: Sem 1 [hace 4 sem] a Sem 4 [esta semana])
    $mesData = [0.0, 0.0, 0.0, 0.0];
    foreach ($salesRows as $sr) {
        $rTs = strtotime($sr['fecha_dia']);
        $diffDias = intval(floor(($ahoraTs - $rTs) / 86400));
        if ($diffDias >= 0 && $diffDias <= 28) {
            $g = floatval($sr['ganancia_salida']);
            if ($diffDias > 21) {
                $mesData[0] += $g; // Semana 1 (hace 4 semanas)
            } elseif ($diffDias > 14) {
                $mesData[1] += $g; // Semana 2 (hace 3 semanas)
            } elseif ($diffDias > 7) {
                $mesData[2] += $g; // Semana 3 (hace 2 semanas)
            } else {
                $mesData[3] += $g; // Semana 4 (últimos 7 días)
            }
        }
    }
    $datos['ventas_series']['mes']['data'] = array_map(function($v) { return round($v, 2); }, $mesData);

    // D) AÑO (12 meses de este año actual de la base de datos)
    foreach ($salesRows as $sr) {
        if (intval($sr['anio']) === $anioActual) {
            $mIdx = intval($sr['mes']) - 1;
            if ($mIdx >= 0 && $mIdx < 12) {
                $datos['ventas_series']['anio']['data'][$mIdx] += floatval($sr['ganancia_salida']);
            }
        }
    }
    $datos['ventas_series']['anio']['data'] = array_map(function($v) { return round($v, 2); }, $datos['ventas_series']['anio']['data']);

    return $datos;
}

/**
 * Invalida el archivo caché transitorio del dashboard para forzar lectura fresca de MySQL en el siguiente tick.
 */
function invalidarCacheDashboard() {
    $rutas = [
        __DIR__ . '/cache_dashboard.json',
        dirname(__DIR__) . '/procesos/cache_dashboard.json'
    ];
    foreach ($rutas as $r) {
        if (file_exists($r)) {
            @unlink($r);
        }
    }
}
