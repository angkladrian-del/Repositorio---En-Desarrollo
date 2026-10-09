# 🏛️ DanYMon Enterprise — Arquitectura del Sistema

## 1. Topología de Datos y Conmutación por Error (Auto-Failover)

```mermaid
graph TD
    Client["Navegador Cliente / PWA"] --> CloudHost["Contenedor Koyeb (Docker / Apache / PHP 8.2)"]
    CloudHost --> Connector["Motor Resiliente de Base de Datos (Auto-Failover)"]
    
    Connector -->|1. Intento Primario TLS/SSL| AivenCloud["Cluster Gestionado Aiven Cloud (MySQL)"]
    Connector -.->|2. Fallback por Timeout < 4s| LocalNode["Nodo MySQL Local (Desarrollo / Offline)"]
    
    CloudHost --> AuthModule["Módulo de Identidad & OAuth 2.0"]
    AuthModule --> GoogleSSO["Google Identity Services (GIS API)"]
    AuthModule --> LocalAuth["Base de Usuarios con Hash Bcrypt"]
    
    CloudHost --> Analytics["Motor Analítico & Polling JSON"]
    Analytics --> Dashboard["Dashboard Ejecutivo (Chart.js / KPIs)"]
```

## 2. Puntos Clave de Ingeniería

1. **Alta Disponibilidad sin Caídas:** El sistema detecta caídas de red o latencia excesiva hacia la nube y conmuta automáticamente a réplica local en menos de 4 segundos sin generar errores 500 al usuario.
2. **Autenticación Híbrida:** Soporte para inicio de sesión tradicional y Google Single Sign-On (GIS / OAuth 2.0) con creación automática de perfiles y roles.
3. **Optimización de Rendimiento:** Endpoints con caché transitorio en memoria/archivo para amortiguar consultas analíticas complejas en peticiones concurrentes.
4. **Motor de Archivos Ligero:** Procesador nativo de hojas de cálculo `.xlsx` sin dependencias externas pesadas, procesando miles de registros en memoria.
