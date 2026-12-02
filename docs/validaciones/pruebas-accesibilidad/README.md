# Pruebas de accesibilidad (WCAG 2.2, nivel AA)

Fecha: **02/12/2026**. Se probó una copia local del sitio (mismo código de la rama, PHP 8.3 +
MariaDB, datos de `scripts/seed.sql` más dos reservas, un mensaje de contacto y una
promoción pendiente para que las pantallas no quedaran vacías). La URL pública no era
accesible desde el entorno de prueba.

**Alcance: 49 pantallas** — 21 públicas, 9 de pasajero, 7 del CEO y 12 del administrador,
incluidas las páginas de error 403 y 404.

## Resumen

| Prueba | Herramienta | Resultado |
|---|---|---|
| Automática | axe-core 4 (reglas WCAG 2.0/2.1/2.2 A y AA + buenas prácticas) | 2 problemas: contraste (2 pantallas) y buscadores sin nombre (4 pantallas) |
| Automática | Lighthouse (celular y escritorio) | **100** en 16 pantallas, **96** en `/panel` y `/admin` (contraste) |
| Visión | Emulación de Chrome: visión borrosa, protanopia, deuteranopia, tritanopia, acromatopsia | Cumple: la información no depende del color |
| Baja visión | Ventana de 640 px (zoom 200 %) y 320 px (zoom 400 %) | Cumple: sin scroll horizontal de página; las tablas se desplazan dentro de su contenedor |
| Espaciado de texto | Estilos de WCAG 1.4.12 inyectados | Cumple: nada se recorta |
| Teclado | Recorrido con Tab de las 49 pantallas, enlace de salto, menú desplegable | Cumple, salvo el foco del buscador del encabezado |
| Formularios | Envíos vacíos e inválidos (login, registro, contacto, reserva, pago, cambio de clave) | Cumple, con observaciones |
| Movimiento | `prefers-reduced-motion: reduce` | Cumple: no hay carruseles, videos ni animaciones automáticas |
| Estructura | Título, idioma, encabezados, regiones | Cumple en las 49 pantallas |

## Problemas encontrados

### 1. Foco poco visible en el buscador del encabezado — WCAG 2.4.7 (AA) · **No cumple**

En todas las pantallas, al llegar con Tab al campo "Buscar en el sitio" no aparece el anillo de
foco: solo cambia levemente el fondo y el borde ([captura](capturas/foco-buscador.png)).

Causa: `.form-control:focus` de Bootstrap pone `outline: 0` y tiene más especificidad que
`input:focus-visible` de `estilos.css`; además `.ae-buscador .form-control:focus` anula el
`box-shadow`. Los demás campos del sitio sí muestran el foco.

Corrección sugerida (`public/assets/css/estilos.css`):

```css
.ae-buscador .form-control:focus-visible {
    outline: 2px solid #ffffff;
    outline-offset: 2px;
}
```

### 2. Contraste insuficiente en los rótulos de métricas destacadas — WCAG 1.4.3 (AA) · **No cumple**

En `/panel` (CEO) y `/admin`, el rótulo de las tarjetas con fondo rosado (por ejemplo
"Promociones pendientes") tiene contraste **4,42:1** (gris `#71717a` sobre `#fdf2f8`, texto de
12,5 px). Hace falta 4,5:1. Es el único fallo de contraste de las 49 pantallas.

Corrección sugerida:

```css
.ae-metrica-urgente .ae-metrica-rotulo {
    color: var(--ae-zinc-600); /* o cualquier gris igual o más oscuro que #52525b */
}
```

### 3. Campos de datos personales sin `autocomplete` — WCAG 1.3.5 (AA) · **No cumple**

Los campos que piden datos del propio usuario no declaran su propósito, lo que impide el
autocompletado (ayuda a personas con discapacidad motriz y cognitiva):

| Pantalla | Campos |
|---|---|
| `/registro` | nombre, email, teléfono, contraseñas |
| `/login`, `/recuperar` | email, contraseña |
| `/contacto` | nombre, email |
| `/mi-cuenta` | nombre, teléfono, contraseñas |

Corrección: `autocomplete="name"`, `"email"`, `"tel"`, `"current-password"` (login y clave
actual) y `"new-password"` (registro y clave nueva). Los campos de la tarjeta en el pago
simulado tienen `autocomplete="off"` a propósito; es aceptable porque no es un pago real.

### 4. Dos regiones de búsqueda sin nombre — buenas prácticas (axe `landmark-unique`)

En la portada, `/vuelos` y `/buscar` hay dos formularios con `role="search"` (el del
encabezado y el de la página) sin nombre que los distinga. Un lector de pantalla los anuncia
igual: "búsqueda", "búsqueda". Corrección: `aria-label="Buscar en el sitio"` en el del
encabezado y `aria-label="Buscar vuelos"` en el de la página.

## Observaciones menores (no son fallos AA)

- **Nota de campos obligatorios en lector de pantalla.** El asterisco tiene `aria-hidden`, así
  que la nota se lee "Los campos marcados con son obligatorios". Los campos igual se anuncian
  como "obligatorios" por el `required`. Sugerencia: reemplazar el `aria-hidden` por un texto
  oculto visualmente ("asterisco"), o dejar el asterisco visible para el lector.
- **Concordancia en los mensajes de error.** `Validator.php` (línea 41) genera "La contraseña
  es obligatorio." Conviene "Completá el campo Contraseña." o pasar el género.
- **Error del código de promoción.** El mensaje es claro, pero el campo `codigoPromo` no
  queda con `aria-invalid` ni vinculado al mensaje con `aria-describedby`, como sí pasa en
  los demás formularios.
- **Foco después de un error del servidor.** El foco queda al principio de la página; el
  resumen de errores se lee enseguida después del `h1`. Mejora opcional: poner el foco en el
  resumen (`tabindex="-1"`) o anteponer "Error:" al `<title>`.
- **Menú "Mi cuenta" sin JavaScript.** Con JS anda bien con teclado (Enter abre, flechas
  recorren, Esc cierra y devuelve el foco). Con JS apagado el menú no se abre, y el README
  dice que el sitio tiene que funcionar sin JS. Las opciones de cuenta se pueden alcanzar
  desde la barra lateral, pero "Cerrar sesión" solo está en ese menú.
- **Movimiento reducido.** La regla de `prefers-reduced-motion` cubre tarjetas, botones y
  enlaces; los campos de formulario y los enlaces del menú (`.nav-link`, que gana por especificidad) mantienen transiciones de color y borde de 200 ms. No es
  un problema (no hay desplazamientos ni animaciones), solo un detalle.

## Checklist (25 comprobaciones)

**Resultado: 21 cumplen · 2 no cumplen · 2 no aplican.** El fallo de `autocomplete` (1.3.5) no
tiene un ítem propio en la lista, pero también hay que corregirlo.

| # | Comprobación | Resultado | Evidencia |
|---|---|---|---|
| **Visual** | | | |
| 1 | Contraste 4,5:1 (3:1 texto grande) | ❌ No cumple | Problema 2 (solo en `/panel` y `/admin`) |
| 2 | Imágenes informativas con texto alternativo | ✅ Cumple | axe `image-alt` sin fallos en 49 pantallas |
| 3 | La información no depende solo del color | ✅ Cumple | Estados con símbolo + palabra; ver [simulaciones](#simulación-de-visión) |
| 4 | Zoom al 200 % sin pérdida de contenido | ✅ Cumple | Sin scroll horizontal de página a 640 px |
| 5 | Se adapta a 320 px | ✅ Cumple | Sin scroll de página; las tablas de datos se desplazan dentro de su contenedor (excepción de 1.4.10) |
| **Motriz** | | | |
| 6 | Se puede navegar sin mouse | ✅ Cumple | Recorrido con Tab de las 49 pantallas |
| 7 | Orden de Tab lógico | ✅ Cumple | Sigue el orden visual (arriba-abajo, columna izquierda y después derecha) |
| 8 | Foco siempre visible | ❌ No cumple | Problema 1 (buscador del encabezado) |
| 9 | Sin trampas de foco | ✅ Cumple | El Tab siempre llega al final de la página |
| 10 | Botones de tamaño adecuado | ✅ Cumple | axe `target-size` (2.5.8, mínimo 24×24 px) sin fallos |
| **Formularios** | | | |
| 11 | Todos los campos con etiqueta | ✅ Cumple | 0 campos sin `label` |
| 12 | Se identifican los obligatorios | ✅ Cumple | Asterisco + `required` (ver observación sobre la nota) |
| 13 | Los errores dicen qué corregir | ✅ Cumple | Resumen + mensaje junto al campo, `role="alert"`, `aria-invalid`, `aria-describedby` |
| 14 | Mensajes de confirmación accesibles | ✅ Cumple | `role="status"` (por ejemplo, al enviar el contacto) |
| 15 | Campos completables con teclado | ✅ Cumple | Incluye radios, selects, checkbox y fechas |
| **Auditiva y cognitiva** | | | |
| 16 | Videos con subtítulos | ➖ No aplica | El sitio no tiene videos |
| 17 | Audios con alternativa textual | ➖ No aplica | El sitio no tiene audio |
| 18 | Lenguaje claro | ✅ Cumple | Revisión manual (ver observación de concordancia) |
| 19 | Navegación consistente | ✅ Cumple | Mismo encabezado, menú, migas de pan y pie; `aria-current="page"` |
| 20 | Se pueden pausar las animaciones largas | ✅ Cumple | No hay animaciones largas ni automáticas; se respeta `prefers-reduced-motion` |
| **Estructura** | | | |
| 21 | Encabezados con jerarquía lógica | ✅ Cumple | Un `h1` por pantalla, sin saltos de nivel |
| 22 | Título descriptivo en cada página | ✅ Cumple | Por ejemplo "Reserva ABC123 — AeroEB" |
| 23 | Idioma definido | ✅ Cumple | `lang="es-AR"` |
| 24 | Botones y enlaces con nombre accesible | ✅ Cumple | axe `button-name` / `link-name` sin fallos |
| 25 | Compatible con lectores de pantalla | ✅ Cumple* | Árbol de accesibilidad revisado; *falta la prueba con NVDA real |

## Simulación de visión

Normal, visión borrosa, protanopia, deuteranopia, tritanopia y acromatopsia:

- Portada: [capturas/grilla-home.png](capturas/grilla-home.png)
- Resultados de vuelos: [capturas/grilla-vuelos.png](capturas/grilla-vuelos.png)
- Mis reservas: [capturas/grilla-reservas.png](capturas/grilla-reservas.png)

Los estados "✓ Confirmada" y "◷ Pendiente de pago" y la disponibilidad ("Sin asientos" /
"150 asientos") se distinguen en todas las simulaciones porque llevan texto y símbolo. Con
deuteranopia y acromatopsia los botones rosados se ven gris/oliva, pero siguen leyéndose
por su texto.

## Lo que queda por hacer a mano

Estas pruebas no se pueden automatizar del todo y hay que hacerlas en una computadora:

1. **NVDA** (Windows): recorrer el registro, una reserva completa y el pago; comprobar que se
   lean los errores y la confirmación.
2. **WAVE**: pasar la extensión sobre la URL pública. Debería coincidir con lo de axe.
3. **TAW** sobre la URL pública (ver [`../taw/`](../taw/)).
4. Repetir axe/Lighthouse después de corregir los problemas 1 a 4.

Reportes de Lighthouse: [portada](lighthouse-portada-mobile.html) y
[administración](lighthouse-admin-mobile.html) (celular).
