# Calendario, actividades y tablón

La sección **Calendario** reúne, en una sola vista mensual, todo lo que le interesa al
profesorado día a día: las **sanciones** en vigor, las **ausencias** del profesorado (solo
administradores) y las **actividades de centro**. Su versión para pantallas del centro, el
**modo tablón**, muestra lo mismo de un vistazo en la sala de profesorado.

## Calendario {#calendario}

La sección **Calendario** del menú lateral muestra, en una vista mensual, todo lo relevante para
quien la consulta:

![Vista mensual del calendario](img/calendario/calendario.png)

- **Sanciones**: todas las del curso activo ya comunicadas a la familia y con fecha, sin filtrar
  por autoría ni tutoría — cualquier docente del centro las ve todas. Las pendientes de comunicar
  no aparecen hasta que se registra la comunicación (ver
  [Notificaciones](04-convivencia-profesorado.md#notificaciones)). Cada una se colorea según el grupo del
  estudiante y muestra el icono ⚠, el nombre del estudiante, su grupo y la
  **descripción para calendario y tablón** (o el detalle completo si ese campo está en blanco).
- **Ausencias del profesorado** (solo administradores de centro, ver
  [Ausencias](08-ausencias-y-guardias.md#ausencias)): se colorean en ámbar con el icono de un docente
  y muestran únicamente el nombre de quien está ausente, sin grupo ni descripción. El resto del
  profesorado no las ve en su calendario. Las ausencias marcadas con **docente sustituto/a** no
  aparecen (ni en el calendario, ni en la vista de día, las guardias o el tablón).
- **Actividades de centro** (ver más abajo): se colorean con el color del primer grupo asociado si
  están restringidas a grupos, o en azul con el icono de un megáfono si son generales, y muestran
  la hora seguida del nombre de la actividad.

Los colores de los grupos se calculan automáticamente, pero la dirección puede personalizarlos
desde la [oferta formativa](12-administrar-el-centro.md#color-de-un-grupo). Dondequiera que se
nombra un grupo —calendario, panel de inicio, guardias, tablón y listados— se hace con una
etiqueta de ese color.

- **Filtro por tipo de contenido**: sobre la cuadrícula aparecen unos botones, uno por cada tipo
  que tiene algo en el curso (**Sanciones**, **Ausencias**, **Actividades**). Pulsar un botón
  oculta o vuelve a mostrar ese tipo, y la elección se mantiene al cambiar de mes. Para que el
  filtro nunca deje el calendario vacío, el **último tipo visible aparece deshabilitado** y no se
  puede ocultar; por eso, si solo hay un tipo de contenido —por ejemplo, un docente en un centro
  sin actividades ni ausencias visibles para él—, su único botón aparece deshabilitado. Solo
  afecta a la cuadrícula mensual; la vista de detalle de un día y el tablón siguen mostrándolo todo.
- Solo se muestran los días de lunes a viernes; los fines de semana no aparecen en la cuadrícula.
  Una actividad en fin de semana sigue siendo visible en su [vista de detalle](#vista-de-detalle-de-un-dia),
  en el modo tablón y en el panel de inicio, aunque no aparezca en esta cuadrícula mensual.
- El día actual se resalta con un color de fondo distinto en toda su columna.

### Vista de detalle de un día

Al hacer clic en cualquier día de la cuadrícula se abre su ficha completa, con botones para
avanzar o retroceder de día sin volver al calendario:

- Aviso de **día no lectivo**, si aplica (con su descripción, si el día no lectivo la tiene).
- **Tramos horarios y guardias** de ese día de la semana, con el profesorado de guardia, las
  ausencias con actividad encomendada y las **actividades** que caen dentro de cada tramo (las que
  se solapan con su horario; una actividad larga aparece en todos los tramos que cubre).
- **Sanciones activas** ese día.
- **Ausencias** del profesorado (solo administradores).
- **Actividades** de ese día, con su tipo, horario, descripción, enlace si lo tienen, lugar,
  departamento organizador, coordinación y los grupos a los que están dirigidas, y la etiqueta
  **General** si las ve todo el profesorado.

![Vista de detalle de un día, con una actividad dentro de su tramo horario](img/calendario/calendario-dia.png)

Quien puede [publicar actividades](#quien-puede-publicar-actividades) tiene además un botón
**Añadir actividad** que abre el formulario de alta con la fecha del día ya rellenada.

### Suscribir tu calendario personal {#suscribir-calendario-personal}

Si usas Google Calendar, Apple Calendar o el calendario del móvil, puedes **suscribirlo a tu agenda de
GestConv+** para ver sin abrir la aplicación qué tienes y cuándo. El botón **Suscribirme a mi calendario**,
arriba a la derecha del calendario, lleva a la pantalla donde se activa.

![Pantalla de suscripción al calendario, con la dirección personal, el botón para copiarla y abrirla en la aplicación de calendario y los pasos para añadirla](img/calendario/calendario-suscripcion.png)

Tu calendario incluye, con su hora de inicio y de fin:

- las **actividades del centro** que ves en el calendario: las generales y las de los grupos que tienes
  (con su lugar, el departamento que la organiza, quién la coordina y los grupos a los que va dirigida);
- tus **guardias asignadas**, desde dos semanas atrás hasta el final del curso, con el tramo, los minutos,
  si es de refuerzo y a quién sustituyes cuando la guardia cubre la clase de un docente ausente.

Cómo se usa:

1. Pulsa **Activar mi calendario**. Se crea una dirección propia, larga y secreta.
2. **Cópiala** y añádela a tu aplicación de calendario como una suscripción por dirección (en la propia
   pantalla tienes los pasos para Google Calendar, Apple Calendar, iPhone y Android). En un móvil o un Mac,
   el botón **Abrir en mi aplicación de calendario** lo hace de un toque.
3. La aplicación de calendario **actualiza sola** la suscripción cada pocas horas (Google puede tardar hasta
   un día), de modo que un cambio reciente puede no verse enseguida. No hace falta volver a suscribirse.

**La dirección es una llave:** quien la tenga puede ver tu agenda sin iniciar sesión, así que no la compartas.
Si crees que otra persona la tiene, **Generar una dirección nueva** deja de valer la anterior (tendrás que
suscribirte de nuevo con la nueva). **Desactivar** borra la dirección sin más. La dirección deja de funcionar
sola si tu cuenta se desactiva o dejas de tener acceso al centro, y cada centro en el que das clase tiene la suya.

## Actividades de centro {#actividades-de-centro}

Una **actividad de centro** es un aviso puntual con fecha y horario propios — una charla, una
salida, una jornada de puertas abiertas, una reunión de tutoría — que se muestra en el calendario,
la vista de día, las guardias, el modo tablón y el panel de inicio de quien deba verla. (Hasta la
versión 1.12 se llamaban «eventos».)

Quienes pueden publicar actividades las gestionan desde la entrada **Actividades** del menú
lateral, justo debajo de **Calendario**: un listado paginado con búsqueda por
nombre o descripción y filtros por grupo y por tipo, y un botón **Añadir actividad** (también
disponible desde la vista de detalle de un día, con la fecha ya rellenada).

Las **Actividades** se pueden desactivar de golpe, para toda la plataforma o para un centro, con el
ajuste **Actividades de centro** (categoría **Secciones de la aplicación**, ver
[Sistema de ajustes](13-administrar-la-plataforma.md#sistema-de-ajustes)): desaparecen la pestaña,
los avisos del panel de inicio, de las guardias y del tablón, el catálogo de tipos y el perfil de
coordinación, y sus direcciones dejan de funcionar. Los datos ya registrados se conservan.

### Quién puede publicar actividades {#quien-puede-publicar-actividades}

Lo decide el ajuste **Quién puede publicar actividades** (categoría **Actividades**, en los ajustes
globales y en los de cada centro) junto con el perfil **Coordinación de actividades** del centro
(ver [Perfiles](12-administrar-el-centro.md#perfiles)):

- **Equipo directivo** (valor por defecto): solo los administradores del centro y de la
  plataforma publican actividades.
- **Todos**: cualquier docente del centro puede publicar, además de los administradores. Un docente
  que publica **solo ve en el listado, modifica y elimina las actividades que ha publicado él**;
  las de los demás siguen apareciendo en el calendario si le corresponde verlas, pero no puede
  tocarlas.
- La **coordinación de actividades** (uno o varios docentes que la dirección designa) puede publicar
  siempre y ve, modifica y elimina **todas** las actividades del centro, las haya publicado quien
  las haya publicado, como si fuera administradora. Las actividades anteriores a la versión 1.13,
  que no guardan su autoría, solo las gestionan la dirección y la coordinación.

Los administradores ven siempre todas las actividades, tengan o no relación con ellas.

### Datos de una actividad

Cada actividad tiene:

- **Fecha**, **hora de inicio** y **hora de fin** (obligatorias).
- **Nombre** (obligatorio) y **descripción** (opcional).
- **Tipo de actividad** (obligatorio), elegido del catálogo del centro (ver
  [Tipos de actividad](#tipos-de-actividad)). Por defecto:
  *Complementaria*, *Extraescolar* y *Otros*.
- **Enlace** opcional a una página web (por ejemplo, un formulario de inscripción o más información).
  Tiene que empezar por `http://` o `https://`.
- **Lugar de realización**: opcional. Es un desplegable que sugiere las
  [ubicaciones del centro](12-administrar-el-centro.md#ubicaciones), pero el valor es **texto libre**:
  se puede escribir cualquier lugar («Teatro Lope de Vega», «Parque de las Ciencias»…) y se guarda tal
  cual, sin enlazarlo con el catálogo.
- **Departamento organizador** y **coordinador/a de la actividad** (un docente del curso, elegido en un
  buscador): opcionales.
- **Profesorado acompañante** (opcional): uno o varios docentes del curso, además de quien coordina.
- **Grupos asociados** (opcionales), elegidos en un desplegable de búsqueda que admite varios a la
  vez. Una actividad puede estar asociada a grupos aunque la vea todo el centro.
- **Estudiantes asociados** (opcionales): no se eligen en este formulario sino desde la
  [ficha de la actividad](#informe-de-una-actividad), una vez guardada. Si
  después se quita un grupo de la actividad, se descartan sus estudiantes. De momento esta
  información solo se ve en la ficha y en el informe PDF: no se muestra en el calendario, el tablón
  ni el resto de pantallas.
- **Visibilidad**, que solo aparece al elegir al menos un grupo:
    - **General** — la ve todo el profesorado del centro, imparta o no clase a los grupos
      asociados; los grupos se muestran como información.
    - **Restringida a grupos** — la ve solo el profesorado que imparte clase o tutoriza alguno de
      los grupos asociados (y la dirección, la coordinación y los administradores). Quien la
      publica la ve siempre en su propio calendario, aunque no imparta en esos grupos.

- **Estado**: *Publicada* (por defecto) o *Borrador*. Una actividad en borrador no se tiene en cuenta
  para mostrarla en ningún sitio —calendario, tablón, panel de inicio, guardias— hasta que se publique;
  solo aparece, marcada como «Borrador», en el listado de actividades de quienes la gestionan.

![Listado de actividades: la «Jornada de puertas abiertas» está en borrador y lleva su etiqueta](img/calendario/actividad-listado.png)

Si no se elige ningún grupo, la actividad es **general** automáticamente y el formulario no muestra
ninguna opción de visibilidad:

![Formulario de una actividad sin grupos asociados: no hay opciones de visibilidad](img/calendario/actividad-formulario-sin-grupos.png)

En cuanto se elige un grupo aparecen las dos opciones de visibilidad, cada una con su explicación (la
captura incluye también el estado de la actividad):

![Formulario de una actividad con un grupo asociado: estado y las opciones «General» y «Restringida a grupos»](img/calendario/actividad-formulario.png)

### Ficha, alumnado e informe de una actividad {#informe-de-una-actividad}

Al pulsar el nombre de una actividad en el listado (o **Detalles**) se abre su ficha, con todos sus datos
y el alumnado asociado separado por grupos. Desde ahí se elige el alumnado y se genera un **informe en
PDF** con toda la información. Pueden hacerlo quien registró la actividad, la coordinación de
actividades, el equipo directivo y los administradores (los mismos que pueden editarla).

**Elegir el alumnado.** Si la actividad tiene grupos asociados, el botón **Elegir alumnado** (o
**Cambiar alumnado**) de la ficha abre una pantalla propia con el alumnado de esos grupos, organizado
por curso y grupo. Hay un buscador por nombre (sin distinguir mayúsculas ni tildes), un
**Seleccionar todos** general y otro por cada grupo —que actúan solo sobre lo que muestra el
filtro— y un contador de seleccionados. Quien está en dos grupos de la actividad aparece en ambos y
se marca a la vez. Se guarda con **Guardar**; si no se marca a nadie, la actividad queda sin
alumnado asociado.

![Pantalla para elegir el alumnado de una actividad, agrupado por curso y grupo](img/calendario/actividad-alumnado.png)

![Ficha de una actividad con el alumnado por grupos y las casillas del informe](img/calendario/actividad-ficha.png)

Antes de generarlo hay una casilla por cada grupo con alumnado asociado, todas marcadas por defecto:
los grupos marcados muestran además el **listado de nombres**; los desmarcados solo indican **cuántos
estudiantes** hay (ese número sale siempre). Si la actividad no tiene alumnado asociado, el informe
solo recoge sus datos y los grupos.

![Primera página del informe: datos de la actividad, recuento por grupo y listado de los estudiantes de 1º ESO A (1º ESO B solo con el recuento)](img/calendario/actividad-informe.png)

El aspecto del informe (encabezado, pie, texto final y plantilla de fondo) es el de todos los informes
del centro, que se configura en sus
[ajustes](13-administrar-la-plataforma.md#personalizacion-de-informes).

## Modo tablón

El botón **Modo tablón**, junto al botón *Hoy* del calendario, pide confirmación (recuerda que,
una vez dentro, hay que cerrar sesión para salir) y abre una vista a pantalla completa pensada
para dejarse fija en una pantalla del centro — por ejemplo, en la sala de profesorado. Solo pueden
activarlo los administradores; el resto de docentes no ve el botón ni puede acceder a la vista
directamente.

![Modo tablón, pantalla «Hoy»](img/calendario/calendario-tablon.png)

El tablón rota automáticamente entre dos pantallas: **Hoy** y **Próximos días**. Cuando hay más de
una pantalla activa aparecen también dos botones, a izquierda y derecha, para avanzar o retroceder
de pantalla sin esperar a la rotación. En ambas, la información se presenta en paneles, y los
grupos aparecen siempre con una etiqueta de su color.

### Pantalla "Hoy"

Muestra la fecha del día junto con un reloj que se actualiza cada segundo, y tres paneles:

- **Alumnado sancionado** (mitad izquierda): las sanciones vigentes hoy, con el nombre del
  estudiante, su grupo, el periodo de la sanción y la descripción para calendario y tablón (o el
  detalle recortado si aquella está en blanco). Si una medida de la sanción lleva al alumno a un
  [destino de expulsión](08-ausencias-y-guardias.md#alumnado-expulsado), se añade «Atendido en: Aula
  de convivencia»; lo mismo en el detalle del día del calendario.
- **Profesorado ausente** (mitad derecha), por tramos horarios. Cada tramo muestra el profesorado
  de guardia y los docentes ausentes con su grupo, su materia y su aula. Un docente ausente que
  dejó tareas aparece en los tramos donde las dejó (el icono de información abre la descripción de
  la tarea y sus adjuntos, descargables desde el propio tablón); uno que **no dejó ninguna tarea
  ese día aparece en todos los tramos de la jornada**. El tramo que coincide con la hora actual se
  resalta, y el resaltado se recalcula solo conforme avanza el reloj, sin recargar la pantalla.
- **Actividades** (franja inferior): las actividades de hoy y de los próximos días, con su tipo
  (en el color del tipo), nombre, fecha, horario, lugar, departamento organizador, coordinación
  y los grupos a los que se dirigen. Cuántos días por delante se listan lo decide el ajuste
  **Días de antelación de las actividades en el tablón** (15 por defecto). Las actividades se
  muestran incluso en un día no lectivo — el resto de la pantalla queda vacía salvo el aviso del
  día no lectivo, pero una jornada de puertas abiertas puede caer en fiesta y sigue siendo
  relevante.

Si el contenido de un panel no cabe, se desplaza automáticamente arriba y abajo. Si las
**Ausencias** están desactivadas, el panel de profesorado ausente no se muestra y el de alumnado
sancionado ocupa toda la anchura; si lo están las **Actividades**, desaparece la franja inferior.

### Pantalla "Próximos días"

![Modo tablón, pantalla «Próximos días»](img/calendario/calendario-tablon-proximos-dias.png)

Muestra, en cinco columnas, las **5 jornadas lectivas siguientes** al día actual, empezando por el
día lectivo posterior a hoy: se saltan los fines de semana y los días no lectivos, así que puede
cruzar varias semanas. Cada columna indica:

- Las **sanciones** que cubren ese día, agrupadas por grupo, con el estudiante, la descripción para
  calendario y tablón (o el detalle, si aquella está en blanco) y las fechas de inicio y fin. Aquí
  se anticipan las expulsiones que empiezan en los próximos días.
- El profesorado **ausente** ese día.
- Las **actividades** de ese día, con su tipo, horario, lugar y coordinación.

Si el contenido de una columna no cabe, se desplaza automáticamente arriba y abajo.

Un botón en la esquina superior alterna la pantalla completa del navegador; otro, con icono de
encendido/apagado, cierra la sesión.

!!! warning "El tablón es una sesión sin salida"
    Una vez activado el modo tablón, esa sesión del navegador no puede navegar a ninguna otra
    parte de la aplicación (salvo para descargar los adjuntos de una actividad de una ausencia desde
    la propia pantalla "Hoy"): cualquier otro intento redirige de vuelta al tablón. La única salida
    es cerrar sesión con el botón de encendido/apagado. Así, la pantalla del centro puede quedarse
    encendida sin riesgo de que alguien la use para consultar otros datos.

## Ajustes del modo tablón

Los administradores pueden afinar el comportamiento del tablón desde **Ajustes** (ver
[Sistema de ajustes](13-administrar-la-plataforma.md#sistema-de-ajustes)):

| Ajuste | Rango | Por defecto |
|---|---|---|
| Duración de la pantalla "Hoy" | 0-3600 segundos | 60 |
| Duración de la pantalla "Próximos días" | 0-3600 segundos | 10 |
| Días de antelación de las actividades en el tablón | 0-90 días | 15 |
| Tema del modo tablón | Claro / Oscuro / Según el sistema | Claro |

Las dos duraciones controlan cuántos segundos se muestra cada pantalla antes de pasar a la
siguiente. Un valor de 0 en cualquiera de ellas omite esa pantalla de la rotación. (Al actualizar
desde la versión 1.12, la duración de «Esta semana» pasa a ser la de «Próximos días» y la de
«Semana que viene» desaparece.)

El tema controla la combinación de colores: claro, oscuro, o **según el sistema**, que sigue en
todo momento la preferencia de color del dispositivo que muestra el tablón, incluidos los cambios
que se produzcan con la pantalla ya abierta, sin recargarla.

Los cuatro ajustes se fijan a nivel global o de centro; no existen como preferencia individual de
docente.

## Tipos de actividad {#tipos-de-actividad}

En **Centro educativo › Tipos de actividad** se configura la lista —plana— de tipos entre los que
se elige al publicar una [actividad de centro](#actividades-de-centro). Los
3 tipos por defecto son **Complementaria**, **Extraescolar** y **Otros**; los centros que ya
existían los reciben automáticamente al actualizar, y las actividades que ya estaban registradas
pasan a ser *Complementaria*.

![Administración de los tipos de actividad](img/centro/centro-tipos-actividad.png)

Cada tipo tiene además un **color** opcional (gris si no se le da ninguno) con el que se pinta su
distintivo en la vista de día, las guardias, el panel de inicio, los listados y el tablón. Un tipo
que ya tiene actividades no se puede eliminar (aparece un aviso); desactívalo en su lugar, y dejará
de ofrecerse en las actividades nuevas sin afectar a las existentes. Esta tarjeta solo aparece si las
Actividades están activadas.

