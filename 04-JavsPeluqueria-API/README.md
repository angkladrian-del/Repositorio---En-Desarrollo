# 💈 Javs Peluquería — Sistema de Citas & API Google Calendar

> **💈 [Probar Demo UI Interactiva en Vivo](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/04-JavsPeluqueria-API/public/)** *(También disponible localmente en [./public/index.html](./public/index.html))*

Plataforma web de reservaciones y agendado automatizado en tiempo real con integración directa a **Google Calendar API v3** mediante cuentas de servicio OAuth 2.0 (Service Accounts).

---

## 🚀 Arquitectura de la Solución

```mermaid
sequenceDiagram
    autonumber
    actor Cliente as Cliente Web
    participant Frontend as Interfaz JS
    participant API as Backend PHP (REST API)
    participant Google as Google Calendar API v3

    Cliente->>Frontend: Selecciona Barbero y Fecha
    Frontend->>API: GET /api/obtener_horarios.php?date=YYYY-MM-DD
    API->>Google: events.listEvents(timeMin, timeMax)
    Google-->>API: Lista de Eventos del Día
    API-->>Frontend: JSON { occupiedTimes: ["11:00 AM", "03:00 PM"] }
    Frontend->>Cliente: Renderiza solo horarios disponibles

    Cliente->>Frontend: Confirma cita (Nombre, Servicio, Horario)
    Frontend->>API: POST /api/agendar_cita.php (JSON Payload)
    API->>API: Valida campos y genera rango RFC 3339
    API->>Google: events.insert(calendarId, eventData)
    Google-->>API: Evento creado (ID, Enlace, Notificación)
    API-->>Frontend: JSON { status: "success", eventId: "..." }
    Frontend->>Cliente: Pantalla de confirmación con ticket digital
```

---

## 🛠️ Tecnologías Empleadas

- **Backend:** PHP 8+ (Programación estructurada / OOP).
- **Integración Cloud:** Google API Client SDK (`google/apiclient`) vía Composer.
- **Protocolo:** REST API con respuestas estrictas en formato JSON UTF-8 (`Content-Type: application/json`).
- **Autenticación Cloud:** Service Account OAuth 2.0 con archivo de claves criptográficas (`.json`).
- **Frontend:** JavaScript Vanilla con `fetch` API asíncrono, CSS3 responsivo y maquetación interactiva.

---

## 🔒 Nota de Seguridad y Confidencialidad

Las claves privadas de cuenta de servicio (`service-account-credentials.json`) y calendarios de producción han sido excluidos de este repositorio de muestra por razones de seguridad. Se incluyen implementaciones modelo (`_sample.php`) que exhiben el flujo completo de validación y conexión.
