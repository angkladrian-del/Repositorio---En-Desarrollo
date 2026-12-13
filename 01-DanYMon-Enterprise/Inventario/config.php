<?php
// Inventario/config.php - Hub de Configuración del Sistema para StockMaster POS.
// ACCESO EXCLUSIVO: Solo Administradores y Super Usuarios autorizados.

// Paso 1: Iniciar sesión segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Verificación estricta de autenticación y rol de administrador / super administrador
$rolSesion = strtolower($_SESSION['usuario']['rol'] ?? '');
$esAdmin   = in_array($rolSesion, ['admin', 'root', 'superadmin', 'super_admin']);
if (!$esAdmin) {
    // Redirigir si no es administrador o super administrador
    header('Location: ../index.php');
    exit;
}

// Paso 3: Conectar a la base de datos MySQL mediante conexion.php
$dbConectado = false;
$mensajeDb = "";
if (file_exists('../auth/conexion.php')) {
    include '../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, '../index.php', true); // Conexión exitosa
        $mensajeDb = "Conectado a MySQL (" . $nombre_bd . ")";
    } else {
        $mensajeDb = "Error de conexión a BD"; // Conexión fallida
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">

<head>
    <!-- Metadatos de codificación y responsividad -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración del Sistema - StockMaster POS</title>
    <!-- Hojas de estilo del sistema -->
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <!-- Íconos vectoriales Lucide -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <!-- Script de cabecera -->
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>

<body>

    <!-- Inclusión del componente modular de cabecera global -->
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <!-- Contenedor estructural del layout -->
    <div class="layout-inferior">
        <!-- Inclusión de la barra lateral fija de navegación -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <!-- Área de Trabajo de Configuración del Sistema -->
        <main class="area-trabajo">
            <!-- Cintillo explicativo -->
            <div class="cintillo">
                <p>Configuración General del Sistema - Administración de parámetros de tienda, alertas y mantenimiento.</p>
            </div>

            <div class="contenido">

                <!-- Encabezado de Sección -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; flex-wrap: wrap; margin-bottom: 24px;">
                    <div>
                        <h2>Panel de Configuración del Sistema ⚙️</h2>
                        <p>Ajustes globales de la tienda, gestión de cuentas de personal, clientes y respaldos de base de datos.</p>
                    </div>
                </div>

                <!-- Grilla de Tarjetas de Configuración del Sistema -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">

                    <!-- Tarjeta 1: Administradores y Permisos -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="shield-check" style="width: 18px; height: 18px; color: var(--accent);"></i> Administradores y Roles</div>
                            <span class="badge-status">Seguridad</span>
                        </div>
                        <p class="panel-desc">Creación de cuentas para personal interno (Administrador, Vendedor) y asignación de permisos del sistema.</p>
                        <a href="admin_accounts.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px; font-size: 13px; font-weight: 600;">Gestionar Personal e Permisos →</a>
                    </div>

                    <!-- Tarjeta 2: Clientes Registrados -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="users" style="width: 18px; height: 18px; color: var(--accent);"></i> Clientes Registrados</div>
                            <span class="badge-status">Cuentas Web</span>
                        </div>
                        <p class="panel-desc">Consulta y administración del registro de usuarios clientes que compran en la tienda online.</p>
                        <a href="customer_accounts.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px; font-size: 13px; font-weight: 600;">Ver Registro de Clientes →</a>
                    </div>

                    <!-- Tarjeta 3: Directorio de Clientes & Encargos (WhatsApp) -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="phone-call" style="width: 18px; height: 18px; color: #10b981;"></i> Directorio & WhatsApp</div>
                            <span class="badge-status" style="color: #10b981;">Exclusivo Admin</span>
                        </div>
                        <p class="panel-desc">Directorio confidencial de clientes que nos encargan cosas. Consulta números de teléfono y contacta vía WhatsApp con un solo clic.</p>
                        <a href="directorio.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px; font-size: 13px; font-weight: 700; background-color: #10b981; border-color: #10b981; color: #ffffff !important;">Abrir Directorio WhatsApp →</a>
                    </div>

                    <!-- Tarjeta 4: Exportar Usuarios a Excel -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="file-spreadsheet" style="width: 18px; height: 18px; color: #10b981;"></i> Exportar Usuarios Excel</div>
                            <span class="badge-status" style="color: #10b981;">Reporte Roles</span>
                        </div>
                        <p class="panel-desc">Descargue el padrón completo de usuarios registrados con sus respectivos roles en Excel.</p>
                        <a href="../procesos/exportar_usuarios_excel.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px; font-size: 13px; font-weight: 700; background-color: #10b981; border-color: #10b981; color: #ffffff !important;">Exportar Usuarios (.xls) →</a>
                    </div>

                    <!-- Tarjeta 5: Gestión de Promociones y Códigos de Descuento -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="tag" style="width: 18px; height: 18px; color: var(--accent);"></i> Promociones y Descuentos</div>
                            <span class="badge-status">Campañas & Ofertas</span>
                        </div>
                        <p class="panel-desc">Control integral de promociones de catálogo para la vitrina, vigencias y creación de códigos de descuento manuales o automáticos.</p>
                        <a href="promos.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px; font-size: 13px; font-weight: 600;">Gestionar Promociones →</a>
                    </div>

                    <!-- Tarjeta 6: Alertas y Notificaciones de Descuentos -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="bell" style="width: 18px; height: 18px; color: var(--accent);"></i> Alertas y Notificaciones</div>
                            <span class="badge-status">Centro de Alertas</span>
                        </div>
                        <p class="panel-desc">Configuración de avisos de descuentos, cupones exclusivos por cuenta, promociones de bienvenida y plantillas automáticas.</p>
                        <a href="notificaciones.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px; font-size: 13px; font-weight: 600;">Gestionar Notificaciones →</a>
                    </div>

                    <!-- Tarjeta 7: Respaldos y Sincronización en la Nube -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="refresh-cw" style="width: 18px; height: 18px; color: var(--accent);"></i> Sincronización y Respaldos</div>
                            <span class="badge-status">Cloud & SQL</span>
                        </div>
                        <p class="panel-desc">Copias de seguridad automáticas Cloud/Local, cifrado en reposo, replicación WORM y auditoría de integridad.</p>
                        <a href="../respaldos/index.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px; font-size: 13px; font-weight: 600;">Panel de Respaldos y Nube →</a>
                    </div>

                    <!-- Tarjeta 8: Parámetros del Negocio -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="sliders" style="width: 18px; height: 18px; color: var(--accent);"></i> Parámetros del Negocio</div>
                            <span class="badge-status">Globales</span>
                        </div>
                        <p class="panel-desc">Ajuste de divisa predeterminada ($ MXN), tasa de impuestos aplicables y umbrales para alertas de inventario.</p>
                        <button type="button" class="btn-primario" style="width: 100%; padding: 10px; font-size: 13px; font-weight: 600;">Ajustar Parámetros →</button>
                    </div>

                </div>

            </div>
        </main>
    </div>

    <!-- Pie de página Global -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 30px; flex-wrap: wrap; gap: 10px;">
        <p>&copy; <?php echo date('Y'); ?> StockMaster POS. Todos los derechos reservados.</p>
    </footer>

</body>

</html>
