# 📚 Dan&Mon Enterprise — Plataforma ERP & E-Commerce Comercial

> **🚀 [Abrir Tour ERP Interactivo de 8 pasos (En Vivo)](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/01-DanYMon-Enterprise/demo/)** *(También disponible localmente en [./demo/index.html](./demo/index.html))*

[![Vista previa del Tour Interactivo Dan&Mon Enterprise](./assets/tour-preview.svg)](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/01-DanYMon-Enterprise/demo/)

Sistema web integral de gestión empresarial, tienda online y analítica en tiempo real diseñado para un comercio multidepartamental (**Papelería**, **Juguetería** y **Heladería**), desarrollado por **Angel Sifuentes** sobre **PHP 8+**, **MySQL / TiDB Cloud** y **Vanilla JS ES6+** sin frameworks pesados.

---

> ### 🔒 Aviso de Confidencialidad y Ciberseguridad
> **Esta carpeta contiene un Tour HTML interactivo de 8 pasos con datos sintéticos, documentación arquitectónica y muestras PHP sanitizadas.**  
> El código fuente completo de producción, variables `.env`, certificados, llaves de API y bases de datos reales permanecen en repositorios privados.

---

## 🧭 Qué puedes probar en el Tour ERP (8 Pasos)

1. **Dashboard Ejecutivo ERP:** KPIs de stock y valorización, semáforo de reorden y gráficas Chart.js que reaccionan ante cambios reales del sandbox.
2. **Inventario Multidepartamental & Alta Dinámica:** Formulario adaptativo por línea de negocio (mayoreo, edad/apartado, congelador/piezas por caja), ajustes Kardex `+5 / -1` y generación/descarga de reporte XML OpenSpreadsheet.
3. **Notas de Venta Admin (ACID):** Cambio de estado de entrega y cancelación con **devolución atómica de stock** al inventario y al Kardex.
4. **Vitrina Pública, ChronoSkin y Reordenamiento Admin:** Reflejo instantáneo de productos nuevos, búsqueda, filtro y temas estacionales con partículas.
5. **Checkout E-Commerce:** Cupón antifraude `DEMO20`, selección de pasarela y generación de Nota con PIN de 4 dígitos y QR en SVG.
6. **Promos, Encargos & Cron:** Normalización canónica de correos Gmail (puntos y `+etiquetas`), registro de abonos y salida JSON simulada del motor Cron.
7. **Auto-Failover, Logs SHA-256 & Código PHP:** Simulador de caída de TiDB Cloud a MySQL Local, consola en vivo con **Hash-Chaining SHA-256** y visor de patrones PHP sanitizados.
8. **Responsividad CSSM & Admin Launcher Táctil:** Simulador móvil con barra inferior y hoja táctil administrativa.

---

## 🛠️ Stack Tecnológico

- **Backend:** PHP 8.2+ (Modular / POO, Prepared Statements, Transacciones ACID `FOR UPDATE`).
- **Bases de Datos:** MySQL 8.0 / TiDB Cloud Serverless (TLS) + Local Fallback.
- **Frontend:** Vanilla JavaScript (ES6+), HTML5 Semántico, CSS3 Adaptativo Zero-FOUC (`CSSP` Escritorio, `CSST` Tablet, `CSSM` Móvil).
- **Integraciones & Librerías:** Google Identity Services (OAuth 2.0), Mercado Pago API, Chart.js, Lucide Icons, Docker.

---

## 📁 Estructura de la Muestra

```
01-DanYMon-Enterprise/
├── README.md                                  # Ficha técnica y guía del Tour
├── assets/
│   └── tour-preview.svg                       # Vista previa visual del sistema
├── demo/                                      # Tour ERP Interactivo (8 pasos, 100% Frontend)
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
