# 💼 Portafolio de Proyectos & Muestras de Código

Bienvenido a mi repositorio de portafolio profesional de desarrollo de software. Aquí presento una selección curada de proyectos que demuestran mi experiencia en desarrollo **Full-Stack (PHP / JavaScript)**, **Desarrollo Móvil Nativo (Android / Kotlin)**, **Arquitectura de Bases de Datos Resilientes** e **Integración de APIs Cloud**.

---

> ### 🔒 Declaración de Propiedad Intelectual y Muestra Profesional
> **Este repositorio es una recopilación de muestras y arquitectura técnica con fines de evaluación laboral.**  
> Por respeto a acuerdos de confidencialidad (NDA), secretos comerciales y regulaciones de privacidad y protección de datos personales (LFPDPPP / GDPR), **las aplicaciones comerciales completas de producción, bases de datos reales, llaves de API y credenciales de acceso se mantienen estrictamente en repositorios privados**.  
> Los proyectos incluidos en este catálogo presentan componentes modelo, herramientas funcionales independientes y especificaciones arquitectónicas representativas autorizadas.

---

## 🛠️ Stack Tecnológico Principal

| Área | Tecnologías y Herramientas |
|---|---|
| **Backend** | PHP 8.3 (POO, Arquitectura Modular, REST APIs JSON, Criptografía nativa OpenSSL/Argon2id/HMAC) |
| **Mobile** | Android Nativo con Kotlin (Android SDK API 34+, Edge-to-Edge, Splash Screen API, Gradle KTS) |
| **Bases de Datos** | MySQL 8.0 / TiDB Cloud Serverless (TLS CA Verify Fail-Closed, replicación local, failover automático) |
| **Frontend** | JavaScript (Vanilla ES6+, Web Crypto API, Fetch API, `<dialog>` nativo, Zero-CDN SRI SHA-384), HTML5 Semántico, CSS3 Puro |
| **Cloud & Seguridad** | Docker (PHP 8.3 Least Privilege), OWASP 2025, PCI DSS 4.0.1, CSP Strict con Nonces, 2FA TOTP, AES-256-GCM, WORM S3/R2, Google OAuth 2.0 & Calendar API v3 |
| **Metodologías** | Control de versiones (Git), CI/CD GitHub Actions (Auto-Calibración Continua), pruebas automatizadas de seguridad |

---

## 📂 Índice de Proyectos Destacados

```
Repositorio/
├── 01-DanYMon-Enterprise/       # ERP & E-Commerce Marca Blanca (PHP 8.3, TiDB Cloud TLS, 2FA, AES-256-GCM, Checkout Simulado)
├── 02-DanYMon-MobileApp/        # Aplicación Móvil Nativa Android en Kotlin
├── 03-HappyDanYMonPets/         # Plataforma Especializada con Roles (RBAC) y Temas Dinámicos
├── 04-JavsPeluqueria-API/       # REST API e Integración con Google Calendar API v3
├── 05-PassAlea-SecurityTool/    # Herramienta Criptográfica Funcional (Web Crypto API)
├── 06-Floreria-Catalog/         # Catálogo Digital Responsivo en CSS3 Puro
└── POSTULACION_EMPLEO/          # Textos ejecutivos listos para postulación laboral y CV
```

---

### 1. [StockMaster Enterprise — ERP & E-Commerce Blindado](./01-DanYMon-Enterprise/)
* **Tipo:** Plataforma Full-Stack ERP, Control de Inventario y E-Commerce Interactivo (Marca Blanca ejecutable en modo simulación demo).
* **Stack:** PHP 8.3, MySQL 8 / TiDB Cloud TLS, Docker (Least Privilege), Vanilla ES6+ Zero-CDN, Chart.js local (SRI SHA-384), Google OAuth 2.0.
* **Aspecto Técnico Destacado:** Implementa **22 controles de ciberseguridad enterprise** (CSP Enforcing con nonces y 0 handlers inline, 2FA TOTP RFC 6238, cifrado PII AES-256-GCM + Blind Index HKDF, respaldos WORM Object Lock AWS SigV4, Anti-SSRF con DNS Pinning, Webhook HMAC-SHA256 Fail-Closed, motor `.xlsx` nativo anti-CWE-1236 y Checkout interactivo simulado con cupones apilables y Nota Digital con QR SVG local).

### 2. [DanYMon Mobile App](./02-DanYMon-MobileApp/)
* **Tipo:** Aplicación Móvil Nativa para Android.
* **Stack:** Kotlin 2.x, Android SDK 34, Gradle Kotlin DSL (`.kts`).
* **Aspecto Técnico Destacado:** Interfaz moderna de borde a borde (*Edge-to-Edge*) con manejo reactivo de `WindowInsetsCompat` y arranque optimizado con la API oficial de *Splash Screen* de Google.

### 3. [Javs Peluquería & Google Calendar API](./04-JavsPeluqueria-API/)
* **Tipo:** API REST y Sistema Automatizado de Reservaciones.
* **Stack:** PHP 8+, Google API Client SDK, Google Calendar API v3, Service Account OAuth 2.0, JavaScript.
* **Aspecto Técnico Destacado:** Sincronización bidireccional de citas en Google Calendar en formato RFC 3339 con detección automática de colisiones de horarios.

### 4. [Pass_Alea — Security Tool](./05-PassAlea-SecurityTool/) *(Proyecto 100% Funcional)*
* **Tipo:** Generador Criptográfico de Contraseñas de Alta Entropía.
* **Stack:** JavaScript Vanilla ES6+, Web Cryptography API (`crypto.getRandomValues`), CSS3 Moderno.
* **Aspecto Técnico Destacado:** Algoritmo que prohíbe repeticiones de tipos de carácter contiguos y selector dinámico de fortaleza sin dependencias externas.

### 5. [HappyDanYMonPets](./03-HappyDanYMonPets/)
* **Tipo:** Plataforma de Comercio Especializado en Mascotas y Especies Exóticas.
* **Stack:** PHP 8, MySQL, CSS3 Variables, JavaScript.
* **Aspecto Técnico Destacado:** Matriz de control de acceso basada en roles (**RBAC**: Visitante, Cliente, Operador, SuperAdmin) y fondos temáticos adaptativos por hábitat natural.

### 6. [Florería Enterprise](./06-Floreria-Catalog/)
* **Tipo:** Catálogo Comercial y Vitrina Digital.
* **Stack:** HTML5 Semántico, CSS3 con Grid/Flexbox puro.
* **Aspecto Técnico Destacado:** Arquitectura visual sin frameworks pesados, optimizada para carga veloz y experiencia mobile-first.

---

## 📄 Recursos para Postulaciones y Empleo

En la carpeta [`POSTULACION_EMPLEO/`](./POSTULACION_EMPLEO/) se encuentran:
1. **`RESUMEN_PROYECTO_API_IA.md`:** Redacción ejecutiva lista para copiar y pegar respondiendo a la pregunta de integraciones con API/IA o apps móviles.
2. **`GUIA_POSTULACION_Y_CV.md`:** Instrucciones paso a paso para publicar este portafolio en GitHub y recomendaciones para el CV.

---

&copy; 2026 — Portafolio Profesional de Desarrollo de Software.
