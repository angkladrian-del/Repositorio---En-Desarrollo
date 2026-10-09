# 🐾 HappyDanYMonPets — Plataforma Especializada en Mascotas & Especies Exóticas

Portal de comercio electrónico, catálogo y gestión de inventario para una división comercial enfocada en animales convencionales y especies exóticas (reptiles, aves, peces y pequeños mamíferos).

---

> ### 🔒 Aviso de Confidencialidad y Portafolio de Muestra
> **Este repositorio constituye una muestra técnica y profesional con fines de evaluación laboral.**  
> Por motivos de confidencialidad comercial y derechos de autor, el código fuente privado completo, la base de datos de producción y los módulos de administración interna permanecen en un repositorio privado. Aquí se documenta la arquitectura técnica, modelo de roles y patrones de diseño visual implementados.

---

## 🚀 Características y Arquitectura

- **Control de Acceso Basado en Roles (RBAC):**
  - **Visitante:** Navegación por catálogo con vista pública segura sin acceso a datos de contacto directo.
  - **Usuario Registrado:** Interfaz de compras con habilitación de widgets interactivos y atención de vendedores.
  - **Operador:** Gestión de stock e inventario en piso de exhibición.
  - **Super Administrador:** Reorganización drag-and-drop de vitrinas, métricas comerciales y administración global.
- **Motor de Temas Dinámicos:** Sistema de estilos adaptativo con fondos contextuales según hábitat (fondo desértico para reptiles, fondo forestal para mamíferos/aves) y modo claro/oscuro persistente.
- **Catálogo Dinámico de Especies:** Clasificación por hábitat, dieta, requerimientos de cuidado y control de existencias.

---

## 🛠️ Stack Tecnológico

- **Backend:** PHP 8+ (Gestión de sesiones, RBAC y consultas relacionales).
- **Base de Datos:** MySQL (Gestión de artículos, carruseles dinámicos y roles).
- **Frontend:** CSS3 con variables personalizadas y animaciones suaves, JavaScript Vanilla para interacciones.
