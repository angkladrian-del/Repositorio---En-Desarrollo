# 👨‍💻 Angel Sifuentes — Portafolio de Desarrollo Full-Stack & Demos Interactivas

**Desarrollador Full-Stack (PHP 8+ · MySQL · Vanilla JS ES6+) y Móvil Android (Kotlin).**  
Construyo sistemas ERP a medida, plataformas E-Commerce multidepartamentales, APIs REST integradas con servicios de Google y arquitecturas web con enfoque en disponibilidad, pruebas locales y seguridad defensiva (OWASP).

> ### 🚀 Prueba en 1 Clic (Sin Instalar Nada)
> Todas las aplicaciones web de este portafolio cuentan con una **demo interactiva en vivo** mediante GitHub Pages y datos sintéticos (simulando interfaz y flujo operativo):
> - 🌐 **[Abrir Portafolio Interactivo Completo](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/)**
> - 🧭 **[Iniciar Tour ERP de Dan&Mon (8 pasos interactivos)](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/01-DanYMon-Enterprise/demo/)**
> - 🐙 **GitHub:** [github.com/angkladrian-del](https://github.com/angkladrian-del) · *(Contacto directo adicional disponible por mensaje en LinkedIn / GitHub Discussions)*

[![Vista previa del Tour Interactivo Dan&Mon Enterprise](./01-DanYMon-Enterprise/assets/tour-preview.svg)](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/01-DanYMon-Enterprise/demo/)

---

> ### 🤖 Ingeniería Asistida por IA — Criterio Técnico y Validación
> En mis proyectos utilizo herramientas de IA como copiloto de desarrollo, manteniendo control técnico directo sobre el resultado:
> - **Dónde uso IA:** estructuración modular inicial, generación de borradores de UI responsiva, análisis de casos borde y redacción de documentación técnica.
> - **Qué reviso y corrijo manualmente:** validación de transacciones SQL (`SELECT ... FOR UPDATE` contra condiciones de carrera), manejo explícito de fallos en APIs del navegador (por ejemplo, fallback y captura de errores en `Clipboard API` y `fetch` sin backend), ajuste de estilos por perfil de pantalla (`CSSP`/`CSST`/`CSSM`) y separación entre código privado y muestras sanitizadas.
> - **Cómo pruebo los resultados:** comprobación de sintaxis (`php -l`, `vm.Script`), verificación de referencias DOM y enlaces rotos, escaneo de credenciales/secretos antes de cada commit y pruebas funcionales en entorno local XAMPP/MySQL por cada rol RBAC.

---

> ### 🔒 Alcance de Muestra, Propiedad Intelectual y Ciberseguridad
> **Este repositorio reúne demostraciones frontend con datos ficticios, diagramas de arquitectura y muestras PHP/Kotlin sanitizadas.**  
> Las demos simulan la interfaz y la lógica de flujo en el navegador para evaluación rápida; el código completo de producción, variables `.env`, certificados, llaves de API y bases de datos reales permanecen en repositorios privados. **Todas las capacidades descritas aquí corresponden exclusivamente a módulos verificables dentro de los proyectos de este portafolio.**

---

## 📂 Proyectos y Demos Verificables en Vivo

| Proyecto | Qué demuestra | Demo en Vivo (GitHub Pages) | Código / Ficha |
|---|---|---|---|
| **Dan&Mon Enterprise** | ERP + E-Commerce multidepartamental, Dashboard Chart.js, Alta dinámica, Notas con devolución atómica `FOR UPDATE`, Checkout QR, Auto-Failover y Logs SHA-256 | [Abrir Tour (8 pasos)](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/01-DanYMon-Enterprise/demo/) | [Ver carpeta](./01-DanYMon-Enterprise/) |
| **Pass_Alea** | Generador criptográfico de contraseñas con `crypto.getRandomValues()` y regla anti-repetición adyacente | [Probar herramienta](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/05-PassAlea-SecurityTool/) | [Ver carpeta](./05-PassAlea-SecurityTool/) |
| **HappyDanYMonPets** | Proyecto personal en desarrollo: catálogo por hábitats, modo Día/Noche y matriz RBAC de 4 roles | [Explorar Demo UI](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/03-HappyDanYMonPets/demo/) | [Ver carpeta](./03-HappyDanYMonPets/) |
| **Dan&Mon Mobile App** | App nativa Android en Kotlin: Splash Screen API (Android 12+), `Edge-to-Edge` y `WindowInsetsCompat` | [Ver Preview Android](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/02-DanYMon-MobileApp/demo/) | [Ver Kotlin](./02-DanYMon-MobileApp/) |
| **Javs Peluquería API** | UI responsiva de citas + integración REST modelo para Google Calendar API v3 (Service Account OAuth 2.0) | [Probar Demo UI](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/04-JavsPeluqueria-API/public/) | [Ver API Sample](./04-JavsPeluqueria-API/) |
| **Florería Catalog** | Vitrina digital responsiva con HTML5 semántico y CSS3 nativo claro/oscuro sin frameworks | [Ver Catálogo](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/06-Floreria-Catalog/) | [Ver carpeta](./06-Floreria-Catalog/) |

---

## 🛠️ Stack Técnico Demostrado

- **Backend:** PHP 8.2+ (Modular / POO, Prepared Statements, transacciones SQL ACID con `FOR UPDATE`, procesamiento XML `.xlsx` sin librerías pesadas).
- **Bases de Datos:** MySQL 8.0 / TiDB Cloud Serverless con cifrado TLS/SSL y conmutación automática (*Auto-Failover*) a instancia local.
- **Frontend:** JavaScript Vanilla ES6+ (Fetch API, Web Crypto API, Chart.js), HTML5 Semántico, CSS3 adaptativo por perfil de pantalla (`CSSP` / `CSST` / `CSSM`).
- **Mobile:** Android Nativo con Kotlin (Android SDK 34+, Gradle Kotlin DSL `.kts`, `enableEdgeToEdge()`, `installSplashScreen()`).
- **Integraciones & Seguridad:** Google Calendar API v3, Google Identity Services (OAuth 2.0), Bcrypt, tokens CSRF, RBAC, normalización canónica antifraude y logs encadenados con SHA-256.

---

&copy; 2026 **Angel Sifuentes** — Portafolio Técnico de Desarrollo de Software.
