# AeroEB

Sitio web donde varias aerolíneas publican sus vuelos y los pasajeros pueden buscarlos,
compararlos y reservarlos desde un solo lugar. Cada aerolínea administra su propia oferta
(vuelos y promociones), y la administración de la plataforma aprueba las promociones antes
de que se publiquen.

**Sitio en línea: <https://aeroeb.alwaysdata.net>**

PHP sin frameworks con un MVC propio, MySQL/MariaDB, Bootstrap 5 y tres roles: pasajero,
aerolínea y administración.

![Portada de AeroEB, con el buscador de vuelos por origen, destino, fechas y pasajeros](docs/capturas/readme/portada.png)

Es un proyecto académico: el Trabajo Práctico Integrador de Entornos Gráficos (UTN FRRo,
2026). Las aerolíneas y los vuelos son ficticios y el pago es simulado, así que no hay que
cargar datos de tarjetas reales.

**Para probarlo:** en el [sitio en línea](https://aeroeb.alwaysdata.net) se pueden buscar
vuelos sin tener cuenta, y para reservar hay que registrarse con un correo. Los paneles de
aerolínea y de administración se pueden recorrer [levantándolo en local](#cómo-correrlo-en-local).

## Capturas

Son del sitio corriendo en local con los datos de prueba.

| Detalle del vuelo | Reserva con la promoción aplicada |
| --- | --- |
| ![Detalle de un vuelo de Rosario a Bariloche, con precio, asientos disponibles y promoción vigente](docs/capturas/readme/detalle-vuelo.png) | ![Paso 2 de la reserva: cantidad de asientos, promoción elegida y total estimado](docs/capturas/readme/reservar.png) |

| Panel de la aerolínea | Panel de administración |
| --- | --- |
| ![Panel de la aerolínea con ocupación promedio, ventas del mes y próximos vuelos](docs/capturas/readme/panel-aerolinea.png) | ![Panel de administración con los pendientes de atender y el estado de la plataforma](docs/capturas/readme/panel-administracion.png) |

## Índice

- [Stack](#stack)
- [Roles y funcionalidades](#roles-y-funcionalidades)
- [Decisiones técnicas](#decisiones-técnicas)
- [Cómo correrlo en local](#cómo-correrlo-en-local)
- [Estructura del repositorio](#estructura-del-repositorio)
- [Base de datos](#base-de-datos)
- [Accesibilidad y estándares](#accesibilidad-y-estándares)
- [Uso de herramientas de IA](#uso-de-herramientas-de-ia)
- [Documentación del proyecto](#documentación-del-proyecto)
- [Integrantes](#integrantes)
- [Licencia](#licencia)

## Stack

- PHP 8.2, sin frameworks (pedido por la cátedra)
- MySQL / MariaDB con PDO y sentencias preparadas
- HTML5, CSS3 y Bootstrap 5.3.3 (servido desde el propio sitio, no desde un CDN)
- JavaScript sin librerías, solo para mejorar la experiencia (el sitio tiene que andar sin JS)
- PHPMailer para el envío de correos
- Git y GitHub para versionar el proyecto

## Roles y funcionalidades

**Visitante (sin cuenta)**
Puede ver aerolíneas, buscar vuelos, leer novedades, usar el buscador del sitio y
mandar un mensaje por el formulario de contacto. Para reservar tiene que registrarse.

**Pasajero**
Valida su cuenta por correo, busca vuelos por origen/destino/fecha/precio y reserva:
si la aerolínea tiene una promoción vigente, ya viene aplicada en un desplegable (puede
elegir "Sin promoción"). Mientras la reserva está pendiente de pago puede cambiarle la
fecha (otro vuelo de la misma aerolínea y ruta) o la cantidad de asientos. Paga con un
pago simulado y puede cancelar hasta 72 horas antes de la salida del vuelo. Tiene el
historial de sus reservas y de sus compras.

**CEO de aerolínea**
Su cuenta queda pendiente hasta que el administrador la autoriza. Después puede cargar
y editar los vuelos de su aerolínea, crear promociones (quedan pendientes de aprobación, y
puede haber una sola vigente por aerolínea, como pide el enunciado) y ver reportes de ocupación y ventas, pero solo de su propia aerolínea.

**Administrador**
Da de alta, edita y da de baja aerolíneas y novedades, autoriza las cuentas de CEO y puede
suspender o reactivar cualquier cuenta, aprueba o deniega las promociones que proponen las
aerolíneas (si las deniega tiene que dejar el motivo), lee los mensajes del formulario de
contacto y tiene reportes globales de ventas, vuelos y usuarios.

## Decisiones técnicas

**Dos personas no pueden quedarse con el mismo asiento.** La reserva se crea dentro de una
transacción que bloquea la fila del vuelo con `SELECT ... FOR UPDATE`. Si dos pasajeros
piden el último asiento a la vez, el segundo espera a que termine el primero y recién ahí
lee cuántos quedan. El tope de usos de una promoción se controla igual.
([`Reserva.php`](src/Models/Reserva.php))

**La reserva guarda el precio y el descuento, aunque ya estén en otras tablas.** Es una
desnormalización a propósito: congela las condiciones del momento de la compra, así un
cambio posterior de precio o de promoción no altera el historial ni los reportes.
([`schema.sql`](scripts/schema.sql))

**El login se bloquea por IP y correo, no por cuenta.** Si se bloqueara la cuenta,
cualquiera podría dejar afuera a otra persona equivocando su contraseña a propósito. Los
intentos se cuentan también para correos que no existen, así el bloqueo no revela cuáles
están registrados. ([`IntentoLogin.php`](src/Models/IntentoLogin.php))

**Las reservas sin pagar vencen sin cron.** Antes de atender cada pedido se cancelan las
que pasaron las 24 horas, y un trigger devuelve los asientos al vuelo. Así los asientos que
muestra el sitio son siempre los reales, sin una tarea programada en el hosting.
([`index.php`](public/index.php))

## Cómo correrlo en local

Hace falta PHP 8.1 o superior (con `pdo_mysql`, `mbstring`, `openssl` y `fileinfo`),
Composer y MySQL 8.0.16 o MariaDB 10.2 en adelante. XAMPP ya trae PHP y MariaDB.

**1. Clonar e instalar las dependencias**

```bash
git clone https://github.com/tizimessina/entornos-graficos-messina-costantini-burgos-beccaria.git aeroeb
cd aeroeb
composer install
```

**2. Crear la base, primero el esquema y después los datos de prueba**

```bash
mysql -u root -p < scripts/schema.sql
mysql -u root -p < scripts/seed.sql
```

`schema.sql` borra la base `aeroeb` si ya existe y la crea de nuevo. En Windows, estos dos
comandos se corren desde CMD o Git Bash, porque PowerShell no acepta `<`.

**3. Configurar la conexión**

```bash
cp config/config.example.php config/config.php
```

En `config/config.php` se completan el usuario y la contraseña de la base (`db.user` y
`db.pass`). Ese archivo está en `.gitignore` y no se sube.

**4. Levantar el sitio**

```bash
php -S localhost:8000 -t public
```

Queda en <http://localhost:8000>. Para entrar con cada rol, el seed crea una cuenta de
pasajero, una de aerolínea y una de administración: los datos están en los comentarios de
[`scripts/seed.sql`](scripts/seed.sql). Son solo para uso local. Para que además salgan los
correos (validación de cuenta, comprobantes) hay que completar los datos SMTP en `mail`; sin
eso, una cuenta nueva no se puede validar.

## Estructura del repositorio

```
entornos-graficos-messina-costantini-burgos-beccaria/
├── .github/
│   ├── workflows/ci.yml        # chequea que el PHP no tenga errores de sintaxis
│   ├── PULL_REQUEST_TEMPLATE.md
│   └── ISSUE_TEMPLATE/
├── config/                     # configuración (config.php nunca se sube, va en .gitignore)
├── docs/
│   ├── informe/                 # informe final (.docx y .pdf)
│   ├── diagramas/                # mapa del sitio, modelo de datos, diagramas de flujo
│   ├── bocetos/                  # wireframes, bocetos, prototipo, maqueta
│   ├── checklists/                # checklist de entrega de la cátedra
│   └── validaciones/              # reportes de W3C (HTML y CSS) y revisión de WCAG
├── public/                     # esto es lo único que queda expuesto al servidor
│   ├── index.php               # front controller: rutas, sesión y manejo de errores
│   └── assets/
│       ├── css/estilos.css     # sistema de diseño propio sobre Bootstrap
│       ├── js/app.js           # validación en español, doble envío, ojito, tarjeta y fechas
│       └── vendor/bootstrap/   # Bootstrap 5.3.3, servido desde acá y no desde un CDN
├── src/
│   ├── Core/                   # base de datos, sesión, login, validaciones, envío de mail
│   ├── Models/
│   ├── Controllers/
│   ├── Views/                  # layouts, partials, publico, pasajero, ceo, admin, errores
│   └── Helpers/
├── scripts/                    # schema.sql, seed.sql y migrations/ para bases ya creadas
├── tests/manual/                # casos de prueba probados a mano
├── .gitignore
├── composer.json
└── README.md
```

No se usa framework: el MVC es propio y chico. El `index.php` recibe todo, el `Router`
lo manda al controlador, el controlador habla con el modelo y arma la vista, y el
`base.php` la envuelve en el layout. El autoload es el de Composer (PSR-4, `App\` →
`src/`); Composer se usa para eso y para PHPMailer, nada más.

## Base de datos

Siete tablas del negocio: `aerolineas`, `usuarios`, `vuelos`, `promociones`, `novedades`,
`reservas` y `contacto`. `reservas` conecta usuarios con vuelos y guarda además el
precio, el descuento aplicado y el estado de la reserva. Aparte, `intentos_login` cuenta
los intentos fallidos para bloquear el ingreso por IP y correo.

El modelo completo, con los diagramas lógico y físico, está en
[`docs/diagramas/modelo-datos.md`](docs/diagramas/modelo-datos.md). El DDL está en
`scripts/schema.sql` y los datos de prueba en `scripts/seed.sql`: se cargan en ese orden,
primero el esquema y después el seed.

El seed carga dos aerolíneas, cuatro vuelos, dos novedades, una promoción aprobada y una
cuenta por rol. Es solo para desarrollo local: esas cuentas no tienen que existir, ni
conservar su contraseña, en un sitio publicado.

## Accesibilidad y estándares

La cátedra pide que el sitio valide en el W3C (HTML y CSS) y cumpla el nivel AA de
WCAG 2.1.

Las validaciones están todas pasadas y los reportes están en
[`docs/validaciones/`](docs/validaciones/), con el detalle de cómo se corrieron:

- **HTML (W3C Nu Html Checker):** 74 páginas con 0 errores y 0 advertencias, revalidadas
  el 04/12/2026 después de las correcciones.
- **CSS (W3C CSS Validator):** la hoja de estilos propia con 0 errores.
- **Accesibilidad (TAW, WCAG 2.1 AA):** 0 problemas automáticos en las páginas analizadas.
- **Lighthouse:** 99 / 100 / 100 / 100 en la portada, en celular y en escritorio.

Lo que los validadores no pueden comprobar solos se revisó a mano, criterio por criterio
de WCAG: imágenes con `alt` obligatorio, sitio operable solo con teclado, foco visible,
enlace de salto al contenido, contraste medido (6,0:1 el rosa de la marca `#be185d`,
contra el 4,5:1 que pide AA), encabezados en orden, tablas con `caption` y `th scope`, y
errores de formulario anunciados con `role="alert"` al lado del campo que falla.

El detalle de qué se cumple y qué no, con su justificación, está en el checklist de
[`docs/checklists/`](docs/checklists/README.md).

## Uso de herramientas de IA

La cátedra permite usar herramientas de IA, con la condición de que el grupo pueda
explicar cualquier línea de código o decisión del informe, sin importar quién la
haya escrito. El detalle de qué se usó, para qué y qué se verificó está en el capítulo
15 del informe y en el checklist de `docs/checklists/`.

| Herramienta             | Para qué se usó |
| ----------------------- | --------------- |
| Claude Code (Anthropic) | Asistencia en el desarrollo (andamiaje, base de datos, PHP, paneles y motor de reservas), revisión contra el enunciado, diagramas, corrida de validaciones, borradores del informe y las correcciones posteriores a la entrega |

## Documentación del proyecto

- Informe final (.docx y .pdf): [`docs/informe/`](docs/informe/)
- Diagramas, mapa del sitio y modelo de datos: [`docs/diagramas/`](docs/diagramas/)
- Bocetos de diseño: [`docs/bocetos/`](docs/bocetos/)
- Checklist de entrega de la cátedra: [`docs/checklists/`](docs/checklists/)
- Validaciones de HTML, CSS y accesibilidad: [`docs/validaciones/`](docs/validaciones/)
- Casos de prueba manuales: [`tests/manual/casos-de-prueba.md`](tests/manual/casos-de-prueba.md)
- Lista de tareas del proyecto: [`docs/tareas.md`](docs/tareas.md)

## Integrantes

Grupo 9 de Entornos Gráficos:

- Eugenia Beccaria
- Mateo Burgos
- Jeremías Costantini
- Tiziano Messina

## Licencia

Proyecto académico de la asignatura Entornos Gráficos (UTN FRRo, 2026), sin fines
comerciales. El código se publica bajo licencia MIT. Los nombres de aerolíneas y
logos usados son ficticios, solo para la maqueta.
