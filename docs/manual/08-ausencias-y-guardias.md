# Ausencias y guardias

Este capítulo es para todo el profesorado: dejar organizado el trabajo de las clases cuando se
sabe que se va a faltar, y consultar quién cubre cada tramo en las guardias.

## Ausencias {#ausencias}

La sección **Ausencias** del menú lateral permite a cualquier docente dejar organizado el trabajo
de sus grupos cuando sabe que va a faltar: qué debe trabajarse en cada clase afectada, con las
instrucciones y el material necesarios para quien la cubra.

Cada ausencia es un **rango de fechas** (por ejemplo, los días de una baja o de un permiso) y
contiene una o varias **actividades**: una por cada clase que se ve afectada, con su propio tramo
horario, grupo y descripción.

Una ausencia es **privada**: solo quien la registra puede editarla o eliminarla, y solo mientras no
haya pasado su fecha de fin (después queda **bloqueada** para ese docente, aunque sigue pudiendo
consultarla). Ningún otro docente tiene acceso a las ausencias de otra persona, ni siquiera si
comparte grupo con quien las registró. Los administradores globales y los de centro son la
excepción: tienen acceso completo —crear, consultar, editar y eliminar— a las ausencias de
cualquier docente del curso, sin que el bloqueo por fecha les afecte (ver
[Permisos de un vistazo](15-permisos-de-un-vistazo.md#ausencias)).

Si quien accede es administrador (global o de centro) y además pertenece al curso académico
visualizado, la sección muestra dos pestañas:

- **Mis ausencias** — las propias, igual que para cualquier docente.
- **Ausencias del centro** — todas las registradas en el curso, con filtros por fecha (hoy o un
  rango) y por docente, ordenadas por fecha de fin de más reciente a más antigua. El filtro de
  docente solo ofrece a quienes tienen alguna ausencia registrada en el curso visualizado.

Un administrador que no pertenezca al curso (por ejemplo, solo administra el centro pero no da
clase) ve directamente el listado de ausencias del centro, sin pestañas.

### Registrar una ausencia

![Formulario de nueva ausencia](img/ausencias/ausencia-nueva.png)

1. Pulsa **Nueva ausencia** en la esquina superior derecha del listado.
2. Si quien registra es administrador, elige primero el **docente** para el que se registra la
   ausencia (por defecto, uno mismo).
3. Indica la **fecha de inicio** y la **fecha de fin** del periodo en el que se estará ausente.
   Ambas son obligatorias y la fecha de fin no puede ser anterior a la de inicio.
4. Si la ausencia ya está cubierta por un **sustituto/a**, marca **Existe docente sustituto/a**
   (se puede marcar o desmarcar también al editarla). Una ausencia con sustituto/a **no se
   muestra** en el calendario, la vista de día, las guardias ni el tablón, y **no se piden
   actividades** para el alumnado (el botón *Nueva actividad* desaparece); solo aparece, con la
   etiqueta *Con sustituto/a*, en el listado de ausencias de quienes pueden verla: su docente y los
   administradores. Si su [sustitución](02-preparar-el-curso-academico.md#terminar-una-sustitucion) está
   registrada en el listado de docentes, no hace falta marcarlo: los días que dura cuentan como
   cubiertos, y la ausencia solo se muestra los que queden fuera de ella.
5. Guarda: se abre el detalle de la ausencia, todavía sin actividades.

### Añadir actividades

![Formulario de nueva actividad](img/ausencias/actividad-nueva.png)

Desde el detalle de la ausencia, pulsa **Nueva actividad** para indicar qué hacer en una de las
clases afectadas:

1. **Fecha** — debe estar dentro del rango de la ausencia; por defecto se sugiere la fecha de
   inicio de esta.
2. **Tramo horario** — uno de los tramos del centro cuyo día de la semana coincida con la fecha
   elegida; la lista se actualiza automáticamente al cambiar la fecha.
3. **Grupo o asignatura** (opcional) — puede marcarse más de uno de los grupos o asignaturas que
   imparte quien registra la actividad, si la misma instrucción sirve para varias clases del mismo
   tramo.
4. **Aula** (opcional) — dónde espera el alumnado. Se muestra junto al grupo en el
   [modo tablón](11-calendario-actividades-y-tablon.md#pantalla-hoy).
5. **Descripción** — instrucciones para quien cubra la clase, con formato de texto enriquecido.
   Es obligatoria.
6. **Adjuntar ficheros** (opcional) — fichas de trabajo, presentaciones u otro material de apoyo.
   Se pueden seleccionar varios ficheros a la vez, de hasta 10 MB cada uno (límite configurable) y 50 MB en total por envío; los formatos admitidos
   son PDF, imágenes (PNG, JPG, GIF), documentos de Word, Excel, PowerPoint y OpenDocument, texto
   plano y ZIP.
   Un fichero que supere el tamaño máximo o no esté en un formato admitido se rechaza, indicando el
   motivo, sin afectar al resto de la actividad. El aviso aparece ya al elegir el fichero, antes de
   guardar:

   ![Aviso de un adjunto que supera el tamaño máximo](img/ausencias/adjunto-demasiado-grande.png)

Una misma ausencia puede tener tantas actividades como clases afectadas, incluso varias el mismo
día si hay más de un tramo horario implicado. Un docente ausente que no registra ninguna actividad
un día aparece, en el tablón, en todos los tramos horarios de ese día.

### Consultar, editar y eliminar

![Detalle de una ausencia con una actividad y su adjunto](img/ausencias/ausencia-detalle.png)

El listado de **Ausencias** muestra las propias (o las del centro, en la pestaña
correspondiente), con sus fechas y el número de actividades de cada una. Su detalle reúne todas
las actividades en orden cronológico, cada una con su tramo horario, grupo, descripción y, si los
tiene, los ficheros adjuntos disponibles para descargar junto a su tamaño.

Quien registró la ausencia puede editar sus fechas (siempre que el nuevo rango siga cubriendo
todas sus actividades), editar o eliminar cualquiera de sus actividades, y eliminar la ausencia
completa, siempre que no haya pasado ya su fecha de fin. Eliminar una ausencia elimina también
todas sus actividades y ficheros adjuntos; es una acción irreversible que pide confirmación.

Al editar una actividad ya existente, cada fichero adjunto puede marcarse individualmente para
eliminarlo, además de poder añadir otros nuevos.

!!! note "Los adjuntos no se conservan indefinidamente"
    Pasado un número de días configurable desde la fecha de la actividad (ver
    [Ausencias](13-administrar-la-plataforma.md#ausencias)), una tarea programada elimina
    automáticamente sus ficheros adjuntos para no acumular documentos obsoletos. La actividad y su
    descripción no se ven afectadas: queda una nota al final indicando qué fichero se eliminó, y
    cuándo.

## Guardias {#guardias}

Cuando un docente cubre una guardia (un tramo horario en el que figura como guarda), la sección
**Mis guardias** del menú lateral —**Guardias** a secas para quien administra el centro— reúne todo
lo que necesita saber para esa clase: qué docentes del tramo están ausentes, qué actividad dejaron
encomendada (con sus adjuntos) y qué estudiantado sancionado hay ese día para poder entregarle sus
tareas pendientes.

La sección es visible para cualquier docente que tenga guardia en algún tramo horario del curso
visualizado —no hace falta que sea precisamente ese día— y para los administradores del centro, que
ven además **todos** los tramos, no solo los propios (ver
[Permisos de un vistazo](15-permisos-de-un-vistazo.md#guardias)).

La cabecera muestra el día activo, precedido de «Hoy: » cuando corresponde a la fecha actual, junto
con dos flechas para navegar al día anterior y siguiente. Si el día visualizado es hoy, el tramo
horario en curso se resalta automáticamente, igual que en el modo tablón de las pantallas de sala de
profesores. Cuando hay más de un tramo ese día, o alumnado sancionado que mostrar, un grupo de
botones al principio de la página permite saltar directamente a cada tramo y a **Alumnado
sancionado**.

![Bloque de un tramo horario con el profesorado de guardia y las ausencias de esa hora](img/guardias/guardias-tramo.png)

Para cada tramo horario se muestran, una detrás de otra:

- **Profesorado de guardia** — el nombre completo de cada docente asignado a ese tramo, o un aviso
  si no hay ninguno. No figura quien ese día tiene una [ausencia con docente
  sustituto/a](#registrar-una-ausencia). Quien administra el centro ve además, junto al título del tramo, un botón para
  modificar sus datos (nombre, horario y día, y la propia asignación de docentes de guardia), que
  abre el editor de [tramos horarios](12-administrar-el-centro.md#tramos-horarios) con ese tramo ya
  seleccionado.
- **Puestos y coberturas** — el reparto de quién cubre cada clase y cada puesto rotatorio, con sus
  minutos; se explica [más abajo](#repartir-las-guardias).
- **Actividades en este tramo** — las [actividades de centro](11-calendario-actividades-y-tablon.md#actividades-de-centro)
  que coinciden con el horario del tramo y que puedes ver; solo aparece si hay alguna.
- **Ausencias** — el docente ausente y, si dejó una actividad registrada para ese tramo, su
  descripción completa junto con los ficheros adjuntos disponibles para descargar. Si no dejó
  actividad, aparece un aviso indicándolo.
- **Alumnado sancionado** — a diferencia de las ausencias, esta subsección aparece una sola vez al
  final de la página (no se repite en cada tramo), agrupada por grupo. Cada estudiante muestra su
  nombre completo y las fechas de la sanción; un desplegable permite consultar, materia por materia,
  el estado de su tarea de sanción, el trabajo asignado y sus adjuntos.

Cuando hay varios ficheros que descargar juntos, aparece además un botón que los agrupa en un único
archivo ZIP:

- Junto al título **Ausencias** de cada tramo, si al menos una actividad de ese tramo tiene
  adjuntos: descarga los adjuntos de **todas** las actividades del tramo ese día, en carpetas
  separadas por docente.
- Junto a la descripción de una actividad, cuando tiene más de un adjunto: descarga solo los suyos.
- Junto a cada sanción del listado de alumnado sancionado, si alguna de sus tareas tiene adjuntos:
  descarga los adjuntos de **todas** las tareas de esa sanción, en carpetas separadas por materia.

![Alumnado sancionado con el desplegable de una tarea abierto](img/guardias/guardias-alumnado-sancionado.png)

### Repartir las guardias: quién cubre qué {#repartir-las-guardias}

Además de informar, **Mis guardias** sirve para **repartir y anotar** quién cubre cada cosa durante
el tramo. En cada tramo, el bloque **Puestos y coberturas** reúne una tarjeta por cada:

- **clase a cubrir** — la de cada docente ausente que dejó una actividad para ese tramo, y las que se
  den de alta a mano (más abajo);
- **puesto rotatorio** habilitado en el tramo (Biblioteca, Aula de convivencia…): los define la dirección
  en [Puestos de guardia](12-administrar-el-centro.md#puestos-de-guardia).

![Reparto de un tramo: una tarjeta por clase a cubrir y por puesto, con su estado](img/guardias/guardias-reparto-tarjetas.png)

Cada tarjeta indica su estado: **Cubierto**, **Faltan X min** (hay quien la cubre solo parte del tramo)
o **Sin cubrir**. Los puestos solo avisan si necesitan alguna persona; la dirección fija cuántas por
puesto y, con 0, nunca avisan.

#### Asignar a alguien

El botón **Asignar** abre, dentro de la propia tarjeta, la lista del profesorado de guardia de ese
tramo ese día, **de menos a más tiempo acumulado**. El primero es el **recomendado**; un toque sobre
cualquiera lo asigna por el tiempo que falta por cubrir (todo el tramo si no hay nadie).

![Panel de asignar con el profesorado de guardia ordenado y el recomendado primero](img/guardias/guardias-reparto-asignar.png)

El orden y el recomendado se calculan así:

1. **Menos tiempo acumulado** en ese mismo tramo semanal (por ejemplo, los lunes de 3ª hora) a lo largo
   del curso, y **solo del mismo tipo de puesto**: las aulas a cubrir cuentan aparte de la Biblioteca,
   que cuenta aparte del Aula de convivencia. Debajo de cada nombre se ve también el total del curso,
   como dato.
2. A igualdad, quien **lleva más tiempo sin turno** (o no lo ha tenido nunca): así la rotación es real.
3. Si sigue el empate, el orden alfabético.

La dirección puede [compensar minutos](#compensar-minutos) a quien se ha quedado atrás por una ausencia.

Quien ya no tiene tiempo libre en el tramo aparece al final como **Completo**. No figuran el
profesorado ausente ese día, ni quien tiene una ausencia con sustituto o alguien que le sustituya en el
curso.

Cuando un docente [sustituye a otro](02-preparar-el-curso-academico.md#terminar-una-sustitucion), ocupa
su lugar en el turno: **se le cuenta el tiempo que el otro llevaba acumulado** en cada tramo y tipo de
puesto. Al terminar la sustitución, ese tiempo vuelve al docente sustituido, junto con el que haya hecho
su sustituto/a en esas guardias. Esto solo afecta al orden: el **informe de guardias** sigue diciendo
quién hizo cada una. Las guardias ya asignadas para días futuros no se mueven: revísalas al empezar o
terminar una sustitución.

#### Minutos y turnos

Al tocar el nombre de quien está asignado se abre el ajuste de **minutos**: botones **−** y **+** de 5
en 5 y valores rápidos (el tramo entero, 30, 25, 20, 15, 10 y 5), además de **Quitar**. Los minutos
son siempre múltiplos de 5 y **nadie puede sumar, entre todos sus puestos, más minutos que los del
tramo** (la duración del tramo redondeada hacia abajo a un múltiplo de 5: un tramo de 53 minutos admite
50). Si se intenta, el aviso dice cuántos le quedan.

![Ajuste rápido de los minutos de una asignación](img/guardias/guardias-reparto-minutos.png)

Para **turnarse**, se reducen los minutos de la primera persona y se pulsa **Añadir otra persona**,
que recibe lo que falta. También pueden coincidir **varias personas a la vez** en un mismo puesto.
Lo anotado vale lo mismo como **previsto** que como **realizado**: se corrige cuando haga falta y cada
cambio queda en el historial.

![Un puesto cubierto por dos personas que se turnan](img/guardias/guardias-reparto-turnos.png)

#### Cubrir una clase sobrevenida

Si hay que cubrir una clase que no aparece (una baja de última hora, un docente que se va a mitad de la
mañana), **Cubrir una clase** la da de alta con el docente ausente, los grupos, el aula y una nota,
todo opcional. Los docentes ausentes ese día que todavía no tienen tarjeta salen como botones sobre
ella: un toque crea su clase. Una clase dada de alta a mano se puede quitar mientras no tenga a nadie
asignado.

![Formulario para cubrir una clase sobrevenida](img/guardias/guardias-reparto-clase.png)

#### Quién puede anotar y hasta cuándo

- **Anotan y cambian** quienes tienen guardia en el tramo ese día, y la dirección y los administradores.
- El profesorado puede hacerlo **el día de la guardia, los días futuros** (para planificar) **y hasta el
  siguiente día lectivo**; después la pantalla queda en solo lectura para ellos. La dirección puede
  modificarlo siempre.
- Solo la **dirección** puede añadir a un docente que no tiene guardia en el tramo como **refuerzo**
  para ese día: aparece entre los candidatos, con la etiqueta *Refuerzo*, y cuenta en su acumulado.
- Cuando dos personas anotan a la vez, la aplicación respeta el tope de minutos de cada docente: la
  segunda recibe el aviso en lugar de pasarse.
- La pantalla se **actualiza sola** cada pocos segundos cuando se mira el día de hoy.

#### Compensar minutos a un docente {#compensar-minutos}

Quien vuelve de una ausencia corta, sin sustituto, lleva menos tiempo acumulado que sus compañeros y le
tocarían todos los turnos hasta alcanzarlos. Para evitarlo, la **dirección** y los administradores tienen
en cada tramo el botón **Compensar minutos**:

1. Elige a un docente con guardia en el tramo. Quien está sustituido no aparece: es su sustituto/a quien
   ocupa el turno.
2. En cada categoría (las **aulas** y cada **puesto** habilitado) se ve lo que lleva, el **mínimo de sus
   compañeros** y los minutos que se le añadirán. Se propone lo que le falta para llegar a ese mínimo;
   puedes subirlo o bajarlo de 5 en 5.
3. Escribe el **motivo**, que es obligatorio, y pulsa **Añadir compensación**.

![Formulario «Compensar minutos» con lo que lleva la docente, el mínimo de sus compañeros y los minutos propuestos](img/guardias/guardias-compensar.png)

- Cuenta **desde el día que se esté viendo** y solo en **ese tramo semanal** (por ejemplo, los lunes a 3ª
  hora). Si el docente tiene guardia en varios tramos, hay que hacerlo en cada uno.
- Solo cambia el **orden del reparto**. Al asignar se indica qué parte del tiempo es de compensación, y el
  [informe de guardias realizadas](#informe-de-guardias-realizadas) no la suma.
- En el historial del tramo aparece como **Compensación**, con los minutos y quién la puso. El **motivo
  solo lo leen la dirección y los administradores**.
- Debajo del formulario están las **compensaciones en vigor** del tramo, con el botón **Anular**. Para
  corregir una, anúlala y añade otra. La anulación también queda en el historial.

- Solo sirve para **añadir** minutos, no para quitarlos: el mínimo es 0 y el máximo, 3000 por categoría.

![Compensación en vigor, con el botón «Anular», y su línea en el historial](img/guardias/guardias-compensar-historial.png)

##### Ejemplo práctico {#ejemplo-compensar-minutos}

Ana, Beto y Carla tienen guardia los lunes a 3ª hora, un tramo de 55 minutos, y cada lunes uno de los tres
atiende la Biblioteca. Ana hace la primera guardia y después falta **seis lunes seguidos** por una
enfermedad, sin sustituto. Mientras tanto, Beto y Carla se turnan y hacen tres guardias cada uno. Cuando
Ana vuelve, la Biblioteca está así:

| Docente | Acumulado al volver Ana | Con la compensación propuesta |
|---|---|---|
| Ana | 55 min | **165 min** (110 de compensación) |
| Beto | 165 min | 165 min |
| Carla | 165 min | 165 min |

**Sin compensar**, Ana sería la recomendada **dos lunes seguidos**, hasta igualar a sus compañeros. Y no
solo en la Biblioteca: le pasaría lo mismo en las aulas y en cada puesto en el que se haya quedado atrás.

**Con la compensación**, la jefatura de estudios:

1. Abre en **Guardias** el lunes en que vuelve Ana, va al tramo de 3ª hora y pulsa **Compensar minutos**.
2. Elige a Ana. En la Biblioteca se lee «Lleva 55 min · mínimo de sus compañeros: 165 min», y se proponen
   **110 minutos**.
3. Escribe el motivo, por ejemplo «Reincorporación tras una ausencia sin sustituto», y pulsa **Añadir
   compensación**.

Los tres quedan igualados y vuelve la rotación normal: uno de cada tres lunes para cada uno. En el empate
va primero quien lleva más tiempo sin turno, así que **el primer lunes todavía le toca a Ana**, y los
siguientes a Beto y a Carla. Si se prefiere que no empiece ella, basta con **subir la propuesta 5 minutos**
(115 en lugar de 110): empezarán sus compañeros y Ana irá la tercera.

También se puede **bajar la propuesta**, por ejemplo si se acuerda que Ana recupere solo una de las dos
guardias: con 55 minutos en lugar de 110 se queda a una guardia de sus compañeros.

!!! tip "¿Compensar o sustituir?"
    Si alguien cubre al docente ausente, no hace falta compensar: registra la
    [sustitución](02-preparar-el-curso-academico.md#terminar-una-sustitucion). El sustituto/a ocupa su
    turno y, al terminarla, el docente recupera el tiempo acumulado con lo que se haya hecho en su lugar.

#### Historial

**Historial** muestra, para ese tramo y día, **quién anotó cada cosa y qué cambió** (asignaciones,
cambios de minutos, altas y bajas de clases, compensaciones), con la hora. Lo ve quien tiene guardia en el tramo, la
dirección y los administradores. Es independiente del
[registro de actividad](13-administrar-la-plataforma.md#registro-de-actividad), que solo consulta la
administración.

![Historial de cambios de un tramo](img/guardias/guardias-reparto-historial.png)

La [ficha de la ausencia](#consultar-editar-y-eliminar) muestra, bajo cada actividad, quién la cubrió
y cuántos minutos («**Cubierta por:** Ana (30 min), Beto (25 min)»).

![Ficha de una ausencia con quién cubrió cada actividad](img/guardias/guardias-ausencia-cubierta.png)

### Informe de guardias realizadas {#informe-de-guardias-realizadas}

Los administradores del centro disponen, en **Centro educativo › Informes**, del informe **Guardias
realizadas**: los minutos de guardia de cada docente en un rango de fechas (por defecto, el curso
entero), con dos tablas:

- **Por docente y tipo de puesto** — las aulas que cubrió y cada puesto rotatorio, con el total;
- **Por docente y mes**.

Arriba se resumen el tiempo total anotado, los docentes con guardias y la media por docente.
**Exportar a hoja de cálculo** descarga un Excel con una fila por docente y mes, una fila de total por
docente y los minutos de cada tipo de puesto (más el total en minutos y en horas), pensado para filtrarlo
o hacer una tabla dinámica.

![Informe de guardias realizadas por docente, tipo de puesto y mes](img/guardias/guardias-informe.png)

La ficha rápida *Repartir y anotar las guardias* (`docs/cheatsheets/ficha-repartir-guardias.pdf`) resume
el flujo en una página, pensada para consultarla desde el móvil.


## Alumnado expulsado {#alumnado-expulsado}

Cuando se expulsa a un estudiante de clase, ¿adónde va y quién lo sabe? La sección **Alumnado
expulsado** responde a las dos preguntas: el docente que expulsa indica en el parte el **destino**
(el aula de convivencia, una sala de reflexión…), y quien atiende ese destino ve en su móvil a quién
se espera, anota si ha llegado y deja constancia de cómo ha ido. Un destino no es más que un
[puesto de guardia](12-administrar-el-centro.md#puestos-de-guardia) marcado como **destino de
expulsión**, así que el profesorado que lo atiende es el que tiene asignado ese puesto en el
[reparto de las guardias](#repartir-las-guardias); no hay que gestionar nada nuevo.

Hay dos maneras de que se espere a un alumno en un destino:

- **Un parte con expulsión y destino**: se le espera ese día.
- **Una sanción cuya medida lleva a un destino**: se le espera todos los días lectivos del rango de
  fechas de la sanción, desde que se ha notificado a la familia. Se configura en la
  [medida disciplinaria](06-convivencia-administracion.md#medidas-disciplinarias) (campo *Destino de
  expulsión*) y los centros nuevos ya traen dos medidas de «Atención educativa en el aula de
  convivencia».

Nadie tiene que dar de alta nada: la lista de esperados se calcula sola a partir de los partes y las
sanciones, y una visita solo se registra cuando quien atiende el destino actúa.

### La pantalla del destino

**Alumnado expulsado**, en el menú lateral, la ven la dirección y el profesorado con guardia. Muestra
**un destino por pestaña** (la dirección los ve todos; el resto, solo los que tiene asignados ese
día) y permite pasar de un día a otro con las flechas. Para cada alumno hay una tarjeta con su grupo,
quién lo expulsó y a qué hora, y las **tareas que dejó el docente**, y debajo los botones:

![Pantalla de un destino de expulsión con los alumnos esperados, uno presente y uno que no se ha presentado](img/expulsiones/expulsiones-pantalla.png)

- **Ha llegado** — anota la hora de llegada. Si ya constaba como ausente, **Ha llegado ahora** lo corrige.
- **No se ha presentado** — avisa al docente que lo expulsó y a la tutoría del grupo con una notificación
  en la aplicación (no se envía correo).
- **Sale** — cuando el alumno se va (a su aula, a casa…). **Deshacer** devuelve la tarjeta a su estado
  anterior.
- **Tareas y notas** — marca si ha hecho las tareas (*Sí / No / Sin dato*; lo que marques se refleja en el
  parte) y deja observaciones sobre cómo ha ido.
- **Cambiar de destino** — lo manda a otro destino de expulsión (el parte pasa a decir el nuevo).
- **Añadir alumno** — para quien llega sin que nadie lo haya enviado: se busca por nombre y se anota.

![Tarjeta con el panel de tareas y observaciones abierto](img/expulsiones/expulsiones-tareas.png)

La pantalla está pensada para el **móvil**: los botones son grandes y se **actualiza sola cada 15
segundos** cuando se mira el día de hoy, de modo que dos personas pueden atender el mismo destino sin
pisarse (si lo hacen a la vez, solo se registra una visita).

!!! note "Quién puede anotar y hasta cuándo"
    Anotan quienes tienen asignado el destino ese día en las guardias y la dirección. El profesorado puede
    corregir **ese día y el siguiente día lectivo**; después la pantalla queda en solo lectura y solo la
    dirección puede cambiarla. Los alumnos que siguen «presentes» al acabar el día se cierran solos esa
    noche, sin inventar una hora de salida.

### Desde el parte

En el [formulario del parte](04-convivencia-profesorado.md#registrar-un-nuevo-parte), al marcar que el
alumno fue expulsado aparece **Adónde va el alumno** con los destinos activos del centro y, bajo cada
uno, quién lo atiende hoy. Es opcional y el flujo de siempre no cambia. Después, la ficha del parte
dice dónde está el alumno (*Se le espera*, *Está allí desde las 09:02*, *Ha salido*, *No se ha
presentado*) y la ficha del alumno guarda su historial de atención en los destinos. Una vez que el
alumno consta en un destino, el parte ya no permite quitar la expulsión ni cambiar el destino: se
corrige en la pantalla del destino.

### Informe de alumnado expulsado {#informe-de-alumnado-expulsado}

Los administradores del centro disponen, en **Centro educativo › Informes**, del informe **Alumnado
expulsado**: la ocupación de los destinos en un rango de fechas (por defecto, el curso entero), con las
visitas anotadas, los alumnos distintos, cuántos no se presentaron (con su porcentaje) y la estancia
media; una tabla **por destino** (con el máximo de alumnos en un día), otra **por destino y mes** y la
lista del alumnado que más pasa por ellos. **Exportar a hoja de cálculo** descarga un Excel con una
fila por día y destino.

![Informe de alumnado expulsado por destino y mes](img/expulsiones/informe-expulsados.png)

El informe solo cuenta lo que quien atiende ha anotado: un alumno esperado y no anotado no figura.

La ficha rápida *Atender el alumnado expulsado* (`docs/cheatsheets/ficha-atender-expulsados.pdf`)
resume el flujo en una página, pensada para consultarla desde el móvil.
