/**
 * js/add-inven.js - Lógica interactiva para la determinación de departamento y formulario de Alta de Productos
 * Permite cambiar de departamento dinámicamente, alternando campos y badges.
 */

// Función: Alterna dinámicamente los campos visibles según el departamento seleccionado
function seleccionarDepartamento(depto) {
    // Paso 1: Remover la clase visual 'active' de todos los botones selectores de departamento
    document.querySelectorAll('.btn-depto-select').forEach(btn => btn.classList.remove('active'));
    
    // Paso 2: Ocultar todas las secciones de campos departamentales en el DOM
    document.querySelectorAll('.depto-form-section').forEach(sec => sec.style.display = 'none');

    // Paso 3: Obtener referencias a los elementos del DOM correspondientes al departamento seleccionado
    let btnActivo = document.getElementById('btn_depto_' + depto); // Botón del departamento
    let secActiva = document.getElementById('sec_depto_' + depto); // Contenedor de inputs del departamento
    let inputDepto = document.getElementById('input_departamento_hidden'); // Input oculto que envía el valor por POST
    let badgeDepto = document.getElementById('badge_depto_nombre'); // Etiqueta visual con el nombre del departamento

    // Paso 4: Activar visualmente el botón seleccionado
    if (btnActivo) btnActivo.classList.add('active');
    // Paso 5: Mostrar la sección de campos en formato cuadrícula
    if (secActiva) secActiva.style.display = 'grid';
    // Paso 6: Actualizar el valor del input oculto que se envía al servidor
    if (inputDepto) inputDepto.value = depto;
    // Paso 7: Actualizar el texto de la etiqueta visual
    if (badgeDepto) badgeDepto.innerText = depto.toUpperCase();
}

// Ejecutar al cargar completamente el árbol DOM
document.addEventListener('DOMContentLoaded', function() {
    // Seleccionar Papelería por defecto al iniciar la página si no hay departamento seleccionado
    seleccionarDepartamento('papeleria');
});
