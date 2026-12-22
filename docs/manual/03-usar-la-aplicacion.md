# Usar la aplicación

Este capítulo es para todas las personas que usan GestConv+, sea cual sea su perfil: cómo está
organizado el menú, qué muestra la pantalla de inicio, cómo buscar y moverse con rapidez, y cómo
usar la aplicación desde el móvil. Cada módulo (convivencia, salidas, ausencias y guardias,
reservas, incidencias y calendario) tiene después su propio capítulo; la
[introducción](index.md#como-usar-este-manual) indica cuál le interesa a cada perfil.

## Cómo está organizado el menú

El menú lateral agrupa las secciones por lo que se hace con ellas, y solo muestra las que el perfil
puede usar (un grupo sin ninguna entrada visible no aparece):

- **Inicio**, suelto arriba.
- **Día a día** — lo que se usa en mitad de la clase, también desde el móvil: **Salidas**,
  **Guardias**, **Alumnado expulsado**, **Ausencias**, **Reservas**, **Incidencias** y **Calendario**.
- **Convivencia** — **Partes**, **Notas**, **Sanciones**, **Tareas de sanción**,
  **Notificaciones** y **Mi tutoría**. Es el recorrido completo de un incidente: se registra, se
  sanciona si procede, se cumplen las tareas y se informa a la familia.
- **Utilidades** — herramientas personales del profesorado: el generador de calendarios y la
  calculadora de fechas (ver [Utilidades](14-utilidades.md)).
- **Gestión** — **Informes** y **Centro educativo**, solo para el equipo directivo y la
  administración. **Administración** (solo administradores globales) queda aparte, al final.

## La pantalla de inicio {#la-pantalla-de-inicio}

El panel de inicio muestra un resumen del curso activo, adaptado al perfil de quien entra.

![Panel de inicio con las tarjetas de resumen](img/inicio.png)

En la parte superior están los **accesos rápidos**: botones grandes, uno por cada acción habitual,
que solo aparecen para quien puede realizarlas. Siguen los mismos dos bloques y el mismo orden que
el menú lateral (ver [Cómo está organizado el menú](#como-esta-organizado-el-menu)). En el móvil son
baldosas compactas, de dos en dos, para llegar a cada acción con un solo toque; en pantallas mayores
son tarjetas con una línea de ayuda y se reparten en tantas columnas como caben.

**Día a día**

- **Autorizar salida** — todo el profesorado; para [dejar salir a un estudiante del
  aula](07-salidas.md).
- **Guardias** — quien tiene guardia en algún tramo del curso, o la administración del centro.
- **Alumnado expulsado** — los mismos que Guardias: la pantalla de los [destinos de
  expulsión](08-ausencias-y-guardias.md#alumnado-expulsado).
- **Registrar ausencia** — todo el profesorado.

**Convivencia**

- **Nuevo parte** — todo el profesorado.
- **Nueva nota** — todo el profesorado; para registrar un [aviso de comportamiento del día a
  día](04-convivencia-profesorado.md#notas) sin abrir un parte.
- **Nueva sanción** — solo quien puede registrar sanciones.
- **Cumplimentar tareas** — visible para cualquier docente con grupos de materia, con un contador
  de sus propias [tareas de sanción](04-convivencia-profesorado.md#tareas-de-sancion) pendientes.
- **Notificar** — con un contador en rojo si hay algo pendiente de comunicar; en gris y sin
  contador cuando no queda nada pendiente.

Las acciones más frecuentes también están en la paleta de comandos (`Ctrl+K` / `⌘K`): autorizar
una salida, ver quién está fuera, crear un parte o una nota, ir a notificaciones o cambiar de curso.

Debajo, las tarjetas de estadísticas:

- **Partes de convivencia** — registrados en los últimos 30 días y accesibles para ese docente.
- **Sanciones vigentes** — sanciones en vigor en el día de hoy.
- **Partes próximos a prescribir** — partes sin notificar cuya prescripción automática está
  próxima, según el plazo configurado para el centro. Solo se muestra si esa función está
  activada en los ajustes.
- **Sanciones próximas a prescribir** — como la anterior, pero para sanciones sin notificar. Solo
  se muestra si el centro ha activado la
  [prescripción de sanciones](06-convivencia-administracion.md#prescripcion-de-sanciones-sin-notificar)
  (por defecto no prescriben).
- **Sanciones con materias pendientes** — visible para administradores, comisión de convivencia,
  orientación y tutores/as: cuántas sanciones del curso tienen alguna materia de [tareas de
  sanción](04-convivencia-profesorado.md#tareas-de-sancion) sin cumplimentar. Enlaza al listado de sanciones con el filtro
  correspondiente ya aplicado.
- **Notas que implican parte** — visible para administradores y tutores/as: cuántos estudiantes
  han alcanzado el umbral de ocurrencias de un tipo de nota activa. Enlaza a la pestaña
  [Listado de estudiantes](04-convivencia-profesorado.md#listado-de-estudiantes) de la sección Notas.

A continuación, las **sanciones en vigor en tus grupos** de esta semana y la próxima, visible para
quien imparte materia en algún grupo.

Si hay alguna, una tarjeta **Actividades de hoy** lista las [actividades de
centro](11-calendario-actividades-y-tablon.md#actividades-de-centro) del día, con su tipo: las generales
para cualquier docente, o las restringidas a algún grupo que se imparte o tutoriza; los
administradores y la coordinación de actividades ven además las restringidas a grupos ajenos. Cada tarjeta enlaza a la
[vista de detalle de ese día](11-calendario-actividades-y-tablon.md#vista-de-detalle-de-un-dia).

Y por último:

- **Últimos partes** — los seis partes más recientes accesibles para el docente, cada uno con su
  estado (*Notificado* / *Pendiente de notificar*).
- **Alumnado con partes pendientes de sanción** — visible para administradores, comisión de
  convivencia y orientación: los estudiantes con más partes ya notificados y todavía sin sanción.
  Cada nombre enlaza con su [ficha del estudiante](04-convivencia-profesorado.md#ficha-del-estudiante).
- **Tus grupos** — visible para los tutores/as sin los perfiles anteriores: sus grupos
  tutorizados y el número de estudiantes de cada uno.

Si el curso activo todavía no tiene estudiantado matriculado, las tarjetas se sustituyen por un
aviso con acceso directo a importar estudiantes (para quienes administran el centro).

### Cambio de curso académico (administradores)

Los administradores de centro y globales pueden consultar cursos académicos anteriores sin
modificar el curso activo, con el selector de curso de la cabecera del menú lateral. Al
visualizar un curso histórico, la aplicación muestra un aviso en ámbar y bloquea las operaciones
de escritura.

## Búsqueda global y paleta de comandos

El campo **Buscar…** de la cabecera abre una paleta de búsqueda que también puede invocarse con
el atajo de teclado **Ctrl+K** (**⌘K** en Mac) desde cualquier pantalla. Los resultados se
agrupan por tipo y se filtran mientras se escribe, sin distinguir mayúsculas ni tildes:

![Paleta de búsqueda global abierta con resultados filtrados](img/buscar/buscar-global.png)

- **Estudiantes** — cada resultado muestra el grupo del estudiante y abre su
  [ficha](04-convivencia-profesorado.md#ficha-del-estudiante). Se muestran todos los del centro, separados entre **Tu
  alumnado** (a quienes se imparte clase o se tutoriza) y **Otro alumnado**; sobre estos últimos
  la ficha no muestra datos de contacto ni el historial de convivencia, solo las notas diarias.
- **Docentes** — solo para administradores.
![Paleta de búsqueda con «#1»: abre directamente el parte número 1](img/buscar/buscar-por-numero.png)

- **Partes** — escribe el número del parte con la almohadilla, por ejemplo `#123`, para abrirlo
  directamente. Es el número que aparece en la primera columna del listado, dentro del curso que
  estás viendo, y solo se ofrece si tienes permiso para ver ese parte. La almohadilla es
  imprescindible: sin ella, los números se buscan entre estudiantes e incidencias.
- **Acciones** — accesos directos a **Nuevo parte**, **Ir a notificaciones** y **Cambiar de
  curso** (esta última requiere permisos de administración). Si la sección de
  [Reservas](09-reservas.md) está habilitada para el centro, también **Reservar recurso** y **Ver el
  calendario de reservas** (no se ofrecen al consultar un curso pasado).

## Los filtros se guardan en la dirección {#filtros-en-la-direccion}

Al filtrar un listado (partes, sanciones, notas, salidas, incidencias, reservas, actividades, Mi tutoría y los
listados de administración), la búsqueda, los filtros y el orden se añaden a la dirección de la página. Así:

- al **recargar** la página o **volver atrás** desde un parte, el listado sigue filtrado como lo dejaste;
- puedes **guardar el enlace** en favoritos o **enviarlo** a un compañero: lo abrirá con los mismos filtros
  (y verá solo lo que su perfil le permita ver);
- **Limpiar filtros** deja la dirección sin ellos.

La página en la que estabas no se guarda: el listado vuelve a empezar por la primera.

## Exportar un listado a Excel {#exportar-un-listado-a-excel}

Los listados de **partes**, **sanciones**, **notas**, **historial de notificaciones** y **Mi tutoría**
tienen, en su barra de filtros, el botón **Exportar a Excel**. Descarga una hoja de cálculo con **todas las
filas del listado tal como lo tienes filtrado** (no solo la página que ves): si has buscado un nombre o has
marcado «Pendientes de notificar», la hoja contiene justo eso. En los partes y las sanciones, **Filtrar por
fechas** permite exportar solo un periodo (el último mes, por ejemplo).

![Listado de partes con el botón Exportar a Excel en la barra de filtros](img/partes/partes-listado.png)

- La hoja trae **solo lo que tu perfil ve en esa pantalla**, con las mismas columnas del listado: un docente
  sin permisos especiales exporta únicamente sus partes y los de los grupos que tutoriza, igual que los ve.
  No se incluyen datos de contacto de las familias.
- El texto libre (descripciones, observaciones) se guarda como **texto**: aunque empiece por «=», Excel no
  lo interpreta como una fórmula.
- Cada exportación queda anotada en el [registro de actividad](13-administrar-la-plataforma.md#registro-de-actividad).

## Ayuda en cada pantalla {#ayuda-en-cada-pantalla}

![Cabecera con el buscador, la campana y el icono de ayuda](img/inicio/ayuda-cabecera.png)

En la cabecera, junto a la campana, el icono de **ayuda** (**?**) abre este manual en el apartado que
explica la pantalla en la que estás (por ejemplo, en el formulario de un nuevo parte, el apartado
[Registrar un nuevo parte](04-convivencia-profesorado.md#registrar-un-nuevo-parte)). Se abre en una pestaña
nueva, así que no pierdes lo que estás rellenando. Aparece en las pantallas que tienen un apartado propio en
el manual. Si la aplicación está instalada en una intranet sin salida a internet, quien la administra puede
apuntar el icono a una copia propia del manual con la variable `APP_HELP_URL` (ver
[Variables de entorno](01-instalacion-y-puesta-en-marcha.md#variables-de-entorno-opcionales)).

## Tema claro y oscuro {#tema-claro-y-oscuro}

La aplicación puede verse con colores claros o con un **tema oscuro**, más cómodo de noche o con poca luz y
que gasta menos batería en pantallas OLED. Se elige en **tus ajustes**, categoría **Visualización**, con el
ajuste **Tema de la aplicación**:

![El ajuste «Tema de la aplicación» en Mis ajustes, categoría Visualización](img/ajustes/ajustes-tema.png)

- **Según el dispositivo** (por defecto): la aplicación usa el tema que tengas puesto en el sistema operativo o
  en el navegador, y cambia sola cuando el dispositivo cambia (por ejemplo, al anochecer).
- **Claro** u **Oscuro**: fija el tema, aunque el dispositivo diga otra cosa.

![El listado de partes con el tema oscuro](img/inicio/tema-oscuro.png)

La elección es **personal** y te acompaña en todos tus dispositivos. Si quien administra la plataforma ha
bloqueado el valor, el ajuste aparece fijado y no se puede cambiar. Las pantallas sin sesión (el acceso) usan el
valor de la plataforma. Los **PDF**, los correos y el [modo tablón](11-calendario-actividades-y-tablon.md#modo-tablon)
no cambian: el tablón tiene su propio ajuste de tema.

## Uso con teclado y cambios sin guardar

- Al pulsar **Tab** nada más cargar una pantalla aparece el enlace **Saltar al contenido
  principal**, que lleva directamente al contenido sin recorrer antes el menú lateral.
- Si empiezas a rellenar un formulario (parte, sanción, ausencia, actividad, nota, actividad de centro, ficha
  de estudiante o tarea de sanción) y intentas salir de la página sin guardar —cerrar la pestaña,
  recargar o seguir un enlace—, el navegador pide confirmación antes de descartar los cambios. Al
  guardar el formulario, o si no has modificado nada, no se muestra ningún aviso.

## La aplicación en el móvil

GestConv+ funciona como una aplicación web progresiva: se puede añadir a la pantalla de inicio
del móvil como si fuera una app nativa, con su propio icono y sin la barra de direcciones del
navegador. No requiere descargarla de ninguna tienda ni instalar nada aparte.

**Android (Chrome)**

1. Abre la aplicación con Chrome desde el móvil.
2. Toca el menú ⋮ (arriba a la derecha) y selecciona **Instalar aplicación** (o **Añadir a
   pantalla de inicio**, según la versión). En muchos casos Chrome ofrece directamente un aviso
   para instalarla.
3. Confirma tocando **Instalar**.

**iPhone / iPad (Safari)**

1. Abre la aplicación con Safari; es imprescindible usar Safari, ya que en iOS ningún otro
   navegador puede añadir aplicaciones a la pantalla de inicio.
2. Toca el icono de compartir (el cuadrado con una flecha hacia arriba) en la barra inferior.
3. Selecciona **Añadir a pantalla de inicio** y confirma con **Añadir**.

En ambos casos queda un icono de GestConv+ en la pantalla de inicio del dispositivo que abre la
aplicación a pantalla completa.

### Cómo se ve en el móvil {#como-se-ve-en-el-movil}

Todas las pantallas se adaptan al ancho del móvil: el menú lateral se abre con el botón de arriba a la
izquierda, los accesos directos del inicio pasan a una columna y los filtros de los listados ocupan el ancho
de la pantalla. En los formularios largos, como el **nuevo parte** o la **nueva sanción**, los botones
**Cancelar** y **Guardar** quedan **fijos al pie de la pantalla** mientras se rellena: no hace falta bajar
hasta el final para guardar.

![En el móvil: la pantalla de inicio, el listado de partes, el nuevo parte con los botones fijos abajo y «Quién está fuera»](img/movil/movil-pantallas.png)

Cuando una pantalla tarda en responder (al filtrar un listado, por ejemplo), aparece una **barra fina en lo alto**
que indica que está trabajando.

### Avisos en el móvil {#avisos-en-el-movil}

Si en tu centro está activada (ver [Avisos push al móvil](13-administrar-la-plataforma.md#avisos-push-al-movil)),
en **Perfil › Ajustes** verás la tarjeta **Avisos en este dispositivo**. Pulsa **Activar avisos**, acepta el
permiso del navegador y usa **Enviar aviso de prueba** para comprobarlo. A partir de ahí recibirás una
notificación cuando un estudiante que has dejado salir lleve más de 30 minutos fuera, cuando tengas tareas
de sanción pendientes y cuando haya partes a punto de prescribir; al tocarla se abre la pantalla
correspondiente. Cada dispositivo se activa por separado, puedes **Desactivar avisos** cuando quieras, y al **cerrar sesión**
con el botón de la aplicación el dispositivo se da de baja solo (hay que volver a activarlos al entrar). En
iPhone o iPad, primero hay que añadir la aplicación a la pantalla de inicio (pasos de arriba) y activar los
avisos desde esa aplicación instalada.

![Tarjeta Avisos en este dispositivo, en Perfil › Ajustes](img/ajustes/avisos-push-perfil.png)

Sin conexión a internet, la aplicación muestra una página de aviso con un botón **Reintentar**. Por seguridad no
guarda en el dispositivo pantallas ni datos de estudiantes para usarlos sin conexión.

![Página «Sin conexión» con el botón Reintentar](img/inicio/sin-conexion.png)
