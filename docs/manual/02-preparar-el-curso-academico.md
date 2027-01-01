# Preparar el curso académico

Este capítulo es para quienes administran el centro educativo — normalmente, el **equipo
directivo**. Explica cómo dejar listo un curso académico: profesorado, alumnado, grupos y
tutorías. Con los ficheros de Séneca a mano, todo el proceso lleva menos de media hora, y se
repite una vez al año, al abrir cada curso nuevo.

!!! note "¿El centro todavía no existe en la aplicación?"
    El alta del centro y de la primera cuenta de administración se hace una única vez y se explica
    en [Instalación y puesta en marcha](01-instalacion-y-puesta-en-marcha.md#configuracion-inicial-del-centro-educativo).

## 1. Crear y activar el curso académico

Desde **Centro educativo › Cursos académicos**, crea el curso nuevo (por ejemplo, `2026-2027`) y
márcalo como **activo**. Puedes indicar su fecha de comienzo y la de fin; si las dejas en blanco se
toman del nombre (del 15/09/2026 al 14/09/2027) y los informes las usan como «Todo el curso» (ver
[Cursos académicos](12-administrar-el-centro.md#cursos-academicos)). Solo puede haber un curso activo por centro: es el curso de referencia
para las altas de estudiantes, la oferta formativa, los partes y las sanciones. Los cursos
anteriores no se pierden: quedan disponibles para consulta como histórico (ver
[Cambio de curso académico](03-usar-la-aplicacion.md#cambio-de-curso-academico-administradores)).

Al crear el centro se configuraron automáticamente las conductas contrarias, las medidas
disciplinarias y los métodos de comunicación por defecto. Este es un buen momento para revisarlos
y adaptarlos al plan de convivencia del centro (ver
[Administrar el centro educativo](12-administrar-el-centro.md#catalogos-del-centro)).

## 2. Añadir el profesorado

La vía recomendada es la importación desde Séneca, disponible en
**Centro educativo › Docentes › Importar desde Séneca**:

- Se sube el fichero CSV (texto con valores separados por comas, el formato en el que Séneca
  exporta sus listados) y la aplicación muestra una **vista previa** antes de importar nada. Al
  confirmarla, crea los docentes que no existan (con autenticación externa vía IdEA) y añade al
  curso activo tanto los recién creados como los que ya existieran en el sistema, sin modificar
  los datos de estos últimos (salvo el correo, si no tenían ninguno; ver más abajo).
- Se aceptan ficheros en UTF-8 y en Windows-1252 (la codificación habitual de las exportaciones
  de Séneca).
- Se omiten las filas sin usuario IdEA o sin nombre en la columna «Empleado/a». Los docentes con
  fecha de cese también se importan.

La vista previa ofrece:

![Vista previa de la importación de docentes, con el resumen, las opciones y la acción de cada fila](img/centro/centro-docentes-importar-vista-previa.png)

- Una **lista de los docentes del fichero** con una casilla por docente (todos marcados por
  defecto) y los botones **Seleccionar todo** y **Seleccionar nada**. Cada fila indica qué
  ocurrirá: *Registrar y añadir* (docente nuevo), *Añadir al curso* (ya existía pero no estaba en
  este curso), *Rellenar correo* o *Sin cambios* (estos últimos no se pueden marcar).
- **Importar el correo electrónico** (marcada por defecto): si el fichero trae una dirección
  válida en la columna «Cuenta Google/Microsoft», se guarda como correo del docente **solo si
  todavía no tenía ninguno**; un correo ya existente nunca se sobrescribe. No se asigna una
  dirección que ya use otro docente, ni a un docente que tenga un cambio de correo pendiente de
  verificar: en esos casos la fila lo indica y el docente se importa igualmente, sin correo.
- **Retirar del curso a los docentes que no figuran en el listado** (desmarcada por defecto): al
  activarla se muestra la lista de docentes del curso que no están en el fichero y **no tienen
  ninguna vinculación este curso** (no tutorizan ni imparten en ningún grupo, no tienen guardias
  ni ausencias previstas, no han registrado partes, sanciones ni notas y no tienen un rol en el
  centro: administración, comisión de convivencia, orientación o coordinación de actividades). Se pueden desmarcar los que se
  quieran conservar. Solo se retiran **de este curso**: los docentes siguen existiendo en el
  sistema y en otros cursos. Quien realiza la importación no se ofrece nunca para retirarse.
- **Sustituye a** (columna de cada docente que se incorpora, opcional): si un docente nuevo cubre
  a otro del curso —una baja, una sustitución—, búscalo en la lista con autocompletar (escribe al
  menos 2 letras). Al importar, el nuevo **hereda una copia de todo lo que tenía el sustituido**:
  sus perfiles del centro (comisión de convivencia, orientación y coordinación de actividades), sus
  tutorías, sus materias en cada grupo y sus guardias, con el **tiempo de guardia acumulado**. El
  sustituido conserva lo suyo. **No se heredan los roles generales**: ni el **equipo directivo** ni la
  administración de la plataforma. Si el sustituto/a va a encargarse de eso, añádelo a mano al equipo
  directivo. Más abajo se explica [cómo terminar la sustitución](#terminar-una-sustitucion).
- Solo se aplica lo que está marcado al pulsar **Importar la selección**.

![Panel de docentes que se retirarían del curso al activar la opción de retirada](img/centro/centro-docentes-importar-retirar.png)

También se puede añadir un docente de forma manual, uno a uno, desde el mismo apartado — útil
para altas puntuales durante el curso. Tanto al añadir un docente que ya existe como al registrar
uno nuevo se puede indicar **a quién sustituye** (con el mismo buscador): hereda entonces sus
perfiles, tutorías, materias y guardias, igual que en la importación.

Y para un docente que **ya está en el listado** (por ejemplo, el que llega después a cubrir una
baja), cada fila del listado tiene el botón **Sustituir**: elige con el buscador a qué docente del
curso sustituye y se le copia toda su información, sin quitarle lo que ya tuviera. Aquí se puede
indicar también:

- **Desde el día**: hoy, si no se cambia. Si empezó antes, pon la fecha real para que las guardias que
  haya hecho desde entonces en los tramos heredados cuenten como parte de la sustitución. Se puede
  corregir después, en [Gestionar sustitución](#gestionar-una-sustitucion).
- **Ya se le habían copiado cosas para esta sustitución**: márcalo si ya tenía las guardias, tutorías,
  materias o perfiles del otro docente solo por sustituirle (por ejemplo, porque se le asignaron a mano
  o con una versión anterior). Al terminar se le quitará también lo que tengan en común.

Cada docente solo puede tener un sustituto/a a la vez.

Las [tareas de sanción](04-convivencia-profesorado.md#tareas-de-sancion) que estuvieran por rellenar pasan
al sustituto/a y, mientras dure la sustitución, las nuevas se le piden solo a él o ella.

Si después se le asigna algo más al docente sustituido, repite **Sustituir** con los dos mismos docentes
para copiarle lo que falte al sustituto/a. Lo que se le hubiera quitado durante la sustitución **no se le
devuelve**: un aviso indica cuántas cosas son, y se le pueden asignar a mano.

![Formulario «Sustituir a un docente», con el docente elegido y la fecha desde la que le sustituye](img/centro/centro-docentes-sustituir.png)

#### Gestionar una sustitución {#gestionar-una-sustitucion}

El listado señala en cada fila **quién sustituye a quién y desde cuándo**. En la fila del docente
sustituido, el botón **Gestionar sustitución** abre una pantalla donde se puede:

- **Cambiar la fecha** desde la que le sustituyen. Solo cambia a quién se le cuentan las guardias hechas
  desde ese día: no añade ni quita asignaciones a nadie.
- Ver **qué tiene el sustituto/a y de dónde le viene**:

    | Apartado | Qué contiene | Al terminar |
    |---|---|---|
    | **Heredado** | Lo que tiene por esta sustitución. | Se le quita, salvo lo que necesite para otra sustitución. |
    | **Suyo** | Lo que tiene por su cuenta o se le asignó durante la sustitución. | Lo conserva, salvo lo que se elija al terminar. |
    | **Heredado que ya no tiene** | Lo que se le quitó durante la sustitución. | Se puede quitar también a quien vuelve. |
    | **De otras sustituciones** | Lo que tiene por sustituir también a otra persona (solo aparece si lo hay). | Lo conserva hasta que termine la otra. |

- **[Terminar la sustitución](#terminar-una-sustitucion)**.

![Listado de docentes con la fila de la docente sustituida, el botón «Gestionar sustitución» y la fila de su sustituto](img/centro/centro-docentes-sustituciones.png)

![Pantalla «Gestionar sustitución», con la fecha, lo heredado, lo suyo y lo que ya no tiene el sustituto](img/centro/centro-docentes-gestionar-sustitucion.png)

#### Terminar una sustitución {#terminar-una-sustitucion}

Cuando vuelva el docente sustituido, pulsa **Gestionar sustitución** en su fila. Al final de la pantalla,
en **Terminar sustitución**, revisa lo que se propone:

- **Día en que vuelve**: hoy, si no se cambia. Si volvió antes, pon la fecha real. No puede ser
  posterior a hoy ni anterior al comienzo de la sustitución.
- **Asignado durante la sustitución**: guardias, materias, tutorías o perfiles que se le dieron al
  sustituto/a mientras tanto. Lo que esté marcado **pasa a quien vuelve**; lo demás se lo queda quien lo
  tiene. Ya viene marcado si el sustituto/a no tiene nada más en el curso. El **equipo directivo** no
  aparece: es de la persona.
- **Quitado durante la sustitución**: lo que se le quitó al sustituto/a y el docente que vuelve todavía
  conserva. Márcalo si tampoco debe tenerlo ya, por ejemplo porque cambió el horario.
- **Quitar del curso académico**: los sustitutos que dejan el curso. Ya vienen marcados quienes no tienen
  nada más en él. Conservan su **cuenta** y todo lo que registraron, pueden trabajar en otro centro y se les
  puede volver a añadir. No aparecen quienes tienen otra sustitución en curso, el equipo directivo ni quien
  está haciendo el cambio.

Cada apartado solo se muestra si hay algo que decidir. Al pulsar **Terminar sustitución** y confirmar, el
docente que vuelve:

- recupera su **tiempo de guardia acumulado**, incluido el que se ha hecho en su lugar
  (se explica en [Asignar a alguien](08-ausencias-y-guardias.md#asignar-a-alguien));
- recibe las **tareas de sanción** de sus materias, también las que rellenó el sustituto/a. Si alguna no se
  puede pasar (porque ya no da esa materia, o porque los dos habían rellenado la suya), el sustituto/a
  conserva la materia y sigue en el curso para no perder la tarea, y un aviso lo indica.

Al sustituto/a **se le quitan** los perfiles, tutorías, materias y guardias que se le añadieron; lo que ya
tenía por su cuenta se conserva.

En las sustituciones que empezaron antes de esta versión no se sabe qué se asignó durante ellas: aparece todo
como **Suyo** y hay que repartirlo a mano.

Si se **borra la cuenta** de uno de los dos docentes, la sustitución termina antes. Y si se usa **Quitar del
curso académico** en la fila del sustituto/a sin terminarla, también termina.

![Confirmación antes de terminar la sustitución](img/centro/centro-docentes-terminar-sustitucion.png)

#### Cuando al sustituto/a también le sustituyen {#sustituciones-encadenadas}

Las sustituciones **se apilan**: en la plaza de quien falta ejerce siempre el último en llegar. Por
ejemplo, Ana está de baja y la sustituye Nico; después Nico cae enfermo y llega Quim. En la fila de Quim, pulsa **Sustituir** y elige a **Nico**: Quim hereda lo que
tenga Nico, también lo de Ana, y se le cuenta el tiempo de guardia acumulado de los tres. A partir de ahí:

| Qué ocurre | Qué hay que hacer | Resultado |
|---|---|---|
| Vuelve Nico | **Gestionar sustitución** en la fila de Nico y **Terminar sustitución** | Nico recupera el acumulado y sigue sustituyendo a Ana. A Quim se le quita lo heredado. |
| Vuelve Ana | **Gestionar sustitución** en la fila de Ana y **Terminar sustitución** | Ana recupera el acumulado, incluido lo que hicieron Nico y Quim por ella, y a los dos se les quita lo que heredaron de ella. |
| Nico deja el centro | **Quitar del curso académico** en la fila de Nico | Quim pasa a sustituir **directamente a Ana**, sin perder nada de lo heredado de ella. |

La regla es siempre la misma: cuando vuelve alguien, terminan las sustituciones de todos los que llegaron
después que él, y se propone quitarlos del curso a todos.

En los dos últimos casos, si Nico tenía además algo **por su cuenta** (una guardia o una tutoría propias),
Quim lo sigue cubriendo: su sustitución de Nico continúa hasta que se termine. Las dos se terminan por
separado y en cualquier orden: con cada una se le quita solo lo que le corresponde.

Lo que se le hubiera quitado a Quim antes de que Nico dejara el centro sigue quitado en su sustitución de
Ana: aparece en **Heredado que ya no tiene** y repetir **Sustituir** no se lo devuelve.

Si el docente sustituido **ya no está en el curso**, no tiene fila en el listado: su sustitución se abre
con el botón **Gestionar la sustitución de…**, en la fila de quien le sustituye.

#### Al cambiar de curso {#sustituciones-cambio-de-curso}

Una sustitución es de **un solo curso académico**. Al **establecer otro curso como activo**, las que sigan
abiertas **terminan solas**, igual que si se pulsara **Terminar sustitución** en cada una. Antes se pide
confirmación, indicando cuántas son, porque volver después al curso anterior **no las recupera**. Si alguna
continúa, vuelve a registrarla con **Sustituir** cuando el docente sustituido tenga ya sus tutorías, materias y guardias del curso nuevo.

Hasta la versión 1.49.0, cambiar de curso no las terminaba. Las que quedaron abiertas en un curso que ya no
es el activo **se terminan solas durante la noche**. El sustituto/a pierde entonces los perfiles que heredó
(también el de equipo directivo), salvo los que necesite para otra sustitución del curso activo. Si debe
conservar alguno, vuelve a dárselo a mano.

![Listado de docentes del centro tras la importación](img/centro/centro-docentes.png)

El listado muestra el usuario y el **correo electrónico** de cada docente (con un aviso *Pendiente de
verificar* si ha pedido cambiarlo y aún no lo ha confirmado) y se adapta a tarjetas en pantallas
estrechas. El buscador admite nombre, apellidos, usuario o correo.

!!! info "Cómo exportar el fichero desde Séneca"
    Con el perfil de Dirección: **Personal › Personal del centro › Exportar datos** (formato
    CSV). El importador usa las columnas «Empleado/a» y «Usuario IdEA» y, si existe, «Cuenta
    Google/Microsoft»; el resto se ignora.

## 3. Importar el alumnado (y la oferta formativa, de paso)

Aquí está el mayor ahorro de tiempo: al importar el alumnado desde
**Centro educativo › Estudiantes › Importar CSV**, la aplicación **crea automáticamente los
cursos y grupos** que aparecen en el fichero de Séneca. No hace falta preparar nada antes.

Se sube el fichero CSV y la aplicación muestra una **vista previa** con todo lo que va a hacer
—altas, actualizaciones y cursos o grupos nuevos— antes de confirmar nada. Los grupos y cursos
por crear se identifican claramente y se pueden desmarcar los que no se quieran crear en ese
momento. Igual que con el profesorado, se aceptan ficheros en UTF-8 y en Windows-1252.

![Listado de estudiantes del centro tras la importación](img/centro/centro-estudiantes.png)

!!! info "Cómo exportar el fichero desde Séneca"
    Con el perfil de Dirección: **Alumnado › Alumnado del centro › Exportar datos** (formato CSV).

### Qué se importa

El importador lee directamente el fichero que genera Séneca, sin necesidad de modificarlo.

**Columnas obligatorias** (si falta alguna, la importación se cancela):

| Columna Séneca | Dato importado |
|---|---|
| `Estado Matrícula` | Filtro: las filas con valor no vacío se omiten |
| `Nº Id. Escolar` | NIE del estudiante (identificador único) |
| `Nombre` | Nombre |
| `Primer apellido` | Primer apellido |
| `Segundo apellido` | Segundo apellido |
| `Unidad` | Nombre del grupo |
| `Curso` | Nombre del curso al que pertenece el grupo |

**Columnas opcionales** (se importan si están presentes; si no, ese dato se deja sin cambios en
los registros existentes):

| Columna(s) Séneca | Campo en la aplicación |
|---|---|
| `Nombre Primer tutor` + `Primer apellido Primer tutor` + `Segundo apellido Primer tutor` | Nombre completo del tutor/a 1 |
| `Correo Electrónico Primer tutor` | Correo electrónico del tutor/a 1 |
| `Teléfono Primer tutor` | Teléfono de contacto 1 |
| `Nombre Segundo tutor` + `Primer apellido Segundo tutor` + `Segundo apellido Segundo tutor` | Nombre completo del tutor/a 2 |
| `Correo Electrónico Segundo tutor` | Correo electrónico del tutor/a 2 |
| `Teléfono Segundo tutor` | Teléfono de contacto 2 |
| `Teléfono` | Teléfono de contacto 3 (teléfono del estudiante) |
| `Observaciones de la matrícula` | Observaciones |

El nombre de los tutores legales se compone automáticamente en formato
«Apellido1 Apellido2, Nombre». Si el NIE ya existe en la base de datos, se actualizan el nombre
completo y todos los campos opcionales presentes en el fichero.

### Un mismo grupo en varios cursos

Si el mismo nombre de grupo aparece en el fichero asociado a varios cursos distintos —el caso
típico son los grupos mixtos de Bachillerato—, la vista previa muestra una sección especial donde
se elige a qué curso asignar ese grupo, o se escribe un nombre de curso diferente. Por ejemplo: la
unidad «1º BACH-MX» aparece en «1º Bachillerato (Ciencias)» y en «1º Bachillerato (Humanidades y
Ciencias Sociales)»; se puede resolver escribiendo simplemente «1º Bachillerato».

![Vista previa de importación con un grupo de nombre ambiguo](img/centro/centro-importar-preview.png)

## 4. Asignar las tutorías de grupo

Con el alumnado ya importado, conviene indicar qué docentes ejercen la tutoría de cada grupo.
Esta asignación determina, entre otras cosas, qué docentes ven los partes y sanciones de su grupo
(ver [Permisos de un vistazo](15-permisos-de-un-vistazo.md)).

Se hace desde **Centro educativo › Oferta formativa**: al seleccionar un grupo, aparece debajo su
panel de detalle, donde se asignan los tutores/as.

Mientras haya grupos sin tutoría, la Oferta formativa lo avisa con un cuadro ámbar sobre las columnas
(«Hay 3 grupos sin tutoría»). Se **despliega** con **Ver los grupos** y muestra los grupos pendientes
agrupados por curso; pulsar uno abre directamente su panel de detalle para asignar el tutor o la tutora, y
el aviso desaparece solo cuando el último grupo la tiene. Solo se muestra al ver el curso activo. La
[lista de inicio de curso](#lista-de-comprobacion-de-inicio-de-curso) cuenta también este paso.

![Aviso desplegado de grupos sin tutoría en la oferta formativa](img/centro/centro-oferta-sin-tutoria.png)

## 5. Indicar quién imparte clase en cada grupo (opcional)

El último paso es opcional: registrar qué profesorado da clase en cada grupo, importando desde
**Centro educativo › Docentes › Importar asignaciones a grupos** el fichero de Séneca:

- Se usan las columnas «Unidad» (grupo) y «Profesor/a» (nombre en formato «Apellidos, Nombre»).
- El docente se busca por nombre y apellidos exactos, y el grupo por nombre exacto, los dos entre los
  del curso activo; los que no coincidan se listan como no encontrados y esa fila se omite.
- Si hay varios grupos con el mismo nombre en cursos distintos, se distinguen por la columna «Curso»
  del fichero. Si no la trae, o si dos docentes se llaman igual, esas filas se omiten y se avisa para
  asignarlos a mano.
- Es imprescindible haber importado antes el profesorado (paso 2), para que los nombres del
  fichero puedan encontrarse.

!!! note "¿Por qué conviene hacerlo?"
    La aplicación funciona sin esta asignación, pero los docentes que no estén asignados a ningún
    grupo no verán las sanciones de sus estudiantes en la sección Inicio.

!!! info "Cómo exportar el fichero desde Séneca"
    Con el perfil de Dirección: **Personal › Personal del centro › Materia y grupos ›
    Unidad: Cualquiera › Exportar datos** (formato CSV).

## Traer tramos, cursos y ubicaciones del XML de horarios de Séneca

Si el centro genera los horarios en Séneca, su **exportación de horarios en XML** ahorra teclear tres
catálogos: los **tramos horarios**, los **cursos con sus grupos** (las unidades) y las
**ubicaciones** (las dependencias: aulas, laboratorios, gimnasio…). Se importa desde
**Centro educativo › Importar de Séneca** (el mismo botón está en las pantallas de Oferta formativa,
Tramos horarios y Ubicaciones) y solo está disponible en el curso activo.

El fichero **no trae el horario de cada docente** (quién da qué y cuándo), ni el alumnado, ni el
profesorado con su usuario IdEA: para eso están las otras importaciones.

1. Sube el fichero XML y pulsa **Ver contenido**.
2. La vista previa tiene tres bloques, cada uno con sus casillas, un contador de lo marcado y los
   botones **Todo** y **Nada**. Si no quieres importar un bloque, déjalo entero sin marcar.
    - **Tramos horarios.** Elige la **jornada** (el fichero suele traer la de los días previos al
      inicio de las clases y la del curso normal, marcada por defecto), los **tramos** de esa jornada
      y los **días de la semana** (de lunes a viernes) en que se crean.
    - **Cursos y grupos.** Cada curso con sus unidades como grupos. Marcar un curso marca sus
      grupos, y marcar un grupo marca también su curso.
    - **Ubicaciones.** Las dependencias se guardan en una categoría existente o en una nueva, con
      el nombre que escribas. Vienen sin marcar los aseos, almacenes e instalaciones, que rara vez
      son el lugar de unos hechos.
3. Lo que ya existe (mismo nombre, o el mismo tramo en el mismo día) aparece con la etiqueta
   **Ya existe** y no se duplica ni se modifica. **Nunca se borra nada.**
4. Pulsa **Importar lo seleccionado**: un mensaje resume cuántos tramos, cursos, grupos y
   ubicaciones se han creado.

![Vista previa de la importación del XML de horarios de Séneca](img/centro/centro-importar-seneca.png)

!!! info "Cómo exportar el fichero desde Séneca"
    En el módulo de **Horarios** (perfil de Dirección o jefatura de estudios), opción de
    **Exportación de horarios** a XML.

## La oferta formativa a mano

Si se prefiere no usar la importación (o hay que hacer retoques después), la oferta formativa
—el catálogo de cursos y grupos del año activo— se gestiona desde
**Centro educativo › Oferta formativa**, con un editor en dos columnas: la izquierda muestra los
cursos y, al seleccionar uno, la derecha muestra sus grupos. Al seleccionar un curso o un grupo
aparece su formulario de edición debajo. Los cambios se aplican al instante, sin recargar la
página.

1. Pulsa «Añadir» bajo la lista de cursos para crear uno nuevo (por ejemplo, «1º ESO»).
2. Selecciona el curso recién creado; la columna derecha muestra sus grupos (vacía al principio).
3. Pulsa «Añadir» en la sección de grupos para crear los grupos del curso (por ejemplo, 1ºESO-A,
   1ºESO-B).
4. Al seleccionar un grupo aparece su formulario de edición: aquí se asignan tutores/as y
   docentes.

!!! warning "Quitar una materia que tiene tareas de sanción"
    Una materia de un docente en un grupo (en el formulario del grupo o en
    **Centro educativo › Docentes › Materias y grupos**) puede tener ya tareas de sanción
    asociadas. En ese caso, al pulsar eliminar no se borra nada: la aplicación avisa de cuántas
    tareas hay y pide confirmación. Si se confirma con **Eliminar materia y tareas**, se borran
    también esas tareas, con su contenido y adjuntos, y no se pueden recuperar.

!!! warning "Los nombres deben coincidir con Séneca"
    Si creas los grupos a mano, su nombre debe coincidir exactamente con la columna «Unidad» de
    Séneca; de lo contrario, la importación de estudiantes no podrá asignar cada estudiante a su
    grupo.

## Lista de comprobación de inicio de curso {#lista-de-comprobacion-de-inicio-de-curso}

La aplicación lleva esta misma lista dentro: **Centro educativo › Inicio de curso**. Evalúa el **curso
activo** y marca sola los pasos que puede detectar a partir de los datos —curso activo, profesorado
importado, alumnado y grupos, tutorías en todos los grupos, asignaciones docente-grupo, tramos horarios,
días no lectivos y perfiles— y cada paso lleva un botón **Ir** a su pantalla. Dos pasos no se pueden
detectar porque lo de serie siempre existe: **revisar conductas, medidas y métodos de comunicación** y
**revisar los ajustes y plantillas de informes**; los confirmas tú con **Marcar como revisado** (y puedes
quitar la marca). La lista distingue los pasos **imprescindibles** de los opcionales —los tramos horarios
pasan a ser imprescindibles si el centro usa la sección de Ausencias y guardias— y muestra el progreso.
Cada curso nuevo empieza con la lista limpia.

![Lista de comprobación de inicio de curso con el progreso](img/centro/centro-inicio-de-curso.png)

Mientras falten pasos imprescindibles, el equipo directivo ve en el **Inicio** una tarjeta «Prepara el
curso» con el progreso y el siguiente paso; desaparece sola cuando está todo hecho. Sin curso activo
(justo al empezar) la tarjeta ya está ahí para recordar el primer paso: crearlo.

![Tarjeta «Prepara el curso» del Inicio](img/inicio/tarjeta-inicio-de-curso.png)

Esta es la lista completa:

1. Curso académico creado y marcado como **activo**.
2. Conductas, medidas y métodos de comunicación revisados y adaptados al plan de convivencia.
3. Profesorado importado desde Séneca.
4. Alumnado importado (la oferta formativa se crea sola).
5. Tutorías asignadas en todos los grupos.
6. Asignaciones docente-grupo importadas (opcional, pero recomendable).
7. Perfiles de **comisión de convivencia**, **orientación** y **coordinación de actividades** asignados (ver
   [Administrar el centro educativo](12-administrar-el-centro.md#perfiles)).
