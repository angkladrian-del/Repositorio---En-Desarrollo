/**
 * app-dashboard.js - Controlador en tiempo real del Dashboard Ejecutivo para StockMaster POS.
 * - 1. Gráfica de Ganancias e Ingresos: Basada 100% en base de datos MySQL (Kardex salidas).
 * - 2. Gráfica de Dona Departamental: Indica cantidades y porcentajes reales de Juguetes, Helados y Papelería.
 * - 3. Botones con solo el nombre: Despliegan a la derecha el desglose y vuelven al general al hacer clic afuera.
 * - 4. Actualización en segundo plano continua cada 5 segundos vía AJAX.
 * - 5. Transición inmediata de modo Claro/Oscuro en tiempo real para Chart.js y componentes dinámicos.
 * - 6. Sistema de flechas diferenciadas para auditoría (➜ roja para Salida/Venta, ⬅ verde para Entrada/Surtido).
 */

document.addEventListener('DOMContentLoaded', function() {
    // Inicializar íconos Lucide
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }

    // Helper para verificar modo oscuro en cualquier instante
    function esModoOscuro() {
        return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    }

    Chart.defaults.color = esModoOscuro() ? '#94a3b8' : '#334e68';
    Chart.defaults.font.family = 'system-ui, -apple-system, sans-serif';

    // Plugin para texto central dinámico en la dona
    const pluginTextoCentral = {
        id: 'textoCentralStockMaster',
        afterDraw: function(chart) {
            if (chart.config.type === 'doughnut' && chart.options.plugins.centerText) {
                const ctx = chart.ctx;
                const meta = chart.getDatasetMeta(0);
                if (meta && meta.data && meta.data[0]) {
                    const x = meta.data[0].x;
                    const y = meta.data[0].y;
                    const isDark = esModoOscuro();

                    ctx.save();
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';

                    ctx.font = '800 22px system-ui, -apple-system, sans-serif';
                    ctx.fillStyle = isDark ? '#f8fafc' : '#0a2239';
                    ctx.fillText(chart.options.plugins.centerText.value || '0 U.', x, y - 8);

                    ctx.font = '700 9.5px system-ui, -apple-system, sans-serif';
                    ctx.fillStyle = isDark ? '#94a3b8' : '#486581';
                    ctx.fillText(chart.options.plugins.centerText.label || 'STOCK TOTAL BD', x, y + 14);

                    ctx.restore();
                }
            }
        }
    };

    Chart.register(pluginTextoCentral);

    // Estado global de datos en el cliente
    let currentDeptosData = (window.deptosDataStockMaster) || {
        juguetes: { nombre: 'Juguetes', icono: '🧸', stock: 0, pct: 0, productos: 0, criticos: 0, saludables: 0, ganancia: 0, color: '#8b5cf6' },
        helados: { nombre: 'Helados', icono: '🍦', stock: 0, pct: 0, productos: 0, criticos: 0, saludables: 0, ganancia: 0, color: '#0284c7' },
        papeleria: { nombre: 'Papelería', icono: '✏️', stock: 0, pct: 0, productos: 0, criticos: 0, saludables: 0, ganancia: 0, color: '#f59e0b' }
    };
    let globalStock = (window.totalStockStockMaster) || 0;
    let globalProds = (window.totalProductosStockMaster) || 0;
    let globalCriticos = (window.totalCriticosStockMaster) || 0;
    let globalSaludables = (window.totalSaludablesStockMaster) || 0;
    let globalGanancias = (window.totalGananciasStockMaster) || 0;
    
    let activeDeptoTab = null; // null = Vista General
    let currentPeriod = 'mes';
    let currentVentasSeries = (window.ventasSeriesStockMaster) || {
        mes: { labels: ['Semana 1', 'Semana 2', 'Semana 3', 'Semana 4'], data: [0, 0, 0, 0] },
        dia: { labels: ['00:00', '04:00', '08:00', '12:00', '16:00', '20:00'], data: [0, 0, 0, 0, 0, 0] },
        semana: { labels: ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'], data: [0, 0, 0, 0, 0, 0, 0] },
        anio: { labels: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'], data: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0] }
    };

    // 1. Gráfica de Ganancias e Ingresos por Ventas (Línea)
    const canvasVentas = document.getElementById('chartVentasStockMaster');
    if (canvasVentas) {
        const ctxVentas = canvasVentas.getContext('2d');
        const isDark = esModoOscuro();
        const lineColor = isDark ? '#CCFF00' : '#175391';
        const gradient = ctxVentas.createLinearGradient(0, 0, 0, 260);
        
        if (isDark) {
            gradient.addColorStop(0, 'rgba(204, 255, 0, 0.25)');
            gradient.addColorStop(1, 'rgba(204, 255, 0, 0.0)');
        } else {
            gradient.addColorStop(0, 'rgba(23, 83, 145, 0.20)');
            gradient.addColorStop(1, 'rgba(23, 83, 145, 0.01)');
        }

        window.chartVentasStockMaster = new Chart(ctxVentas, {
            type: 'line',
            data: {
                labels: currentVentasSeries[currentPeriod].labels,
                datasets: [{
                    label: 'Ganancias por Ventas ($ MXN)',
                    data: currentVentasSeries[currentPeriod].data,
                    borderColor: lineColor,
                    backgroundColor: gradient,
                    borderWidth: 3,
                    fill: true,
                    tension: 0.35,
                    pointBackgroundColor: lineColor,
                    pointBorderColor: isDark ? '#1e293b' : '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 5,
                    pointHoverRadius: 7
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return ' Ganancia: $' + Number(context.raw || 0).toLocaleString('es-MX', { minimumFractionDigits: 2 });
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        grid: { color: isDark ? 'rgba(255, 255, 255, 0.06)' : 'rgba(15, 34, 58, 0.07)' },
                        ticks: {
                            callback: function(v) { return '$' + Number(v).toLocaleString(); },
                            color: isDark ? '#94a3b8' : '#334e68',
                            font: { weight: '600' }
                        }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { 
                            color: isDark ? '#94a3b8' : '#334e68',
                            font: { weight: '600' }
                        }
                    }
                }
            }
        });
    }

    // 2. Gráfica de Dona Departamental
    const canvasInv = document.getElementById('chartInventarioStockMaster');
    if (canvasInv) {
        const ctxInv = canvasInv.getContext('2d');
        const isDark = esModoOscuro();
        const rawCatLabels = (window.labelsCatStockMaster) || [
            '🧸 Juguetes: 0 pzs (0%)',
            '🍦 Helados: 0 pzs (0%)',
            '✏️ Papelería: 0 pzs (0%)'
        ];
        const rawCatData = (window.dataCatStockMaster) || [0, 0, 0];

        window.chartInvStockMaster = new Chart(ctxInv, {
            type: 'doughnut',
            data: {
                labels: rawCatLabels,
                datasets: [{
                    data: rawCatData,
                    backgroundColor: ['#8b5cf6', '#0284c7', '#f59e0b'],
                    borderWidth: 2,
                    borderColor: isDark ? '#102D49' : '#ffffff',
                    hoverOffset: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            boxWidth: 10,
                            padding: 8,
                            usePointStyle: true,
                            color: isDark ? '#e2e8f0' : '#0a2239',
                            font: { size: 11, weight: '700' }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                return ' ' + label;
                            }
                        }
                    },
                    centerText: {
                        value: globalStock.toLocaleString() + ' U.',
                        label: 'STOCK TOTAL BD'
                    }
                },
                cutout: '66%'
            }
        });
    }

    // Función para renderizar el panel de desglose derecho
    function renderBreakdown() {
        const titleEl = document.getElementById('breakdown-title');
        const badgeEl = document.getElementById('breakdown-pct-badge');
        const stockEl = document.getElementById('breakdown-stock');
        const prodsEl = document.getElementById('breakdown-prods');
        const critEl = document.getElementById('breakdown-criticos');
        const saludEl = document.getElementById('breakdown-saludables');
        const isDark = esModoOscuro();

        if (activeDeptoTab === null) {
            // VISTA GENERAL (Inventario General Total)
            if (titleEl) titleEl.innerHTML = `🌐 Inventario General`;
            if (badgeEl) {
                badgeEl.textContent = `100% Consolidado`;
                badgeEl.style.color = isDark ? '#CCFF00' : '#175391';
                badgeEl.style.backgroundColor = isDark ? 'rgba(204, 255, 0, 0.2)' : 'rgba(23, 83, 145, 0.12)';
            }
            if (stockEl) stockEl.textContent = `${globalStock.toLocaleString()} piezas`;
            if (prodsEl) prodsEl.textContent = `${globalProds.toLocaleString()} productos`;
            if (critEl) critEl.textContent = `${globalCriticos.toLocaleString()} en alerta`;
            if (saludEl) saludEl.textContent = `${globalSaludables.toLocaleString()} surtidos`;

            if (window.chartInvStockMaster && window.chartInvStockMaster.options.plugins.centerText) {
                window.chartInvStockMaster.options.plugins.centerText.value = globalStock.toLocaleString() + ' U.';
                window.chartInvStockMaster.options.plugins.centerText.label = 'STOCK TOTAL BD';
                window.chartInvStockMaster.update('none');
            }
        } else {
            // VISTA POR DEPARTAMENTO ESPECÍFICO
            const d = currentDeptosData[activeDeptoTab];
            if (!d) return;

            if (titleEl) titleEl.innerHTML = `${d.icono} ${d.nombre}`;
            if (badgeEl) {
                badgeEl.textContent = `${d.pct}% del Total`;
                badgeEl.style.color = d.color || '#8b5cf6';
                badgeEl.style.backgroundColor = (d.color || '#8b5cf6') + '26';
            }
            if (stockEl) stockEl.textContent = `${d.stock.toLocaleString()} piezas`;
            if (prodsEl) prodsEl.textContent = `${d.productos.toLocaleString()} productos`;
            if (critEl) critEl.textContent = `${d.criticos.toLocaleString()} en alerta`;
            if (saludEl) saludEl.textContent = `${d.saludables.toLocaleString()} surtidos`;

            if (window.chartInvStockMaster && window.chartInvStockMaster.options.plugins.centerText) {
                window.chartInvStockMaster.options.plugins.centerText.value = d.stock.toLocaleString() + ' U.';
                window.chartInvStockMaster.options.plugins.centerText.label = 'STOCK ' + d.nombre.toUpperCase();
                window.chartInvStockMaster.update('none');
            }
        }
    }

    // Manejar clics en los botones de sección (Juguetes, Helados, Papelería)
    const deptoTabs = document.querySelectorAll('.depto-btn-tab');
    deptoTabs.forEach(tab => {
        tab.addEventListener('click', function(e) {
            e.stopPropagation();
            const depto = this.getAttribute('data-depto');

            if (activeDeptoTab === depto) {
                activeDeptoTab = null;
                deptoTabs.forEach(t => t.classList.remove('activo'));
            } else {
                activeDeptoTab = depto;
                deptoTabs.forEach(t => t.classList.remove('activo'));
                this.classList.add('activo');
            }
            renderBreakdown();
        });
    });

    // Detectar clic fuera del panel de departamentos para regresar a la dona general
    document.addEventListener('click', function(e) {
        const panelDona = document.getElementById('panel-dona-departamentos');
        if (panelDona && !panelDona.contains(e.target)) {
            if (activeDeptoTab !== null) {
                activeDeptoTab = null;
                deptoTabs.forEach(t => t.classList.remove('activo'));
                renderBreakdown();
            }
        }
    });

    // Botonera de temporalidad (Día, Semana, Mes, Año)
    const timeframeBtns = document.querySelectorAll('.timeframe-btn');
    timeframeBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            timeframeBtns.forEach(b => b.classList.remove('activo'));
            this.classList.add('activo');
            currentPeriod = this.getAttribute('data-period') || 'mes';

            if (window.chartVentasStockMaster && currentVentasSeries[currentPeriod]) {
                window.chartVentasStockMaster.data.labels = currentVentasSeries[currentPeriod].labels;
                window.chartVentasStockMaster.data.datasets[0].data = currentVentasSeries[currentPeriod].data;
                window.chartVentasStockMaster.update();
            }
        });
    });

    // Helper para escapar HTML y prevenir inyecciones XSS
    function escapeHtmlStockMaster(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // 3. SINCRONIZACIÓN EN TIEMPO REAL DEL TEMA (MODO CLARO <-> MODO OSCURO) SIN RECARGAR
    function sincronizarTemaEnVivo() {
        const isDark = esModoOscuro();
        Chart.defaults.color = isDark ? '#94a3b8' : '#334e68';

        // Actualizar gráfica de Ventas (línea)
        if (window.chartVentasStockMaster) {
            const canvasV = document.getElementById('chartVentasStockMaster');
            if (canvasV) {
                const ctxV = canvasV.getContext('2d');
                const lineColor = isDark ? '#CCFF00' : '#175391';
                const gradient = ctxV.createLinearGradient(0, 0, 0, 260);
                if (isDark) {
                    gradient.addColorStop(0, 'rgba(204, 255, 0, 0.25)');
                    gradient.addColorStop(1, 'rgba(204, 255, 0, 0.0)');
                } else {
                    gradient.addColorStop(0, 'rgba(23, 83, 145, 0.20)');
                    gradient.addColorStop(1, 'rgba(23, 83, 145, 0.01)');
                }

                const dataset = window.chartVentasStockMaster.data.datasets[0];
                if (dataset) {
                    dataset.borderColor = lineColor;
                    dataset.backgroundColor = gradient;
                    dataset.pointBackgroundColor = lineColor;
                    dataset.pointBorderColor = isDark ? '#1e293b' : '#ffffff';
                }

                if (window.chartVentasStockMaster.options.scales) {
                    if (window.chartVentasStockMaster.options.scales.y) {
                        window.chartVentasStockMaster.options.scales.y.grid.color = isDark ? 'rgba(255, 255, 255, 0.06)' : 'rgba(15, 34, 58, 0.07)';
                        window.chartVentasStockMaster.options.scales.y.ticks.color = isDark ? '#94a3b8' : '#334e68';
                    }
                    if (window.chartVentasStockMaster.options.scales.x) {
                        window.chartVentasStockMaster.options.scales.x.ticks.color = isDark ? '#94a3b8' : '#334e68';
                    }
                }
                window.chartVentasStockMaster.update('none');
            }
        }

        // Actualizar gráfica de Dona (Inventario)
        if (window.chartInvStockMaster) {
            const dsInv = window.chartInvStockMaster.data.datasets[0];
            if (dsInv) {
                dsInv.borderColor = isDark ? '#102D49' : '#ffffff';
            }
            if (window.chartInvStockMaster.options.plugins && window.chartInvStockMaster.options.plugins.legend) {
                window.chartInvStockMaster.options.plugins.legend.labels.color = isDark ? '#e2e8f0' : '#0a2239';
            }
            window.chartInvStockMaster.update('none');
        }

        renderBreakdown();
    }

    // Escuchar el evento de cambio de tema del sistema operativo / navegador
    if (window.matchMedia) {
        const mediaDark = window.matchMedia('(prefers-color-scheme: dark)');
        if (mediaDark.addEventListener) {
            mediaDark.addEventListener('change', sincronizarTemaEnVivo);
        } else if (mediaDark.addListener) {
            mediaDark.addListener(sincronizarTemaEnVivo);
        }
    }

    // 4. ACTUALIZACIÓN AUTOMÁTICA EN SEGUNDO PLANO CADA 5 SEGUNDOS (5s)
    let isRefreshingDashboard = false;

    async function refrescarDashboardEnVivo() {
        if (isRefreshingDashboard) return;
        isRefreshingDashboard = true;

        try {
            const resp = await fetch('procesos/api_dashboard.php?t=' + Date.now());
            if (!resp.ok) return;

            const json = await resp.json();
            if (!json.success) return;

            // 1. Actualizar variables globales en memoria
            globalStock = json.total_stock;
            globalProds = json.total_productos;
            globalCriticos = json.total_criticos;
            globalSaludables = json.total_saludables;
            globalGanancias = json.total_ganancias;

            currentDeptosData = {
                juguetes: { ...json.deptos.juguetes, color: '#a855f7' },
                helados: { ...json.deptos.helados, color: '#3b82f6' },
                papeleria: { ...json.deptos.papeleria, color: '#f59e0b' }
            };

            if (json.ventas_series) {
                currentVentasSeries = json.ventas_series;
            }

            // 2. Actualizar tarjetas KPI ejecutivas superiores
            if (json.kpis) {
                const elCat = document.getElementById('kpi-val-catalogo');
                if (elCat) elCat.textContent = `${json.kpis.catalogo_activo} artículos`;

                // Promociones vigentes calculadas en vivo desde MySQL
                const elProm = document.getElementById('kpi-val-promos');
                if (elProm) {
                    const cantP = json.kpis.promos_vigentes !== undefined ? json.kpis.promos_vigentes : 0;
                    elProm.textContent = `${cantP} oferta${cantP !== 1 ? 's' : ''}`;
                }

                const elAlt = document.getElementById('kpi-val-alertas');
                if (elAlt) {
                    elAlt.textContent = `${json.kpis.alertas_stock} productos`;
                    elAlt.className = 'kpi-value ' + (json.kpis.alertas_stock > 0 ? 'text-danger' : 'text-success');
                }

                const elUsr = document.getElementById('kpi-val-usuarios');
                if (elUsr) elUsr.textContent = `${json.kpis.usuarios_registrados} usuarios`;
            }

            // 3. Actualizar gráfica de Dona Departamental
            if (window.chartInvStockMaster) {
                window.chartInvStockMaster.data.labels = json.chart_labels;
                window.chartInvStockMaster.data.datasets[0].data = json.chart_data;
                window.chartInvStockMaster.update('none');
            }

            // 4. Actualizar gráfica de Ganancias por Ventas (BD)
            if (window.chartVentasStockMaster && currentVentasSeries[currentPeriod]) {
                window.chartVentasStockMaster.data.labels = currentVentasSeries[currentPeriod].labels;
                window.chartVentasStockMaster.data.datasets[0].data = currentVentasSeries[currentPeriod].data;
                window.chartVentasStockMaster.update('none');
            }

            // 5. Actualizar panel lateral de desglose
            renderBreakdown();

            // 6. Actualizar badge de salud del almacén
            const badgeHealth = document.getElementById('badge-health-header');
            if (badgeHealth) {
                const totalCrit = json.total_criticos;
                if (totalCrit > 5) {
                    badgeHealth.innerHTML = `<span class="health-dot alerta"></span><span class="health-text alerta">Crítico (${totalCrit} en alerta)</span>`;
                } else if (totalCrit > 0) {
                    badgeHealth.innerHTML = `<span class="health-dot atencion"></span><span class="health-text atencion">Atención (${totalCrit} bajo min)</span>`;
                } else {
                    badgeHealth.innerHTML = `<span class="health-dot saludable"></span><span class="health-text saludable">Saludable (>50 pzs)</span>`;
                }
            }

            // 7. Actualizar tabla en vivo de "Últimos Movimientos y Registro BD" con flechas diferenciadas
            if (Array.isArray(json.ultimos_movimientos)) {
                const tbody = document.getElementById('tabla-ultimos-movimientos-body');
                if (tbody) {
                    const primerTr = tbody.querySelector('tr[data-mov-id]');
                    const idMasRecienteActual = primerTr ? parseInt(primerTr.getAttribute('data-mov-id')) : 0;
                    const nuevoMasReciente = json.ultimos_movimientos[0] ? json.ultimos_movimientos[0].id : 0;

                    if (nuevoMasReciente !== idMasRecienteActual || tbody.children.length === 0 || tbody.querySelector('.tabla-empty')) {
                        let html = '';
                        if (json.ultimos_movimientos.length === 0) {
                            html = '<tr><td colspan="5" class="tabla-empty"><em>No hay movimientos ni pedidos registrados recientemente en la base de datos.</em></td></tr>';
                        } else {
                            json.ultimos_movimientos.forEach((mov, idx) => {
                                const tp = (mov.tipo || '').toLowerCase();
                                let badgeM = '<span class="badge-mov entrada"><span class="flecha-mov flecha-entrada">⬅</span> <span class="texto-mov">Entrada (Surtido)</span></span>';
                                let sigM = '+';
                                if (tp === 'salida') {
                                    badgeM = '<span class="badge-mov salida"><span class="flecha-mov flecha-salida">➜</span> <span class="texto-mov">Salida (Venta)</span></span>';
                                    sigM = '-';
                                } else if (tp === 'merma') {
                                    badgeM = '<span class="badge-mov merma"><span class="flecha-mov flecha-merma">⚠️</span> <span class="texto-mov">Merma (Daño)</span></span>';
                                    sigM = '-';
                                }
                                const highlightClass = (idx === 0 && idMasRecienteActual > 0 && nuevoMasReciente !== idMasRecienteActual) ? ' tr-mov-nueva' : '';
                                html += `
                                    <tr data-mov-id="${mov.id}" class="${highlightClass}">
                                        <td class="col-fecha">${escapeHtmlStockMaster(mov.fecha)}</td>
                                        <td class="col-producto">${escapeHtmlStockMaster(mov.producto)}</td>
                                        <td>${badgeM}</td>
                                        <td class="col-cantidad">${sigM}${parseInt(mov.cantidad)} pzs</td>
                                        <td>${escapeHtmlStockMaster(mov.motivo)}</td>
                                    </tr>
                                `;
                            });
                        }
                        tbody.innerHTML = html;
                    }
                }
            }
        } catch (e) {
            console.warn('Actualización automática de dashboard:', e);
        } finally {
            isRefreshingDashboard = false;
        }
    }

    // Iniciar polling recurrente cada 5 segundos
    setInterval(refrescarDashboardEnVivo, 5000);
});
