# 📚 Dan&Mon Enterprise — Plataforma ERP & E-Commerce Comercial

> **🚀 [Abrir Tour HTML Interactivo en Vivo](./demo/index.html)** *(No requiere servidor PHP ni base de datos)*

Sistema web integral de gestión empresarial, tienda online y analítica en tiempo real diseñado para un comercio multidepartamental (**Papelería**, **Juguetería** y **Heladería**), construido sin frameworks pesados sobre **PHP 8+**, **MySQL / TiDB Cloud** y **Vanilla JS ES6+**.

---

> ### 🔒 Aviso de Confidencialidad y Ciberseguridad
> **Esta carpeta contiene un Tour HTML interactivo con datos sintéticos, documentación arquitectónica y muestras de código sanitizadas con fines de evaluación laboral.**  
> Por protección de propiedad intelectual, datos personales y seguridad operativa, el código de producción completo, variables `.env`, certificados, llaves de API y bases de datos reales se mantienen estrictamente en repositorios privados.

---

## 🚀 Capacidades y Módulos Exhibidos

- **Tour HTML Interactivo ([demo/](./demo/index.html)):** Recorrido guiado de 6 pasos con selector de rol en vivo (`Visitante` / `Cliente` / `Admin`), simulador de vista Móvil (`CSSM`) con **Admin Launcher táctil**, **ChronoSkin** y gráficas interactivas **Chart.js**.
- **Flujo E-Commerce Completo:** Carrito persistente, Checkout autenticado, modalidad de recolección en tienda con **PIN de 4 dígitos y Código QR**, soporte multipasarela (Mercado Pago Sandbox, SPEI, Mostrador, PayPal) y generación de Nota de Venta.
- **Dashboard Ejecutivo & KPIs:** Indicadores de existencias, semáforo de stock crítico, márgenes proyectados y distribución departamental en tiempo real.
- **Inventario Multidepartamental & Kardex:** Campos adaptativos por departamento, bloqueo transaccional pesimista (`FOR UPDATE`) contra condiciones de carrera y motor nativo XML para lectura/exportación `.xlsx` sin dependencias externas.
- **Cupones Antifraude & Directorio con Cron:** Normalización canónica de correos electrónicos (anti-aliasing `+etiqueta` y puntos en Gmail), gestión de encargos/abonos y motor Cron de recordatorios con control de enfriamiento diario.
- **Arquitectura Resiliente (Auto-Failover):** Conmutación automática entre clúster en la nube (**TiDB Cloud Serverless con TLS**) y nodo local (**MySQL / XAMPP**).
- **Auditoría Criptográfica SHA-256:** Logs diarios segregados (`logAdmin` / `logUser`) con sanitización de claves sensibles, prevención CRLF y encadenamiento criptográfico (`Hash-Chaining SHA-256`).

---

## 🛠️ Stack Tecnológico

- **Backend:** PHP 8.2+ (Modular / POO, Prepared Statements, Transacciones ACID).
- **Bases de Datos:** MySQL 8.0 / TiDB Cloud Serverless (TLS) + Local Fallback.
- **Frontend:** Vanilla JavaScript (ES6+), HTML5 Semántico, CSS3 Adaptativo Zero-FOUC (`CSSP` Escritorio, `CSST` Tablet, `CSSM` Móvil).
- **Integraciones & Librerías:** Google Identity Services (OAuth 2.0), Mercado Pago API, Chart.js, Lucide Icons, Docker.

---

## 📁 Estructura de la Muestra

```
01-DanYMon-Enterprise/
├── README.md                                  # Ficha técnica y aviso de seguridad
├── demo/                                      # Tour HTML Interactivo (100% Frontend Sandbox)
│   ├── index.html
│   ├── styles.css
│   └── app.js
├── docs/
│   └── ARCHITECTURE.md                        # Topología y decisiones de ingeniería
└── src-samples/                               # Muestras sanitizadas sin secretos
    ├── auth/
    │   └── conexion_failover_sample.php       # Motor de conexión con Auto-Failover
    ├── controllers/
    │   ├── dashboard_kpi_sample.php           # Agregación analítica de KPIs
    │   └── ventas_transaccion_sample.php      # Transacción atómica de stock (FOR UPDATE)
    ├── security/
    │   └── logger_hashchain_sample.php        # Bitácora con Hash-Chaining SHA-256
    └── ui/
        └── cargador_css_sample.php            # Cargador adaptativo Zero-FOUC (CSSP/CSST/CSSM)
```
