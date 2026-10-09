# 📚 DanYMon Enterprise — Plataforma ERP & E-Commerce Comercial

Sistema web integral de gestión empresarial, catálogo comercial y analítica en tiempo real diseñado para un negocio multidepartamental con tres líneas comerciales simultáneas (**Papelería**, **Juguetería** y **Heladería**).

---

> ### 🔒 Aviso de Confidencialidad y Portafolio de Muestra
> **Este repositorio constituye una muestra arquitectónica y de ingeniería de software con fines de portafolio laboral.**  
> Por acuerdos de confidencialidad (NDA), normativas de protección de datos personales y secreto comercial, **la base de datos de producción real, el módulo de directorio confidencial de clientes, los volcados de respaldo y el código fuente propietario completo permanecen en repositorios privados**.  
> En esta carpeta se exhiben la documentación de arquitectura, los patrones de diseño resiliente (Auto-Failover) y componentes modelo de analítica.

---

## 🚀 Capacidades y Módulos del Sistema

- **Arquitectura de Base de Datos Resiliente (Auto-Failover):** Conmutación inteligente entre cluster en la nube (**Aiven Cloud MySQL**) y réplica local (**XAMPP**) con timeout controlado de 4 segundos.
- **Autenticación Híbrida & Single Sign-On:** Soporte para inicio de sesión seguro tradicional con `password_hash` e integración con **Google Identity Services (OAuth 2.0 / GIS)**.
- **Dashboard Ejecutivo & Business Intelligence:** Métricas KPI dinámicas en tiempo real (valorización de existencias, margen proyectado, alertas de reabastecimiento) y gráficos interactivos con **Chart.js**.
- **Gestión Multidepartamental de Inventario:** Control de stock especializado con campos adaptativos por línea de negocio (e.g. congeladores y piezas por caja en helados, edades en juguetes, mayoreo en papelería).
- **Motor Propio de Importación/Exportación XLSX:** Lector y exportador en PHP nativo capaz de parsear archivos Excel sin librerías externas pesadas.
- **Auditoría Multinivel:** Sistema de logs transaccionales que segrega eventos administrativos (`logAdmin`) y de clientes (`logUser`) sanitizando información sensible.

---

## 🛠️ Stack Tecnológico

- **Backend:** PHP 8.2 (Modular, POO y procedural de alto rendimiento).
- **Bases de Datos:** MySQL 8.0 gestionado en Aiven Cloud + Local.
- **Contenedores & Despliegue:** Dockerfile para despliegue en Koyeb Cloud (Apache + PHP 8.2).
- **Frontend:** JavaScript Vanilla (ES6+), HTML5 Semántico, CSS3 propio con diseño responsivo.
- **APIs & Librerías:** Google OAuth 2.0 Client, Chart.js, Lucide Icons.

---

## 📁 Estructura de la Muestra

```
01-DanYMon-Enterprise/
├── README.md                      # Ficha técnica y aviso de confidencialidad
├── docs/
│   └── ARCHITECTURE.md            # Diagrama de flujo de datos y topología
└── src-samples/
    ├── auth/
    │   └── conexion_failover_sample.php  # Muestra de conexión con Failover
    └── controllers/
        └── dashboard_kpi_sample.php      # Muestra de agregación analítica de KPIs
```
