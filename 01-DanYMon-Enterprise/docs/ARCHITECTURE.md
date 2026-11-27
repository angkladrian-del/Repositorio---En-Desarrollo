# 🏛️ Dan&Mon — Arquitectura y Alcance Técnico Documentado

> **Nota de transparencia:** Este documento describe la arquitectura del sistema PHP/MySQL privado y qué parte de ella está representada como **muestra sanitizada** (`src-samples/`) o como **simulación frontend** (`demo/`).

## 1. Topología del Sistema Privado

```mermaid
graph TD
    Client["Navegador / Móvil CSSM"] --> App["Servidor Web Apache / PHP 8.2+"]
    App --> Security["Control de Roles (RBAC) + CSRF + Sanitización"]
    Security --> Connector["Conector DB con Fallback"]

    Connector -->|1. Intento Primario TLS| CloudDB["Base Gestionada en la Nube (TiDB / MySQL)"]
    Connector -.->|2. Fallback por Timeout < 4s| LocalNode["Nodo MySQL Local (XAMPP / Offline)"]

    App --> AuthModule["Autenticación"]
    AuthModule --> GoogleSSO["Google Identity Services (OAuth 2.0)"]
    AuthModule --> LocalAuth["Sesiones PHP + Bcrypt"]

    App --> Commerce["Módulo Ventas & Kardex"]
    Commerce --> Notes["Notas de Venta (PIN + QR) & Recordatorios"]

    App --> Audit["Logger"]
    Audit --> HashChain["Logs Diarios Encadenados SHA-256 (.chain)"]
```

## 2. Qué está verificado en este repositorio público vs. qué permanece en el proyecto privado

| Componente | Estado en este repositorio público |
|---|---|
| **Conector Nube/Local** | Patrón de código sanitizado en [`conexion_failover_sample.php`](../src-samples/auth/conexion_failover_sample.php) + simulación visual en Paso 7 de la demo. |
| **Transacciones `FOR UPDATE`** | Patrón de código sanitizado en [`ventas_transaccion_sample.php`](../src-samples/controllers/ventas_transaccion_sample.php) + simulación en memoria JS en Paso 3. |
| **Sanitización de logs & SHA-256** | Código ejecutable y probado automáticamente en [`logger_hashchain_sample.php`](../src-samples/security/logger_hashchain_sample.php) y [`tests/test_php_samples.php`](../../tests/test_php_samples.php). |
| **Cargador CSS por viewport** | Función ejecutable y probada automáticamente en [`cargador_css_sample.php`](../src-samples/ui/cargador_css_sample.php) y [`tests/test_php_samples.php`](../../tests/test_php_samples.php). |
| **BD real, `.env`, OAuth y pasarelas reales** | Excluidos por confidencialidad y seguridad; probados localmente en el entorno privado del autor. |
