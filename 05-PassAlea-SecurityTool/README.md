# 🔐 Pass_Alea — Generador Criptográfico de Contraseñas

> **🔐 [Abrir Herramienta Funcional en Vivo](https://angkladrian-del.github.io/Repositorio---En-Desarrollo/05-PassAlea-SecurityTool/)** *(También disponible localmente en [./index.html](./index.html))*

Aplicación web interactiva desarrollada con **JavaScript Vanilla ES6+**, **HTML5 Semántico** y **CSS3 Moderno** para la generación de contraseñas de alta entropía y aleatoriedad criptográfica en el navegador.

---

## 🚀 Características Principales

- **Entropía Criptográfica:** Emplea `crypto.getRandomValues()` de la Web Cryptography API en lugar de `Math.random()`, previniendo patrones pseudoaleatorios predecibles.
- **Regla de Diversidad Adyacente:** Algoritmo que prohíbe la repetición del mismo tipo de carácter o la misma letra en posiciones consecutivas (e.g. previene secuencias débiles como `aa`, `11`, `aA`).
- **Control de Longitud Dinámico:** Slider interactivo de 6 a 32 caracteres con recálculo de fortaleza en tiempo real.
- **Conjuntos de Caracteres Configurables:** Mayúsculas, minúsculas, números y símbolos especiales activables de forma independiente.
- **Indicador de Fortaleza Visual:** Medidor multicapa con feedback por código de colores.
- **Experiencia de Usuario Fluida:** Integración de Clipboard API para copia rápida con notificación toast accesible.

---

## 🛠️ Stack Tecnológico

- **JavaScript (Vanilla ES6+):** Algoritmo de barajado y selección segura con Web Crypto API.
- **CSS3:** Variables nativas (`custom properties`), diseño responsivo y Glassmorphism.
- **HTML5:** Marcado accesible con roles ARIA y diseño Mobile-First.

---

## 💻 Ejecución Local

No requiere dependencias ni gestores de paquetes. Simplemente abre `index.html` en cualquier navegador web moderno.

```bash
# Abrir directamente en el navegador
start index.html
```
