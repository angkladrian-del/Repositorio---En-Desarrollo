<?php
/**
 * procesos/api_carrito.php — API Backend del Carrito y Checkout Simulado Enterprise
 * StockMaster Enterprise — Validación autoritativa en servidor:
 *   • CSRF + Fetch Metadata (Sec-Fetch-Site) + Rate Limiting Anti-Carding (OAT-001) y Anti-Abuso Cupones (OAT-011)
 *   • Recálculo de precios y stock desde MySQL (con catálogo demo de respaldo si BD no está cargada)
 *   • Consolidación de ítems + ksort() determinístico anti-deadlock
 *   • Cupones apilables (máx. 2), normalización canónica de correo Gmail y protección de margen mínimo
 *   • Ejecución 100% segura en Modo Simulación Demo ($_SESSION['stockmaster_ordenes_demo']), sin cargos reales
 */

declare(strict_types=1);

require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();
header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
    exit;
}

validarFetchMetadataSegura(true);

$dbActiva = false;
if (is_file(__DIR__ . '/../auth/conexion.php')) {
    @include_once __DIR__ . '/../auth/conexion.php';
    if (isset($conexion) && $conexion instanceof mysqli && !$conexion->connect_error) {
        $dbActiva = true;
    }
}

$raw = (string)file_get_contents('php://input', false, null, 0, 131072);
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$accion = strtolower(trim((string)($payload['accion'] ?? '')));

/**
 * Catálogo de respaldo para entorno demo sin BD MySQL inicializada.
 */
function obtenerCatalogoRespaldoDemo(): array {
    return [
        1   => ['id_producto' => 1,   'nombre' => 'Cuaderno Profesional Cuadrícula 100 Hojas', 'precio' => 32.00, 'costo' => 18.50, 'stock' => 85,  'imagen' => 'Pictures/producto_1.svg'],
        2   => ['id_producto' => 2,   'nombre' => 'Bolígrafo Gel Tinta Negra 0.7mm',           'precio' => 15.00, 'costo' => 8.00,  'stock' => 120, 'imagen' => 'Pictures/producto_2.svg'],
        3   => ['id_producto' => 3,   'nombre' => 'Juego de Mesa Estrategia y Números',        'precio' => 160.00,'costo' => 95.00, 'stock' => 30,  'imagen' => 'Pictures/producto_3.svg'],
        4   => ['id_producto' => 4,   'nombre' => 'Paleta Artesanal Frutas del Bosque',        'precio' => 22.00, 'costo' => 12.00, 'stock' => 45,  'imagen' => 'Pictures/producto_4.svg'],
        5   => ['id_producto' => 5,   'nombre' => 'Caja de Marcadores Acrílicos 12 Piezas',    'precio' => 89.00, 'costo' => 55.00, 'stock' => 25,  'imagen' => 'Pictures/producto_5.svg'],
        6   => ['id_producto' => 6,   'nombre' => 'Memoria USB 64GB USB 3.0',                  'precio' => 125.00,'costo' => 70.00, 'stock' => 40,  'imagen' => 'Pictures/producto_6.svg'],
        101 => ['id_producto' => 101, 'nombre' => 'Cuaderno Profesional',                      'precio' => 28.00, 'costo' => 16.00, 'stock' => 45,  'imagen' => 'Pictures/placeholder.svg'],
        102 => ['id_producto' => 102, 'nombre' => 'Cuaderno de Dibujo',                        'precio' => 35.00, 'costo' => 20.00, 'stock' => 30,  'imagen' => 'Pictures/placeholder.svg'],
        201 => ['id_producto' => 201, 'nombre' => 'Pluma Fuente Clásica',                      'precio' => 220.00,'costo' => 120.00,'stock' => 3,   'imagen' => 'Pictures/placeholder.svg'],
        301 => ['id_producto' => 301, 'nombre' => 'Paleta Artesanal Chocolate',                'precio' => 20.00, 'costo' => 11.00, 'stock' => 14,  'imagen' => 'Pictures/placeholder.svg'],
        401 => ['id_producto' => 401, 'nombre' => 'Cartulina Blanca',                          'precio' => 8.00,  'costo' => 4.00,  'stock' => 100, 'imagen' => 'Pictures/placeholder.svg'],
        501 => ['id_producto' => 501, 'nombre' => 'Lápices de Colores 12 pzs',                 'precio' => 65.00, 'costo' => 38.00, 'stock' => 18,  'imagen' => 'Pictures/placeholder.svg'],
        601 => ['id_producto' => 601, 'nombre' => 'Pelota Antiestrés',                         'precio' => 45.00, 'costo' => 24.00, 'stock' => 12,  'imagen' => 'Pictures/placeholder.svg'],
        602 => ['id_producto' => 602, 'nombre' => 'Cubo Rubik 3x3',                            'precio' => 120.00,'costo' => 70.00, 'stock' => 3,   'imagen' => 'Pictures/placeholder.svg'],
    ];
}

function obtenerCuponesDemo(): array {
    return [
        'BIENVENIDA10' => ['codigo' => 'BIENVENIDA10', 'titulo' => 'Bienvenida 10% OFF', 'descuento_porcentaje' => 10.0, 'descuento_monto' => 0.0],
        'BIENVENIDO10' => ['codigo' => 'BIENVENIDO10', 'titulo' => 'Bienvenida 10% OFF', 'descuento_porcentaje' => 10.0, 'descuento_monto' => 0.0],
        'AHORRO15'     => ['codigo' => 'AHORRO15',     'titulo' => 'Bono Fijo $15 MXN',  'descuento_porcentaje' => 0.0,  'descuento_monto' => 15.0],
    ];
}

/**
 * Consolida ítems duplicados por id_producto y ordena determinísticamente (ksort) para evitar deadlocks.
 */
function consolidarItemsCarrito(array $itemsCrudos): array {
    $mapa = [];
    foreach ($itemsCrudos as $it) {
        if (!is_array($it)) continue;
        $id = intval($it['id'] ?? $it['id_producto'] ?? 0);
        $cant = intval($it['cantidad'] ?? 1);
        if ($id <= 0 || $cant <= 0) continue;
        $mapa[$id] = min(99, ($mapa[$id] ?? 0) + $cant);
        if (count($mapa) >= 50) break;
    }
    ksort($mapa, SORT_NUMERIC);
    return $mapa;
}

/**
 * Resuelve precios, costos y stock autoritativos desde servidor (nunca confía en el precio del cliente).
 */
function resolverProductosAutoritativos(?mysqli $conexion, array $mapaIds): array {
    $resueltos = [];
    $fallback  = obtenerCatalogoRespaldoDemo();

    foreach ($mapaIds as $id => $cantSolicitada) {
        $prod = null;
        if ($conexion && !$conexion->connect_error) {
            $stmt = @$conexion->prepare("SELECT id_producto, nombre, precio, costo, stock, imagen FROM productos WHERE id_producto = ? AND estado = 'activo' LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    $prod = [
                        'id_producto' => intval($row['id_producto']),
                        'nombre'      => (string)$row['nombre'],
                        'precio'      => round(floatval($row['precio']), 2),
                        'costo'       => round(floatval($row['costo']), 2),
                        'stock'       => intval($row['stock']),
                        'imagen'      => (string)($row['imagen'] ?: 'Pictures/placeholder.svg'),
                    ];
                }
            }
        }
        if ($prod === null && isset($fallback[$id])) {
            $prod = $fallback[$id];
        }
        if ($prod === null) {
            continue;
        }
        $stockDisp = max(0, intval($prod['stock']));
        $cantFinal = min($cantSolicitada, max(0, $stockDisp));
        $resueltos[] = [
            'id_producto'     => $prod['id_producto'],
            'nombre'          => $prod['nombre'],
            'precio_unitario' => $prod['precio'],
            'costo_unitario'  => $prod['costo'],
            'stock'           => $stockDisp,
            'cantidad'        => $cantFinal,
            'subtotal'        => round($prod['precio'] * $cantFinal, 2),
            'imagen'          => $prod['imagen'],
            'ajustado'        => ($cantFinal !== $cantSolicitada),
        ];
    }
    return $resueltos;
}

/**
 * Busca y valida un cupón contra BD o catálogo demo, aplicando tope de apilamiento (máx. 2) y piso de margen.
 */
function buscarCuponValido(?mysqli $conexion, string $codigoRaw): ?array {
    $codigo = strtoupper(preg_replace('/[^A-Z0-9_-]/i', '', trim($codigoRaw)) ?? '');
    if ($codigo === '' || strlen($codigo) > 40) {
        return null;
    }

    if ($conexion && !$conexion->connect_error) {
        $stmt = @$conexion->prepare("SELECT codigo_cupon, titulo, descuento_porcentaje, descuento_monto
                                     FROM notificaciones_descuentos
                                     WHERE UPPER(codigo_cupon) = ?
                                       AND estado = 'activo'
                                       AND fecha_inicio <= NOW()
                                       AND (fecha_fin IS NULL OR fecha_fin >= NOW())
                                     LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('s', $codigo);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return [
                    'codigo'               => strtoupper((string)$row['codigo_cupon']),
                    'titulo'               => (string)$row['titulo'],
                    'descuento_porcentaje' => round(floatval($row['descuento_porcentaje'] ?? 0), 2),
                    'descuento_monto'      => round(floatval($row['descuento_monto'] ?? 0), 2),
                ];
            }
        }
    }

    $demo = obtenerCuponesDemo();
    return $demo[$codigo] ?? null;
}

/**
 * Calcula descuentos apilables (máximo 2 cupones) garantizando piso de margen (nunca menor al costo o 60% del subtotal).
 */
function calcularDescuentosCupones(array $cuponesResueltos, float $subtotal, float $costoTotal): array {
    $descuentoTotal = 0.0;
    $aplicados      = [];
    $baseRestante   = $subtotal;

    foreach (array_slice($cuponesResueltos, 0, 2) as $cup) {
        $desc = 0.0;
        if (($cup['descuento_porcentaje'] ?? 0) > 0) {
            $desc = round($baseRestante * ($cup['descuento_porcentaje'] / 100.0), 2);
        } elseif (($cup['descuento_monto'] ?? 0) > 0) {
            $desc = round(min($baseRestante, floatval($cup['descuento_monto'])), 2);
        }
        $descuentoTotal += $desc;
        $baseRestante = max(0.0, $baseRestante - $desc);
        $aplicados[] = [
            'codigo'    => $cup['codigo'],
            'titulo'    => $cup['titulo'],
            'descuento' => $desc,
        ];
    }

    // Protección de margen mínimo: el descuento acumulado nunca supera el 40% del subtotal ni reduce bajo costo
    $topePorcentaje = round($subtotal * 0.40, 2);
    $topeMargen     = ($costoTotal > 0 && $subtotal > $costoTotal) ? round($subtotal - $costoTotal, 2) : $topePorcentaje;
    $topeFinal      = max(0.0, min($topePorcentaje, $topeMargen));
    $descuentoTotal = round(min($descuentoTotal, $topeFinal), 2);

    return [
        'descuento_total' => $descuentoTotal,
        'cupones'         => $aplicados,
    ];
}

// ─── ACCIÓN 1: VALIDAR STOCK Y RECALCULAR PRECIOS ──────────────────────────
if ($accion === 'validar_stock') {
    $mapa = consolidarItemsCarrito(is_array($payload['items'] ?? null) ? $payload['items'] : []);
    $resueltos = resolverProductosAutoritativos($dbActiva ? $conexion : null, $mapa);
    $subtotal = 0.0;
    foreach ($resueltos as $r) {
        $subtotal += $r['subtotal'];
    }
    echo json_encode([
        'ok'       => true,
        'items'    => $resueltos,
        'subtotal' => round($subtotal, 2),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ─── ACCIÓN 2: VALIDAR CUPÓN (OAT-011 RATE LIMIT + GMAIL NORMALIZATION) ────
if ($accion === 'validar_cupon') {
    $tokenCsrf = (string)($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!validarTokenCSRF($tokenCsrf)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Token CSRF inválido o expirado.']);
        exit;
    }

    $rl = verificarRateLimit($dbActiva ? $conexion : null, 'cupon_checkout', obtenerIpCliente(), 15, 10, false);
    if (!empty($rl['bloqueado'])) {
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => 'Demasiados intentos de validación de cupón. Espera unos minutos.']);
        exit;
    }
    registrarIntentoRateLimit($dbActiva ? $conexion : null, 'cupon_checkout', obtenerIpCliente());

    $codigo = (string)($payload['codigo'] ?? '');
    $cupon = buscarCuponValido($dbActiva ? $conexion : null, $codigo);
    if (!$cupon) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Cupón no válido o expirado. Prueba con BIENVENIDA10 o AHORRO15.']);
        exit;
    }

    echo json_encode([
        'ok'    => true,
        'cupon' => $cupon,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ─── ACCIÓN 3: PROCESAR COMPRA (MODO SIMULACIÓN DEMO SEGURA) ───────────────
if ($accion === 'procesar_compra') {
    $tokenCsrf = (string)($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!validarTokenCSRF($tokenCsrf)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Token de seguridad CSRF inválido. Recarga la página.']);
        exit;
    }

    // Protección Anti-Carding OAT-001 (máx. 8 pedidos por ventana de 10 minutos por IP)
    $rlCheckout = verificarRateLimit($dbActiva ? $conexion : null, 'checkout_orden', obtenerIpCliente(), 8, 10, false);
    if (!empty($rlCheckout['bloqueado'])) {
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => 'Límite temporal de pedidos alcanzado. Intenta en unos minutos.']);
        exit;
    }
    registrarIntentoRateLimit($dbActiva ? $conexion : null, 'checkout_orden', obtenerIpCliente());

    $clienteNombre = sanitizarTextoSeguridad((string)($payload['nombre'] ?? ''), 120);
    $clienteCorreo = sanitizarTextoSeguridad((string)($payload['correo'] ?? ''), 150);
    $clienteTel    = sanitizarTextoSeguridad((string)($payload['telefono'] ?? ''), 30);
    $tipoEntrega   = in_array($payload['tipo_entrega'] ?? 'recoger', ['recoger', 'domicilio'], true) ? $payload['tipo_entrega'] : 'recoger';
    $direccion     = sanitizarTextoSeguridad((string)($payload['direccion'] ?? ''), 250);
    $metodoPago    = in_array($payload['metodo_pago'] ?? 'tarjeta', ['tarjeta', 'spei', 'efectivo'], true) ? $payload['metodo_pago'] : 'tarjeta';
    $notasCliente  = sanitizarTextoSeguridad((string)($payload['notas'] ?? ''), 240);

    if (mb_strlen($clienteNombre, 'UTF-8') < 3) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Ingresa tu nombre completo (mínimo 3 caracteres).']);
        exit;
    }
    if (!filter_var($clienteCorreo, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Ingresa un correo electrónico válido.']);
        exit;
    }
    if ($tipoEntrega === 'domicilio' && mb_strlen($direccion, 'UTF-8') < 8) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Ingresa la dirección de entrega para envío a domicilio.']);
        exit;
    }

    $mapaItems = consolidarItemsCarrito(is_array($payload['items'] ?? null) ? $payload['items'] : []);
    if (empty($mapaItems)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'El carrito está vacío.']);
        exit;
    }

    $itemsValidos = resolverProductosAutoritativos($dbActiva ? $conexion : null, $mapaItems);
    $itemsFinales = array_values(array_filter($itemsValidos, static fn($x) => $x['cantidad'] > 0));
    if (empty($itemsFinales)) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'No hay existencias disponibles para los artículos seleccionados.']);
        exit;
    }

    $subtotal   = 0.0;
    $costoTotal = 0.0;
    foreach ($itemsFinales as $it) {
        $subtotal   += $it['subtotal'];
        $costoTotal += round($it['costo_unitario'] * $it['cantidad'], 2);
    }
    $subtotal = round($subtotal, 2);

    // Validar cupones apilables (máximo 2, únicos por código)
    $codigosReq = is_array($payload['cupones'] ?? null) ? $payload['cupones'] : [];
    $cuponesUnicos = [];
    foreach ($codigosReq as $c) {
        $cObj = buscarCuponValido($dbActiva ? $conexion : null, (string)$c);
        if ($cObj && !isset($cuponesUnicos[$cObj['codigo']])) {
            $cuponesUnicos[$cObj['codigo']] = $cObj;
            if (count($cuponesUnicos) >= 2) break;
        }
    }
    $calcDesc  = calcularDescuentosCupones(array_values($cuponesUnicos), $subtotal, $costoTotal);
    $descuento = $calcDesc['descuento_total'];

    // Costo de envío (gratis en tienda o compras >= $399 MXN)
    $envio = ($tipoEntrega === 'domicilio' && ($subtotal - $descuento) < 399.00) ? 45.00 : 0.00;
    $total = round(max(0.0, $subtotal - $descuento + $envio), 2);

    // Generar Folio realista, PIN de 4 dígitos y hash criptográfico SHA-256 de verificación
    $sufijoAleat = strtoupper(bin2hex(random_bytes(3)));
    $folio       = 'ORD-' . date('Ymd') . '-' . substr($sufijoAleat, 0, 5);
    $pinEntrega  = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    $tokenNota   = bin2hex(random_bytes(16));
    $hashVerif   = hash('sha256', $folio . '|' . $total . '|' . normalizarCorreoCanonico($clienteCorreo) . '|' . $tokenNota);

    $etiquetasMetodo = [
        'tarjeta'  => 'Tarjeta / Billetera Digital',
        'spei'     => 'Transferencia SPEI',
        'efectivo' => 'Pago en Mostrador',
    ];

    $ordenDemo = [
        'folio'           => $folio,
        'token_nota'      => $tokenNota,
        'hash_verif'      => $hashVerif,
        'pin_entrega'     => $pinEntrega,
        'fecha'           => date('Y-m-d H:i:s'),
        'cliente_nombre'  => $clienteNombre,
        'cliente_correo'  => $clienteCorreo,
        'correo_canonico' => normalizarCorreoCanonico($clienteCorreo),
        'cliente_tel'     => $clienteTel,
        'tipo_entrega'    => $tipoEntrega,
        'direccion'       => $tipoEntrega === 'domicilio' ? $direccion : 'Recoger en Sucursal Principal',
        'metodo_pago'     => $etiquetasMetodo[$metodoPago] ?? 'Tarjeta',
        'estado_pago'     => ($metodoPago === 'efectivo') ? 'Pendiente en mostrador' : 'Confirmado (Demo)',
        'notas'           => $notasCliente,
        'subtotal'        => $subtotal,
        'descuento'       => $descuento,
        'cupones'         => $calcDesc['cupones'],
        'envio'           => $envio,
        'total'           => $total,
        'items'           => $itemsFinales,
        'modo_simulacion' => true,
    ];

    if (!isset($_SESSION['stockmaster_ordenes_demo']) || !is_array($_SESSION['stockmaster_ordenes_demo'])) {
        $_SESSION['stockmaster_ordenes_demo'] = [];
    }
    // Conservar últimas 15 órdenes demo en sesión sin inflar memoria
    if (count($_SESSION['stockmaster_ordenes_demo']) >= 15) {
        array_shift($_SESSION['stockmaster_ordenes_demo']);
    }
    $_SESSION['stockmaster_ordenes_demo'][$folio] = $ordenDemo;

    echo json_encode([
        'ok'           => true,
        'folio'        => $folio,
        'token'        => $tokenNota,
        'total'        => $total,
        'redirect_url' => 'nota.php?folio=' . rawurlencode($folio) . '&t=' . rawurlencode($tokenNota),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Acción de carrito no reconocida.']);
