// Ejecuta el código cuando el DOM se ha cargado.
document.addEventListener('DOMContentLoaded', function() {
    
    /* 1. Control del menú lateral (sidebar) */
    // Gestionado centralizadamente en app-header.js para tener cobertura global en todas las vistas.
    // Fallback defensivo en caso de que app-header.js no esté presente en la página:
    const btnMenu = document.getElementById('btn-menubarra'); // Botón para abrir/cerrar menú.
    const sidebar = document.querySelector('.sidebar-fija'); // Elemento de la barra lateral.

    if (btnMenu && sidebar && !window.__stockmasterHeaderInitialized) {
        btnMenu.addEventListener('click', function() { // Al hacer clic en el botón...
            sidebar.classList.toggle('oculta'); // Muestra u oculta la barra lateral.
        });
    }

    /* 2. Control de vistas de productos (Grid/Lista) */
    document.addEventListener('click', function(evento) {
        const btnList = evento.target.closest('#btn-list-cuadernos, #btn-list');
        if (btnList) {
            // Busca solo en el contenedor dinámico o main excluyendo las categorías principales
            const contenedor = document.querySelector('#vista-dinamica .products') || document.querySelector('main .products:not(#contenedor-productos)');
            const btnGrid = evento.target.closest('.controles-vista, .header-seccion, .barra-herramientas')?.querySelector('#btn-grid-cuadernos, #btn-grid');
            if (contenedor && contenedor.id !== 'contenedor-productos') {
                contenedor.classList.add('vista-lista'); // Aplica vista de lista.
                btnList.classList.add('activo'); // Activa botón.
                btnGrid?.classList.remove('activo'); // Desactiva el otro.
            }
            return;
        }

        const btnGrid = evento.target.closest('#btn-grid-cuadernos, #btn-grid');
        if (btnGrid) {
            const contenedor = document.querySelector('#vista-dinamica .products') || document.querySelector('main .products:not(#contenedor-productos)');
            const btnList = evento.target.closest('.controles-vista, .header-seccion, .barra-herramientas')?.querySelector('#btn-list-cuadernos, #btn-list');
            if (contenedor && contenedor.id !== 'contenedor-productos') {
                contenedor.classList.remove('vista-lista'); // Quita vista de lista.
                btnGrid.classList.add('activo'); // Activa botón.
                btnList?.classList.remove('activo'); // Desactiva el otro.
            }
            return;
        }
    });

    /* 3. Navegación SPA (Single Page Application) */
    const enlacesDetalles = document.querySelectorAll('.btn-detalles'); // Enlaces para ver detalles.
    const vistaPrincipal = document.getElementById('vista-principal'); // Contenedor de la vista principal.
    const vistaDinamica = document.getElementById('vista-dinamica'); // Contenedor para contenido dinámico.

    if (enlacesDetalles.length > 0 && vistaPrincipal && vistaDinamica) {
        
        // Carga y muestra la vista dinámica al hacer clic en un producto.
        enlacesDetalles.forEach(enlace => {
            enlace.addEventListener('click', function(evento) {
                evento.preventDefault(); // Evita la recarga de página.
                const urlDestino = this.getAttribute('href'); // Obtiene la URL del producto.
                
                // Carga el contenido de la URL de forma asíncrona.
                fetch(urlDestino, { cache: 'no-store' }) // Petición sin caché.
                    .then(respuesta => respuesta.text()) // Convierte la respuesta a texto (HTML).
                    .then(html => {
                        const parser = new DOMParser(); // Analizador de HTML.
                        const doc = parser.parseFromString(html, 'text/html'); // Convierte el texto en un documento.
                        
                        // Elimina cualquier cabecera amarilla (.cintillo) del documento parseado para evitar la doble cabecera.
                        doc.querySelectorAll('.cintillo').forEach(el => el.remove());

                        const contenidoPrincipal = doc.querySelector('.contenido') || doc.querySelector('main'); // Busca la sección de contenido.
                        
                        // Inyecta el contenido en la vista dinámica.
                        vistaDinamica.innerHTML = contenidoPrincipal ? contenidoPrincipal.innerHTML : doc.body.innerHTML;
                        
                        vistaPrincipal.style.display = 'none'; // Oculta la vista principal.
                        vistaDinamica.style.display = 'block'; // Muestra la vista dinámica.
                        
                        // Re-inicializa la funcionalidad Drag & Drop en el nuevo contenido dinámico
                        if (typeof window.initStockMasterDrop === 'function') {
                            window.initStockMasterDrop();
                        }
                    })
                    .catch(error => console.error('Error al cargar la página:', error));
            }); 
        });

        // Manejo de eventos en la vista dinámica (delegación).
        vistaDinamica.addEventListener('click', function(evento) {
            
            // Gestión del botón de regreso.
            if (evento.target.closest('#btn-regresar')) {
                evento.preventDefault(); // Previene la acción por defecto.
                vistaDinamica.style.display = 'none'; // Oculta la vista dinámica.
                vistaPrincipal.style.display = 'block'; // Muestra la vista principal.
                vistaDinamica.innerHTML = ''; // Limpia el contenido.
                
                // Garantiza que la vista principal de categorías permanezca inmune a la vista de lista
                document.getElementById('contenedor-productos')?.classList.remove('vista-lista');
                
                // Re-inicializa la funcionalidad Drag & Drop al regresar a la vista principal
                if (typeof window.initStockMasterDrop === 'function') {
                    window.initStockMasterDrop();
                }
                
                // Vuelve a mostrar el menú lateral.
                document.querySelector('.sidebar-fija')?.classList.remove('oculta');
                return;
            }
        });
    }

    /* 6. Despliegue interactivo de tarjetas exclusivamente al hacer clic (Helados, Papelería, Juguetes) */
    document.addEventListener('click', function(evento) {
        // Si el clic fue en el botón de carrito o en el selector de cantidad (+/-), no alternar la tarjeta
        if (evento.target.closest('.btn-carrito')) return;
        if (evento.target.closest('.btn-cantidad'))   return;  // Botones + y −
        if (evento.target.closest('.input-cantidad')) return;  // Input de número
        if (evento.target.closest('.selector-cantidad')) return; // Contenedor completo del selector


        const tarjeta = evento.target.closest('.card-deslizante');

        // Si se hizo clic sobre una tarjeta deslizable
        if (tarjeta) {
            const yaEstabaActiva = tarjeta.classList.contains('activa');

            // Cerrar cualquier otra tarjeta que estuviera abierta para mantener una sola activa
            document.querySelectorAll('.card-deslizante.activa').forEach(c => {
                if (c !== tarjeta) c.classList.remove('activa');
            });

            // Alternar estado de la tarjeta clickeada (abrir / cerrar)
            if (yaEstabaActiva) {
                tarjeta.classList.remove('activa');
            } else {
                tarjeta.classList.add('activa');
            }
            return;
        }

        // Si se hizo clic fuera de las tarjetas de productos, cerrar cualquier tarjeta abierta
        document.querySelectorAll('.card-deslizante.activa').forEach(c => {
            c.classList.remove('activa');
        });
    });

    /* 7. Manejo interactivo y protector de botones de carrito con validación de stock */
    document.addEventListener('click', function(evento) {
        const btnCarrito = evento.target.closest('.btn-carrito');
        if (!btnCarrito) return;

        // Si el botón está deshabilitado o el stock es 0, bloquear firmemente
        const stock = parseInt(btnCarrito.dataset.stock ?? '0', 10);
        if (btnCarrito.disabled || btnCarrito.classList.contains('btn-deshabilitado') || stock <= 0) {
            evento.preventDefault();
            evento.stopPropagation();
            return false;
        }

        // Leer la cantidad seleccionada por el selector +/-
        const selectorCant = btnCarrito.closest('.card-acciones-lateral')?.querySelector('.input-cantidad');
        const cantidadSeleccionada = selectorCant ? parseInt(selectorCant.value, 10) : 1;

        // Micro-animación visual de confirmación en el botón
        const textoOriginal = btnCarrito.innerHTML;
        btnCarrito.innerHTML = cantidadSeleccionada > 1
            ? `✓ ¡${cantidadSeleccionada} agregados!`
            : '✓ ¡Agregado!';
        btnCarrito.style.backgroundColor = '#10b981';
        btnCarrito.style.color = '#ffffff';

        setTimeout(() => {
            btnCarrito.innerHTML = textoOriginal;
            btnCarrito.style.backgroundColor = '';
            btnCarrito.style.color = '';
        }, 1400);
    });

    /* 8. Selector de cantidad +/- en tarjetas de catálogo */
    document.addEventListener('click', function(evento) {
        const btnMas = evento.target.closest('.btn-mas');
        const btnMenos = evento.target.closest('.btn-menos');
        const btn = btnMas || btnMenos;
        if (!btn) return;

        evento.stopPropagation(); // Evitar que la tarjeta se cierre al hacer clic en los botones

        const selector = btn.closest('.selector-cantidad');
        if (!selector) return;
        const input = selector.querySelector('.input-cantidad');
        if (!input) return;

        const stockMax = parseInt(btn.dataset.stock ?? '1', 10);
        let val = parseInt(input.value, 10);

        if (btnMas) {
            if (val < stockMax) {
                input.value = val + 1;
                // Feedback visual: parpadeo verde en el input
                input.style.color = '#10b981';
                input.style.fontWeight = '900';
                setTimeout(() => { input.style.color = ''; input.style.fontWeight = '700'; }, 300);
            } else {
                // Llegó al máximo: efecto de sacudida
                input.style.color = '#ef4444';
                setTimeout(() => { input.style.color = ''; }, 400);
            }
        } else {
            if (val > 1) {
                input.value = val - 1;
                input.style.color = '#f59e0b';
                input.style.fontWeight = '900';
                setTimeout(() => { input.style.color = ''; input.style.fontWeight = '700'; }, 300);
            }
        }
    });
});