<?php
// Inventario/categorias.php - Administración de Categorías y Marcas de Papelería.
// ACCESO EXCLUSIVO: Solo Administradores del Sistema.

// Paso 1: Iniciar sesión segura
require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

// Paso 2: Validación estricta de seguridad
$esAdmin = (isset($_SESSION['usuario']) && in_array(strtolower($_SESSION['usuario']['rol'] ?? ''), ['admin', 'root']));
if (!$esAdmin) {
    header('Location: ../index.php');
    exit;
}

// Paso 3: Conectar a la base de datos MySQL
$dbConectado = false;
$mensajeDb = "";
if (file_exists('../auth/conexion.php')) {
    include '../auth/conexion.php';
    if (isset($conexion) && !$conexion->connect_error) {
        $dbConectado = true;
        exigirAccesoAdmin($conexion, false, '../index.php', true);
        $mensajeDb = "Conectado a MySQL (" . $nombre_bd . ")";
    } else {
        $mensajeDb = "Error de conexión a BD";
    }
}

// Paso 4: Procesar Acciones CRUD (POST)
$mensajeAccion = '';
$tipoMensajeAccion = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $dbConectado) {
    if (!validarTokenCSRF($_POST['csrf_token'] ?? null)) {
        $mensajeAccion = '❌ Acción bloqueada: Token de seguridad CSRF no válido o expirado.';
        $tipoMensajeAccion = 'error';
    } else {
        require_once __DIR__ . '/../logs/logger.php';
        $action = $_POST['action'];
    $adminId = intval($_SESSION['usuario']['id'] ?? 0);

    if ($action === 'crear_categoria') {
        $nombre = trim($_POST['nombre'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        if (empty($slug)) {
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $nombre), '-'));
        }
        $descripcion = trim($_POST['descripcion'] ?? '');
        $icono = trim($_POST['icono'] ?? 'tag');
        $estado = ($_POST['estado'] ?? 'activa') === 'inactiva' ? 'inactiva' : 'activa';

        if (empty($nombre)) {
            $mensajeAccion = 'El nombre de la categoría es obligatorio.';
            $tipoMensajeAccion = 'error';
        } else {
            $stmt = $conexion->prepare("INSERT INTO categorias (nombre, slug, descripcion, icono, estado) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $nombre, $slug, $descripcion, $icono, $estado);
            if ($stmt->execute()) {
                $idCatNueva = $conexion->insert_id;
                StockMasterLogger::user('Gestión de Categorías', 'Categoría creada', [
                    'id_categoria' => $idCatNueva,
                    'nombre' => $nombre,
                    'slug' => $slug,
                    'admin_id' => $adminId
                ]);
                $mensajeAccion = 'Categoría <strong>' . htmlspecialchars($nombre) . '</strong> creada exitosamente.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al registrar la categoría: ' . $conexion->error;
                $tipoMensajeAccion = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'editar_categoria') {
        $idCat = intval($_POST['id_categoria'] ?? 0);
        $nombre = trim($_POST['nombre'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        if (empty($slug)) {
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $nombre), '-'));
        }
        $descripcion = trim($_POST['descripcion'] ?? '');
        $icono = trim($_POST['icono'] ?? 'tag');
        $estado = ($_POST['estado'] ?? 'activa') === 'inactiva' ? 'inactiva' : 'activa';

        if ($idCat <= 0 || empty($nombre)) {
            $mensajeAccion = 'Datos incompletos para actualizar la categoría.';
            $tipoMensajeAccion = 'error';
        } else {
            $stmt = $conexion->prepare("UPDATE categorias SET nombre = ?, slug = ?, descripcion = ?, icono = ?, estado = ? WHERE id_categoria = ?");
            $stmt->bind_param("sssssi", $nombre, $slug, $descripcion, $icono, $estado, $idCat);
            if ($stmt->execute()) {
                StockMasterLogger::user('Gestión de Categorías', 'Categoría actualizada', [
                    'id_categoria' => $idCat,
                    'nombre' => $nombre,
                    'slug' => $slug,
                    'estado' => $estado,
                    'admin_id' => $adminId
                ]);
                $mensajeAccion = 'Categoría <strong>' . htmlspecialchars($nombre) . '</strong> actualizada correctamente.';
                $tipoMensajeAccion = 'exito';
            } else {
                $mensajeAccion = 'Error al actualizar la categoría: ' . $conexion->error;
                $tipoMensajeAccion = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'eliminar_categoria') {
        $idCat = intval($_POST['id_categoria'] ?? 0);

        if ($idCat <= 0) {
            $mensajeAccion = 'ID de categoría inválido.';
            $tipoMensajeAccion = 'error';
        } else {
            // Obtener slug de la categoría para comprobar artículos asociados
            $stmtCat = $conexion->prepare("SELECT nombre, slug FROM categorias WHERE id_categoria = ?");
            $stmtCat->bind_param("i", $idCat);
            $stmtCat->execute();
            $resC = $stmtCat->get_result();

            if ($resC && $cRow = $resC->fetch_assoc()) {
                $nombreCat = $cRow['nombre'];
                $slugCat = $cRow['slug'];
                $stmtCat->close();

                // Contar artículos asociados
                $stmtCount = $conexion->prepare("SELECT COUNT(*) as total FROM productos WHERE LOWER(categoria) LIKE ?");
                $paramLike = '%' . strtolower($slugCat) . '%';
                $stmtCount->bind_param("s", $paramLike);
                $stmtCount->execute();
                $resCount = $stmtCount->get_result();
                $totalProds = 0;
                if ($resCount && $rCount = $resCount->fetch_assoc()) {
                    $totalProds = intval($rCount['total']);
                }
                $stmtCount->close();

                if ($totalProds > 0) {
                    $mensajeAccion = "No es posible eliminar la categoría <strong>" . htmlspecialchars($nombreCat) . "</strong> porque tiene <strong>{$totalProds}</strong> artículo(s) asignado(s) en catálogo. Para ocultarla sin dejar productos huérfanos, edítela y cámbiela al estado 'Inactiva'.";
                    $tipoMensajeAccion = 'error';
                } else {
                    $stmtDel = $conexion->prepare("DELETE FROM categorias WHERE id_categoria = ?");
                    $stmtDel->bind_param("i", $idCat);
                    if ($stmtDel->execute()) {
                        StockMasterLogger::user('Gestión de Categorías', 'Categoría eliminada', [
                            'id_categoria' => $idCat,
                            'nombre' => $nombreCat,
                            'admin_id' => $adminId
                        ]);
                        $mensajeAccion = 'Categoría <strong>' . htmlspecialchars($nombreCat) . '</strong> eliminada correctamente.';
                        $tipoMensajeAccion = 'exito';
                    } else {
                        $mensajeAccion = 'Error al eliminar la categoría de la base de datos.';
                        $tipoMensajeAccion = 'error';
                    }
                    $stmtDel->close();
                }
            } else {
                if (isset($stmtCat)) $stmtCat->close();
                $mensajeAccion = 'La categoría seleccionada no existe.';
                $tipoMensajeAccion = 'error';
            }
        }
    }
    }
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <!-- Metadatos de codificación y responsividad -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Categorías y Marcas - StockMaster POS</title>
    <!-- Hojas de estilos del sistema -->
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <!-- Librería externa de íconos Lucide -->
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
    <!-- Script de cabecera -->
    <script src="../js/app-header.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</head>
<body>
    <!-- Inclusión de la cabecera modular -->
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>
    
    <!-- Contenedor estructural del layout -->
    <div class="layout-inferior">
        <!-- Barra lateral fija de navegación modular -->
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <!-- Área de trabajo de categorías -->
        <main class="area-trabajo">
            <div class="cintillo"><p>Administración de Categorías, Clasificaciones y Marcas de Papelería.</p></div>
            <div class="contenido">
                
                <!-- Encabezado con título y botón de agregar -->
                <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px;">
                    <div>
                        <h2>Categorías y Marcas 🏷️</h2>
                        <p>Clasificación de líneas de producto para menú de navegación y formularios de la tienda.</p>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <button type="button" class="btn-primario" data-cat-action="crear" style="padding: 9px 18px; font-size: 13px; font-weight: 700; display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                            <i data-lucide="plus-circle" style="width: 16px; height: 16px;"></i> Nueva Categoría
                        </button>
                    </div>
                </div>

                <!-- Mensaje de resultado de acción -->
                <?php if (!empty($mensajeAccion)): ?>
                <div style="display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 13.5px;
                     background-color: <?php echo $tipoMensajeAccion === 'exito' ? 'rgba(16,185,129,0.12)' : 'rgba(239,68,68,0.12)'; ?>;
                     border: 1px solid <?php echo $tipoMensajeAccion === 'exito' ? 'rgba(16,185,129,0.35)' : 'rgba(239,68,68,0.35)'; ?>;
                     color: <?php echo $tipoMensajeAccion === 'exito' ? '#065f46' : '#991b1b'; ?>;">
                    <i data-lucide="<?php echo $tipoMensajeAccion === 'exito' ? 'check-circle-2' : 'alert-circle'; ?>" style="width: 18px; height: 18px; flex-shrink: 0;"></i>
                    <span><?php echo $mensajeAccion; ?></span>
                </div>
                <?php endif; ?>

                <!-- Tabla de categorías registradas -->
                <div class="tabla-contenedor">
                    <table class="tabla-enterprise">
                        <thead>
                            <tr>
                                <th>ID Línea</th>
                                <th>Nombre de Categoría</th>
                                <th>Identificador (Slug)</th>
                                <th>Descripción</th>
                                <th>Productos Registrados</th>
                                <th>Estado</th>
                                <th style="text-align: center;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $catFilas = [];
                            if ($dbConectado) {
                                $resCat = @$conexion->query("SELECT * FROM categorias ORDER BY id_categoria ASC");
                                if ($resCat && $resCat->num_rows > 0) {
                                    while ($cRow = $resCat->fetch_assoc()) {
                                        $catFilas[] = $cRow;
                                    }
                                }
                            }

                            if (!empty($catFilas)):
                                foreach ($catFilas as $cat):
                                    $totalAsoc = 0;
                                    if ($dbConectado) {
                                        $stmtC = $conexion->prepare("SELECT COUNT(*) as total FROM productos WHERE LOWER(categoria) LIKE ?");
                                        $paramLike = '%' . strtolower($cat['slug']) . '%';
                                        $stmtC->bind_param("s", $paramLike);
                                        $stmtC->execute();
                                        $resC = $stmtC->get_result();
                                        if ($resC && $rowC = $resC->fetch_assoc()) {
                                            $totalAsoc = intval($rowC['total']);
                                        }
                                        $stmtC->close();
                                    }
                                    $esActiva = (strtolower($cat['estado'] ?? 'activa') === 'activa');
                                    $iconoNom = !empty($cat['icono']) ? $cat['icono'] : 'tag';
                            ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--color-texto-suave);">#CAT-<?php echo $cat['id_categoria']; ?></td>
                                    <td style="font-weight: 700; color: var(--color-texto);">
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <i data-lucide="<?php echo htmlspecialchars($iconoNom); ?>" style="width: 16px; height: 16px; color: var(--accent); flex-shrink: 0;"></i>
                                            <span><?php echo htmlspecialchars($cat['nombre']); ?></span>
                                        </div>
                                    </td>
                                    <td><code style="background: rgba(0,0,0,0.05); padding: 2px 6px; border-radius: 4px; font-size: 11.5px;"><?php echo htmlspecialchars($cat['slug']); ?></code></td>
                                    <td style="color: var(--color-texto-suave); font-size: 12px; max-width: 250px;"><?php echo htmlspecialchars($cat['descripcion'] ?? ''); ?></td>
                                    <td style="font-weight: 700; color: var(--accent);"><?php echo $totalAsoc; ?> artículos</td>
                                    <td><span style="color: <?php echo $esActiva ? '#10b981' : '#ef4444'; ?>; font-weight: 700;">● <?php echo ucfirst($cat['estado'] ?? 'activa'); ?></span></td>
                                    <td style="text-align: center; white-space: nowrap;">
                                        <div style="display: flex; gap: 8px; justify-content: center;">
                                            <button type="button" class="btn-tabla-accion"
                                                data-cat-editar="<?php echo htmlspecialchars(json_encode($cat, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>">
                                                <i data-lucide="edit-3" style="width: 13px; height: 13px; vertical-align: middle;"></i> Editar
                                            </button>
                                            <button type="button" class="btn-tabla-accion"
                                                style="background-color: rgba(239,68,68,0.12); color: #ef4444; border-color: rgba(239,68,68,0.35);"
                                                data-cat-del-id="<?php echo intval($cat['id_categoria']); ?>" data-cat-del-nombre="<?php echo htmlspecialchars($cat['nombre'], ENT_QUOTES, 'UTF-8'); ?>" data-cat-del-total="<?php echo intval($totalAsoc); ?>">
                                                <i data-lucide="trash-2" style="width: 13px; height: 13px; vertical-align: middle;"></i> Eliminar
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; color: var(--color-texto-suave); padding: 32px;">
                                        <i data-lucide="tag" style="width: 36px; height: 36px; margin-bottom: 8px; opacity: 0.4;"></i>
                                        <div><em>No hay categorías registradas en la base de datos.</em></div>
                                        <div style="margin-top: 8px;">
                                            <button type="button" class="btn-primario" data-cat-action="crear" style="padding: 6px 14px; font-size: 12px;">Crear Primera Categoría</button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Modal Formulario: Crear / Editar Categoría -->
    <div id="modal-categoria" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 28px 30px; max-width: 500px; width: 92%; box-shadow: 0 24px 60px rgba(0,0,0,0.45); max-height: 90vh; overflow-y: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; border-bottom: 1px solid var(--color-borde); padding-bottom: 12px;">
                <h3 id="modal-cat-titulo" style="color: var(--color-texto); font-size: 18px; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i data-lucide="tag" style="width: 20px; height: 20px; color: var(--accent);"></i>
                    <span>Nueva Categoría</span>
                </h3>
                <button type="button" data-cat-action="cerrar" style="background: none; border: none; font-size: 22px; cursor: pointer; color: var(--color-texto-suave); line-height: 1;">&times;</button>
            </div>

            <form method="post" action="categorias.php" id="form-categoria">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" id="cat-action" value="crear_categoria">
                <input type="hidden" name="id_categoria" id="cat-id" value="">

                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Nombre de la Categoría *</label>
                        <input type="text" name="nombre" id="cat-nombre" required placeholder="Ej. Cuadernos y Libretas"
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                    </div>

                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Identificador URL (Slug)</label>
                        <input type="text" name="slug" id="cat-slug" placeholder="Opcional: se autogenera si se deja vacío (ej. cuadernos)"
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Ícono Lucide</label>
                            <select name="icono" id="cat-icono"
                                style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                                <option value="tag">tag (Etiqueta genérica)</option>
                                <option value="book-open">book-open (Libretas/Libros)</option>
                                <option value="pen-tool">pen-tool (Plumas/Tintas)</option>
                                <option value="gift">gift (Juguetes/Regalos)</option>
                                <option value="ice-cream">ice-cream (Helados/Paletas)</option>
                                <option value="palette">palette (Arte/Colores)</option>
                                <option value="scissors">scissors (Papelería/Tijeras)</option>
                                <option value="folder">folder (Archiveros)</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Estado Operativo</label>
                            <select name="estado" id="cat-estado"
                                style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px;">
                                <option value="activa">Activa (Visible en catálogo)</option>
                                <option value="inactiva">Inactiva (Oculta del menú)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label style="display: block; font-size: 12.5px; font-weight: 700; color: var(--color-texto); margin-bottom: 5px;">Descripción Breve</label>
                        <textarea name="descripcion" id="cat-descripcion" rows="3" placeholder="Detalle comercial de los artículos pertenecientes a esta clasificación"
                            style="width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13.5px; resize: vertical;"></textarea>
                    </div>

                    <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 10px;">
                        <button type="button" data-cat-action="cerrar"
                            style="padding: 9px 20px; border-radius: 7px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-weight: 600; cursor: pointer;">
                            Cancelar
                        </button>
                        <button type="submit" class="btn-primario"
                            style="padding: 9px 22px; border-radius: 7px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                            <i data-lucide="check" style="width: 15px; height: 15px;"></i> Guardar Categoría
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Confirmar Eliminación de Categoría -->
    <div id="modal-eliminar-cat" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.6); align-items:center; justify-content:center;">
        <div style="background: var(--fondo-tarjeta); border: 1px solid var(--color-borde); border-radius: 14px; padding: 32px 28px; max-width: 430px; width: 90%; box-shadow: 0 24px 60px rgba(0,0,0,0.45); text-align: center;">
            <div style="background: rgba(239,68,68,0.12); border-radius: 50%; width: 60px; height: 60px; display:flex; align-items:center; justify-content:center; margin: 0 auto 16px;">
                <i data-lucide="trash-2" style="width: 28px; height: 28px; color: #ef4444;"></i>
            </div>
            <h3 style="color: var(--color-texto); font-size: 18px; margin-bottom: 8px;">Eliminar Categoría</h3>
            <p style="color: var(--color-texto-suave); font-size: 14px; margin-bottom: 6px;">Estás a punto de eliminar la categoría:</p>
            <p id="modal-nombre-cat" style="font-weight: 800; color: var(--color-texto); font-size: 15px; margin: 6px 0 16px;"></p>
            <div id="modal-alerta-prods" style="display:none; color: #ef4444; font-size: 12px; background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.2); border-radius: 6px; padding: 8px 12px; margin-bottom: 22px;">
                &#9888; <span id="modal-texto-alerta"></span>
            </div>
            <form method="post" action="categorias.php" id="form-eliminar-cat">
                <?php echo campoTokenCSRF(); ?>
                <input type="hidden" name="action" value="eliminar_categoria">
                <input type="hidden" name="id_categoria" id="modal-id-cat" value="">
                <div style="display: flex; gap: 10px; justify-content: center;">
                    <button type="button" data-cat-action="cerrar-del"
                        style="padding: 9px 22px; border-radius: 7px; border: 1px solid var(--color-borde); background: var(--fondo-principal); color: var(--color-texto); font-size: 13px; font-weight: 600; cursor: pointer;">
                        Cancelar
                    </button>
                    <button type="submit" id="btn-confirmar-eliminar-cat"
                        style="padding: 9px 22px; border-radius: 7px; border: none; background: #ef4444; color: #fff; font-size: 13px; font-weight: 700; cursor: pointer; display:inline-flex; align-items:center; gap:6px;">
                        <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i> Sí, eliminar
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Pie de página -->
    <footer class="pie-pagina" style="display: flex; justify-content: space-between; padding: 16px 30px;">
        <p>&copy; 2026 StockMaster POS.</p>
    </footer>

    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
        // Inicializar íconos Lucide
        if (typeof lucide !== 'undefined') lucide.createIcons();

        function abrirModalCrear() {
            document.getElementById('cat-action').value = 'crear_categoria';
            document.getElementById('cat-id').value = '';
            document.getElementById('cat-nombre').value = '';
            document.getElementById('cat-slug').value = '';
            document.getElementById('cat-descripcion').value = '';
            document.getElementById('cat-icono').value = 'tag';
            document.getElementById('cat-estado').value = 'activa';
            document.getElementById('modal-cat-titulo').querySelector('span').textContent = 'Nueva Categoría';
            document.getElementById('modal-categoria').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function abrirModalEditar(c) {
            document.getElementById('cat-action').value = 'editar_categoria';
            document.getElementById('cat-id').value = c.id_categoria || '';
            document.getElementById('cat-nombre').value = c.nombre || '';
            document.getElementById('cat-slug').value = c.slug || '';
            document.getElementById('cat-descripcion').value = c.descripcion || '';
            document.getElementById('cat-icono').value = c.icono || 'tag';
            document.getElementById('cat-estado').value = (c.estado && c.estado.toLowerCase() === 'inactiva') ? 'inactiva' : 'activa';
            document.getElementById('modal-cat-titulo').querySelector('span').textContent = 'Editar Categoría #' + c.id_categoria;
            document.getElementById('modal-categoria').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function cerrarModalCategoria() {
            document.getElementById('modal-categoria').style.display = 'none';
        }

        document.addEventListener('click', (e) => {
            const btnAct = e.target.closest('[data-cat-action]');
            if (btnAct) {
                const a = btnAct.dataset.catAction;
                if (a === 'crear') abrirModalCrear();
                else if (a === 'cerrar') cerrarModalCategoria();
                else if (a === 'cerrar-del') cerrarModalEliminar();
                return;
            }
            const btnEd = e.target.closest('[data-cat-editar]');
            if (btnEd) {
                try { abrirModalEditar(JSON.parse(btnEd.dataset.catEditar || '{}')); } catch (err) {}
                return;
            }
            const btnDel = e.target.closest('[data-cat-del-id]');
            if (btnDel) {
                confirmarEliminar(parseInt(btnDel.dataset.catDelId || '0', 10), btnDel.dataset.catDelNombre || '', parseInt(btnDel.dataset.catDelTotal || '0', 10));
            }
        });

        function confirmarEliminar(id, nombre, totalProds) {
            document.getElementById('modal-id-cat').value = id;
            document.getElementById('modal-nombre-cat').textContent = nombre;
            const alerta = document.getElementById('modal-alerta-prods');
            const btnConfirm = document.getElementById('btn-confirmar-eliminar-cat');

            if (totalProds > 0) {
                document.getElementById('modal-texto-alerta').textContent = `Esta categoría tiene ${totalProds} producto(s) asignado(s). Para proteger el inventario, debe reasignar los artículos o cambiar la categoría a Inactiva.`;
                alerta.style.display = 'block';
                btnConfirm.disabled = true;
                btnConfirm.style.opacity = '0.5';
                btnConfirm.style.cursor = 'not-allowed';
            } else {
                alerta.style.display = 'none';
                btnConfirm.disabled = false;
                btnConfirm.style.opacity = '1';
                btnConfirm.style.cursor = 'pointer';
            }

            document.getElementById('modal-eliminar-cat').style.display = 'flex';
            if (typeof lucide !== 'undefined') lucide.createIcons();
        }

        function cerrarModalEliminar() {
            document.getElementById('modal-eliminar-cat').style.display = 'none';
        }

        // Cierre al pulsar tecla Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                cerrarModalCategoria();
                cerrarModalEliminar();
            }
        });

        // Cierre al pulsar fuera de las cajas modales
        document.getElementById('modal-categoria').addEventListener('click', function(e) {
            if (e.target === this) cerrarModalCategoria();
        });
        document.getElementById('modal-eliminar-cat').addEventListener('click', function(e) {
            if (e.target === this) cerrarModalEliminar();
        });
    </script>
</body>
</html>
