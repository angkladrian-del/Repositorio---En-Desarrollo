<?php
// dashboard.php - Dashboard Ejecutivo Independiente de StockMaster POS.
// ACCESO EXCLUSIVO: Solo usuarios con rol de Administrador.

// Paso 1: Iniciar sesión PHP de forma segura
require_once __DIR__ . '/auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Validación estricta de seguridad para administradores
$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
if (!$esAdmin) {
    // Redirigir a la página principal si el usuario no tiene permisos
    header('Location: index.php');
    exit;
}

// Paso 3: Inicializar y conectar a la base de datos MySQL
$dbConectado = false;
if (file_exists('auth/conexion.php')) {
    include 'auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, 'index.php', true);
    }
}

// Paso 4: Cargar métricas unificadas y datos 100% reales desde MySQL
require_once __DIR__ . '/procesos/dashboard_helper.php';
$datosDashboard = obtenerDatosCompletosDashboard($conexion);

$totalStockTotal = $datosDashboard['total_stock'];
$totalProductosTotal = $datosDashboard['total_productos'];
$alertasStockCritico = $datosDashboard['total_criticos'];
$totalSaludablesTotal = $datosDashboard['total_saludables'];
$totalGananciasTotal = $datosDashboard['total_ganancias'];
$totalVentasTotal = $datosDashboard['total_ventas'];
$totalVendidasTotal = $datosDashboard['total_unidades_vendidas'];
$deptosInfo = $datosDashboard['deptos'];
$catLabelsJs = $datosDashboard['chart_labels'];
$catDataJs = $datosDashboard['chart_data'];
$ventasSeriesJs = $datosDashboard['ventas_series'];
$movsUltimos = $datosDashboard['ultimos_movimientos'];

// Paso 5: Determinar semáforo y estado de salud general del almacén
$healthDotClass = "saludable";
$healthText = "Saludable (>50 pzs)";
$healthColor = "#10b981";

if ($alertasStockCritico > 5) {
    $healthDotClass = "alerta";
    $healthText = "Crítico ({$alertasStockCritico} en alerta)";
    $healthColor = "#ef4444";
} else if ($alertasStockCritico > 0) {
    $healthDotClass = "atencion";
    $healthText = "Atención ({$alertasStockCritico} bajo min)";
    $healthColor = "#f59e0b";
}
?>
<!DOCTYPE html>
<html lang="es-mx">

<head>
    <!-- Metadatos de codificación y responsividad -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Ejecutivo - StockMaster POS</title>
    <!-- Hojas de estilo generales y empresariales -->
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/componentes/cargador_css.php'; ?>
    <!-- Librería externa de íconos Lucide -->
    <script src="js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <!-- Script de cabecera modular -->
    <script src="js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
    <!-- Librería Chart.js para renderizado de gráficas interactivas -->
    <script src="js/vendor/chart.umd.min.js?v=4.4.7" integrity="sha384-zYPBGXwO4633CABX/5Spf6emCKUJCfoOkhOMYyxMsatqQZPnDblmmOewfjsIVWCM"></script>
    
    <!-- Variables globales de PHP inyectadas al objeto window para Chart.js y app-dashboard.js -->
    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
        window.deptosDataStockMaster = <?php echo json_encode($deptosInfo); ?>;
        window.labelsCatStockMaster = <?php echo json_encode($catLabelsJs); ?>;
        window.dataCatStockMaster = <?php echo json_encode($catDataJs); ?>;
        window.totalStockStockMaster = <?php echo $totalStockTotal; ?>;
        window.totalProductosStockMaster = <?php echo $totalProductosTotal; ?>;
        window.totalCriticosStockMaster = <?php echo $alertasStockCritico; ?>;
        window.totalSaludablesStockMaster = <?php echo $totalSaludablesTotal; ?>;
        window.totalGananciasStockMaster = <?php echo $totalGananciasTotal; ?>;
        window.ventasSeriesStockMaster = <?php echo json_encode($ventasSeriesJs); ?>;
    </script>

    <!-- Controlador JavaScript para las gráficas y actualizaciones en vivo del Dashboard -->
    <script src="js/app-dashboard.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>

<body>

    <!-- Cabecera Global Modular Enterprise -->
    <?php include 'componentes/cabecera.php'; ?>

    <!-- Layout Principal del Dashboard (Sidebar + Contenido) -->
    <div class="layout-inferior">
        <!-- Sidebar Fija con Enlace Activo -->
        <?php include 'componentes/sidebar.php'; ?>

        <!-- Área de Trabajo del Dashboard -->
        <main class="area-trabajo">
            <!-- Cintillo superior informativo -->
            <div class="cintillo">
                <p>Panel Ejecutivo de Gestión de Papelería - Salud y Métricas del Negocio en Tiempo Real.</p>
            </div>

            <div class="contenido">

                <!-- Encabezado del Dashboard Ejecutivo -->
                <div class="dashboard-header">
                    <div>
                        <h2>Dashboard Ejecutivo - Salud del Negocio 📊</h2>
                        <p>Monitor en tiempo real de ingresos por ventas, existencias en almacén y distribución departamental.</p>
                    </div>
                </div>

                <!-- Módulo Resumen KPI Ejecutivo Dinámico -->
                <?php include 'componentes/kpi_resumen.php'; ?>

                <!-- Grilla de Gráficas de Análisis -->
                <div class="dashboard-charts-grid">
                    
                    <!-- Panel 1: Tendencia de Ganancias por Productos Vendidos (Línea de tiempo) -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <span class="panel-title-label"><i data-lucide="trending-up" class="panel-icon-accent"></i> Ganancias por Ventas</span>
                            
                            <!-- Botones de filtrado por periodo (Día, Semana, Mes, Año) -->
                            <div class="panel-title-actions">
                                <div class="timeframe-pills">
                                    <button type="button" class="timeframe-btn" data-period="dia">Día</button>
                                    <button type="button" class="timeframe-btn" data-period="semana">Semana</button>
                                    <button type="button" class="timeframe-btn activo" data-period="mes">Mes</button>
                                    <button type="button" class="timeframe-btn" data-period="anio">Año</button>
                                </div>
                            </div>
                        </div>
                        <!-- Canvas para la gráfica de línea de ganancias -->
                        <div class="chart-container-stockmaster chart-h280">
                            <canvas id="chartVentasStockMaster"></canvas>
                        </div>
                    </div>

                    <!-- Panel 2: Gráfica de Dona Departamental con Desglose a la Derecha -->
                    <div class="panel-box" id="panel-dona-departamentos">
                        <div class="panel-title">
                            <span class="panel-title-label"><i data-lucide="pie-chart" class="panel-icon-accent"></i> Distribución por Departamento</span>
                            <div class="badge-status-health" title="Salud del Almacén en MySQL" id="badge-health-header">
                                <span class="health-dot <?php echo $healthDotClass; ?>"></span>
                                <span class="health-text <?php echo $healthDotClass; ?>" id="text-health-header"><?php echo $healthText; ?></span>
                            </div>
                        </div>

                        <!-- Botones de pestañas departamentales (Juguetes, Helados, Papelería) -->
                        <div class="depto-tabs-container">
                            <button type="button" class="depto-btn-tab" data-depto="juguetes" id="btn-tab-juguetes">
                                🧸 Juguetes
                            </button>
                            <button type="button" class="depto-btn-tab" data-depto="helados" id="btn-tab-helados">
                                🍦 Helados
                            </button>
                            <button type="button" class="depto-btn-tab" data-depto="papeleria" id="btn-tab-papeleria">
                                ✏️ Papelería
                            </button>
                        </div>

                        <!-- Contenedor: Dona + Desglose Lateral -->
                        <div class="depto-breakdown-layout">
                            <!-- Canvas para la gráfica de dona -->
                            <div class="chart-container-stockmaster chart-h240">
                                <canvas id="chartInventarioStockMaster"></canvas>
                            </div>

                            <!-- Panel de Desglose Dinámico de Métricas del Departamento -->
                            <div id="depto-breakdown-card" class="depto-breakdown-card">
                                <div class="breakdown-header">
                                    <span id="breakdown-title" class="breakdown-title">🌐 Inventario General</span>
                                    <span id="breakdown-pct-badge" class="breakdown-pct-badge">
                                        100% Consolidado
                                    </span>
                                </div>

                                <div class="breakdown-stat-card">
                                    <span class="stat-label">📦 Stock Total:</span>
                                    <strong id="breakdown-stock" class="stat-val"><?php echo $totalStockTotal; ?> piezas</strong>
                                </div>

                                <div class="breakdown-stat-card">
                                    <span class="stat-label">🏷️ Productos Registrados:</span>
                                    <strong id="breakdown-prods" class="stat-val"><?php echo $totalProductosTotal; ?> productos</strong>
                                </div>

                                <div class="breakdown-stat-card critico">
                                    <span class="stat-label">⚠️ Stock Crítico (&le;5 pzs):</span>
                                    <strong id="breakdown-criticos" class="stat-val"><?php echo $alertasStockCritico; ?> en alerta</strong>
                                </div>

                                <div class="breakdown-stat-card saludable">
                                    <span class="stat-label">✅ Stock Saludable:</span>
                                    <strong id="breakdown-saludables" class="stat-val"><?php echo $totalSaludablesTotal; ?> surtidos</strong>
                                </div>
                            </div>
                        </div>

                    </div>

                </div>

                <!-- Panel Inferior: Últimos Movimientos y Auditoría en Base de Datos -->
                <div class="panel-box dashboard-panel-full">
                    <div class="panel-title">
                        <span class="panel-title-label"><i data-lucide="shopping-bag" class="panel-icon-accent"></i> Últimos Movimientos y Registro </span>
                        <span class="badge-status live-pill"><span class="live-dot"></span> Auditoría en Vivo </span>
                    </div>

                    <!-- Tabla de movimientos recientes del Kardex -->
                    <div class="tabla-contenedor">
                        <table class="tabla-enterprise">
                            <thead>
                                <tr>
                                    <th>Fecha / Hora</th>
                                    <th>Producto</th>
                                    <th>Tipo Movimiento</th>
                                    <th>Cantidad</th>
                                    <th>Detalle / Referencia</th>
                                </tr>
                            </thead>
                            <tbody id="tabla-ultimos-movimientos-body">
                                <?php
                                if (!empty($movsUltimos)):
                                    foreach ($movsUltimos as $mov):
                                        $tpM = strtolower($mov['tipo']);
                                        $badgeM = '<span class="badge-mov entrada"><span class="flecha-mov flecha-entrada">⬅</span> <span class="texto-mov">Entrada (Surtido)</span></span>';
                                        $sigM = '+';
                                        if ($tpM === 'salida') {
                                            $badgeM = '<span class="badge-mov salida"><span class="flecha-mov flecha-salida">➜</span> <span class="texto-mov">Salida (Venta)</span></span>';
                                            $sigM = '-';
                                        } else if ($tpM === 'merma') {
                                            $badgeM = '<span class="badge-mov merma"><span class="flecha-mov flecha-merma">⚠️</span> <span class="texto-mov">Merma (Daño)</span></span>';
                                            $sigM = '-';
                                        }
                                ?>
                                    <tr data-mov-id="<?php echo $mov['id']; ?>">
                                        <td class="col-fecha"><?php echo htmlspecialchars($mov['fecha']); ?></td>
                                        <td class="col-producto"><?php echo htmlspecialchars($mov['producto']); ?></td>
                                        <td><?php echo $badgeM; ?></td>
                                        <td class="col-cantidad"><?php echo $sigM . intval($mov['cantidad']); ?> pzs</td>
                                        <td><?php echo htmlspecialchars($mov['motivo']); ?></td>
                                    </tr>
                                <?php endforeach; else: ?>
                                    <tr>
                                        <td colspan="5" class="tabla-empty">
                                            <em>No hay movimientos ni pedidos registrados recientemente en la base de datos.</em>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <!-- Pie de Página con Indicador Operativo de Base de Datos -->
    <footer class="pie-pagina pie-pagina-dashboard">
        <p>&copy; <?php echo date('Y'); ?> StockMaster POS. Todos los derechos reservados.</p>
        <div class="db-status-pill" title="Panel Ejecutivo de Administración">
            <span class="db-status-dot <?php echo $dbConectado ? 'conectado' : 'desconectado'; ?>"></span>
            <span>BD MySQL: <?php echo $dbConectado ? 'Conectada (' . htmlspecialchars($nombre_bd) . ')' : 'Desconectada'; ?></span>
        </div>
    </footer>

</body>

</html>
