# 📱 DanYMon Mobile App — Aplicación Móvil Nativa (Android / Kotlin)

> **📱 [Abrir Simulador Interactivo Android / Kotlin](./demo/index.html)** *(Preview Edge-to-Edge & Splash Screen)*

Aplicación móvil complementaria desarrollada en **Kotlin** para Android, diseñada para la consulta ágil de catálogo, inventario en piso de venta y seguimiento de pedidos comerciales.

---

> ### 🔒 Aviso de Confidencialidad y Portafolio de Muestra
> **Este repositorio constituye una muestra técnica y profesional con fines de evaluación laboral.**  
> Por derechos de propiedad intelectual, acuerdos de confidencialidad y protección de marcas, el código fuente comercial completo, llaves de firma de producción (`.keystore`), modelos de negocio y APIs privadas se mantienen en entornos privados. Se presenta aquí la arquitectura base, configuración de Gradle y un controlador representativo en Kotlin.

---

## 🛠️ Stack Tecnológico

- **Lenguaje:** Kotlin 2.x
- **Plataforma:** Android SDK (API 34+ / Android 14)
- **Patrón de Arquitectura:** MVVM (Model-View-ViewModel) con ViewBinding.
- **Herramientas de Construcción:** Gradle con Kotlin DSL (`build.gradle.kts`, `settings.gradle.kts`).
- **Librerías Clave:**
  - `androidx.core:core-splashscreen`: Splash Screen API nativo de Android 12+.
  - `androidx.activity:activity-ktx`: Soporte Edge-to-Edge nativo.
  - `androidx.appcompat`: Retrocompatibilidad para dispositivos heredados.

---

## 💡 Aspectos Técnicos Destacados

1. **Diseño Edge-to-Edge Inmersivo:** Utiliza las APIs modernas de Android para renderizado de borde a borde (`enableEdgeToEdge()`), aprovechando el 100% de la superficie de pantalla.
2. **Gestión Reactiva de Insets:** Control dinámico de `WindowInsetsCompat` para adaptar paddings en tiempo real sin solaparse con cámaras punch-hole, barras de estado o barras gestuales del sistema.
3. **Inicio Rápido y Splash Screen:** Transición sin parpadeos desde el arranque en frío mediante la API oficial `installSplashScreen()`.
