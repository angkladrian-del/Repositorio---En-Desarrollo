<?php
// procesos/buscar_global.php - API de Búsqueda Global Multi-Módulo con Control Estricto de Roles y Privilegios
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
}

require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();

$rutaBase = '../';
require_once __DIR__ . '/../auth/conexion.php';

// Determinar el rol y privilegios de la cuenta activa
$rol = 'visitante';
$esRoot = false;
$esAdmin = false;
$esCliente = false;
$idUsuario = 0;

if (isset($_SESSION['usuario'])) {
    $r = strtolower($_SESSION['usuario']['rol'] ?? 'standar');
    $idUsuario = intval($_SESSION['usuario']['id'] ?? $_SESSION['usuario']['id_usuario'] ?? 0);
    
    if (in_array($r, ['root', 'superadmin', 'super_admin'])) {
        $rol = 'root';
        $esRoot = true;
        $esAdmin = true;
    } elseif ($r === 'admin') {
        $rol = 'admin';
        $esAdmin = true;
    } else {
        $rol = 'cliente';
        $esCliente = true;
    }
}



$limites = [
    'rol' => $rol,
    'puede_ver_costos' => $esRoot,
    'puede_ver_ganancias' => $esRoot,
    'puede_ver_stock_exacto' => $esAdmin,
    'puede_ver_sku' => $esAdmin,
    'puede_gestionar_inventario' => $esAdmin,
    'puede_ver_clientes' => $esAdmin,
    'puede_ver_admins' => $esRoot,
    'puede_ver_respaldos' => $esRoot,
    'puede_ver_configuracion' => $esAdmin,
];

$q = trim($_GET['q'] ?? '');
$tipoFiltro = trim($_GET['tipo'] ?? 'todos'); // 'todos', 'productos', 'modulos', 'clientes'

// Catálogo completo de módulos y páginas del sistema para navegación global
$todosModulos = [
    // ── Módulos Públicos (Visitante, Cliente, Admin, Root) ──
    [
        'id' => 'mod_inicio',
        'titulo' => 'Inicio / Portada',
        'descripcion' => 'Vitrina principal del catálogo, novedades y promociones destacadas.',
        'ruta' => 'index.php',
        'icono' => 'home',
        'categoria' => 'Navegación',
        'roles' => ['visitante', 'cliente', 'admin', 'root'],
        'keywords' => ['inicio', 'home', 'principal', 'promociones', 'vitrina', 'portada', 'tienda']
    ],
    [
        'id' => 'mod_catalogo',
        'titulo' => 'Catálogo General de Productos',
        'descripcion' => 'Explora todas las categorías y productos disponibles.',
        'ruta' => 'MenuLateral/AllProducts.php',
        'icono' => 'grid',
        'categoria' => 'Catálogo',
        'roles' => ['visitante', 'cliente', 'admin', 'root'],
        'keywords' => ['catalogo', 'productos', 'todo', 'tienda', 'articulos', 'todos', 'ver productos']
    ],
    [
        'id' => 'mod_helados',
        'titulo' => 'Helados y Paletas',
        'descripcion' => 'Paletas de agua, crema, helados Nestlé, Carlos V, Crunch, Megas y más.',
        'ruta' => 'MenuLateral/helados.php',
        'icono' => 'ice-cream-2',
        'categoria' => 'Departamentos',
        'roles' => ['visitante', 'cliente', 'admin', 'root'],
        'keywords' => ['helados', 'paletas', 'paleta', 'nieve', 'congelador', 'carlos v', 'crunch', 'fresa', 'limon', 'mango', 'nestle', 'mega', 'galactea']
    ],
    [
        'id' => 'mod_papeleria',
        'titulo' => 'Papelería y Útiles Escolares',
        'descripcion' => 'Cuadernos, plumas, lápices de colores, cartulinas y material escolar.',
        'ruta' => 'MenuLateral/papeleria.php',
        'icono' => 'shopping-bag',
        'categoria' => 'Departamentos',
        'roles' => ['visitante', 'cliente', 'admin', 'root'],
        'keywords' => ['papeleria', 'cuadernos', 'plumas', 'lapices', 'colores', 'cartulinas', 'escolar', 'oficina', 'hojas', 'norma', 'libretas']
    ],
    [
        'id' => 'mod_juguetes',
        'titulo' => 'Juguetes y Novedades',
        'descripcion' => 'Juguetes didácticos, coleccionables, regalos y novedades para todas las edades.',
        'ruta' => 'MenuLateral/juguetes.php',
        'icono' => 'gift',
        'categoria' => 'Departamentos',
        'roles' => ['visitante', 'cliente', 'admin', 'root'],
        'keywords' => ['juguetes', 'juguete', 'didacticos', 'ninos', 'juegos', 'regalos', 'diversion', 'novedades']
    ],

    // ── Módulos para Visitantes No Autenticados ──
    [
        'id' => 'mod_login',
        'titulo' => 'Iniciar Sesión',
        'descripcion' => 'Accede a tu cuenta de cliente o panel de administración.',
        'ruta' => 'auth/acceso.php',
        'icono' => 'log-in',
        'categoria' => 'Acceso',
        'roles' => ['visitante'],
        'keywords' => ['login', 'iniciar sesion', 'entrar', 'acceso', 'cuenta', 'ingresar']
    ],
    [
        'id' => 'mod_registro',
        'titulo' => 'Crear Cuenta / Registrarse',
        'descripcion' => 'Crea una cuenta para disfrutar de cupones de descuento exclusivos.',
        'ruta' => 'auth/acceso.php?action=register',
        'icono' => 'user-plus',
        'categoria' => 'Acceso',
        'roles' => ['visitante'],
        'keywords' => ['registro', 'registrarse', 'crear cuenta', 'nuevo usuario', 'sign up', 'registro cliente']
    ],
    [
        'id' => 'mod_recuperar',
        'titulo' => 'Recuperar Contraseña',
        'descripcion' => 'Restablece tu acceso mediante correo electrónico.',
        'ruta' => 'accounts/recuperar.php',
        'icono' => 'key',
        'categoria' => 'Acceso',
        'roles' => ['visitante'],
        'keywords' => ['recuperar', 'password', 'contrasena', 'olvide contrasena', 'restablecer']
    ],

    // ── Módulos para Clientes Autenticados (+ Admin + Root) ──
    [
        'id' => 'mod_perfil',
        'titulo' => 'Mi Perfil de Usuario',
        'descripcion' => 'Modifica tus datos de contacto, contraseña y preferencias de cuenta.',
        'ruta' => 'accounts/profile.php',
        'icono' => 'user',
        'categoria' => 'Mi Cuenta',
        'roles' => ['cliente', 'admin', 'root'],
        'keywords' => ['perfil', 'mi cuenta', 'mis datos', 'usuario', 'cambiar password', 'telefono', 'perfil usuario']
    ],
    [
        'id' => 'mod_logout',
        'titulo' => 'Cerrar Sesión Segura',
        'descripcion' => 'Finaliza la sesión actual de forma protegida.',
        'ruta' => 'auth/cerrar_sesion.php',
        'icono' => 'log-out',
        'categoria' => 'Mi Cuenta',
        'roles' => ['cliente', 'admin', 'root'],
        'keywords' => ['cerrar sesion', 'salir', 'logout', 'desconectar']
    ],

    // ── Módulos Operativos para Administradores (+ Root) ──
    [
        'id' => 'mod_dashboard',
        'titulo' => 'Dashboard Operativo y Métricas',
        'descripcion' => 'KPIs en vivo de ventas, existencias críticas, alertas y gráficas del negocio.',
        'ruta' => 'dashboard.php',
        'icono' => 'bar-chart-3',
        'categoria' => 'Administración',
        'roles' => ['admin', 'root'],
        'keywords' => ['dashboard', 'metricas', 'graficas', 'kpis', 'ventas', 'estadisticas', 'panel', 'analitica']
    ],
    [
        'id' => 'mod_inventario_hub',
        'titulo' => 'Hub de Gestión de Inventario',
        'descripcion' => 'Centro de mando para altas, existencias, kardex, proveedores y categorías.',
        'ruta' => 'Inventario/gestion_inventario.php',
        'icono' => 'package',
        'categoria' => 'Inventario',
        'roles' => ['admin', 'root'],
        'keywords' => ['inventario', 'gestion', 'almacen', 'existencias', 'stock', 'articulos', 'bodega', 'hub']
    ],
    [
        'id' => 'mod_alta_manual',
        'titulo' => 'Inventario por Departamento (Consulta y Stock)',
        'descripcion' => 'Consulta existencias por departamento, edita precios y actualiza stock en vivo.',
        'ruta' => 'Inventario/alta_manual.php',
        'icono' => 'clipboard-list',
        'categoria' => 'Inventario',
        'roles' => ['admin', 'root'],
        'keywords' => ['alta manual', 'editar stock', 'existencias departamento', 'modificar producto', 'almacen', 'consultar stock']
    ],
    [
        'id' => 'mod_add_inven',
        'titulo' => 'Alta de Nuevos Productos',
        'descripcion' => 'Formulario para registrar nuevos productos con SKU, costos, precios y existencias.',
        'ruta' => 'Inventario/Add_Inven.php',
        'icono' => 'plus-circle',
        'categoria' => 'Inventario',
        'roles' => ['admin', 'root'],
        'keywords' => ['alta producto', 'nuevo producto', 'agregar producto', 'crear sku', 'registrar producto']
    ],
    [
        'id' => 'mod_categorias',
        'titulo' => 'Catálogo de Categorías',
        'descripcion' => 'Administración y clasificación de categorías y departamentos.',
        'ruta' => 'Inventario/categorias.php',
        'icono' => 'folder',
        'categoria' => 'Inventario',
        'roles' => ['admin', 'root'],
        'keywords' => ['categorias', 'categoria', 'clasificacion', 'departamentos', 'familias', 'catalogo categorias']
    ],
    [
        'id' => 'mod_proveedores',
        'titulo' => 'Directorio de Proveedores',
        'descripcion' => 'Gestión de marcas, distribuidores, teléfonos de contacto y datos comerciales.',
        'ruta' => 'Inventario/proveedores.php',
        'icono' => 'truck',
        'categoria' => 'Inventario',
        'roles' => ['admin', 'root'],
        'keywords' => ['proveedores', 'proveedor', 'distribuidores', 'marcas', 'fabricantes', 'compras', 'contacto proveedor']
    ],
    [
        'id' => 'mod_kardex',
        'titulo' => 'Kardex y Auditoría de Stock',
        'descripcion' => 'Historial de entradas, salidas, ventas y movimientos de existencias.',
        'ruta' => 'Inventario/kardex.php',
        'icono' => 'book-open',
        'categoria' => 'Inventario',
        'roles' => ['admin', 'root'],
        'keywords' => ['kardex', 'movimientos', 'entradas', 'salidas', 'auditoria stock', 'historial stock', 'trazabilidad']
    ],
    [
        'id' => 'mod_importar_excel',
        'titulo' => 'Importación Masiva desde Excel',
        'descripcion' => 'Carga por lotes de inventario y sincronización automática desde archivos .xlsx.',
        'ruta' => 'Inventario/importar_excel.php',
        'icono' => 'file-spreadsheet',
        'categoria' => 'Inventario',
        'roles' => ['admin', 'root'],
        'keywords' => ['excel', 'importar', 'xlsx', 'carga masiva', 'subir archivo', 'lote', 'importacion']
    ],
    [
        'id' => 'mod_up_inveto',
        'titulo' => 'Actualizar Inventario Masivo',
        'descripcion' => 'Edición rápida de existencias, precios y estado de productos en bloque.',
        'ruta' => 'Inventario/up_inveto.php',
        'icono' => 'refresh-ccw',
        'categoria' => 'Inventario',
        'roles' => ['admin', 'root'],
        'keywords' => ['actualizar inventario', 'modificacion masiva', 'ajuste precios', 'cambio stock', 'lote productos']
    ],
    [
        'id' => 'mod_directorio',
        'titulo' => 'Directorio de Clientes y Encargos',
        'descripcion' => 'Control de pedidos bajo encargo, clientes frecuentes, anticipos y saldos.',
        'ruta' => 'Inventario/directorio.php',
        'icono' => 'book-marked',
        'categoria' => 'Ventas',
        'roles' => ['admin', 'root'],
        'keywords' => ['directorio', 'encargos', 'pedidos', 'anticipos', 'clientes pedidos', 'apartados', 'encargo cliente']
    ],
    [
        'id' => 'mod_notificaciones',
        'titulo' => 'Centro de Alertas y Descuentos',
        'descripcion' => 'Configuración de cupones, promociones, umbral de reorden y alertas automáticas.',
        'ruta' => 'Inventario/notificaciones.php',
        'icono' => 'bell',
        'categoria' => 'Configuración',
        'roles' => ['admin', 'root'],
        'keywords' => ['notificaciones', 'alertas', 'cupones', 'descuentos', 'promocion', 'reorden', 'alerta stock']
    ],
    [
        'id' => 'mod_promos',
        'titulo' => 'Promociones y Códigos de Descuento',
        'descripcion' => 'Control de ofertas de vitrina, vigencias y generación de códigos de descuento.',
        'ruta' => 'Inventario/promos.php',
        'icono' => 'tag',
        'categoria' => 'Comercial',
        'roles' => ['admin', 'root'],
        'keywords' => ['promociones', 'promos', 'ofertas', 'descuentos', 'codigos', 'cupones', 'rebajas', 'campañas']
    ],
    [
        'id' => 'mod_customer_accounts',
        'titulo' => 'Cuentas de Clientes Registrados',
        'descripcion' => 'Consulta y administración de clientes registrados en la plataforma.',
        'ruta' => 'Inventario/customer_accounts.php',
        'icono' => 'users',
        'categoria' => 'Cuentas',
        'roles' => ['admin', 'root'],
        'keywords' => ['clientes', 'cuentas clientes', 'usuarios clientes', 'compradores', 'directorio clientes']
    ],
    [
        'id' => 'mod_config',
        'titulo' => 'Configuración del Sistema',
        'descripcion' => 'Ajustes globales de la plataforma, conectividad y parámetros de la tienda.',
        'ruta' => 'Inventario/config.php',
        'icono' => 'settings',
        'categoria' => 'Configuración',
        'roles' => ['admin', 'root'],
        'keywords' => ['configuracion', 'ajustes', 'parametros', 'sistema', 'empresa', 'opciones']
    ],

    // ── Módulos EXCLUSIVOS para Superusuario (Root) ──
    [
        'id' => 'mod_admin_accounts',
        'titulo' => 'Gestión de Administradores y Permisos (Root)',
        'descripcion' => 'Gestión de roles y privilegios para administradores y superusuarios del sistema.',
        'ruta' => 'Inventario/admin_accounts.php',
        'icono' => 'shield-alert',
        'categoria' => 'Seguridad Root',
        'roles' => ['root'],
        'keywords' => ['administradores', 'roles', 'permisos', 'superusuario', 'root', 'cuentas admin', 'privilegios', 'usuarios admin']
    ],
    [
        'id' => 'mod_respaldos',
        'titulo' => 'Sincronización y Respaldos de BD (Root)',
        'descripcion' => 'Copias de seguridad de MySQL, conmutación por error (Cloud / Local) y restauración.',
        'ruta' => 'respaldos/index.php',
        'icono' => 'database',
        'categoria' => 'Seguridad Root',
        'roles' => ['root'],
        'keywords' => ['respaldos', 'backups', 'base de datos', 'sincronizacion', 'nube', 'cloud', 'tidb', 'worm', 'failover', 'copia seguridad']
    ],
];

$resultados = [
    'success' => true,
    'query' => $q,
    'rol' => $rol,
    'limites' => $limites,
    'total' => 0,
    'productos' => [],
    'modulos' => [],
    'clientes' => []
];

// Si la búsqueda no tiene caracteres, retornar sugerencias de módulos según el rol
if (mb_strlen($q) === 0) {
    // Retornar módulos principales del rol como sugerencias de inicio rápido
    foreach ($todosModulos as $mod) {
        if (in_array($rol, $mod['roles'])) {
            $resultados['modulos'][] = [
                'id' => $mod['id'],
                'titulo' => $mod['titulo'],
                'descripcion' => $mod['descripcion'],
                'ruta' => $mod['ruta'],
                'icono' => $mod['icono'],
                'categoria' => $mod['categoria']
            ];
            if (count($resultados['modulos']) >= 6) break;
        }
    }
    $resultados['total'] = count($resultados['modulos']);
    echo json_encode($resultados, JSON_UNESCAPED_UNICODE);
    exit;
}

$palabras = preg_split('/\s+/', mb_strtolower($q));
$qLower = mb_strtolower($q);

// 1. ── Búsqueda de Módulos del Sistema respetando los límites de cuenta ──
if ($tipoFiltro === 'todos' || $tipoFiltro === 'modulos') {
    foreach ($todosModulos as $mod) {
        // Validación estricta: Solo incluir si el rol actual está permitido
        if (!in_array($rol, $mod['roles'])) {
            continue;
        }

        $coincide = false;
        $puntaje = 0;

        // Comprobación exacta o parcial en título
        $tituloLower = mb_strtolower($mod['titulo']);
        $descLower = mb_strtolower($mod['descripcion']);
        $catLower = mb_strtolower($mod['categoria']);

        if (str_contains($tituloLower, $qLower)) {
            $coincide = true;
            $puntaje += 10;
        } elseif (str_contains($descLower, $qLower) || str_contains($catLower, $qLower)) {
            $coincide = true;
            $puntaje += 5;
        } else {
            // Comprobación de palabras clave
            foreach ($mod['keywords'] as $kw) {
                if (str_contains($kw, $qLower) || str_contains($qLower, $kw)) {
                    $coincide = true;
                    $puntaje += 8;
                    break;
                }
                foreach ($palabras as $p) {
                    if (mb_strlen($p) >= 3 && str_contains($kw, $p)) {
                        $coincide = true;
                        $puntaje += 3;
                        break 2;
                    }
                }
            }
        }

        if ($coincide) {
            $resultados['modulos'][] = [
                'id' => $mod['id'],
                'titulo' => $mod['titulo'],
                'descripcion' => $mod['descripcion'],
                'ruta' => $mod['ruta'],
                'icono' => $mod['icono'],
                'categoria' => $mod['categoria'],
                'puntaje' => $puntaje
            ];
        }
    }

    // Ordenar módulos por relevancia
    usort($resultados['modulos'], fn($a, $b) => $b['puntaje'] <=> $a['puntaje']);
    $resultados['modulos'] = array_slice($resultados['modulos'], 0, 8);
}

// 2. ── Búsqueda de Productos en la Base de Datos MySQL ──
if (($tipoFiltro === 'todos' || $tipoFiltro === 'productos') && isset($conexion) && is_object($conexion) && !$conexion->connect_error) {
    $qEsc = $conexion->real_escape_string($q);
    $condiciones = [];

    // Condiciones de búsqueda por término
    $termConds = [
        "LOWER(nombre) LIKE '%$qEsc%'",
        "LOWER(descripcion) LIKE '%$qEsc%'",
        "LOWER(categoria) LIKE '%$qEsc%'",
        "LOWER(marca) LIKE '%$qEsc%'",
        "LOWER(fabricante_proveedor) LIKE '%$qEsc%'",
        "LOWER(departamento) LIKE '%$qEsc%'"
    ];

    // Para Admin y Root, también buscar por SKU
    if ($esAdmin) {
        $termConds[] = "LOWER(sku) LIKE '%$qEsc%'";
    }

    $sqlTerm = '(' . implode(' OR ', $termConds) . ')';

    // Para Visitante y Cliente: SOLO productos en estado 'activo'
    // Para Admin y Root: ver todos los estados (activo, inactivo, agotado)
    $filtroEstado = ($esAdmin) ? "1=1" : "estado = 'activo'";

    $sqlProductos = "SELECT * FROM productos 
                     WHERE $filtroEstado AND $sqlTerm 
                     ORDER BY 
                        CASE WHEN LOWER(nombre) LIKE '$qEsc%' THEN 1 
                             WHEN LOWER(nombre) LIKE '%$qEsc%' THEN 2 
                             ELSE 3 END,
                        orden ASC, id_producto ASC 
                     LIMIT 20";

    $resProd = @$conexion->query($sqlProductos);
    if ($resProd && $resProd->num_rows > 0) {
        while ($row = $resProd->fetch_assoc()) {
            $id = intval($row['id_producto']);
            $depto = strtolower($row['departamento'] ?? 'papeleria');
            $stock = intval($row['stock'] ?? 0);
            $precio = floatval($row['precio'] ?? 0);
            $nombre = $row['nombre'] ?? '';
            $estado = strtolower($row['estado'] ?? 'activo');

            // Determinar enlace público por departamento
            $enlacePublico = 'MenuLateral/AllProducts.php';
            if ($depto === 'helados') {
                $enlacePublico = 'MenuLateral/helados.php';
            } elseif ($depto === 'juguetes') {
                $enlacePublico = 'MenuLateral/juguetes.php';
            } elseif ($depto === 'papeleria') {
                $enlacePublico = 'MenuLateral/papeleria.php';
            }

            // Imagen o icono predeterminado
            $img = $row['imagen'] ?? '';
            if (empty($img)) {
                if ($depto === 'helados') $img = 'icon/helados.svg';
                elseif ($depto === 'juguetes') $img = 'icon/juguetes.svg';
                else $img = 'icon/cuaderno.svg';
            }

            $prodItem = [
                'id_producto' => $id,
                'nombre' => $nombre,
                'descripcion' => $row['descripcion'] ?? '',
                'departamento' => $row['departamento'] ?? 'papeleria',
                'categoria' => $row['categoria'] ?? 'General',
                'marca' => $row['marca'] ?? '',
                'precio' => $precio,
                'imagen' => $img,
                'estado' => $estado,
                'disponible' => ($stock > 0 && $estado === 'activo'),
                'enlace_publico' => $enlacePublico . '?buscar=' . urlencode($nombre) . '#prod-' . $id
            ];

            // Datos enriquecidos exclusivos para Administradores
            if ($esAdmin) {
                $prodItem['sku'] = $row['sku'] ?? 'N/A';
                $prodItem['stock'] = $stock;
                $prodItem['punto_reorden'] = intval($row['punto_reorden'] ?? 5);
                $prodItem['estado_salud_stock'] = $row['estado_salud_stock'] ?? ($stock > 5 ? 'Saludable' : ($stock > 0 ? 'Reorden' : 'Crítico'));
                $prodItem['enlace_admin'] = 'Inventario/alta_manual.php?depto=' . urlencode($depto) . '&buscar=' . urlencode($row['sku'] ?: $nombre);
            }

            // Datos confidenciales exclusivos para Superusuario (Root)
            if ($esRoot) {
                $prodItem['costo'] = floatval($row['costo'] ?? 0);
                $prodItem['ganancia_unitaria'] = floatval($row['ganancia_unitaria'] ?? ($precio - floatval($row['costo'] ?? 0)));
                $prodItem['valor_stock_costo'] = floatval($row['valor_stock_costo'] ?? ($stock * floatval($row['costo'] ?? 0)));
                $prodItem['unidades_vendidas'] = intval($row['unidades_vendidas'] ?? 0);
            }

            $resultados['productos'][] = $prodItem;
        }
    }
}

// 3. ── Búsqueda de Clientes, Encargos y Usuarios (Exclusivo Administradores y Root) ──
if (($tipoFiltro === 'todos' || $tipoFiltro === 'clientes') && $esAdmin && isset($conexion) && is_object($conexion) && !$conexion->connect_error) {
    $qEsc = $conexion->real_escape_string($q);

    // A. Encargos de clientes (directorio_encargos)
    $sqlEnc = "SELECT id_encargo, nombre_cliente, telefono, correo, descripcion_encargo, total, estado 
               FROM directorio_encargos 
               WHERE nombre_cliente LIKE '%$qEsc%' OR telefono LIKE '%$qEsc%' OR correo LIKE '%$qEsc%' OR descripcion_encargo LIKE '%$qEsc%'
               LIMIT 5";
    $resEnc = @$conexion->query($sqlEnc);
    if ($resEnc && $resEnc->num_rows > 0) {
        while ($enc = $resEnc->fetch_assoc()) {
            $resultados['clientes'][] = [
                'tipo' => 'encargo',
                'id' => intval($enc['id_encargo']),
                'nombre' => $enc['nombre_cliente'],
                'detalle' => 'Encargo: ' . ($enc['descripcion_encargo'] ?: 'Sin descripción') . ' | Estado: ' . ucfirst($enc['estado']),
                'telefono' => $enc['telefono'] ?? '',
                'correo' => $enc['correo'] ?? '',
                'enlace' => 'Inventario/directorio.php?buscar=' . urlencode($enc['nombre_cliente']),
                'icono' => 'book-marked',
                'badge' => 'Encargo ' . ucfirst($enc['estado'])
            ];
        }
    }

    // B. Cuentas de usuarios registrados
    // Administrador: solo puede ver cuentas tipo 'standar' (clientes)
    // Root: puede ver clientes, administradores y superusuarios
    $filtroRolUser = ($esRoot) ? "1=1" : "LOWER(rol) NOT IN ('admin', 'root', 'superadmin', 'super_admin')";
    $sqlUsers = "SELECT id_usuario, nombre, apellido, correo, telefono, rol 
                 FROM usuarios 
                 WHERE $filtroRolUser 
                   AND (nombre LIKE '%$qEsc%' OR apellido LIKE '%$qEsc%' OR correo LIKE '%$qEsc%' OR telefono LIKE '%$qEsc%')
                 LIMIT 5";
    $resUsers = @$conexion->query($sqlUsers);
    if ($resUsers && $resUsers->num_rows > 0) {
        while ($usr = $resUsers->fetch_assoc()) {
            $rolU = strtolower($usr['rol'] ?? 'standar');
            $nombreComp = trim(($usr['nombre'] ?? '') . ' ' . ($usr['apellido'] ?? ''));
            $enlaceUser = ($rolU === 'root' || $rolU === 'admin')
                ? 'Inventario/admin_accounts.php?buscar=' . urlencode($usr['correo'])
                : 'Inventario/customer_accounts.php?buscar=' . urlencode($usr['correo']);

            $resultados['clientes'][] = [
                'tipo' => 'usuario',
                'id' => intval($usr['id_usuario']),
                'nombre' => $nombreComp ?: ($usr['correo'] ?? 'Usuario'),
                'detalle' => 'Correo: ' . ($usr['correo'] ?? '') . ($usr['telefono'] ? ' | Tel: ' . $usr['telefono'] : ''),
                'telefono' => $usr['telefono'] ?? '',
                'correo' => $usr['correo'] ?? '',
                'enlace' => $enlaceUser,
                'icono' => ($rolU === 'root' ? 'shield-alert' : ($rolU === 'admin' ? 'shield' : 'user')),
                'badge' => ucfirst($rolU)
            ];
        }
    }
}

// Conteo total de coincidencias agregadas
$resultados['total'] = count($resultados['productos']) + count($resultados['modulos']) + count($resultados['clientes']);

echo json_encode($resultados, JSON_UNESCAPED_UNICODE);
?>
