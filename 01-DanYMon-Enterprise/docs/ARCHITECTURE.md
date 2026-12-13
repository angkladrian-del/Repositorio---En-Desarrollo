# 🏛️ StockMaster Enterprise — Arquitectura del Sistema (v4.0)

## 1. Topología General, Seguridad Perimetral y Auto-Failover

```mermaid
flowchart TD
    Client["Navegador Cliente (Zero-CDN + CSP Nonce + SRI SHA-384)"] --> Edge["Proxy Perimetral TLS 1.3 / Cloudflare CIDR"]
    Edge --> App["Contenedor Docker PHP 8.3 + Apache (Least Privilege)"]

    App --> SecLayer["Capa Defensiva (CSRF + Fetch Metadata + Canary Dual-Stack + Rate Limit)"]
    SecLayer --> Auth["Identidad: NIST 800-63-4 + 2FA TOTP RFC 6238 + Google OAuth"]
    SecLayer --> CartApi["E-Commerce API: Precios Autoritativos + Cupones + Nota QR SVG"]
    SecLayer --> Webhook["Webhook Pagos: HMAC-SHA256 Fail-Closed + Idempotencia + Anti-SSRF"]
    SecLayer --> ERP["Módulos ERP: Dashboard KPIs, Kardex, XLSX Nativo Blindado"]

    App --> Connector["Motor Resiliente de Datos (TLS CA Verify Fail-Closed)"]
    Connector -->|Primario TLS| CloudDB["TiDB Cloud / Cloud MySQL Serverless"]
    Connector -.->|Fallback Local| LocalDB["MySQL 8 Local / On-Premise"]

    App --> PII["Cifrado PII AES-256-GCM + Blind Index HKDF"]
    App --> Worm["Respaldos .sql.enc (SMBK1) -> S3 / R2 WORM Object Lock (SigV4)"]
```

## 2. Flujo Seguro de Checkout Simulado y Verificación de Pedidos

```mermaid
sequenceDiagram
    participant U as Usuario / Evaluador
    participant UI as tienda/checkout.php (CSP Strict)
    participant API as procesos/api_carrito.php
    participant DB as MySQL / Catálogo Autoritativo
    participant NOTA as tienda/nota.php

    U->>UI: Agrega productos y abre Checkout
    UI->>API: POST validar_stock (CSRF + Sec-Fetch-Site)
    API->>DB: Consulta precios y stock reales (ksort)
    API-->>UI: Totales verificados por servidor
    U->>UI: Aplica cupones (BIENVENIDA10 / AHORRO15)
    UI->>API: POST validar_cupon (Rate Limit OAT-011)
    API-->>UI: Descuentos respetando piso de margen
    U->>UI: Clic en "Confirmar Pedido y Generar Nota"
    UI->>API: POST procesar_compra (Anti-Carding OAT-001)
    API->>API: Genera Folio ORD-..., PIN 4 dígitos y Hash SHA-256 (Demo)
    API-->>UI: redirect_url -> nota.php?folio=...&t=...
    UI->>NOTA: Renderiza comprobante imprimible + QR SVG local
```

## 3. Decisiones Clave de Ingeniería y Seguridad

1. **Zero-CDN & PCI DSS 4.0.1 (Req. 6.4.3 & 11.6.1):** Todas las dependencias JavaScript residen localmente bajo `js/vendor/` verificadas con Subresource Integrity (`SHA-384`), respaldadas por un manifiesto criptográfico `seguridad/manifiesto_integridad_sha256.json` y un inventario formal `seguridad/inventario_scripts_pci.json`.
2. **Defensa en Profundidad contra SSRF y Webhooks Falsos:** Tanto el receptor `procesos/webhook_mercadopago.php` como el replicador WORM `respaldos/worm_uploader.php` operan en modo **Fail-Closed**, validan firmas HMAC/SigV4 en tiempo constante (`hash_equals`) y bloquean rangos IPv4/IPv6 privados, link-local y DNS Rebinding mediante DNS Pinning (`CURLOPT_RESOLVE`).
3. **Privacidad en Reposo (LFPDPPP / AES-256-GCM):** El módulo `auth/cifrado_pii.php` cifra PII con vectores de inicialización de 96 bits, autenticación AEAD con AAD contextual por registro e índices ciegos derivados con HKDF-SHA256 para búsquedas sin exponer texto plano.
4. **Inmutabilidad ante Ransomware (WORM):** `respaldos/sync_engine.php` cifra volcados SQL como `.sql.enc` (`SMBK1`) y los replica vía `PUT` exclusivamente (sin permisos `DELETE`) hacia buckets S3/R2 con `Object Lock`.
5. **Auto-Calibración Continua:** `procesos/autocalibracion_seguridad.php --ci` y `.github/workflows/autocalibracion-seguridad.yml` validan automáticamente sintaxis PHP, ausencia de scripts sin nonce o handlers inline y coincidencia SHA-256 en cada auditoría.
