<?php
/**
 * tienda/checkout.php — Checkout Interactivo Enterprise (Modo Simulación Demo Segura)
 * StockMaster Enterprise — Cero CDNs externos, CSP Enforcing con Nonces, Cero Handlers Inline,
 * Recálculo autoritativo en servidor y cupones apilables sin botones internos de QA.
 */

require_once __DIR__ . '/../auth/seguridad.php';
iniciarSesionSegura();
aplicarCabecerasAntiCacheDinamico();

$usuarioActual = $_SESSION['usuario'] ?? null;
$nombrePre = $usuarioActual ? trim(($usuarioActual['nombre'] ?? '') . ' ' . ($usuarioActual['apellido'] ?? '')) : '';
$correoPre = $usuarioActual ? (string)($usuarioActual['correo'] ?? '') : '';
$telPre    = $usuarioActual ? (string)($usuarioActual['telefono'] ?? '') : '';
?>
<!DOCTYPE html>
<html lang="es-mx">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finalizar Pedido - StockMaster Enterprise</title>
    <?php $archivosCss = ['styles', 'app-enterprise']; include __DIR__ . '/../componentes/cargador_css.php'; ?>
    <link rel="stylesheet" href="../css/carrito.css?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>">
    <script src="../js/vendor/lucide.min.js?v=0.469.0" integrity="sha384-hJnF5AwidE18GSWTAGHv3ByzzvfNZ1Tcx5y1UUV3WkauuMCEzBJBMSwSt/PUPXnM"></script>
</head>
<body>
    <?php include __DIR__ . '/../componentes/cabecera.php'; ?>

    <div class="layout-inferior">
        <?php include __DIR__ . '/../componentes/sidebar.php'; ?>

        <main class="area-trabajo">
            <div class="cintillo">
                <p>Finalizar Pedido • Validación de Stock en Servidor, Cupones Apilables y Nota Digital con QR</p>
            </div>

            <div class="contenido">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
                    <div>
                        <h2 style="margin: 0; font-size: 22px; font-weight: 800;">Checkout de Pedido</h2>
                        <p style="margin: 4px 0 0; font-size: 13.5px; color: var(--color-texto-suave);">
                            Completa los datos de entrega y pago para generar tu Nota Digital con PIN de 4 dígitos y código QR de verificación.
                        </p>
                    </div>
                    <a href="../MenuLateral/papeleria.php" class="btn-secundario" style="display: inline-flex; align-items: center; gap: 6px; text-decoration: none;">
                        <i data-lucide="arrow-left" style="width: 15px; height: 15px;"></i> Seguir comprando
                    </a>
                </div>

                <div id="checkout-alerta" style="display: none; padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 13.5px; font-weight: 600;"></div>

                <div id="checkout-vacio" class="checkout-card" style="display: none; text-align: center; padding: 48px 24px;">
                    <i data-lucide="shopping-bag" style="width: 44px; height: 44px; color: var(--color-texto-suave); margin-bottom: 12px;"></i>
                    <h3 style="margin: 0 0 8px;">Tu carrito está vacío</h3>
                    <p style="color: var(--color-texto-suave); font-size: 14px; margin-bottom: 20px;">
                        Agrega artículos desde la vitrina o el catálogo para probar el flujo completo de compra y nota digital.
                    </p>
                    <a href="../index.php" class="btn-primario" style="display: inline-flex; align-items: center; gap: 8px; text-decoration: none;">
                        <i data-lucide="sparkles" style="width: 16px; height: 16px;"></i> Ir a la Vitrina
                    </a>
                </div>

                <form id="form-checkout" class="checkout-grid" novalidate>
                    <!-- Columna Izquierda: Datos, Entrega, Pago y Cupones -->
                    <div>
                        <div class="checkout-card">
                            <h3 class="checkout-card-title">
                                <i data-lucide="user-check" style="width: 18px; height: 18px; color: #2563eb;"></i>
                                1. Datos del Cliente
                            </h3>
                            <div class="checkout-form-grid">
                                <div class="checkout-field">
                                    <label for="chk-nombre">Nombre completo *</label>
                                    <input type="text" id="chk-nombre" name="nombre" required maxlength="120"
                                           placeholder="Ej. Andrea Morales"
                                           value="<?php echo htmlspecialchars($nombrePre, ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="checkout-field">
                                    <label for="chk-correo">Correo electrónico *</label>
                                    <input type="email" id="chk-correo" name="correo" required maxlength="150"
                                           placeholder="correo@ejemplo.com"
                                           value="<?php echo htmlspecialchars($correoPre, ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="checkout-field">
                                    <label for="chk-tel">Teléfono de contacto</label>
                                    <input type="tel" id="chk-tel" name="telefono" maxlength="30"
                                           placeholder="55 1234 5678"
                                           value="<?php echo htmlspecialchars($telPre, ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="checkout-field">
                                    <label for="chk-notas">Notas del pedido (opcional)</label>
                                    <input type="text" id="chk-notas" name="notas" maxlength="240"
                                           placeholder="Ej. Entregar con bolsa de regalo">
                                </div>
                            </div>
                        </div>

                        <div class="checkout-card">
                            <h3 class="checkout-card-title">
                                <i data-lucide="truck" style="width: 18px; height: 18px; color: #2563eb;"></i>
                                2. Modalidad de Entrega
                            </h3>
                            <div class="checkout-options-grid">
                                <label class="checkout-radio-card selected" data-radio-group="entrega">
                                    <input type="radio" name="tipo_entrega" value="recoger" checked>
                                    <strong style="font-size: 14px;">Recoger en Sucursal</strong>
                                    <span style="font-size: 12px; color: #10b981; font-weight: 700;">Gratis • Listo con PIN de 4 dígitos</span>
                                </label>
                                <label class="checkout-radio-card" data-radio-group="entrega">
                                    <input type="radio" name="tipo_entrega" value="domicilio">
                                    <strong style="font-size: 14px;">Envío a Domicilio</strong>
                                    <span style="font-size: 12px; color: var(--color-texto-suave);">$45.00 MXN (Gratis desde $399)</span>
                                </label>
                            </div>
                            <div id="bloque-direccion" class="checkout-field" style="display: none; margin-top: 14px;">
                                <label for="chk-direccion">Dirección completa de entrega *</label>
                                <input type="text" id="chk-direccion" name="direccion" maxlength="250"
                                       placeholder="Calle, número exterior/interior, colonia y código postal">
                            </div>
                        </div>

                        <div class="checkout-card">
                            <h3 class="checkout-card-title">
                                <i data-lucide="credit-card" style="width: 18px; height: 18px; color: #2563eb;"></i>
                                3. Método de Pago
                            </h3>
                            <div class="checkout-options-grid">
                                <label class="checkout-radio-card selected" data-radio-group="pago">
                                    <input type="radio" name="metodo_pago" value="tarjeta" checked>
                                    <strong style="font-size: 14px;">Tarjeta / Billetera Digital</strong>
                                    <span style="font-size: 12px; color: var(--color-texto-suave);">Confirmación instantánea</span>
                                </label>
                                <label class="checkout-radio-card" data-radio-group="pago">
                                    <input type="radio" name="metodo_pago" value="spei">
                                    <strong style="font-size: 14px;">Transferencia SPEI</strong>
                                    <span style="font-size: 12px; color: var(--color-texto-suave);">Referencia bancaria única</span>
                                </label>
                                <label class="checkout-radio-card" data-radio-group="pago">
                                    <input type="radio" name="metodo_pago" value="efectivo">
                                    <strong style="font-size: 14px;">Pago en Mostrador</strong>
                                    <span style="font-size: 12px; color: var(--color-texto-suave);">Liquida al recoger tu pedido</span>
                                </label>
                            </div>
                        </div>

                        <div class="checkout-card">
                            <h3 class="checkout-card-title">
                                <i data-lucide="ticket-percent" style="width: 18px; height: 18px; color: #10b981;"></i>
                                4. Cupones Promocionales (Hasta 2 apilables)
                            </h3>
                            <div class="coupon-row">
                                <input type="text" id="input-cupon" maxlength="40" placeholder="Ingresa tu código de descuento">
                                <button type="button" id="btn-aplicar-cupon" class="btn-primario" style="white-space: nowrap;">
                                    Aplicar Cupón
                                </button>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 10px; font-size: 12px; color: var(--color-texto-suave);">
                                <span>Códigos demo disponibles:</span>
                                <button type="button" class="coupon-hint-btn" data-cupon-hint="BIENVENIDA10">BIENVENIDA10 (-10%)</button>
                                <button type="button" class="coupon-hint-btn" data-cupon-hint="AHORRO15">AHORRO15 (-$15)</button>
                            </div>
                            <div id="cupon-feedback" style="margin-top: 8px; font-size: 12.5px; font-weight: 600;"></div>
                            <div id="cupones-aplicados" class="coupon-chips"></div>
                        </div>
                    </div>

                    <!-- Columna Derecha: Resumen Autoritativo y Confirmación -->
                    <div>
                        <div class="checkout-card" style="position: sticky; top: 84px;">
                            <h3 class="checkout-card-title">
                                <i data-lucide="receipt" style="width: 18px; height: 18px; color: #2563eb;"></i>
                                Resumen de tu Pedido
                            </h3>
                            <div id="checkout-items-list" style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 16px;"></div>

                            <div class="summary-line">
                                <span>Subtotal</span>
                                <strong id="sum-subtotal">$0.00 MXN</strong>
                            </div>
                            <div class="summary-line" id="row-descuento" style="display: none; color: #10b981;">
                                <span>Descuento por cupones</span>
                                <strong id="sum-descuento">-$0.00 MXN</strong>
                            </div>
                            <div class="summary-line">
                                <span>Envío</span>
                                <strong id="sum-envio">Gratis</strong>
                            </div>
                            <div class="summary-total">
                                <span>Total a Pagar</span>
                                <span id="sum-total">$0.00 MXN</span>
                            </div>

                            <button type="submit" id="btn-confirmar-pedido" class="btn-cart-checkout" style="margin-top: 18px;">
                                Confirmar Pedido y Generar Nota &rarr;
                            </button>

                            <div class="checkout-demo-footnote">
                                <i data-lucide="shield-check" style="width: 16px; height: 16px; color: #2563eb; flex-shrink: 0;"></i>
                                <span>Entorno de demostración interactivo: simulación segura con validación en servidor y sin cargos reales.</span>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <script src="../js/checkout.js?v=<?php echo defined('STOCKMASTER_APP_VERSION') ? STOCKMASTER_APP_VERSION : '3.0.0'; ?>"></script>
</body>
</html>
