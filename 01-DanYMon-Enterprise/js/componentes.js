// js/componentes.js - Definición de Web Components y utilidades de interfaz para StockMaster POS

// Paso 1: Encapsular la definición para evitar redeclaraciones en cargas dinámicas o SPA
if (!customElements.get('boton-regresar')) {
    
    // Clase para el componente personalizado de botón de regreso (<boton-regresar>)
    class BotonRegresar extends HTMLElement {
        // Método de ciclo de vida ejecutado cuando el componente es insertado en el DOM
        connectedCallback() {
            // Leer atributo 'url' o asignar '../MenuLateral/AllProducts.php' por defecto
            const urlDestino = this.getAttribute('url') || '../MenuLateral/AllProducts.php';
            // Leer atributo 'texto' o asignar valor por defecto
            const textoBoton = this.getAttribute('texto') || '← Regresar a Productos';
            // Leer clase CSS o asignar 'btn-secundario'
            const claseCss = this.getAttribute('clase') || 'btn-secundario';
            // Leer estilos CSS inline adicionales o asignar margen derecho
            const estiloExtra = this.getAttribute('estilo') || 'margin-right: 15px;';

            // Renderizar la plantilla HTML interna del botón con sus valores parametrizados
            this.innerHTML = `
                <button id="btn-regresar" class="${claseCss}" style="${estiloExtra}">
                    ${textoBoton}
                </button>
            `;

            // Obtener referencia al botón HTML recién creado en la plantilla
            const btn = this.querySelector('button');
            if (btn) {
                // Escuchador de clic en el botón de regreso
                btn.addEventListener('click', (evento) => {
                    evento.preventDefault(); // Evitar acción predeterminada
                    
                    // Buscar contenedores de navegación dinámica de productos
                    const vistaDinamica = document.getElementById('vista-dinamica');
                    const vistaPrincipal = document.getElementById('vista-principal');

                    // Si está corriendo dentro del contenedor SPA activo
                    if (vistaDinamica && vistaPrincipal && vistaDinamica.style.display !== 'none') {
                        vistaDinamica.style.display = 'none'; // Ocultar vista dinámica
                        vistaPrincipal.style.display = 'block'; // Mostrar vista principal
                        vistaDinamica.innerHTML = ''; // Limpiar contenido inyectado
                        document.getElementById('contenedor-productos')?.classList.remove('vista-lista');
                        if (typeof window.initStockMasterDrop === 'function') {
                            window.initStockMasterDrop(); // Re-inicializar drag & drop
                        }
                        document.querySelector('.sidebar-fija')?.classList.remove('oculta');
                    } else {
                        // Si se abrió directamente la página, navegar a la URL configurada
                        window.location.href = urlDestino;
                    }
                });
            }
        }
    }

    // Registrar la etiqueta HTML <boton-regresar> en el registro global del navegador
    customElements.define('boton-regresar', BotonRegresar);
}

// Paso 2: Inicializar automáticamente íconos Lucide en el evento DOMContentLoaded
document.addEventListener('DOMContentLoaded', function() {
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }
});
