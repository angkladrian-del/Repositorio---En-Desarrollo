// ==============================================================================
// JAVSBARBER - LÓGICA DE INTERACTIVIDAD GLOBAL Y GESTIÓN DE TEMA EN JAVASCRIPT
// ==============================================================================

// Función para cambiar el modo de visualización de los servicios entre cuadrícula y lista
function switchView(mode) {
    const container = document.getElementById('services-container'); // Obtiene la referencia al contenedor de las tarjetas de servicio
    const btnGrid = document.getElementById('btn-grid');             // Obtiene la referencia al botón de vista de cuadrícula
    const btnList = document.getElementById('btn-list');             // Obtiene la referencia al botón de vista de lista

    if (mode === 'list') { // Comprueba si el usuario seleccionó el modo 'lista'
        container.classList.remove('grid-view'); // Elimina la clase CSS de distribución en cuadrícula
        container.classList.add('list-view');    // Aplica la clase CSS para ordenar los elementos en formato de lista vertical
        btnList.classList.add('active');         // Resalta visualmente el botón de vista lista como activo
        btnGrid.classList.remove('active');      // Quita el resalte visual del botón de vista cuadrícula
        showToast('Modo Lista activado');        // Llama a la notificación flotante informando el cambio de modo
    } else { // Si el modo seleccionado es 'cuadrícula'
        container.classList.remove('list-view'); // Elimina la clase de formato lista vertical
        container.classList.add('grid-view');    // Reestablece la clase CSS de distribución en cuadrícula expansiva
        btnGrid.classList.add('active');         // Resalta visualmente el botón de cuadrícula como activo
        btnList.classList.remove('active');      // Quita el resalte visual del botón de lista
        showToast('Modo Cuadrícula activado');   // Muestra la notificación flotante confirmando la activación de cuadrícula
    }
}

// Declaración de variables globales para la gestión del conmutador de tema claro/oscuro
let themeToggleBtn, themeIcon, themeText, mediaQueryDark;

// Variable global para almacenar el nombre del servicio seleccionado al abrir el modal
let currentServiceName = '';

// Función para determinar el tema visual activo considerando la preferencia del usuario o del sistema operativo
function getEffectiveTheme() {
    const manualOverride = document.documentElement.getAttribute('data-theme'); // Lee si el usuario ha fijado un tema manual en el HTML
    if (manualOverride) return manualOverride; // Si hay una selección manual guardada, la devuelve prioritariamente
    return mediaQueryDark ? (mediaQueryDark.matches ? 'dark' : 'light') : 'light'; // De lo contrario, detecta el tema del SO o usa claro por defecto
}

// Función para actualizar los elementos visuales del botón de cambio de tema (icono y texto)
function updateUI() {
    const currentTheme = getEffectiveTheme(); // Consulta el tema efectivo activo en el momento
    if (themeIcon && themeText) { // Verifica que los elementos del botón existan en el DOM antes de modificar
        if (currentTheme === 'dark') { // Si el tema actual es oscuro
            themeIcon.textContent = '☀️'; // Cambia el icono del botón a un Sol para ofrecer cambiar a Claro
            themeText.textContent = 'Modo Claro'; // Actualiza el texto descriptivo del botón a Modo Claro
        } else { // Si el tema actual es claro
            themeIcon.textContent = '🌙'; // Cambia el icono del botón a una Luna para ofrecer cambiar a Oscuro
            themeText.textContent = 'Modo Oscuro'; // Actualiza el texto descriptivo del botón a Modo Oscuro
        }
    }
}

// Almacena el horario seleccionado por el usuario en el modal de reserva (por defecto 10:00 AM)
let selectedTime = '10:00 AM';

// Función para actualizar dinámicamente los chips de horario según la fecha elegida y las reglas de negocio
async function updateAvailableTimeChips() {
    const dateInput = document.getElementById('appointment-date');
    const container = document.getElementById('time-chips');
    const barberSelect = document.getElementById('barber-select');
    if (!dateInput || !container) return;

    // Configurar atributo mínimo de fecha para evitar días pasados en el selector HTML
    const today = new Date();
    const tzOffset = today.getTimezoneOffset() * 60000;
    const localTodayStr = (new Date(Date.now() - tzOffset)).toISOString().split('T')[0];
    dateInput.min = localTodayStr;

    // Si la fecha está vacía, colocar por defecto la fecha de hoy
    if (!dateInput.value) {
        dateInput.value = localTodayStr;
    }

    // Si la fecha seleccionada es una fecha anterior a hoy
    if (dateInput.value < localTodayStr) {
        container.innerHTML = '<div style="grid-column: 1 / -1; width: 100%; text-align: left; color: var(--text-muted, #999); font-size: 0.95rem; padding: 6px 0;">Sin horarios disponibles</div>';
        selectedTime = '';
        return;
    }

    const selectedDateParts = dateInput.value.split('-');
    const selDate = new Date(selectedDateParts[0], selectedDateParts[1] - 1, selectedDateParts[2]);
    const dayOfWeek = selDate.getDay(); // 0: Domingo, 6: Sábado

    let times = [];
    // Regla: Lunes a Viernes (1-5) -> 9:00 AM a 9:00 PM
    // Sábados y Domingos (0, 6) -> 9:00 AM a 1:00 PM
    if (dayOfWeek === 0 || dayOfWeek === 6) {
        times = ['09:00 AM', '10:00 AM', '11:00 AM', '12:00 PM'];
    } else {
        times = [
            '09:00 AM', '10:00 AM', '11:00 AM', '12:00 PM',
            '01:00 PM', '02:00 PM', '03:00 PM', '04:00 PM',
            '05:00 PM', '06:00 PM', '07:00 PM', '08:00 PM'
        ];
    }

    // Si la fecha elegida es el día de HOY, filtrar horarios que ya hayan pasado
    if (dateInput.value === localTodayStr) {
        const currentHour = today.getHours();
        const currentMin = today.getMinutes();

        times = times.filter(t => {
            let [hStr, mRest] = t.split(':');
            let [mStr, ampm] = mRest.split(' ');
            let h = parseInt(hStr, 10);
            if (ampm === 'PM' && h < 12) h += 12;
            if (ampm === 'AM' && h === 12) h = 0;

            if (h > currentHour) return true;
            if (h === currentHour && parseInt(mStr, 10) > currentMin) return true;
            return false;
        });
    }

    if (times.length === 0) {
        container.innerHTML = '<div style="grid-column: 1 / -1; width: 100%; text-align: left; color: var(--text-muted, #999); font-size: 0.95rem; padding: 6px 0;">Sin horarios disponibles</div>';
        selectedTime = '';
        return;
    }

    // Consultar al backend los horarios ya reservados en Google Calendar para este día
    // En entorno estático (GitHub Pages / file://) usa horarios de demostración sin errores de red
    let occupiedTimes = [];
    const isStaticShowcase = location.protocol === 'file:' || location.hostname.endsWith('github.io');
    if (isStaticShowcase) {
        occupiedTimes = ['11:00 AM', '03:00 PM'];
    } else {
        try {
            const barberVal = barberSelect ? barberSelect.value : '';
            const res = await fetch(`api/obtener_horarios_ocupados.php?date=${dateInput.value}&barber=${encodeURIComponent(barberVal)}`);
            if (res.ok) {
                const data = await res.json();
                if (data && data.occupiedTimes) {
                    occupiedTimes = data.occupiedTimes.map(t => t.toUpperCase());
                }
            } else {
                occupiedTimes = ['11:00 AM', '03:00 PM'];
            }
        } catch (e) {
            occupiedTimes = ['11:00 AM', '03:00 PM'];
        }
    }

    container.innerHTML = '';
    let firstAvailableSelected = false;
    let totalAvailable = 0;

    times.forEach((t) => {
        const tClean = t.toUpperCase();
        const tNoZero = tClean.replace(/^0/, '');
        const isOccupied = occupiedTimes.includes(tClean) || occupiedTimes.includes(tNoZero);

        const chip = document.createElement('div');
        
        if (isOccupied) {
            chip.className = 'time-chip occupied';
            chip.style.opacity = '0.45';
            chip.style.cursor = 'not-allowed';
            chip.style.textDecoration = 'line-through';
            chip.style.pointerEvents = 'none';
            chip.style.background = 'rgba(255,255,255,0.05)';
            chip.innerHTML = `${t} <small style="display:block;font-size:0.65rem;color:#ff6b6b;font-weight:bold;margin-top:2px;">Reservado</small>`;
        } else {
            totalAvailable++;
            if (!firstAvailableSelected) {
                chip.className = 'time-chip selected';
                selectedTime = t;
                firstAvailableSelected = true;
            } else {
                chip.className = 'time-chip';
            }
            chip.textContent = t;
            chip.onclick = function() { selectTimeChip(this); };
        }
        
        container.appendChild(chip);
    });

    if (totalAvailable === 0) {
        container.innerHTML = '<div style="grid-column: 1 / -1; width: 100%; text-align: left; color: var(--text-muted, #999); font-size: 0.95rem; padding: 6px 0;">Sin horarios disponibles</div>';
        selectedTime = '';
    }
}

// Función para abrir la ventana modal de reservación de citas (compatible con la página principal y marcos iframe)
function openBookingModal(serviceName, price) {
    currentServiceName = serviceName; // Guarda el nombre del servicio seleccionado
    if (window.parent && window.parent !== window && typeof window.parent.openBookingModal === 'function') { // Si la función se invoca dentro de un marco iframe
        window.parent.openBookingModal(serviceName, price); // Delega la ejecución a la ventana principal padre para abrir el modal sobre toda la pantalla
        return; // Detiene la ejecución en el marco hijo local
    }
    const modalTitle = document.getElementById('modal-service-name'); // Obtiene el elemento del título dentro del modal de reserva
    if (modalTitle) { // Si el elemento del título existe
        modalTitle.textContent = `Agendar: ${serviceName} ($${price} MXN)`; // Actualiza el título del modal con el nombre del servicio y el precio en pesos
    }
    
    const dateInput = document.getElementById('appointment-date'); // Obtiene el campo de selección de fecha del formulario
    const barberSelect = document.getElementById('barber-select');
    if (dateInput) { // Si el campo de fecha existe
        updateAvailableTimeChips();
        dateInput.onchange = updateAvailableTimeChips;
    }
    if (barberSelect) {
        barberSelect.onchange = updateAvailableTimeChips;
    }

    const modal = document.getElementById('booking-modal'); // Obtiene el contenedor flotante del modal
    if (modal) { // Si el contenedor del modal existe
        modal.classList.add('active'); // Muestra la ventana modal en pantalla agregando la clase CSS 'active'
    }
}

// Función para cerrar la ventana modal de agendado
function closeBookingModal() {
    const modal = document.getElementById('booking-modal'); // Obtiene el elemento del modal de reserva
    if (modal) { // Si el elemento existe
        modal.classList.remove('active'); // Oculta la ventana modal removiendo la clase CSS 'active'
    }
}

// Función para seleccionar la hora deseada de la cita médica/barbería al hacer clic en un botón (chip)
function selectTimeChip(element) {
    const chips = document.querySelectorAll('.time-chip'); // Selecciona todos los botones de opciones de horario disponibles
    chips.forEach(c => c.classList.remove('selected'));    // Desmarca la clase 'selected' de todos los botones de horario
    element.classList.add('selected');                     // Marca con la clase 'selected' únicamente al botón presionado por el usuario
    selectedTime = element.textContent;                   // Guarda el texto del horario seleccionado en la variable global
}

// Función para procesar y enviar los datos del formulario de citas al backend PHP vía Fetch API
async function handleFormSubmit(event) {
    event.preventDefault(); // Evita la recarga automática del navegador al enviar el formulario
    const clientName = document.getElementById('client-name').value;  // Extrae el nombre del cliente ingresado en el campo de texto
    const barber = document.getElementById('barber-select').value;     // Extrae el barbero o estilista elegido del menú desplegable
    const date = document.getElementById('appointment-date').value;    // Extrae la fecha seleccionada en el formulario

    if (!selectedTime) {
        showToast('Sin horarios disponibles para la fecha seleccionada. Por favor elige otra fecha.', true);
        return;
    }

    closeBookingModal(); // Oculta la ventana modal tras presionar confirmar

    // Construcción del objeto de datos payload para el envío al backend PHP
    const payload = {
        clientName: clientName,
        barber: barber,
        date: date,
        time: selectedTime,
        serviceName: currentServiceName
    };

    if (location.protocol === 'file:' || location.hostname.endsWith('github.io')) {
        showToast(`¡Cita simulada para ${clientName} con ${barber} el ${date} a las ${selectedTime}! 🎉 (Modo Showcase sin Google Calendar activo)`);
    } else {
        try {
            // Envía la petición asíncrona POST al servidor backend PHP api/agendar_cita.php
            const response = await fetch('api/agendar_cita.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(payload)
            });

            const result = await response.json(); // Procesa la respuesta JSON recibida desde PHP

            if (response.ok && result.status === 'success') { // Si la respuesta HTTP es 200 y el estado es exitoso
                if (result.data && result.data.googleCalendarRegistrado) {
                    showToast(`¡Cita confirmada para ${clientName} con ${barber} el ${date} a las ${selectedTime}! 🎉 (Agendada automáticamente en Google Calendar)`);
                } else if (result.data && result.data.notaGoogle) {
                    showToastHtml(`⚠️ La cita fue registrada en la web pero <strong>NO se agendó en Google Calendar</strong>.<br><small style="opacity:0.9;">Motivo: ${result.data.notaGoogle}</small>`, 15000, true);
                    console.error('Error Google Calendar:', result.data.notaGoogle);
                } else {
                    showToast(`¡Cita confirmada para ${clientName} con ${barber} el ${date} a las ${selectedTime}! 🎉`);
                }
            } else { // Si hubo alguna observación desde el backend
                showToast(`Aviso: ${result.message || 'Cita procesada'}`); // Muestra mensaje recibido del backend
            }
        } catch (error) {
            // Fallback visual en caso de pruebas locales sin servidor PHP activo
            showToast(`¡Cita simulada para ${clientName} con ${barber} el ${date} a las ${selectedTime}! 🎉 (Modo Showcase)`);
        }
    }

    const bookingForm = document.getElementById('booking-form'); // Obtiene la referencia al formulario
    if (bookingForm) { // Si el formulario existe
        bookingForm.reset(); // Limpia los campos del formulario para la siguiente reserva
    }
}

// Función para generar y mostrar avisos o notificaciones flotantes temporales (Toast messages)
function showToast(message, isWarning = false) {
    showToastHtml(`<span>${isWarning ? '⚠️' : '✨'}</span> <span style="flex:1;">${message}</span>`, isWarning ? 12000 : 4000, isWarning);
}

function showToastHtml(htmlContent, duration = 6000, isWarning = false) {
    const container = document.getElementById('toast-container'); // Obtiene el contenedor donde se apilan las notificaciones
    if (!container) return; // Si el contenedor no existe en la página, detiene la función
    const toast = document.createElement('div'); // Crea dinámicamente un elemento HTML <div>
    toast.className = isWarning ? 'toast toast-warning' : 'toast'; // Asigna la clase de diseño 'toast'

    toast.innerHTML = `<div style="display:flex;align-items:center;width:100%;gap:8px;">${htmlContent} <button onclick="this.closest('.toast').remove()" style="background:none;border:none;color:white;cursor:pointer;font-weight:bold;font-size:1.2rem;margin-left:auto;">&times;</button></div>`;
    
    container.appendChild(toast); // Agrega la notificación creada al final del contenedor visual
    setTimeout(() => { // Configura un temporizador para auto-destruir el mensaje
        if (toast && toast.parentElement) {
            toast.remove(); // Elimina la notificación del DOM
        }
    }, duration);
}

// Evento principal que inicializa todos los componentes interactivos cuando la estructura DOM termina de cargar
document.addEventListener('DOMContentLoaded', () => {
    themeToggleBtn = document.getElementById('theme-toggle'); // Asigna el botón de conmutación de tema
    themeIcon = document.getElementById('theme-icon');          // Asigna la referencia al icono del botón de tema
    themeText = document.getElementById('theme-text');          // Asigna la referencia al texto descriptivo del tema
    mediaQueryDark = window.matchMedia('(prefers-color-scheme: dark)'); // Detecta si el sistema operativo tiene activado el modo oscuro

    localStorage.removeItem('theme'); // Limpia configuraciones anteriores guardadas en el almacenamiento local del navegador

    if (mediaQueryDark) { // Comprueba si el navegador soporta consultas de preferencia de color del SO
        mediaQueryDark.addEventListener('change', (e) => { // Escucha cambios en el modo del sistema operativo en tiempo real
            if (!document.documentElement.hasAttribute('data-theme')) { // Si el usuario no ha forzado manualmente un tema específico
                updateUI(); // Actualiza los iconos y colores para adaptarse al tema del sistema
                showToast(`Tema del sistema ajustado a ${e.matches ? 'Modo Oscuro 🌙' : 'Modo Claro ☀️'}`); // Muestra una notificación informando el cambio del SO
            }
        });
    }

    if (themeToggleBtn) { // Verifica si el botón de conmutador de tema está presente en el documento activo
        themeToggleBtn.addEventListener('click', () => { // Registra el evento de clic sobre el botón de conmutación de tema
            const currentEffective = getEffectiveTheme(); // Calcula el tema activo en el momento del clic
            const nextTheme = (currentEffective === 'dark') ? 'light' : 'dark'; // Invierte el tema: de oscuro a claro o de claro a oscuro

            document.documentElement.setAttribute('data-theme', nextTheme); // Aplica el nuevo tema como atributo 'data-theme' en el elemento <html>
            updateUI(); // Actualiza la interfaz del botón con el nuevo icono y texto correspondiente
            showToast(`Tema manual fijado en ${nextTheme === 'dark' ? 'Modo Oscuro 🌙' : 'Modo Claro ☀️'}`); // Muestra notificación confirmando el cambio manual
        });
    }

    updateUI(); // Ejecuta la actualización visual inicial del botón y tema al cargar completamente la página
});
