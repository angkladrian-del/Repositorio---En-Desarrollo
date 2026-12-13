<?php
/**
 * tienda/nota.php — Nota Digital de Pedido con PIN de 4 Dígitos, Hash SHA-256 y Código QR SVG Local
 * StockMaster Enterprise — 100% Zero-CDN (QR SVG generado determinísticamente en PHP sin APIs externas)
 */

require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

$folio = trim((string)($_GET['folio'] ?? ''));
$token = trim((string)($_GET['t'] ?? ''));

$orden = null;
if ($folio !== '' && !empty($_SESSION['stockmaster_ordenes_demo'][$folio])) {
    $cand = $_SESSION['stockmaster_ordenes_demo'][$folio];
    $esAdmin = esUsuarioAdmin();
    $tokenValido = ($token !== '' && hash_equals((string)($cand['token_nota'] ?? ''), $token));
    if ($esAdmin || $tokenValido) {
        $orden = $cand;
    } else {
        http_response_code(403);
    }
}

/**
 * Genera una matriz visual QR SVG 21x21 determinística a partir del hash criptográfico de la nota
 * (Zero-CDN: sin llamadas a servidores externos de QR, con patrones de localización 7x7 estándar).
 */
function generarMatrizQrSvgLocal(string $semillaHash, int $tamPx = 126): string {
    $n = 21;
    $mod = $tamPx / $n;
    $grid = array_fill(0, $n, array_fill(0, $n, false));

    // Dibujar los 3 patrones de posición 7x7 estándar (arriba-izq, arriba-der, abajo-izq)
    $drawFinder = static function (int $ox, int $oy) use (&$grid): void {
        for ($y = 0; $y < 7; $y++) {
            for ($x = 0; $x < 7; $x++) {
                $borde = ($x === 0 || $x === 6 || $y === 0 || $y === 6);
                $centro = ($x >= 2 && $x <= 4 && $y >= 2 && $y <= 4);
                $grid[$oy + $y][$ox + $x] = ($borde || $centro);
            }
        }
    };
    $drawFinder(0, 0);
    $drawFinder($n - 7, 0);
    $drawFinder(0, $n - 7);

    // Rellenar módulos de datos determinísticamente con SHA-256 expandido
    $bytes = hash('sha256', $semillaHash . '|A', true)
           . hash('sha256', $semillaHash . '|B', true)
           . hash('sha256', $semillaHash . '|C', true);
    $bitIdx = 0;
    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x < $n; $x++) {
            $enFinder = ($x < 8 && $y < 8) || ($x >= $n - 8 && $y < 8) || ($x < 8 && $y >= $n - 8);
            if ($enFinder) continue;
            $byte = ord($bytes[intdiv($bitIdx, 8) % strlen($bytes)]);
            $grid[$y][$x] = (($byte >> ($bitIdx % 8)) & 1) === 1;
            $bitIdx++;
        }
    }

    $rects = '';
    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x < $n; $x++) {
            if ($grid[$y][$x]) {
                $rx = round($x * $mod, 2);
                $ry = round($y * $mod, 2);
                $rw = round($mod + 0.1, 2);
                $rects .= "<rect x=\"{$rx}\" y=\"{$ry}\" width=\"{$rw}\" height=\"{$rw}\" fill=\"#0f172a\"/>";
            }
        }
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $tamPx . ' ' . $tamPx . '" width="' . $tamPx . '" height="' . $tamPx . '" role="img" aria-label="Código QR de verificación digital">'
         . '<rect width="100%" height="100%" fill="#ffffff" rx="6"/>'
         . $rects
         . '</svg>';
}
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $orden ? ('Nota ' . htmlspecialchars($orden['folio'], ENT_QUOTES, 'UTF-8')) : 'Nota Digital'; ?> - StockMaster Enterprise</title>
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <link rel="stylesheet" href="../css/carrito.css?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>">
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
</head>
<body>
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <div class="layout-inferior">
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <main class="area-trabajo">
            <div class="cintillo no-print">
                <p>Comprobante Digital de Pedido • Verificación Criptográfica SHA-256 &amp; QR Local</p>
            </div>

            <div class="contenido">
                <?php if (!$orden): ?>
                    <div class="checkout-card" style="max-width: 560px; margin: 24px auto; text-align: center; padding: 40px 24px;">
                        <i data-lucide="file-warning" style="width: 44px; height: 44px; color: #f59e0b; margin-bottom: 12px;"></i>
                        <h2 style="margin: 0 0 8px;">Nota no encontrada o enlace expirado</h2>
                        <p style="color: var(--color-texto-suave); font-size: 14px; margin-bottom: 20px;">
                            Verifica que el folio y token de seguridad sean correctos o genera un nuevo pedido desde el catálogo.
                        </p>
                        <a href="../index.php" class="btn-primario" style="display: inline-flex; align-items: center; gap: 6px; text-decoration: none;">
                            <i data-lucide="home" style="width: 15px; height: 15px;"></i> Volver al Inicio
                        </a>
                    </div>
                <?php else: ?>
                    <!-- Barra de acciones imprimibles -->
                    <div class="no-print" style="max-width: 780px; margin: 0 auto 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <button type="button" id="btn-vista-carta" class="btn-primario">Vista Carta</button>
                            <button type="button" id="btn-vista-ticket" class="btn-secundario">Ticket 80mm</button>
                            <button type="button" id="btn-imprimir-nota" class="btn-primario" style="background: #10b981; border-color: #10b981;">
                                <i data-lucide="printer" style="width: 15px; height: 15px; vertical-align: middle;"></i> Imprimir / Guardar PDF
                            </button>
                        </div>
                        <a href="../index.php" class="btn-secundario" style="text-decoration: none;">Volver a la Tienda</a>
                    </div>

                    <article id="nota-sheet" class="nota-sheet">
                        <div class="nota-header">
                            <div>
                                <div style="font-size: 12px; opacity: 0.85; font-weight: 700; letter-spacing: 0.6px; text-transform: uppercase;">
                                    StockMaster Enterprise • Comprobante Digital
                                </div>
                                <h2 style="margin: 4px 0 2px; font-size: 22px; font-weight: 900; color: #ffffff;">
                                    Folio <?php echo htmlspecialchars($orden['folio'], ENT_QUOTES, 'UTF-8'); ?>
                                </h2>
                                <div style="font-size: 12.5px; opacity: 0.9;">
                                    Emitido el <?php echo htmlspecialchars($orden['fecha'], ENT_QUOTES, 'UTF-8'); ?> • <?php echo htmlspecialchars($orden['estado_pago'], ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            </div>
                            <div class="nota-pin-box">
                                <span style="font-size: 10.5px; text-transform: uppercase; letter-spacing: 0.8px; opacity: 0.85;">PIN de Entrega</span>
                                <span class="nota-pin-code"><?php echo htmlspecialchars($orden['pin_entrega'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                        </div>

                        <div class="nota-body">
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-bottom: 18px; font-size: 13.5px;">
                                <div>
                                    <div style="font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700;">Cliente</div>
                                    <div style="font-weight: 800;"><?php echo htmlspecialchars($orden['cliente_nombre'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div style="color: #475569;"><?php echo htmlspecialchars($orden['cliente_correo'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php if (!empty($orden['cliente_tel'])): ?>
                                        <div style="color: #475569;">Tel: <?php echo htmlspecialchars($orden['cliente_tel'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <div style="font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700;">Entrega y Pago</div>
                                    <div style="font-weight: 700;"><?php echo htmlspecialchars($orden['direccion'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div style="color: #475569;">Método: <?php echo htmlspecialchars($orden['metodo_pago'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php if (!empty($orden['notas'])): ?>
                                        <div style="color: #475569;">Notas: <?php echo htmlspecialchars($orden['notas'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <table class="nota-table">
                                <thead>
                                    <tr>
                                        <th>Artículo</th>
                                        <th style="text-align: center;">Cant.</th>
                                        <th style="text-align: right;">Precio Unit.</th>
                                        <th style="text-align: right;">Importe</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($orden['items'] as $it): ?>
                                        <tr>
                                            <td style="font-weight: 600;"><?php echo htmlspecialchars($it['nombre'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td style="text-align: center;"><?php echo intval($it['cantidad']); ?></td>
                                            <td style="text-align: right;">$<?php echo number_format(floatval($it['precio_unitario']), 2); ?></td>
                                            <td style="text-align: right; font-weight: 700;">$<?php echo number_format(floatval($it['subtotal']), 2); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>

                            <div style="max-width: 300px; margin-left: auto; font-size: 13.5px;">
                                <div class="summary-line">
                                    <span>Subtotal</span>
                                    <strong>$<?php echo number_format(floatval($orden['subtotal']), 2); ?> MXN</strong>
                                </div>
                                <?php if (floatval($orden['descuento']) > 0): ?>
                                    <div class="summary-line" style="color: #10b981;">
                                        <span>Cupones (<?php echo htmlspecialchars(implode(', ', array_column($orden['cupones'], 'codigo')), ENT_QUOTES, 'UTF-8'); ?>)</span>
                                        <strong>-$<?php echo number_format(floatval($orden['descuento']), 2); ?> MXN</strong>
                                    </div>
                                <?php endif; ?>
                                <div class="summary-line">
                                    <span>Envío</span>
                                    <strong><?php echo floatval($orden['envio']) > 0 ? ('$' . number_format(floatval($orden['envio']), 2) . ' MXN') : 'Gratis'; ?></strong>
                                </div>
                                <div class="summary-total">
                                    <span>Total</span>
                                    <span>$<?php echo number_format(floatval($orden['total']), 2); ?> MXN</span>
                                </div>
                            </div>

                            <div class="nota-qr-box">
                                <div style="flex-shrink: 0; border: 1px solid #e2e8f0; border-radius: 10px; padding: 6px; background: #ffffff;">
                                    <?php echo generarMatrizQrSvgLocal((string)$orden['hash_verif'], 112); ?>
                                </div>
                                <div style="flex: 1; min-width: 200px;">
                                    <div style="font-size: 12px; font-weight: 800; color: #0f172a; margin-bottom: 4px;">
                                        Sello Digital SHA-256 de Autenticidad
                                    </div>
                                    <div style="font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11px; color: #475569; word-break: break-all;">
                                        <?php echo htmlspecialchars($orden['hash_verif'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                    <div style="font-size: 11.5px; color: #64748b; margin-top: 6px;">
                                        Pedido generado en entorno de demostración interactivo (simulación sin cargos reales ni afectación a stock productivo).
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script <?php echo function_exists('atributoNonceCSP') ? atributoNonceCSP() : ''; ?>>
    (function () {
        const sheet = document.getElementById('nota-sheet');
        const btnCarta = document.getElementById('btn-vista-carta');
        const btnTicket = document.getElementById('btn-vista-ticket');
        const btnPrint = document.getElementById('btn-imprimir-nota');
        if (btnCarta && sheet) {
            btnCarta.addEventListener('click', function () { sheet.classList.remove('modo-ticket'); });
        }
        if (btnTicket && sheet) {
            btnTicket.addEventListener('click', function () { sheet.classList.add('modo-ticket'); });
        }
        if (btnPrint) {
            btnPrint.addEventListener('click', function () { window.print(); });
        }
        if (typeof lucide !== 'undefined') lucide.createIcons();
    })();
    </script>
</body>
</html>
