# 🐾 HappyDanYMonPets — Proyecto Personal en Desarrollo

> **🐾 [Explorar Demo UI / RBAC en Vivo](./demo/index.html)** *(Simulador frontend con datos ficticios)*

Proyecto web personal en desarrollo, parte del mismo universo técnico que **Dan&Mon**. Mientras Dan&Mon digitaliza una papelería y comercio general, HappyDanYMonPets adapta la misma base arquitectónica hacia el sector de mascotas convencionales y especies exóticas (peces, reptiles, aves, felinos, caninos).

---

> ### 🔒 Aviso de Confidencialidad y Seguridad
> **Esta carpeta exhibe únicamente una demo UI estática y documentación de arquitectura con fines de portafolio.**  
> El código fuente privado, bases de datos y archivos de configuración permanecen fuera del repositorio público.

---

## 🚀 Funcionalidades Implementadas en el Proyecto

- **Catálogo Dinámico por Hábitats y Especies:** Clasificación para Peces (río, manglar, mar), Reptiles, Aves, Felinos, Caninos y Exóticos, con fondos contextuales dinámicos y modo Día/Noche.
- **Control de Acceso Basado en Roles (RBAC):**
  - **Visitante:** Vista pública segura del catálogo sin widgets de contacto directo.
  - **Usuario Registrado:** Acceso a widgets de atención personalizada.
  - **Operador:** Gestión de stock en exhibición y consulta de inventario.
  - **Admin / SuperAdmin:** Reordenamiento de vitrina, métricas de inventario, carga masiva por lotes, control de proveedores y cuentas.
- **Panel de Inventario & Kardex:** Alta individual, ajustes de stock, alertas de existencias bajas/agotadas, bitácora diaria y respaldos de base de datos.

---

## 🛠️ Stack Tecnológico

- **Backend:** PHP 8+ (Gestión de sesiones seguras, RBAC y consultas SQL).
- **Base de Datos:** MySQL.
- **Frontend:** Vanilla JavaScript (ES6+), CSS3 con variables temáticas y modo claro/oscuro.
- **Flujo Asistido:** Desarrollo apoyado con herramientas de IA para revisión arquitectónica y optimización de código.
