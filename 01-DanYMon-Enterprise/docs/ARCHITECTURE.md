# 🏛️ Dan&Mon Enterprise — Arquitectura del Sistema

## 1. Topología de Datos, Seguridad y Conmutación por Error (Auto-Failover)

```mermaid
graph TD
    Client["Navegador / Móvil CSSM"] --> App["Servidor Web Apache / PHP 8.2+"]
    App --> Security["Guardia RBAC + CSRF + Sanitización"]
    Security --> Connector["Motor Resiliente DB (Auto-Failover)"]

    Connector -->|1. Intento Primario TLS/SSL| CloudDB["TiDB Cloud Serverless (MySQL)"]
    Connector -.->|2. Fallback por Timeout < 4s| LocalNode["Nodo MySQL Local (XAMPP / Offline)"]

    App --> AuthModule["Autenticación Híbrida"]
    AuthModule --> GoogleSSO["Google Identity Services (OAuth 2.0)"]
    AuthModule --> LocalAuth["Sesiones Seguras + Hash Bcrypt"]

    App --> Commerce["Módulo E-Commerce & Kardex ACID"]
    Commerce --> Notes["Notas de Venta (PIN + QR) & Cron"]

    App --> Audit["DanymonLogger"]
    Audit --> HashChain["Logs Diarios Encadenados SHA-256 (.chain)"]
```

## 2. Puntos Clave de Ingeniería

1. **Alta Disponibilidad (Auto-Failover):** Prioriza la base gestionada en TiDB Cloud con TLS/SSL y timeout controlado; si hay corte de red o latencia excesiva, conmuta de forma transparente a réplica local sin arrojar errores HTTP 500.
2. **Integridad Transaccional (Anti-Race Conditions):** Las salidas de inventario, compras y devoluciones por cancelación operan dentro de transacciones SQL con bloqueo pesimista `SELECT ... FOR UPDATE`, impidiendo sobreventa concurrente.
3. **Zero-FOUC Responsive Architecture:** El cargador modular distribuye hojas de estilo independientes por viewport mediante directivas W3C `media` (`CSSP` escritorio, `CSST` tablet, `CSSM` móvil con barra inferior y Admin Launcher táctil).
4. **Auditoría Inmutable:** El sistema de logs segrega eventos de usuario y administrador, oculta campos sensibles (`[PROTEGIDO]`), previene inyecciones CRLF y encadena cada línea con SHA-256 sobre el hash previo.
5. **Motor `.xlsx` Nativo:** Procesamiento e importación/exportación de hojas de cálculo OpenXML directamente en PHP sin librerías pesadas.
