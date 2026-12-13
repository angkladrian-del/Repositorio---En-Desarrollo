/**
 * js/alta-manual.js - Controlador JavaScript para los formularios dinámicos, cálculos y Modal de Edición de Stock por Departamento
 * Gestiona cálculos en vivo de ganancias, márgenes, stocks restantes, filtrado de tablas y sincronización en modal.
 */

// Función: Calcula en tiempo real las métricas de JUGUETES (ganancia unitaria, proyectada y stock restante)
function calcularJuguetes() {
    // Obtener la cantidad de stock inicial ingresado
    let stock = parseFloat(document.getElementById('j_stock')?.value || 0);
    // Obtener la cantidad de unidades vendidas
    let vendidas = parseFloat(document.getElementById('j_vendidas')?.value || 0);
    // Obtener el costo unitario de compra
    let costo = parseFloat(document.getElementById('j_costo')?.value || 0);
    // Obtener el precio de venta al público
    let precio = parseFloat(document.getElementById('j_precio')?.value || 0);

    // Calcular ganancia unitaria: Precio menos Costo
    let gananciaU = precio - costo;
    // Calcular existencias restantes: Stock ingresado menos Vendidas
    let restante = stock - vendidas;
    // Calcular ganancia total proyectada: Ganancia unitaria multiplicada por el stock total
    let gananciaT = gananciaU * stock;

    // Actualizar campos visuales de solo lectura en el formulario
    if (document.getElementById('j_ganancia_u')) document.getElementById('j_ganancia_u').value = '$' + gananciaU.toFixed(2);
    if (document.getElementById('j_ganancia_t')) document.getElementById('j_ganancia_t').value = '$' + gananciaT.toFixed(2);
    if (document.getElementById('j_stock_restante')) document.getElementById('j_stock_restante').value = restante + ' unidades';
}

// Función: Calcula en tiempo real las métricas de HELADOS Y PALETAS (costo por pieza, ganancia y existencias)
function calcularHelados() {
    // Obtener la cantidad de cajas ingresadas
    let cajas = parseFloat(document.getElementById('h_cajas')?.value || 0);
    // Obtener el número de piezas contenidas en cada caja
    let piezasCaja = parseFloat(document.getElementById('h_piezas_caja')?.value || 1);
    // Obtener el costo total pagado por cada caja
    let costoCaja = parseFloat(document.getElementById('h_costo_caja')?.value || 0);
    // Obtener el precio de venta individual al público
    let precio = parseFloat(document.getElementById('h_precio')?.value || 0);
    // Obtener el total de piezas en stock
    let stock = parseFloat(document.getElementById('h_stock')?.value || 0);
    // Obtener las piezas vendidas
    let vendidas = parseFloat(document.getElementById('h_vendidas')?.value || 0);

    // Calcular costo unitario por pieza dividiendo el costo de la caja entre las piezas que contiene
    let costoPieza = piezasCaja > 0 ? (costoCaja / piezasCaja) : 0;
    // Calcular ganancia individual por pieza
    let gananciaPieza = precio - costoPieza;
    // Calcular stock restante de piezas
    let restante = stock - vendidas;

    // Actualizar campos de solo lectura en la interfaz
    if (document.getElementById('h_costo_pieza')) document.getElementById('h_costo_pieza').value = '$' + costoPieza.toFixed(2);
    if (document.getElementById('h_ganancia_pieza')) document.getElementById('h_ganancia_pieza').value = '$' + gananciaPieza.toFixed(2);
    if (document.getElementById('h_stock_restante')) document.getElementById('h_stock_restante').value = restante + ' piezas';
}

// Función: Calcula en tiempo real las métricas de PAPELERÍA (margen de ganancia porcentual y valorización del stock)
function calcularPapeleria() {
    // Obtener costo unitario de compra
    let costo = parseFloat(document.getElementById('p_costo')?.value || 0);
    // Obtener precio de venta unitario
    let precio = parseFloat(document.getElementById('p_precio')?.value || 0);
    // Obtener stock inicial registrado
    let stock = parseFloat(document.getElementById('p_stock')?.value || 0);
    // Obtener unidades vendidas
    let vendidas = parseFloat(document.getElementById('p_vendidas')?.value || 0);

    // Calcular margen de ganancia porcentual: ((Precio - Costo) / Costo) * 100
    let margen = costo > 0 ? (((precio - costo) / costo) * 100) : 0;
    // Calcular stock restante disponible
    let restante = stock - vendidas;
    // Calcular el valor total del inventario a costo
    let valorCosto = restante * costo;

    // Actualizar campos en el formulario
    if (document.getElementById('p_margen')) document.getElementById('p_margen').value = margen.toFixed(1) + '%';
    if (document.getElementById('p_stock_restante')) document.getElementById('p_stock_restante').value = restante + ' unidades';
    if (document.getElementById('p_valor_costo')) document.getElementById('p_valor_costo').value = '$' + valorCosto.toFixed(2);
}

// Función: Filtra en vivo las filas de la tabla de registros según el texto tecleado en el buscador
function filtrarProductos() {
    // Obtener texto del filtro en mayúsculas
    let input = document.getElementById("filtroTexto").value.toUpperCase();
    // Obtener todas las filas del cuerpo de la tabla
    let rows = document.querySelectorAll("#tablaRegistros tbody tr");
    // Iterar sobre cada fila y mostrar/ocultar según coincidencia
    rows.forEach(r => {
        let text = r.innerText.toUpperCase();
        r.style.display = text.indexOf(input) > -1 ? "" : "none";
    });
}

// Función: Abre el modal en modo de Nuevo Registro / Alta
function abrirModalAlta(depto) {
    // Obtener referencias a los elementos del DOM
    const modal = document.getElementById('modalFormulario');
    const form = document.getElementById('formManual');
    if (!modal || !form) return;

    // Limpiar todos los campos del formulario
    form.reset();
    // Asegurar que el ID sea vacío para indicar inserción nueva
    const idInput = document.getElementById('form_id_producto');
    if (idInput) idInput.value = '';

    // Asignar título descriptivo de nuevo registro
    const titulo = document.getElementById('modalTitulo');
    if (titulo) titulo.innerHTML = `<i data-lucide="plus-square" style="width: 20px; height: 20px; color: var(--accent);"></i> Formulario de Registro / Alta: ${depto.toUpperCase()}`;

    // Personalizar texto del botón de guardado
    const btnSubmit = document.getElementById('btnSubmitForm');
    if (btnSubmit) btnSubmit.innerHTML = `+ Guardar / Adquirir Stock en MySQL`;

    // Activar clase CSS para hacer visible el modal
    modal.classList.add('activo');
    // Re-renderizar íconos Lucide si están cargados
    if (typeof lucide !== 'undefined') lucide.createIcons();

    // Ejecutar cálculo inicial según el departamento
    if (depto === 'juguetes') calcularJuguetes();
    else if (depto === 'helados') calcularHelados();
    else if (depto === 'papeleria') calcularPapeleria();
}

// Función: Abre el modal en modo de Edición cargando los datos del producto seleccionado
function editarStock(item, depto) {
    // Obtener referencias al modal y formulario
    const modal = document.getElementById('modalFormulario');
    const form = document.getElementById('formManual');
    if (!modal || !form) return;

    // Resetear formulario para eliminar valores residuales
    form.reset();

    // Asignar el ID de producto para indicar actualización en MySQL
    const idInput = document.getElementById('form_id_producto');
    if (idInput) idInput.value = item.id_producto || '';

    // Extraer el nombre del producto considerando las distintas alias y columnas departamentales
    let nombreProd = item.h_nombre || item.j_producto || item.p_nombre || item.nombre_helado_paleta || item.producto || item.nombre_articulo || item.nombre || 'Producto';
    const skuVal = item.sku || item.codigo || '';
    if (nombreProd === skuVal && item.nombre_helado_paleta && item.nombre_helado_paleta !== skuVal) {
        nombreProd = item.nombre_helado_paleta;
    }

    // Actualizar el título del modal con el nombre del producto (escape DOM XSS)
    const titulo = document.getElementById('modalTitulo');
    if (titulo) {
        titulo.innerHTML = '<i data-lucide="edit-3" style="width: 20px; height: 20px; color: var(--accent);"></i> Editar Stock / Producto: ';
        titulo.appendChild(document.createTextNode(String(nombreProd)));
    }

    // Actualizar el texto del botón de acción
    const btnSubmit = document.getElementById('btnSubmitForm');
    if (btnSubmit) btnSubmit.innerHTML = `💾 Actualizar y Guardar Stock en MySQL`;

    // Asignación de campos comunes a todos los departamentos
    const skuInp = form.querySelector('input[name="sku"]');
    if (skuInp) skuInp.value = skuVal;

    const nomInp = form.querySelector('input[name="nombre_producto"]');
    if (nomInp) nomInp.value = nombreProd;

    const descInp = form.querySelector('input[name="descripcion"]');
    if (descInp) descInp.value = item.h_desc || item.j_desc || item.p_desc || item.descripcion_detallada || item.descripcion || '';

    const marcaInp = form.querySelector('input[name="marca"]');
    if (marcaInp) marcaInp.value = item.j_marca || item.p_marca || item.marca_licencia || item.marca_proveedor || item.marca || '';

    const fabInp = form.querySelector('input[name="fabricante"]');
    if (fabInp) fabInp.value = item.j_fabricante || item.fabricante || item.fabricante_proveedor || item.marca || '';

    const catInp = form.querySelector('input[name="categoria"]');
    if (catInp) catInp.value = item.j_categoria || item.p_subcat || item.categoria_clasificacion || item.subcategoria_especifica || item.categoria || '';

    const costoInp = form.querySelector('input[name="costo"]');
    if (costoInp) costoInp.value = item.h_costo_pieza || item.j_costo || item.p_costo || item.costo_unitario_adquisicion || item.costo_unitario_compra || item.costo_calculado_pieza || item.costo || 0;

    const precioInp = form.querySelector('input[name="precio"]');
    if (precioInp) precioInp.value = item.h_precio || item.j_precio || item.p_precio || item.precio_venta_publico || item.precio_venta_publico_pieza || item.precio_venta_menudeo || item.precio || 0;

    const stockInp = form.querySelector('input[name="stock"]');
    const vendidasInp = form.querySelector('input[name="unidades_vendidas"]');

    // Asignación de stock inicial y vendidas según el departamento activo
    if (depto === 'helados') {
        if (stockInp) stockInp.value = item.h_stock_tot || item.piezas_totales_stock || (parseInt(item.stock || 0) + parseInt(item.unidades_vendidas || 0)) || 0;
        if (vendidasInp) vendidasInp.value = item.h_vendidas || item.piezas_vendidas || item.unidades_vendidas || 0;
    } else if (depto === 'juguetes') {
        if (stockInp) stockInp.value = item.j_cant_inicial || item.cantidad_inicial_ingresada || (parseInt(item.stock || 0) + parseInt(item.unidades_vendidas || 0)) || 0;
        if (vendidasInp) vendidasInp.value = item.j_vendidas || item.unidades_vendidas || 0;
    } else {
        if (stockInp) stockInp.value = item.p_stk_inic || item.stock_inicial_registrado || (parseInt(item.stock || 0) + parseInt(item.unidades_vendidas || 0)) || 0;
        if (vendidasInp) vendidasInp.value = item.p_vendidas || item.unidades_vendidas || 0;
    }

    // Asignación de campos específicos según el departamento activo
    if (depto === 'juguetes') {
        const edadInp = form.querySelector('input[name="edad"]');
        if (edadInp) edadInp.value = item.j_edad || item.edad_recomendada || '';

        const estatusSel = form.querySelector('select[name="estatus_apartado"]');
        if (estatusSel) estatusSel.value = item.j_apartado || item.estatus_apartado || 'Libre';

        const anticInp = form.querySelector('input[name="anticipo"]');
        if (anticInp) anticInp.value = item.j_anticipo || item.monto_anticipo || 0;

        const obsInp = form.querySelector('input[name="observaciones"]');
        if (obsInp) obsInp.value = item.j_obs || item.observaciones_pago || '';

        // Recalcular métricas de juguetes
        calcularJuguetes();
        // Foco automático en el campo de stock para agilizar edición
        if (stockInp) setTimeout(() => stockInp.focus(), 150);
    } else if (depto === 'helados') {
        const presInp = form.querySelector('input[name="presentacion"]');
        if (presInp) presInp.value = item.h_presentacion || item.presentacion_contenido || '';

        const piezasInp = form.querySelector('input[name="piezas_caja"]');
        if (piezasInp) piezasInp.value = item.h_piezas_caja || item.piezas_por_caja || 1;

        const cajasInp = form.querySelector('input[name="cajas"]');
        if (cajasInp) cajasInp.value = item.h_cajas || item.cantidad_cajas_ingresadas || item.cantidad_cajas || 0;

        const costoCajaInp = form.querySelector('input[name="costo_caja"]');
        if (costoCajaInp) costoCajaInp.value = item.h_costo_caja || item.costo_total_caja || 0;

        const reordenInp = form.querySelector('input[name="reorden"]');
        if (reordenInp) reordenInp.value = item.h_reorden || item.punto_reorden || 5;

        const congInp = form.querySelector('input[name="congelador"]');
        if (congInp) congInp.value = item.h_congelador || item.numero_congelador || '';

        // Recalcular métricas de helados
        calcularHelados();
        // Foco automático en stock
        if (stockInp) setTimeout(() => stockInp.focus(), 150);
    } else if (depto === 'papeleria') {
        const unidadInp = form.querySelector('input[name="unidad"]');
        if (unidadInp) unidadInp.value = item.p_unidad || item.unidad_medida || 'Pieza';

        const mayoreoInp = form.querySelector('input[name="precio_mayoreo"]');
        if (mayoreoInp) mayoreoInp.value = item.p_mayoreo || item.precio_venta_mayoreo || item.precio_mayoreo || 0;

        const stockMinInp = form.querySelector('input[name="stock_min"]');
        if (stockMinInp) stockMinInp.value = item.p_stock_min || item.stock_minimo_alerta || 10;

        const saludSel = form.querySelector('select[name="salud_stock"]');
        if (saludSel) saludSel.value = item.p_salud_stock || item.estado_salud_stock || 'Saludable';

        // Recalcular métricas de papelería
        calcularPapeleria();
        // Foco automático en stock
        if (stockInp) setTimeout(() => stockInp.focus(), 150);
    }

    // Activar modal visualmente
    modal.classList.add('activo');
    // Actualizar íconos Lucide
    if (typeof lucide !== 'undefined') lucide.createIcons();
}

// Función: Cierra el modal de formulario
function cerrarModalForm() {
    const modal = document.getElementById('modalFormulario');
    if (modal) modal.classList.remove('activo');
}

// Escuchador global para cerrar el modal al presionar la tecla Escape
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') cerrarModalForm();
});

// Inicialización de escuchadores y cálculos al cargar el DOM
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('modalFormulario');
    // Cerrar el modal al hacer clic en el fondo oscurecido
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) cerrarModalForm();
        });
    }
    // Ejecutar cálculos iniciales para prellenar campos
    calcularJuguetes();
    calcularHelados();
    calcularPapeleria();

    // Delegación CSP-safe para inputs numéricos, filtro y botones del modal (Fase 19)
    const idsJ = new Set(['j_stock', 'j_vendidas', 'j_costo', 'j_precio']);
    const idsH = new Set(['h_piezas_caja', 'h_cajas', 'h_costo_caja', 'h_precio', 'h_stock', 'h_vendidas']);
    const idsP = new Set(['p_costo', 'p_precio', 'p_stock', 'p_vendidas']);

    document.addEventListener('input', function(e) {
        const id = e.target && e.target.id;
        if (!id) return;
        if (idsJ.has(id)) calcularJuguetes();
        else if (idsH.has(id)) calcularHelados();
        else if (idsP.has(id)) calcularPapeleria();
        else if (id === 'filtroTexto') filtrarProductos();
    });

    document.addEventListener('click', function(e) {
        const btnEdit = e.target.closest('[data-edit-stock]');
        if (btnEdit) {
            try {
                editarStock(JSON.parse(btnEdit.dataset.editStock || '{}'), btnEdit.dataset.editDepto || 'papeleria');
            } catch (err) {}
            return;
        }
        if (e.target.closest('[data-close-modal-form="1"]')) {
            cerrarModalForm();
        }
    });
});
