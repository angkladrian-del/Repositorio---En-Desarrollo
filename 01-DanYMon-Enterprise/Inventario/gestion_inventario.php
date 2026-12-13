<?php
// Inventario/gestion_inventario.php - Hub de Gestión de Inventario para StockMaster POS.
// ACCESO EXCLUSIVO: Solo Administradores y Super Usuarios autorizados.

// Paso 1: Iniciar sesión PHP de forma segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Verificación estricta de autenticación y rol de administrador
$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));

if (!$esAdmin) {
    // Redirigir si no es administrador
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
        exigirAccesoAdmin($conexion, false, '../index.php', true); // Conexión activa
        $mensajeDb = "Conectado a MySQL (" . $nombre_bd . ")";
    } else {
        $mensajeDb = "Error de conexión a BD"; // Error al conectar
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">

<head>
    <!-- Metadatos de codificación y responsividad -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Inventario - StockMaster POS</title>
    <!-- Hojas de estilo generales y empresariales -->
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <!-- Librería externa de íconos Lucide -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <!-- Script de cabecera interactiva -->
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>

<body>

    <!-- Inclusión del componente modular de cabecera -->
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <!-- Contenedor estructural del layout inferior -->
    <div class="layout-inferior">
        <!-- Inclusión de la barra lateral de navegación con enlaces -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <!-- Área de Trabajo principal de la Gestión de Inventario -->
        <main class="area-trabajo">
            <!-- Cintillo explicativo -->
            <div class="cintillo">
                <p>Panel de Gestión de Inventario - Administre altas, existencias, proveedores, categorías y kardex.</p>
            </div>

            <div class="contenido">

                <!-- Encabezado de Sección -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; flex-wrap: wrap; margin-bottom: 24px;">
                    <div>
                        <h2>Panel de Gestión de Inventario 📦</h2>
                        <p>Administre el catálogo de papelería, altas de productos, proveedores, marcas y auditoría de movimientos.</p>
                    </div>
                </div>

                <!-- Grilla de Tarjetas de Módulos Empresariales de Inventario -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">

                    <!-- Tarjeta 1: Inventario por Departamento (Consulta y Edición de Stock en Vivo) -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="clipboard-list" class="panel-icon-inventario"></i> Inventario</div>
                            <span class="badge-status badge-mod-inventario">Existencias</span>
                        </div>
                        <p class="panel-desc">
                            Consulte existencias, estado de salud de inventario y edite stock directamente por departamento (Juguetes, Helados, Papelería).
                        </p>
                        <a href="alta_manual.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px 16px; font-size: 13px; font-weight: 700; border-radius: 8px;">Acceder a Inventario →</a>
                    </div>

                    <!-- Tarjeta 2: Alta de Nuevos Productos por Departamento -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="plus-circle" class="panel-icon-alta"></i> Alta de Productos</div>
                            <span class="badge-status badge-mod-alta">Registro</span>
                        </div>
                        <p class="panel-desc">
                            Formularios oficiales por departamento para dar de alta nuevos productos con SKU, costos, precios y existencias en MySQL.
                        </p>
                        <a href="Add_Inven.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px 16px; font-size: 13px; font-weight: 700; border-radius: 8px;">Acceder a Alta de Productos →</a>
                    </div>

                    <!-- Tarjeta 3: Exportar a Excel (.xlsx nativo) -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="file-spreadsheet" class="panel-icon-exportar"></i> Exportar a Excel (.xlsx)</div>
                            <span class="badge-status badge-mod-exportar">Descarga</span>
                        </div>
                        <p class="panel-desc">
                            Descargue el reporte de existencias completo en formato `.xlsx` nativo con la estructura oficial StockMaster POS_Inventario.
                        </p>
                        <a href="../procesos/exportar_excel.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px 16px; font-size: 13px; font-weight: 700; border-radius: 8px;">Exportar a Excel (.xlsx) →</a>
                    </div>

                    <!-- Tarjeta 4: Importar Masivamente desde Excel (.xlsx) -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="file-up" class="panel-icon-importar"></i> Importar desde Excel (.xlsx)</div>
                            <span class="badge-status badge-mod-importar">Subida</span>
                        </div>
                        <p class="panel-desc">
                            Actualice o inserte existencias masivamente en MySQL subiendo un archivo Excel (.xlsx / .csv) con la plantilla oficial.
                        </p>
                        <a href="importar_excel.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px 16px; font-size: 13px; font-weight: 700; border-radius: 8px;">Importar Excel (.xlsx / CSV) →</a>
                    </div>

                    <!-- Tarjeta 5: Gestión de Empresas Proveedoras -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="truck" class="panel-icon-proveedores"></i> Gestión de Proveedores</div>
                            <span class="badge-status badge-mod-proveedores">Suministros</span>
                        </div>
                        <p class="panel-desc">
                            Registro de editorialistas, distribuidores de papelería, precios mayoreo y contactos comerciales.
                        </p>
                        <a href="proveedores.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px 16px; font-size: 13px; font-weight: 700; border-radius: 8px;">Gestión de Proveedores →</a>
                    </div>

                    <!-- Tarjeta 6: Kardex y Auditoría de Movimientos -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="file-text" class="panel-icon-kardex"></i> Movimientos Kardex</div>
                            <span class="badge-status badge-mod-kardex">Auditoría</span>
                        </div>
                        <p class="panel-desc">
                            Registro detallado de Entradas (compras), Salidas (ventas) y Mermas de almacén con responsable.
                        </p>
                        <a href="kardex.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px 16px; font-size: 13px; font-weight: 700; border-radius: 8px;">Ver Kardex de Movimientos →</a>
                    </div>

                    <!-- Tarjeta 7: Categorías y Familias -->
                    <div class="panel-box">
                        <div class="panel-title">
                            <div class="panel-title-text"><i data-lucide="tags" class="panel-icon-alta"></i> Categorías y Marcas</div>
                            <span class="badge-status badge-mod-alta">Catálogo</span>
                        </div>
                        <p class="panel-desc">
                            Administración de familias, marcas, descripciones y slugs SEO para la tienda en línea y control de inventario.
                        </p>
                        <a href="categorias.php" class="btn-primario" style="display: block; text-align: center; text-decoration: none; padding: 10px 16px; font-size: 13px; font-weight: 700; border-radius: 8px;">Gestionar Categorías →</a>
                    </div>

                </div>

            </div>
        </main>
    </div>

    <!-- Pie de Página con Copyright -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 30px; flex-wrap: wrap; gap: 10px;">
        <p>&copy; 2026 StockMaster POS. Todos los derechos reservados.</p>
    </footer>

</body>

</html>
