# 📚 Dan&Mon — Sistema Comercial y Panel Administrativo

> **🚀 [Abrir Tour HTML Simulado (8 pasos)](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/01-DanYMon-Enterprise/demo/)** *(También local en [./demo/index.html](./demo/index.html))*

[![Vista previa del Tour Interactivo Dan&Mon](./assets/tour-preview.svg)](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/01-DanYMon-Enterprise/demo/)

Proyecto web full-stack desarrollado por **Angel Sifuentes** sobre **PHP 8+**, **MySQL** y **Vanilla JS ES6+** para gestionar un comercio multidepartamental (**Papelería**, **Juguetería** y **Heladería**).

---

> ### 🔍 Alcance real de esta carpeta pública (Qué está simulado vs. qué es código PHP)
> - **Tour en `./demo/` (Simulación Frontend):** reproduce las pantallas y el flujo operativo completo en JavaScript usando datos ficticios para que pueda evaluarse en GitHub Pages sin instalar XAMPP/MySQL. **No demuestra por sí solo la ejecución del backend PHP ni las transacciones reales en base de datos.**
> - **Muestras en `./src-samples/` (Patrones reales sanitizados):** fragmentos extraídos de la arquitectura PHP del proyecto privado (conexión con fallback, cálculo KPI, transacción `FOR UPDATE`, sanitización + SHA-256 en logs y cargador CSS por viewport). Las utilidades puras tienen pruebas automatizadas en [`../tests/test_php_samples.php`](../tests/test_php_samples.php).
> - **Privado (fuera de este repo):** base de datos real, archivos `.env`, credenciales OAuth/Mercado Pago y código completo de producción.

---

## 🧭 Qué muestra el Tour Simulado (8 Pasos)

1. **Dashboard Admin:** KPIs, semáforo de stock y gráficas Chart.js que reaccionan al estado en memoria.
2. **Inventario & Alta Adaptativa:** formulario cuyos campos cambian por departamento, ajustes Kardex `+5 / -1` y vista previa/descarga XML OpenSpreadsheet.
3. **Notas de Venta Admin:** simulación de entrega y cancelación con retorno de stock al inventario en memoria.
4. **Vitrina Pública y ChronoSkin:** catálogo filtrado por departamento, buscador y reordenamiento visual.
5. **Checkout y Nota QR:** cupón demo `DEMO20`, pasarelas simuladas y nota generada con PIN y QR en SVG.
6. **Promos, Encargos & Cron:** prueba de normalización canónica de alias Gmail, abonos y salida JSON simulada.
7. **Simulador Failover, Logs SHA-256 y Visor PHP:** conmutación visual nube/local, consola con Web Crypto SHA-256 y lectura de los patrones PHP sanitizados.
8. **Vista Móvil (`CSSM`) y Admin Launcher:** barra inferior móvil y hoja táctil administrativa.

---

## 📁 Estructura de la Muestra

```
01-DanYMon-Enterprise/
├── README.md                                  # Ficha y alcance real vs. simulado
├── assets/
│   └── tour-preview.svg                       # Vista previa visual del Tour
├── demo/                                      # Simulación frontend (8 pasos, datos ficticios)
│   ├── index.html
│   ├── styles.css
│   └── app.js
├── docs/
│   └── ARCHITECTURE.md                        # Topología del sistema privado y decisiones técnicas
└── src-samples/                               # Muestras PHP sanitizadas sin secretos
    ├── auth/
    │   └── conexion_failover_sample.php       # Conexión MySQL con fallback nube/local
    ├── controllers/
    │   ├── dashboard_kpi_sample.php           # Agregación analítica de KPIs
    │   └── ventas_transaccion_sample.php      # Transacción con bloqueo FOR UPDATE
    ├── security/
    │   └── logger_hashchain_sample.php        # Sanitización de logs y hash-chain SHA-256
    └── ui/
        └── cargador_css_sample.php            # Cargador CSS por media queries (CSSP/CSST/CSSM)
```
