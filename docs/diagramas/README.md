# Diagramas

Diagramas del informe en Mermaid. GitHub los dibuja directamente al abrir cada archivo,
y la imagen de cada uno, para pegar en el informe, está en [`png/`](png/).

| Archivo | Contenido | Informe |
|---|---|---|
| [`arbol-funcional.md`](arbol-funcional.md) | Mapa del sitio: árbol de contenido funcional | Punto 5.a |
| [`flujos.md`](flujos.md) | Diagramas de flujo de registro, reserva y pago, cancelación y contacto, con la base de datos | Punto 5.c |
| [`navegacion.md`](navegacion.md) | Elementos de navegación clasificados en textuales y contextuales | Punto 6 |
| [`planificacion.md`](planificacion.md) | Diagrama de Gantt del proyecto | Punto 8 |
| [`modelo-datos.md`](modelo-datos.md) | Modelo de datos lógico y físico, leído de `scripts/schema.sql` | Punto 11 |

Los wireframes de cada página (punto 5.b) están en
[`docs/bocetos/01-wireframes/`](../bocetos/01-wireframes/).

Para editar un diagrama se cambia el bloque `mermaid` del archivo; para regenerar la
imagen se puede pegar el código en <https://mermaid.live> y exportarla como PNG.
