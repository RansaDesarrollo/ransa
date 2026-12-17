# RANSA — panel web

## Páginas HTML y plantillas

Las 21 páginas HTML generadas por Pug en la raíz son resultados; no se editan directamente.
Cada ruta tiene una plantilla de entrada en `src/pug/pages/`. El menú enlaza estas
rutas, por lo que quitarlas sin retirar también sus enlaces rompería la navegación.

Los archivos HTML de `src/pug/partials/content/` son fragmentos incluidos por esas
plantillas, no páginas independientes. Los layouts y componentes compartidos están
en `src/pug/layouts/` y `src/pug/partials/`.

Edita la fuente Pug y regenera el HTML:

```sh
npm run dev       # Vite, Sass y Pug con recarga durante el desarrollo
npm run build:pug # Genera las páginas HTML
npm test          # Ejecuta las pruebas
```

## Dónde está el JavaScript

Los scripts compartidos se incluyen desde `src/pug/partials/footer-scripts.pug`.
El orden importa: las utilidades se cargan primero, y las capas RANSA después de
la conexión con el servidor y de las reglas de negocio.

El panel PHP usa Tailwind solo para algunas utilidades de layout. Sus clases llevan
el prefijo `tw-` para distinguirlas de Bootstrap, y no se incluye el reset global
de Tailwind. La fuente está en `src/tailwind.css`; la compilación genera
`css/tailwind.css`.

| Archivo | Responsabilidad |
| --- | --- |
| `js/vanilla-utils.js` | Ayudantes DOM globales (`$`, `$$`, eventos, clases, animaciones y `ready`). |
| `js/bootstrap5-init.js` | Activa tooltips y popovers de Bootstrap. |
| `js/main-vanilla.js` | Gráficos de los dashboards y comportamiento general de la plantilla: menú, panel lateral, temas, notificaciones, buscador de comandos y tablas. |
| `js/modern-plugins.js` | Contadores animados, barras de progreso modernas y visor de imágenes. |
| `js/layers/connection.js` | Peticiones HTTP y carga de fragmentos PHP/HTML en la vista. |
| `js/layers/logic.js` | Validaciones, normalización de búsquedas y preparación de datos; no manipula el DOM. |
| `js/layers/ui.js` | Presentación y acciones para roles, asociaciones, cambio de contraseña, filtros y navegación. |
| `js/layers/auth-ui.js` | Validación visual del login, mostrar/ocultar contraseña y mensajes de retorno. |
| `js/layers/legacy-bridges.js` | Mantiene los nombres globales que usan las páginas PHP antiguas. |
| `js/layers/response-ui.js` | Procesa mensajes y solicitudes de recarga declarados por las respuestas del servidor. |
| `js/pages/login-splash.js` | Redirige la pantalla de entrada `index.php` al login. |

`legacy-bridges.js` y `response-ui.js` se cargan en `contexto.php`, no en el pie de
página común. Los comportamientos propios de un ejemplo se encuentran junto a su
contenido en archivos `src/pug/partials/content/*.scripts.html` y se incluyen desde
la plantilla correspondiente.

## Flujo de JavaScript y llamadas del panel PHP

El panel PHP tiene una cadena de scripts independiente de las páginas Pug:

1. `contexto.php` carga `vanilla-utils.js`, Bootstrap y los scripts visuales.
2. `connection.js` se carga antes de `logic.js` y `ui.js`; así, la UI puede validar
   los datos y delegar las peticiones HTTP.
3. Las vistas PHP (`roles.php`, `roles_aplicaciones.php` y `apli_roles.php`) se
   insertan dentro de `#contenedor`. Los nombres globales usados por sus botones
   (`consultar`, `actualizar`, `insertar`, etc.) viven en `legacy-bridges.js`.
4. `RansaUI` construye la acción y el payload; `RansaLogic` valida o normaliza;
   `RansaConnection.loadFragment()` envía los parámetros como `POST` (FormData)
   por defecto, admite `GET` explícito o sin parámetros, inserta la respuesta y
   emite `ransa:fragment-loaded`.
5. `response-ui.js` lee las respuestas declarativas `data-ransa-server-response`,
   presenta el mensaje y, cuando se solicita, vuelve a cargar la vista o los menús.
   `RansaUI.bindLoadedView()` conecta controles de la vista recién insertada.

| Acción | Entrada | Lógica/UI | Endpoint PHP |
| --- | --- | --- | --- |
| Crear, modificar o eliminar roles | `roles.php` | `RansaUI.roles` | `roles_l.php` |
| Asignar aplicaciones a un rol | `roles_aplicaciones.php` | `RansaUI.roleApps` | `roles_aplicaciones_l.php` |
| Asignar roles a usuarios | `apli_roles.php` | `RansaUI.userRoles` | `apli_roles_l.php` |
| Crear usuarios | `usuarios.php` | `RansaUI.users` | `usuarios_l.php` |
| Login y validación visual | `login.html` | `auth-ui.js` + `RansaLogic` | `valida.php` |
| Colaboradores y dotación | `colaboradores_dotacion.html` | `RansaUI.colaboradores` + `RansaConnection.dotApi()` | `dotacion_api.php` |

`RansaConnection` también contiene llamadas directas para firmas y el endpoint de
guardado de dotación. Las reglas puras de roles, asociaciones, autenticación,
búsquedas y dotación están en `logic.js`; la manipulación de DOM y la orquestación
de eventos están en `ui.js`. El `profile.html` de `src/pug` es una maqueta de la
plantilla, no el formulario conectado para administrar perfiles del panel PHP.

## Roles y aplicaciones

`rol_usuarios` asigna roles a personas y `rol_aplicaciones` asigna aplicaciones a
roles. Por eso, todos los usuarios que comparten un rol reciben las mismas
aplicaciones de ese rol. `usuario_aplicaciones` permite excepciones por usuario:
`permitido=0` bloquea una aplicación heredada, `permitido=1` concede una aplicación
personal y quitar la excepción restaura la herencia. Estas excepciones no modifican
`rol_aplicaciones`. La relación se creó directamente en la base local; no se guarda
un archivo SQL o migración en el repositorio. Otros entornos deben provisionar la
misma relación antes de desplegar este código.

El módulo `usuarios.php` crea registros en la tabla existente, permite asignar un
rol inicial y requiere el rol `Administrador`. El acceso está en el menú de cuenta
y en la pantalla de asociación de usuarios a roles. Las contraseñas nuevas se
guardan con hash; los accesos heredados en texto plano se verifican de forma
compatible y se convierten al iniciar sesión.
