# 💼 Portafolio de Proyectos, Tour Interactivo & Muestras de Arquitectura

> ### 🌐 Sitio Web Interactivo (GitHub Pages)
> **Explora las demos en vivo directamente en tu navegador (sin instalar PHP ni bases de datos):**  
> 👉 **[Abrir Portafolio Interactivo](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/)**  
> 👉 **[Iniciar Tour HTML Interactivo de Dan&Mon (6 pasos)](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/01-DanYMon-Enterprise/demo/)**

Bienvenido a mi repositorio de portafolio profesional. Aquí presento una selección curada de proyectos y prototipos funcionales que demuestran experiencia en desarrollo **Full-Stack (PHP 8+, MySQL, Vanilla JS, CSS3)**, **Desarrollo Móvil Nativo (Android / Kotlin)**, **Integración de APIs Cloud** y **Seguridad Web Defensiva (OWASP)**.

---

> ### 🔒 Declaración de Propiedad Intelectual y Ciberseguridad
> **Este repositorio exhibe exclusivamente demos frontend con datos sintéticos, documentación de arquitectura y muestras sanitizadas con fines de evaluación laboral.**  
> Por motivos de ciberseguridad, confidencialidad y protección de propiedad intelectual, **el código fuente completo de producción, bases de datos reales, variables `.env`, llaves de API y credenciales permanecen estrictamente en repositorios privados**.

---

## 🛠️ Stack Tecnológico Principal

| Área | Tecnologías y Herramientas |
|---|---|
| **Backend** | PHP 8.2+ (Modular / POO, REST APIs JSON, Transacciones SQL con `FOR UPDATE`, Motor `.xlsx` nativo XML) |
| **Bases de Datos** | MySQL 8.0 / TiDB Cloud Serverless (Cifrado TLS/SSL + Auto-Failover a nodo local XAMPP) |
| **Frontend** | JavaScript Vanilla ES6+ (Fetch API, Web Crypto API, Chart.js), HTML5 Semántico, CSS3 Adaptativo (`CSSP` / `CSST` / `CSSM`) |
| **Mobile** | Android Nativo con Kotlin (Android SDK API 34+, Edge-to-Edge, Splash Screen API, Gradle KTS) |
| **Cloud & APIs** | Google Calendar API v3 (Service Account OAuth 2.0), Google Identity Services (OAuth 2.0 / GIS), Docker |
| **Seguridad** | Prepared Statements, Bcrypt (`PASSWORD_DEFAULT`), CSRF Tokens, RBAC, Logs con Hash-Chaining SHA-256 |

---

## 📂 Índice de Proyectos y Demos

```
Repositorio/
├── index.html                   # Hub web principal para GitHub Pages
├── 01-DanYMon-Enterprise/       # Tour HTML Interactivo (6 pasos) + Arquitectura + Muestras PHP sanitizadas
├── 02-DanYMon-MobileApp/        # Simulador Android UI + Muestra Kotlin (Edge-to-Edge / Splash Screen)
├── 03-HappyDanYMonPets/         # Proyecto personal en desarrollo (Demo UI por hábitats y RBAC)
├── 04-JavsPeluqueria-API/       # Demo UI de citas + Muestra REST Google Calendar API v3
├── 05-PassAlea-SecurityTool/    # Generador criptográfico funcional (Web Crypto API)
└── 06-Floreria-Catalog/         # Catálogo digital responsivo en HTML5 / CSS3 nativo
```

---

### 1. [Dan&Mon Enterprise](./01-DanYMon-Enterprise/) · [🚀 Abrir Tour HTML](./01-DanYMon-Enterprise/demo/index.html)
* **Tipo:** Plataforma ERP, E-Commerce Multidepartamental y Analítica Comercial.
* **Stack:** PHP 8.2+, MySQL / TiDB Cloud Serverless, Vanilla JS ES6+, Chart.js, Docker.
* **Aspectos Destacados:**
  * **Tour HTML Interactivo:** Selector de rol en vivo (`Visitante` / `Cliente` / `Admin`), vista Escritorio vs. Móvil con **Admin Launcher táctil**, Checkout con **PIN + QR**, Dashboard Chart.js, Kardex, simulador Auto-Failover y visor de logs SHA-256.
  * **Arquitectura Resiliente:** Conmutación automática entre TiDB Cloud (TLS) y nodo MySQL local en menos de 4 segundos.
  * **Seguridad Defensiva:** RBAC, tokens CSRF, normalización canónica de correos contra abuso de cupones y bitácora diaria con **Hash-Chaining SHA-256**.

### 2. [HappyDanYMonPets](./03-HappyDanYMonPets/) *(Proyecto Personal en Desarrollo)* · [🐾 Demo UI](./03-HappyDanYMonPets/demo/index.html)
* **Tipo:** Plataforma web enfocada en mascotas convencionales y especies exóticas (del mismo universo técnico que Dan&Mon).
* **Stack:** PHP 8+, MySQL, CSS3 Variables temáticas, Vanilla JS.
* **Aspectos Destacados:** Catálogo por hábitats (selva, acuático, desértico) con modo Día/Noche y matriz RBAC de 4 roles (`Visitante`, `Usuario`, `Operador`, `Admin`).

### 3. [Dan&Mon Mobile App](./02-DanYMon-MobileApp/) · [📱 Preview Android](./02-DanYMon-MobileApp/demo/index.html)
* **Tipo:** Aplicación Móvil Nativa para Android.
* **Stack:** Kotlin, Android SDK 34+, Gradle Kotlin DSL (`.kts`).
* **Aspectos Destacados:** Arranque con **Splash Screen API** de Android 12+ y renderizado inmersivo **Edge-to-Edge** con adaptación reactiva mediante `WindowInsetsCompat`.

### 4. [Pass_Alea — Security Tool](./05-PassAlea-SecurityTool/) *(100% Funcional)* · [🔐 Abrir Herramienta](./05-PassAlea-SecurityTool/index.html)
* **Tipo:** Generador Criptográfico de Contraseñas de Alta Entropía.
* **Stack:** Vanilla JS ES6+, Web Cryptography API (`crypto.getRandomValues`), CSS3 Moderno.

### 5. [Javs Peluquería & Google Calendar API](./04-JavsPeluqueria-API/) · [💈 Probar Demo UI](./04-JavsPeluqueria-API/public/index.html)
* **Tipo:** Sistema de Reservaciones y Muestra REST API.
* **Stack:** PHP 8+, Google Calendar API v3 (OAuth2 Service Account), Vanilla JS, CSS3.

### 6. [Florería — Catálogo UI](./06-Floreria-Catalog/) · [🌸 Ver Catálogo](./06-Floreria-Catalog/index.html)
* **Tipo:** Vitrina Digital Responsiva.
* **Stack:** HTML5 Semántico, CSS3 Puro con Modo Claro/Oscuro.

---

&copy; 2026 — Portafolio Profesional de Desarrollo de Software.
