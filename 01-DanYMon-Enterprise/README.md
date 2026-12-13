# 🛒 StockMaster Enterprise — Plataforma ERP, Inventario & E-Commerce Blindado (Portfolio Showcase v4.0)

[![PHP 8.3](https://img.shields.io/badge/PHP-8.3%20Hardened-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![MySQL / TiDB Cloud](https://img.shields.io/badge/DB-MySQL%208%20%7C%20TiDB%20Cloud%20TLS-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com)
[![Security](https://img.shields.io/badge/Security-OWASP%202025%20%7C%20PCI%20DSS%204.0.1-10b981?style=flat-square)]()
[![Zero CDN](https://img.shields.io/badge/Supply%20Chain-Zero%20CDN%20%7C%20CSP%20Nonces-f59e0b?style=flat-square)]()
[![Docker](https://img.shields.io/badge/Container-Docker%20Least%20Privilege-2496ED?style=flat-square&logo=docker&logoColor=white)](Dockerfile)

Plataforma web **Full-Stack Enterprise** desarrollada en **PHP 8.3 nativo**, **MySQL / TiDB Cloud Serverless** y **JavaScript Vanilla ES6+** (sin dependencias de Composer ni Node en runtime). Esta edición de portafolio es **100% marca blanca (`StockMaster Enterprise`)**, ejecutable de extremo a extremo y diseñada específicamente para evaluación técnica por reclutadores y arquitectos de software.

---

> ### 🔒 Nota de Portafolio y Simulación Segura
> Esta versión incluye el ecosistema completo **ERP + E-Commerce** en formato **marca blanca** con datos semilla sintéticos y **sin información confidencial ni credenciales productivas**.  
> El flujo de **Carrito y Checkout** ejecuta la totalidad de las validaciones de servidor (CSRF, Fetch Metadata, Anti-Carding OAT-001, precios/stock autoritativos, cupones apilables y generación de Nota Digital con PIN y QR SVG) en **Modo Simulación Demo** segura (sin cargos bancarios reales ni alteración destructiva del inventario).

---

## ✨ Destacados de Ingeniería y Ciberseguridad

### 1. E-Commerce Interactivo & Checkout Simulado Limpio
- **Carrito Slide-Over (`<dialog>` nativo):** Sincronizado en vivo desde cualquier página del catálogo (`js/carrito.js`, `css/carrito.css`) con cero manejadores inline HTML.
- **Checkout Autoritativo en Servidor (`tienda/checkout.php`, `procesos/api_carrito.php`):** Recalcula precios y existencias en el backend, consolida ítems con `ksort()` determinístico (prevención de deadlocks), aplica rate-limiting Anti-Carding (OAT-001) y valida hasta **2 cupones apilables** (`BIENVENIDA10` 10% OFF + `AHORRO15` \$15 MXN) con normalización canónica de correos Gmail (OAT-011) y piso de margen mínimo.
- **Nota Digital Imprimible con QR SVG Local (`tienda/nota.php`):** Alterna entre vista Carta y Ticket térmico 80mm, emite Folio único (`ORD-YYYYMMDD-XXXXX`), PIN de entrega de 4 dígitos, sello de autenticidad SHA-256 y código QR SVG generado localmente en PHP sin APIs externas.
- **Receptor Webhook HMAC-SHA256 Fail-Closed (`procesos/webhook_mercadopago.php`):** Arquitectura lista para pasarela real con validación criptográfica `x-signature` (ventana anti-replay de 300s), idempotencia estricta en BD y verificación Server-to-Server Anti-SSRF.

### 2. Arquitectura de Seguridad Defensiva (OWASP 2025 & PCI DSS 4.0.1)
- **Zero-CDN & CSP Enforcing con Nonces:** Todas las librerías (`lucide`, `sortable`, `chart.js`) son servidas localmente desde `js/vendor/` con integridad **SRI SHA-384**, `Content-Security-Policy` estricta sin `'unsafe-inline'` en `script-src`, **0 handlers inline** y telemetría en `procesos/reporte_csp.php`.
- **Autenticación Robusta & 2FA TOTP (RFC 6238):** Políticas de contraseñas NIST SP 800-63-4 (mínimo 12 caracteres + filtro de claves filtradas), 2FA TOTP nativo con 8 códigos de respaldo Argon2id (`auth/totp.php`, `auth/verificar_mfa.php`), Canary Token HMAC-SHA256 dual-stack (IPv4/IPv6 `/64` + User-Agent) y revalidación de privilegios en vivo contra BD.
- **Cifrado PII en Reposo (AES-256-GCM + Blind Index HKDF):** Módulo `auth/cifrado_pii.php` con lectura dual retrocompatible, migrador CLI idempotente (`procesos/migrar_pii_cifrado.php`), respaldos cifrados `.sql.enc` (`SMBK1`) y conector **WORM Object Lock S3/Cloudflare R2** firmado con AWS SigV4 (`respaldos/worm_uploader.php`) + Anti-SSRF con DNS Pinning.
- **Monitor de Integridad & Auto-Calibración Continua (CI):** Verificación criptográfica SHA-256 de archivos críticos (`procesos/auditoria_integridad_seguridad.php`), inventario PCI 6.4.3 (`seguridad/inventario_scripts_pci.json`) y pipeline automatizado (`procesos/autocalibracion_seguridad.php --ci` + GitHub Actions).

### 3. ERP, Kardex, Motor XLSX Nativo & Auto-Failover
- **Conexión Resiliente Cloud ↔ Local (`auth/conexion.php`):** Soporta TiDB Cloud / Cloud MySQL con verificación estricta de certificados CA TLS en producción (`CWE-295` fail-closed) y respaldo local automático.
- **Motor `.xlsx` en PHP Puro (`procesos/xlsx_engine.php`):** Importación y exportación nativa sin Composer, blindada contra Formula Injection (`CWE-1236`), ZIP Bombs (25 MB / 64 entradas) y XXE (`LIBXML_NONET`).
- **Docker PHP 8.3 Endurecido (`Dockerfile`):** `php.ini-production`, OPcache, `allow_url_include = Off` y principio de menor privilegio (`root:root` en código fuente y escritura restringida exclusivamente a `logs/`, `respaldos/historial/` y cachés JSON).

---

## 🚀 Arranque Rápido para Evaluadores (2 Minutos)

### Opción A: Local (XAMPP / Apache + PHP 8.1–8.3 + MySQL)
1. Copia `.env.example` como `.env` (o abre `install.php` para configurar base de datos y llaves criptográficas en 1 clic).
2. Importa `database/install.sql` en MySQL (`stockmaster_db`).
3. Abre `index.php` en tu navegador:
   - Agrega productos al carrito y prueba el checkout en `tienda/checkout.php` con los cupones **`BIENVENIDA10`** y **`AHORRO15`**.
   - Inicia sesión en `auth/acceso.php` con las credenciales demo:
     - **Administrador:** `admin@demo.com` / `Admin123!`
     - **Cliente Demo:** `usuario@demo.com` / `Admin123!`

### Opción B: Verificación Automatizada por CLI (Sin Base de Datos)
```bash
# 1. Integridad criptográfica SHA-256 (PCI DSS 4.0.1 Req. 11.6.1)
php procesos/auditoria_integridad_seguridad.php --verificar

# 2. Auditoría de Auto-Calibración Continua (CSP Strict, Zero-CDN, Runtime)
php procesos/autocalibracion_seguridad.php --ci
```

### Opción C: Contenedor Docker Hardened (PHP 8.3)
```bash
docker build -t stockmaster-enterprise:4.0 .
docker run -p 8080:8080 stockmaster-enterprise:4.0
```

---

## 📁 Estructura del Proyecto

```text
01-DanYMon-Enterprise/
├── auth/                           # Seguridad core, 2FA TOTP, AES-256-GCM PII, Failover DB, OAuth
├── tienda/                         # Checkout interactivo simulado y Nota Digital con QR SVG
│   ├── checkout.php
│   └── nota.php
├── procesos/                       # API carrito, Webhook HMAC, XLSX Engine, Integridad y CI
├── Inventario/                     # Módulos ERP: Kardex, Alta Manual, Promos, Proveedores, Config
├── MenuLateral/                    # Catálogo departamental responsivo
├── respaldos/                      # Motor de sincronización SQL cifrada (.sql.enc) + WORM S3/R2
├── seguridad/                      # Manifiesto SHA-256 e Inventario de Scripts PCI DSS 6.4.3
├── js/ & js/vendor/                # Vanilla ES6+ CSP-Strict y vendors locales con SRI SHA-384
├── database/install.sql            # Esquema de 21 tablas + catálogo y cupones demo
├── docs/ARCHITECTURE.md            # Diagramas de topología, flujos de seguridad y decisiones técnicas
├── src-samples/                    # Extractos limpios de referencia arquitectónica
├── Dockerfile                      # Imagen endurecida PHP 8.3 Apache (Least Privilege)
└── README.md                       # Esta ficha técnica
```
