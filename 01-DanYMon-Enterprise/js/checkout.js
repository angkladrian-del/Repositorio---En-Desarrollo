/**
 * js/checkout.js — Controlador Interactivo de Checkout (CSP Strict, 0 Handlers Inline)
 * StockMaster Enterprise — Sincroniza stock/precios desde servidor, gestiona cupones apilables
 * y procesa la compra en modo simulación limpia hacia tienda/nota.php.
 */
(function () {
    'use strict';

    let itemsServidor = [];
    let cuponesActivos = [];

    function fmt(n) {
        return '$' + (Number(n) || 0).toFixed(2) + ' MXN';
    }

    function getCsrf() {
        if (typeof window.STOCKMASTER_CSRF === 'string' && window.STOCKMASTER_CSRF) {
            return window.STOCKMASTER_CSRF;
        }
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function mostrarAlerta(msg, tipo) {
        const box = document.getElementById('checkout-alerta');
        if (!box) return;
        if (!msg) {
            box.style.display = 'none';
            return;
        }
        box.textContent = msg;
        box.style.display = 'block';
        if (tipo === 'error') {
            box.style.background = 'rgba(239, 68, 68, 0.12)';
            box.style.border = '1px solid rgba(239, 68, 68, 0.35)';
            box.style.color = '#991b1b';
        } else {
            box.style.background = 'rgba(16, 185, 129, 0.12)';
            box.style.border = '1px solid rgba(16, 185, 129, 0.35)';
            box.style.color = '#065f46';
        }
    }

    function obtenerTipoEntrega() {
        const checked = document.querySelector('input[name="tipo_entrega"]:checked');
        return checked ? checked.value : 'recoger';
    }

    function calcularDescuentoLocal(subtotal) {
        let desc = 0;
        let base = subtotal;
        cuponesActivos.slice(0, 2).forEach(function (c) {
            let d = 0;
            if (c.descuento_porcentaje > 0) {
                d = Math.round(base * (c.descuento_porcentaje / 100) * 100) / 100;
            } else if (c.descuento_monto > 0) {
                d = Math.min(base, Number(c.descuento_monto) || 0);
            }
            desc += d;
            base = Math.max(0, base - d);
        });
        const tope = Math.round(subtotal * 0.40 * 100) / 100;
        return Math.round(Math.min(desc, tope) * 100) / 100;
    }

    function renderizarResumen() {
        const form = document.getElementById('form-checkout');
        const vacio = document.getElementById('checkout-vacio');
        const lista = document.getElementById('checkout-items-list');
        if (!form || !vacio || !lista) return;

        if (!itemsServidor.length) {
            form.style.display = 'none';
            vacio.style.display = 'block';
            return;
        }
        form.style.display = '';
        vacio.style.display = 'none';

        lista.textContent = '';
        let subtotal = 0;
        itemsServidor.forEach(function (it) {
            subtotal += Number(it.subtotal) || 0;
            const row = document.createElement('div');
            row.style.display = 'flex';
            row.style.justifyContent = 'space-between';
            row.style.alignItems = 'center';
            row.style.gap = '10px';
            row.style.padding = '8px 0';
            row.style.borderBottom = '1px solid var(--color-borde, #e2e8f0)';

            const left = document.createElement('div');
            const name = document.createElement('div');
            name.style.fontWeight = '700';
            name.style.fontSize = '13.5px';
            name.textContent = it.nombre;
            const meta = document.createElement('div');
            meta.style.fontSize = '12px';
            meta.style.color = 'var(--color-texto-suave, #64748b)';
            meta.textContent = it.cantidad + ' × $' + Number(it.precio_unitario).toFixed(2);
            left.appendChild(name);
            left.appendChild(meta);

            const right = document.createElement('strong');
            right.style.fontSize = '13.5px';
            right.textContent = '$' + Number(it.subtotal).toFixed(2);

            row.appendChild(left);
            row.appendChild(right);
            lista.appendChild(row);
        });

        subtotal = Math.round(subtotal * 100) / 100;
        const descuento = calcularDescuentoLocal(subtotal);
        const entrega = obtenerTipoEntrega();
        const envio = (entrega === 'domicilio' && (subtotal - descuento) < 399) ? 45 : 0;
        const total = Math.round(Math.max(0, subtotal - descuento + envio) * 100) / 100;

        document.getElementById('sum-subtotal').textContent = fmt(subtotal);
        const rowDesc = document.getElementById('row-descuento');
        if (descuento > 0) {
            rowDesc.style.display = 'flex';
            document.getElementById('sum-descuento').textContent = '-' + fmt(descuento);
        } else {
            rowDesc.style.display = 'none';
        }
        document.getElementById('sum-envio').textContent = envio > 0 ? fmt(envio) : 'Gratis';
        document.getElementById('sum-total').textContent = fmt(total);
    }

    function renderizarCupones() {
        const cont = document.getElementById('cupones-aplicados');
        if (!cont) return;
        cont.textContent = '';
        cuponesActivos.forEach(function (c) {
            const chip = document.createElement('span');
            chip.className = 'coupon-chip';
            const lbl = document.createElement('span');
            lbl.textContent = c.codigo + ' (' + c.titulo + ')';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.dataset.quitarCupon = c.codigo;
            btn.title = 'Quitar cupón';
            btn.textContent = '×';
            chip.appendChild(lbl);
            chip.appendChild(btn);
            cont.appendChild(chip);
        });
        renderizarResumen();
    }

    async function sincronizarConServidor() {
        const carritoLocal = window.StockMasterCart ? window.StockMasterCart.leer() : [];
        if (!carritoLocal.length) {
            itemsServidor = [];
            renderizarResumen();
            return;
        }
        try {
            const res = await fetch('../procesos/api_carrito.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrf() },
                body: JSON.stringify({ accion: 'validar_stock', items: carritoLocal })
            });
            const data = await res.json();
            if (data && data.ok && Array.isArray(data.items)) {
                itemsServidor = data.items.filter(function (i) { return i.cantidad > 0; });
            } else {
                itemsServidor = carritoLocal.map(function (i) {
                    return {
                        id_producto: i.id,
                        nombre: i.nombre,
                        precio_unitario: Number(i.precio) || 0,
                        cantidad: parseInt(i.cantidad, 10) || 1,
                        subtotal: (Number(i.precio) || 0) * (parseInt(i.cantidad, 10) || 1)
                    };
                });
            }
        } catch (e) {
            itemsServidor = carritoLocal.map(function (i) {
                return {
                    id_producto: i.id,
                    nombre: i.nombre,
                    precio_unitario: Number(i.precio) || 0,
                    cantidad: parseInt(i.cantidad, 10) || 1,
                    subtotal: (Number(i.precio) || 0) * (parseInt(i.cantidad, 10) || 1)
                };
            });
        }
        renderizarResumen();
    }

    async function aplicarCupon(codigoManual) {
        const input = document.getElementById('input-cupon');
        const fb = document.getElementById('cupon-feedback');
        const codigo = String(codigoManual || (input ? input.value : '')).trim().toUpperCase();
        if (!codigo) return;

        if (cuponesActivos.length >= 2) {
            if (fb) { fb.style.color = '#b45309'; fb.textContent = 'Máximo 2 cupones apilables por pedido.'; }
            return;
        }
        if (cuponesActivos.some(function (c) { return c.codigo === codigo; })) {
            if (fb) { fb.style.color = '#b45309'; fb.textContent = 'Ese cupón ya está aplicado.'; }
            return;
        }

        try {
            const res = await fetch('../procesos/api_carrito.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrf() },
                body: JSON.stringify({ accion: 'validar_cupon', codigo: codigo, csrf_token: getCsrf() })
            });
            const data = await res.json();
            if (data && data.ok && data.cupon) {
                cuponesActivos.push(data.cupon);
                if (input) input.value = '';
                if (fb) { fb.style.color = '#047857'; fb.textContent = '✓ Cupón ' + data.cupon.codigo + ' aplicado correctamente.'; }
                renderizarCupones();
            } else {
                if (fb) { fb.style.color = '#b91c1c'; fb.textContent = (data && data.error) ? data.error : 'Cupón no válido.'; }
            }
        } catch (e) {
            if (fb) { fb.style.color = '#b91c1c'; fb.textContent = 'Error de comunicación al validar cupón.'; }
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        sincronizarConServidor();

        // Sincronizar si el usuario edita el drawer mientras está en checkout
        window.addEventListener('stockmaster:cart-updated', sincronizarConServidor);

        // Toggle visual de tarjetas radio (entrega y pago)
        document.querySelectorAll('.checkout-radio-card input[type="radio"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                const group = radio.closest('.checkout-radio-card')?.dataset.radioGroup;
                document.querySelectorAll('.checkout-radio-card[data-radio-group="' + group + '"]').forEach(function (lbl) {
                    lbl.classList.remove('selected');
                });
                radio.closest('.checkout-radio-card')?.classList.add('selected');

                const bloqueDir = document.getElementById('bloque-direccion');
                if (bloqueDir) {
                    bloqueDir.style.display = obtenerTipoEntrega() === 'domicilio' ? 'block' : 'none';
                }
                renderizarResumen();
            });
        });

        const btnCupon = document.getElementById('btn-aplicar-cupon');
        if (btnCupon) {
            btnCupon.addEventListener('click', function () { aplicarCupon(); });
        }

        document.addEventListener('click', function (e) {
            const hint = e.target.closest('[data-cupon-hint]');
            if (hint) {
                aplicarCupon(hint.dataset.cuponHint);
                return;
            }
            const rm = e.target.closest('[data-quitar-cupon]');
            if (rm) {
                const cod = rm.dataset.quitarCupon;
                cuponesActivos = cuponesActivos.filter(function (c) { return c.codigo !== cod; });
                renderizarCupones();
            }
        });

        const form = document.getElementById('form-checkout');
        if (form) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                mostrarAlerta('', '');

                const btn = document.getElementById('btn-confirmar-pedido');
                const nombre = (document.getElementById('chk-nombre')?.value || '').trim();
                const correo = (document.getElementById('chk-correo')?.value || '').trim();
                const telefono = (document.getElementById('chk-tel')?.value || '').trim();
                const notas = (document.getElementById('chk-notas')?.value || '').trim();
                const direccion = (document.getElementById('chk-direccion')?.value || '').trim();
                const tipoEntrega = obtenerTipoEntrega();
                const metodoPago = document.querySelector('input[name="metodo_pago"]:checked')?.value || 'tarjeta';

                if (nombre.length < 3) {
                    mostrarAlerta('Por favor ingresa tu nombre completo (mínimo 3 caracteres).', 'error');
                    return;
                }
                if (!correo.includes('@')) {
                    mostrarAlerta('Por favor ingresa un correo electrónico válido.', 'error');
                    return;
                }
                if (tipoEntrega === 'domicilio' && direccion.length < 8) {
                    mostrarAlerta('Por favor ingresa la dirección completa para envío a domicilio.', 'error');
                    return;
                }

                if (btn) {
                    btn.disabled = true;
                    btn.textContent = 'Validando pedido...';
                }

                try {
                    const res = await fetch('../procesos/api_carrito.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrf() },
                        body: JSON.stringify({
                            accion: 'procesar_compra',
                            csrf_token: getCsrf(),
                            nombre: nombre,
                            correo: correo,
                            telefono: telefono,
                            notas: notas,
                            tipo_entrega: tipoEntrega,
                            direccion: direccion,
                            metodo_pago: metodoPago,
                            cupones: cuponesActivos.map(function (c) { return c.codigo; }),
                            items: itemsServidor.map(function (it) {
                                return { id: it.id_producto, cantidad: it.cantidad };
                            })
                        })
                    });
                    const data = await res.json();
                    if (data && data.ok && data.redirect_url) {
                        if (window.StockMasterCart) window.StockMasterCart.vaciar();
                        window.location.href = data.redirect_url;
                        return;
                    }
                    mostrarAlerta((data && data.error) ? data.error : 'No se pudo procesar el pedido.', 'error');
                } catch (err) {
                    mostrarAlerta('Error de conexión con el servidor al confirmar el pedido.', 'error');
                } finally {
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = 'Confirmar Pedido y Generar Nota →';
                    }
                }
            });
        }
    });
})();
