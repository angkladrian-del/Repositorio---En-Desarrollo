# 👨‍💻 Angel Sifuentes — Portafolio Técnico (Desarrollador Web Full-Stack Jr / Trainee)

**Busco oportunidad como Desarrollador Web Full-Stack Jr / Trainee (PHP 8+ · MySQL · JavaScript)**, con experiencia práctica también en maquetación **CSS3** y bases de **Android nativo (Kotlin)**.

- 🌐 **Sitio Web / Demos (GitHub Pages):** `https://angkladrian-del.github.io/Repositorio---En-Desarrollo/` *(requiere tener Pages activado en Settings)*
- 🐙 **GitHub:** [github.com/angkladrian-del](https://github.com/angkladrian-del)
- 💼 **Contacto profesional:** disponible vía [LinkedIn](https://www.linkedin.com/in/angel-adrian-sifuentes-espinosa-30b161b6/) o mensaje en GitHub *(para proteger credenciales y cuentas personales, no se publican teléfonos ni correos privados en este repositorio público)*.

---

## 🎯 Qué demuestra este repositorio (Evidencia Real vs. Simulación)

Para evitar confusiones en la evaluación técnica, aquí se separa con transparencia **qué ejecuta de verdad**, **qué es una simulación frontend** y **qué corresponde solo a muestras/documentación**:

| Categoría | Qué incluye este repositorio | Qué NO demuestra por sí solo |
|---|---|---|
| **1. Código 100% funcional en navegador** | **Pass_Alea** (generador de contraseñas con `crypto.getRandomValues()`, regla anti-repetición y fallback de portapapeles) y **Florería** (maquetación HTML5/CSS3). | No usa backend ni base de datos. |
| **2. Demos HTML interactivas (Simulaciones JS)** | **Tour de Dan&Mon (8 pasos)**, **HappyDanYMonPets Demo UI**, **Javs Peluquería UI** y **Preview Android/Kotlin**. Recrea flujos, roles y pantallas con datos ficticios en JavaScript. | **No ejecutan PHP, MySQL, Google Calendar ni Android real** dentro de GitHub Pages; sirven para revisar interfaz, reglas de flujo y experiencia de usuario sin instalar XAMPP. |
| **3. Muestras de código PHP / Kotlin y Pruebas** | Patrones sanitizados extraídos de mis proyectos (`conexion_failover_sample.php`, `ventas_transaccion_sample.php`, `logger_hashchain_sample.php`, `cargador_css_sample.php`, `MainActivity.kt`, `agendar_cita_sample.php`) + **pruebas unitarias verificables** en `tests/`. | No incluye las bases de datos reales, archivos `.env`, llaves de API ni pruebas de carga en producción, que permanecen en repositorios privados. |

[![Vista previa del Tour Interactivo Dan&Mon](./01-DanYMon-Enterprise/assets/tour-preview.svg)](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/01-DanYMon-Enterprise/demo/)

---

## ⭐ Proyectos Principales

| Proyecto | Enfoque y qué puedes revisar | Demo Web (Simulación / Vivo) | Código y Documentación |
|---|---|---|---|
| **1. Dan&Mon (ERP & Tienda Web)** | Proyecto principal. Tour HTML de 8 pasos que simula Dashboard Chart.js, Alta por depto., Cancelación con devolución de stock, Checkout QR, Auto-Failover y Logs SHA-256 + 5 muestras PHP reales sanitizadas. | [Abrir Tour HTML (8 pasos)](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/01-DanYMon-Enterprise/demo/) | [Ficha y muestras PHP](./01-DanYMon-Enterprise/) |
| **2. Pass_Alea — Generador de Contraseñas** | **100% funcional en cliente.** Usa Web Crypto API (`crypto.getRandomValues`), evita caracteres consecutivos del mismo tipo, mide fortaleza y maneja errores al copiar. | [Probar herramienta real](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/05-PassAlea-SecurityTool/) | [Código fuente](./05-PassAlea-SecurityTool/) |
| **3. Javs Peluquería & Calendar API** | Interfaz responsiva de citas (simulada en modo estático sin Google Calendar activo) + muestras PHP REST para integración con Google Calendar API v3 (OAuth2 Service Account). | [Probar Demo UI simulada](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/04-JavsPeluqueria-API/public/) | [Muestras API PHP](./04-JavsPeluqueria-API/) |
| **4. HappyDanYMonPets** *(En desarrollo)* | Variante personal en desarrollo del universo Dan&Mon enfocada en mascotas y especies. Simulación UI de temas por hábitat (Día/Noche) y visibilidad por rol (Visitante / Usuario / Operador / Admin). | [Explorar Demo UI simulada](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/03-HappyDanYMonPets/demo/) | [Ver ficha](./03-HappyDanYMonPets/) |
| **5. Dan&Mon Mobile (Android / Kotlin)** | Muestra base en Kotlin (`MainActivity.kt`) con `installSplashScreen()`, `enableEdgeToEdge()` y `WindowInsetsCompat`, acompañada de un simulador HTML explicativo (no es la app Android ejecutándose). | [Ver Simulador HTML de UI](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/02-DanYMon-MobileApp/demo/) | [Ver MainActivity.kt](./02-DanYMon-MobileApp/) |

### 🧩 Ejercicio Secundario de Maquetación UI
- **[Florería — Catálogo UI](./06-Floreria-Catalog/)** ([Ver maquetación](./06-Floreria-Catalog/index.html)): ejercicio temprano de diseño responsivo con HTML5 y CSS3 nativo (modo claro/oscuro y tarjetas SVG sin frameworks).

---

## 🧪 Pruebas Automatizadas Concretas (`tests/`)

Este repositorio incluye pruebas ejecutables sobre funciones concretas (sin necesidad de base de datos ni servidor externo):
- **JavaScript (`Pass_Alea`):** [`tests/test_pass_alea.mjs`](./tests/test_pass_alea.mjs) — verifica la longitud, inclusión de categorías, regla de no-repetición consecutiva y cálculo de fortaleza (`node tests/test_pass_alea.mjs`).
- **PHP (Muestras de seguridad y UI):** [`tests/test_php_samples.php`](./tests/test_php_samples.php) — verifica `AuditLoggerSample::sanitizeData()`, encadenamiento SHA-256 (`computeChainedLine`) y generación escapada de etiquetas CSS (`renderAdaptiveCssTags`) (`php tests/test_php_samples.php`).

---

## 🤖 Trabajo con Inteligencia Artificial (Cómo la uso, qué corrijo y cómo pruebo)

Utilizo herramientas de IA como asistente de programación bajo supervisión técnica:
- **En qué apoyo el flujo:** estructuración modular, borradores de interfaz responsiva, documentación técnica y revisión de casos borde.
- **Qué reviso y corrijo yo:** manejo real de errores en APIs del navegador (por ejemplo, añadir `.catch()` y fallback al copiar en `Pass_Alea`), validación de bloqueos transaccionales SQL (`FOR UPDATE`) en el proyecto original, ajuste de CSS por tamaño de pantalla (`CSSP`/`CSST`/`CSSM`) y separación estricta entre entorno privado y muestras públicas.
- **Cómo verifico los resultados:** ejecución de pruebas unitarias locales (`node` / `php`), validación de sintaxis (`php -l`, `vm.Script`), comprobación de enlaces rotos y escaneo de credenciales antes de subir cambios.

---

&copy; 2026 **Angel Sifuentes** — Portafolio Técnico de Desarrollo de Software.
