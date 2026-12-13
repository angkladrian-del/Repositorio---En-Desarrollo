// js/drop.js - Sistema de Reordenamiento Drag and Drop (SortableJS) y Sincronización Global de Orden en StockMaster POS.
// Permite arrastrar productos, guardar el orden en MySQL mediante API JSON y sincronizarlo para todos los usuarios.

// Función principal de inicialización del reordenamiento Drag & Drop
function initStockMasterDrop() {
    // Paso 1: Determinar la ruta relativa de los endpoints según si la página está en una subcarpeta
    const path = window.location.pathname;
    const esSubcarpeta = path.includes('/frame/') || path.includes('/MenuLateral/') || path.includes('/Inventario/') || path.includes('/auth/') || path.includes('/respaldos/') || path.includes('/accounts/');
    const endpointSave = esSubcarpeta ? '../procesos/drop_order.php' : 'procesos/drop_order.php';
    const endpointGet = esSubcarpeta ? '../procesos/get_order.php' : 'procesos/get_order.php';

    // Paso 2: Seleccionar todos los contenedores de catálogo de productos que son reordenables en el DOM
    const contenedores = document.querySelectorAll('#grid-promociones, #contenedor-productos, #contenedor-papeleria, #contenedor-helados, #contenedor-juguetes, .products[id]');
    // Si no existen contenedores en la página actual, salir de la función
    if (contenedores.length === 0) return;

    // Obtener el botón de alternancia del modo de reordenamiento
    const btnToggleReordenar = document.getElementById('btn-toggle-reordenar');
    // Arreglo para almacenar las instancias de SortableJS creadas
    let sortableInstances = [];

    // Función auxiliar: Reordena físicamente los nodos hijos del DOM según un array de IDs
    function reordenarDOM(contenedor, ordenArray) {
        // Validar que el contenedor y el array de orden sean válidos
        if (!contenedor || !Array.isArray(ordenArray) || ordenArray.length === 0) return;

        // Crear un mapa temporal indexado por el atributo 'data-id' de cada tarjeta
        const tarjetasMap = new Map();
        Array.from(contenedor.children).forEach(card => {
            const id = card.getAttribute('data-id');
            if (id) {
                tarjetasMap.set(String(id), card);
            }
        });

        // Reinsertar las tarjetas en el contenedor en el orden especificado por el array
        ordenArray.forEach(id => {
            const card = tarjetasMap.get(String(id));
            if (card) {
                contenedor.appendChild(card);
                tarjetasMap.delete(String(id));
            }
        });

        // Insertar al final cualquier tarjeta remanente que no estaba en el orden guardado
        tarjetasMap.forEach(card => contenedor.appendChild(card));
    }

    // Paso 3: Iterar sobre cada contenedor de productos encontrado
    contenedores.forEach(contenedor => {
        // Clave única para almacenamiento en caché local del navegador
        const storageKey = 'stockmaster_orden_' + contenedor.id;

        // Subpaso 3.1: Aplicación instantánea desde localStorage para evitar parpadeos visuales (FOUC)
        try {
            const ordenGuardadoLocal = localStorage.getItem(storageKey);
            if (ordenGuardadoLocal) {
                const ordenArray = JSON.parse(ordenGuardadoLocal);
                reordenarDOM(contenedor, ordenArray);
            }
        } catch (e) {
            console.warn('No se pudo leer localStorage:', e);
        }

        // Subpaso 3.2: Consulta oficial asíncrona a la base de datos MySQL (con parámetro de tiempo para evitar caché)
        const urlGetConGrid = endpointGet + '?grid=' + encodeURIComponent(contenedor.id) + '&_t=' + Date.now();
        fetch(urlGetConGrid, { cache: 'no-store' })
            .then(response => response.json())
            .then(data => {
                // Si la consulta fue exitosa y contiene un array de orden, aplicar al DOM
                if (data.status === 'success' && Array.isArray(data.orden) && data.orden.length > 0) {
                    reordenarDOM(contenedor, data.orden);
                    try {
                        localStorage.setItem(storageKey, JSON.stringify(data.orden));
                    } catch (e) {}
                }
            })
            .catch(err => console.log('Sincronización de orden en grid ' + contenedor.id + ':', err));

        // Evitar registrar múltiples instancias duplicadas de SortableJS en el mismo contenedor
        if (contenedor.dataset.sortableInitialized === 'true') return;
        contenedor.dataset.sortableInitialized = 'true';

        // Subpaso 3.3: Inicializar SortableJS (si la librería externa Sortable fue cargada en la página)
        if (typeof Sortable !== 'undefined') {
            const sortableInstance = new Sortable(contenedor, {
                animation: 150, // Duración de la animación de deslizamiento en milisegundos
                disabled: true, // Inicia bloqueado hasta que el administrador active "Reordenar"
                ghostClass: 'fondo-hover', // Clase CSS aplicada al espacio fantasma
                chosenClass: 'tarjeta-elegida', // Clase CSS aplicada a la tarjeta seleccionada
                dragClass: 'tarjeta-arrastrada', // Clase CSS aplicada durante el arrastre
                delay: 50, // Pequeño retraso para evitar arrastres accidentales
                delayOnTouchOnly: true, // Aplicar retraso únicamente en dispositivos táctiles
                
                // Evento ejecutado al soltar una tarjeta en su nueva posición
                onEnd: function (evt) {
                    // Extraer los IDs de todas las tarjetas en su nuevo orden secuencial
                    const tarjetas = Array.from(contenedor.children);
                    const nuevoOrden = tarjetas
                        .map(card => card.getAttribute('data-id'))
                        .filter(id => id !== null && id !== '');
                        
                    if (nuevoOrden.length > 0) {
                        // Guardar en la caché local del navegador
                        try {
                            localStorage.setItem(storageKey, JSON.stringify(nuevoOrden));
                        } catch(e) {}

                        // Enviar petición POST asíncrona al backend para guardar en MySQL y archivo fallback
                        const csrfToken = window.STOCKMASTER_CSRF || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                        fetch(endpointSave, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-Token': csrfToken
                            },
                            body: JSON.stringify({
                                orden: nuevoOrden,
                                grid: contenedor.id,
                                csrf_token: csrfToken
                            })
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.status === 'success') {
                                console.log('✅ Orden guardado en MySQL con éxito para ' + contenedor.id);
                            } else {
                                console.error('❌ Error al guardar en MySQL:', data.message);
                            }
                        })
                        .catch(error => console.error('❌ Error de red al guardar orden:', error));
                    }
                }
            });

            // Registrar la instancia y su elemento contenedor asociado
            sortableInstances.push({ instance: sortableInstance, element: contenedor });
        }
    });

    // Paso 4: Configurar el botón de alternancia Reordenar (Solo visible para usuarios Administradores)
    if (btnToggleReordenar && sortableInstances.length > 0 && !btnToggleReordenar.dataset.listenerAttached) {
        btnToggleReordenar.dataset.listenerAttached = 'true';
        let modoActivo = false;

        // Escuchador de clic en el botón de reordenamiento
        btnToggleReordenar.addEventListener('click', function() {
            modoActivo = !modoActivo; // Alternar estado (activo / inactivo)

            // Aplicar o remover clase visual en los contenedores
            contenedores.forEach(contenedor => {
                if (modoActivo) {
                    contenedor.classList.add('modo-reordenar-activo');
                } else {
                    contenedor.classList.remove('modo-reordenar-activo');
                }
            });

            // Habilitar o deshabilitar el arrastre en todas las instancias de SortableJS
            sortableInstances.forEach(item => {
                item.instance.option('disabled', !modoActivo);
            });

            // Actualizar texto e ícono del botón según el modo
            if (modoActivo) {
                btnToggleReordenar.classList.add('activo');
                btnToggleReordenar.innerHTML = '🔒 Finalizar Reordenamiento';
            } else {
                btnToggleReordenar.classList.remove('activo');
                btnToggleReordenar.innerHTML = '⇅ Activar Reordenar';
            }
        });
    }
}

// Exportar la función al objeto global window para permitir llamadas manuales
window.initStockMasterDrop = initStockMasterDrop;
// Ejecutar la inicialización automáticamente al completar la carga del DOM
document.addEventListener('DOMContentLoaded', initStockMasterDrop);
