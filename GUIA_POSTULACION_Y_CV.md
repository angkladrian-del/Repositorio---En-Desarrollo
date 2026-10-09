# 🚀 Guía Rápida: Publicación en GitHub y Consejos para tu CV

---

## 1. Cómo subir esta carpeta a GitHub en 3 pasos

Para obtener tu **enlace al repositorio** que te pide la vacante:

### Paso 1: Crea un repositorio nuevo en GitHub
1. Entra a [github.com/new](https://github.com/new) con tu cuenta.
2. Nómbralo: `portfolio-proyectos` o `dev-showcase`.
3. Selecciona **Public** (Público).
4. **NO** marques "Add a README file" (ya creamos un README maestro completo).
5. Haz clic en **Create repository**.

### Paso 2: Ejecuta estos comandos en tu terminal
Abre PowerShell o Git Bash en la carpeta `Repositorio` (`d:\xampp\htdocs\WorkSpaces\Repositorio`):

```bash
cd "d:\xampp\htdocs\WorkSpaces\Repositorio"

# Inicializar git
git init

# Añadir todos los archivos de muestra
git add .

# Hacer commit inicial
git commit -m "feat: portfolio showcase de arquitectura, aplicaciones web/móvil e integraciones API"

# Asignar rama principal
git branch -M main

# Vincular con tu repositorio de GitHub (reemplaza TU_USUARIO y TU_REPO)
git remote add origin https://github.com/TU_USUARIO/portfolio-proyectos.git

# Subir a GitHub
git push -u origin main
```

### Paso 3: Copia tu enlace para la vacante
Tu enlace quedará listo como:
`https://github.com/TU_USUARIO/portfolio-proyectos`

---

## 2. Recomendaciones Clave para tu CV Actualizado

La vacante solicita **CV actualizado**. Asegúrate de que incluya:

1. **Encabezado con Enlaces Directos:**
   - Nombre completo.
   - Teléfono / WhatsApp.
   - Correo electrónico profesional.
   - Perfil de LinkedIn.
   - Enlace directo a tu GitHub (`https://github.com/TU_USUARIO`).

2. **Sección de Habilidades Técnicas (Skills):**
   - **Lenguajes:** PHP 8+, JavaScript (ES6+), Kotlin, SQL, HTML5, CSS3.
   - **Bases de Datos:** MySQL (Aiven Cloud, XAMPP, Replicación, Failover).
   - **Frameworks & Librerías:** Android SDK, Google API Client, Chart.js, Lucide Icons.
   - **Cloud, APIs & Herramientas:** Google Calendar API, Google Identity Services (OAuth 2.0 / GIS), REST APIs, Git, Docker, Composer, Gradle.

3. **Sección de Proyectos Relevantes (Formato de Alto Impacto):**
   - **DanYMon Enterprise:** Plataforma ERP/E-commerce con arquitectura de base de datos resiliente (Auto-Failover Nube/Local) y autenticación Google OAuth 2.0.
   - **Sistema de Citas & Google Calendar API (Javs Peluquería):** Microservicio REST para automatización de citas con autenticación OAuth2 Service Account y manejo de zonas horarias RFC 3339.
   - **DanYMon Mobile App:** Aplicación nativa en Kotlin para Android con Splash Screen API oficial y diseño Edge-to-Edge.
   - **Pass_Alea:** Herramienta criptográfica de contraseñas de alta entropía con Web Cryptography API.

4. **Por qué este enfoque protege tu código:**
   - En lugar de regalar el código de negocio completo o las bases de datos de clientes, tu portafolio demuestra **madurez profesional**: exhibe arquitectura, diagramas de flujo, componentes modelo y avisa con elegancia que el código comercial de producción está protegido por confidencialidad. Los reclutadores y líderes técnicos valoran enormemente a los desarrolladores que respetan la propiedad intelectual y la privacidad de datos.
