<?php
// componentes/kpi_resumen.php - Grilla de Tarjetas KPI Dinámicas desde BD MySQL StockMaster.
// Muestra indicadores clave de rendimiento (KPI) calculados en tiempo real desde la base de datos.

// Inicializar contadores por defecto
$totalProductosBd = 0;
$totalPromosBd = 0;
$totalAlertasStockBd = 0;
$totalUsuariosBd = 0;

// Determinar dinámicamente la ruta del archivo de conexión y de inventario según el nivel de directorio
$rutaConexion = file_exists('auth/conexion.php') ? 'auth/conexion.php' : (file_exists('../auth/conexion.php') ? '../auth/conexion.php' : '');
$rutaBaseInv = file_exists('Inventario/gestion_inventario.php') ? 'Inventario/' : (file_exists('../Inventario/gestion_inventario.php') ? '../Inventario/' : 'Inventario/');

if (!empty($rutaConexion)) {
    include_once $rutaConexion;
    if (isset($conexion) && !$conexion->connect_error) {
        // 1. Consultar el total de productos ACTIVOS reales registrados en la tabla `productos`
        $r1 = @$conexion->query("SELECT COUNT(*) as t FROM productos WHERE estado = 'activo'");
        if ($r1 && $row = $r1->fetch_assoc()) $totalProductosBd = intval($row['t']);

        // 2. Promociones: Conteo de ofertas activas y vigentes en tiempo real
        $r2 = @$conexion->query("SELECT COUNT(*) as t FROM promociones WHERE activo = 1 AND fecha_inicio <= NOW() AND (fecha_fin IS NULL OR fecha_fin >= NOW())");
        if ($r2 && $row = $r2->fetch_assoc()) $totalPromosBd = intval($row['t']);

        // 3. Consultar productos activos con alerta de stock (stock <= 20)
        $r3 = @$conexion->query("SELECT COUNT(*) as t FROM productos WHERE stock <= 20 AND estado = 'activo'");
        if ($r3 && $row = $r3->fetch_assoc()) $totalAlertasStockBd = intval($row['t']);

        // 4. Consultar la cantidad total de usuarios registrados en el sistema
        $r4 = @$conexion->query("SELECT COUNT(*) as t FROM usuarios");
        if ($r4 && $row = $r4->fetch_assoc()) $totalUsuariosBd = intval($row['t']);
    }
}
?>
<!-- Contenedor grid de las cuatro tarjetas KPI ejecutivas -->
<div class="kpi-grid">
    <!-- Tarjeta KPI 1: Catálogo Activo BD (Clic lleva a Gestión de Inventario) -->
    <a href="<?php echo $rutaBaseInv; ?>alta_manual.php" class="kpi-card kpi-card-link kpi-card-catalogo" title="Ir a Gestión de Inventario (Catálogo Activo)">
        <div class="kpi-info">
            <h4>Catálogo Activo</h4>
            <div class="kpi-value" id="kpi-val-catalogo"><?php echo $totalProductosBd; ?> artículos</div>
        </div>
        <div class="kpi-icon"><i data-lucide="package"></i></div>
    </a>

    <!-- Tarjeta KPI 2: Alertas de Stock BD (Ubicada a un lado del Catálogo Activo, clic lleva a Inventario) -->
    <a href="<?php echo $rutaBaseInv; ?>alta_manual.php" class="kpi-card kpi-card-link kpi-card-alertas" title="Ver Alertas de Stock en Gestión de Inventario">
        <div class="kpi-info">
            <h4>Alertas de Stock</h4>
            <div class="kpi-value <?php echo $totalAlertasStockBd > 0 ? 'text-danger' : 'text-success'; ?>" id="kpi-val-alertas"><?php echo $totalAlertasStockBd; ?> productos</div>
        </div>
        <div class="kpi-icon"><i data-lucide="alert-triangle"></i></div>
    </a>

    <!-- Tarjeta KPI 3: Promociones Vigentes BD (Clic lleva al Hub de Control de Promociones) -->
    <a href="<?php echo $rutaBaseInv; ?>promos.php" class="kpi-card kpi-card-link kpi-card-promos" title="Gestionar Promociones de Catálogo y Códigos de Descuento">
        <div class="kpi-info">
            <h4>Promociones Vigentes</h4>
            <div class="kpi-value text-accent" id="kpi-val-promos"><?php echo $totalPromosBd; ?> oferta<?php echo $totalPromosBd != 1 ? 's' : ''; ?></div>
        </div>
        <div class="kpi-icon"><i data-lucide="tag"></i></div>
    </a>

    <!-- Tarjeta KPI 4: Usuarios Registrados BD (Clic lleva a Configuración del Sistema para ver Admins o Clientes) -->
    <a href="<?php echo $rutaBaseInv; ?>config.php" class="kpi-card kpi-card-link kpi-card-usuarios" title="Ir a Configuración del Sistema (Cuentas Administradoras y Clientes)">
        <div class="kpi-info">
            <h4>Usuarios Registrados</h4>
            <div class="kpi-value text-success" id="kpi-val-usuarios"><?php echo $totalUsuariosBd; ?> usuarios</div>
        </div>
        <div class="kpi-icon"><i data-lucide="users"></i></div>
    </a>
</div>
