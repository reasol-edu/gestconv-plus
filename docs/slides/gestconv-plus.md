---
marp: true
title: GestConv+ — Presentación
author: GestConv+
lang: es
paginate: true
header: 'GestConv+'
footer: 'v{{VERSION}} ({{PUB_DATE}}) · GestConv+'
style: |
  :root {
    --nx-ink: #1c2238;
    --nx-accent: #677dae;
    --nx-accent-soft: #f0f0ff;
    --nx-muted: #6b7280;
  }
  section {
    font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    font-size: 26px;
    color: var(--nx-ink);
    padding: 56px 64px;
  }
  h1 { color: var(--nx-ink); font-size: 52px; }
  h2 { color: var(--nx-accent); font-size: 38px; border-bottom: 2px solid #c9cad9; padding-bottom: 8px; }
  h3 { color: var(--nx-ink); font-size: 28px; }
  strong { color: var(--nx-accent); }
  table { font-size: 20px; }
  th { background: var(--nx-accent); color: #fff; }
  tr:nth-child(even) { background: var(--nx-accent-soft); }
  code { background: var(--nx-accent-soft); color: var(--nx-ink); }
  header { color: var(--nx-muted); font-size: 16px; }
  footer { color: var(--nx-muted); font-size: 14px; }
  section.lead { display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; }
  section.lead h1 { font-size: 60px; margin-bottom: 0.2em; }
  section.sep { background: #3e4a6e; color: #fff; justify-content: center; }
  section.sep h1 { color: #fff; }
  section.sep h2 { color: #8da9e2; border: none; }
  section.tight { font-size: 23px; }
---


<!-- _class: lead -->

# GestConv+

## Guía práctica para el profesorado


---


## El problema

- La convivencia escolar genera **mucho papel**: partes en cuadernos, avisos por
  WhatsApp, sanciones en carpetas sueltas, hojas de cálculo por grupo…
- Cada docente lleva su propio registro y **nadie tiene la foto completa** del
  estudiante: ni el tutor/a, ni la comisión de convivencia, ni la familia.
- Notificar a las familias es una tarea manual, fácil de olvidar y difícil de
  demostrar después ("¿se avisó o no se avisó?").
- El seguimiento de sanciones y medidas disciplinarias se pierde entre correos
  y documentos sin relacionar.


---


## ¿Qué es GestConv+?

Una aplicación web para gestionar toda la convivencia escolar del centro, con
un flujo único:

**Parte de convivencia → Notificación a la familia → Sanción (si procede)**

- Cada perfil ve **solo lo que le corresponde**: sus grupos, su centro, o todo
  el centro, según el rol.
- Todo queda **registrado y fechado**: quién hizo qué y cuándo.
- Funciona en **varios centros educativos** con una sola cuenta de acceso.
- Incluye calendario, búsqueda global, notificaciones pendientes e informes en
  PDF listos para imprimir o archivar.


---


## Los módulos de GestConv+

GestConv+ se organiza en **módulos independientes**. El centro puede
**activar o desactivar** cada uno, y cada perfil solo ve los que puede usar.

| Módulo | Para qué sirve |
|---|---|
| **Convivencia** | Partes, notas, notificación a las familias, sanciones y tareas |
| **Salidas** | Saber quién está fuera del aula, y adónde ha ido |
| **Ausencias y guardias** | Dejar trabajo para las clases que se pierden y cubrir los tramos |
| **Reservas** | Reservar aulas, carros de portátiles y otros recursos compartidos |
| **Incidencias** | Avisar de averías y desperfectos y seguirlas hasta cerrarlas |
| **Calendario** | Sanciones, ausencias y actividades de centro, con modo tablón |
| **Utilidades** | Generador de calendarios en PDF y calculadora de fechas, personales |

El **personal no docente** (conserjería, administración…) solo accede a las
Incidencias.


---


## Módulo Convivencia

![bg right:42% fit](../manual/img/partes/partes-listado.png)

- El **parte** recoge qué ha pasado, con qué conductas y quién estaba implicado.
- **Notas diarias**: avisos del día a día que, al llegar a un umbral, derivan en parte.
- **Notificación a la familia**: **sin ella no hay sanción**.
- **Sanciones** y **tareas de sanción**: la comisión sanciona y cada docente deja trabajo.


---


## Módulo Salidas

![bg right:35% fit](../manual/img/salidas/salidas-ahora.png)

- Saber **quién está fuera del aula** ahora, con qué permiso y desde cuándo.
- Pensado para el **móvil**: se autoriza en tres toques.
- El **historial** permite revisar las salidas del centro.
- Las salidas **olvidadas** de días anteriores se **cierran solas** de madrugada
  (sin inventar hora de regreso).


---


## Módulos Ausencias y Guardias

![bg right:40% fit](../manual/img/guardias/guardias-tramo.png)

- **Ausencias**: se deja trabajo e instrucciones para cada clase que se pierde.
- **Guardias**: quien cubre ve qué grupos hay y qué ha dejado el docente ausente.


---


## Módulos Reservas e Incidencias

![bg right:40% fit](../manual/img/reservas/reservas-calendario.png)

- **Reservas**: calendario de **recursos compartidos** (aulas, portátiles) por tramos.
- **Incidencias**: aviso de una **avería**, que se asigna y se sigue hasta cerrarla.


---


## Módulo Calendario

![bg right:40% fit](../manual/img/calendario/calendario.png)

- Una vista mensual con **sanciones**, **ausencias** y **actividades de centro**.
- El **modo tablón** lo lleva a una pantalla de la sala de profesorado.


---

## Cómo está organizada esta guía

La guía va **por módulos**; el de convivencia, además, **por perfiles**:

1. **Convivencia**: 1.1 docente normal · 1.2 tutoría de grupo ·
   1.3 comisión de convivencia y orientación · 1.4 equipo directivo.
2. **Salidas**
3. **Ausencias y guardias**
4. **Reservas**
5. **Incidencias**
6. **Calendario**
7. **Utilidades**

Cada módulo termina con su **configuración**, que es cosa del equipo directivo.
Los perfiles suman permisos: cada subbloque solo añade lo que ese rol tiene
**de más**.

El **personal no docente** (conserjería, administración…) solo accede a las
**Incidencias** y no ve nada más.

---


<!-- _class: tight -->

## Cómo moverte por la aplicación

![bg right:40% fit](../manual/img/inicio.png)

- El **panel de inicio** muestra tarjetas con lo pendiente y **accesos
  rápidos** (en el móvil, baldosas de un toque).
- La **búsqueda global** (`⌘K` / `Ctrl+K`) encuentra un estudiante, un grupo o
  un parte sin navegar por menús (y `#123` abre directamente el parte con ese
  número).
- Los listados (partes, sanciones, notas, notificaciones, mi tutoría) se
  **exportan a Excel** con los filtros puestos, y el icono **?** de la cabecera
  abre su manual.
- Con **varios centros**, un selector permite cambiar de centro sin cerrar
  sesión.
- El menú se adapta a tu rol y se agrupa en **Día a día** (salidas, guardias,
  ausencias, reservas, incidencias, calendario), **Convivencia** (partes,
  notas, sanciones, tareas, notificaciones, mi tutoría) y **Gestión**
  (informes y centro, solo dirección).


---

<!-- _class: sep -->

# Bloque 1

## Convivencia

---

<!-- _class: sep -->

# 1.1 Docente normal

## Bloque 1 · Convivencia

---

## Qué puede hacer un docente normal

Sin ningún rol especial, todo docente puede:

- **Registrar partes de convivencia** de los estudiantes de sus grupos.
- **Registrar notas diarias** (retraso, uso del móvil…) sin abrir un parte.
- Consultar y filtrar **los partes que él mismo ha registrado**.
- **Notificar a la familia** los partes cuyo aviso le corresponde (según el
  ajuste "quién notifica" del centro).
- Consultar la **ficha del estudiante** con su historial de convivencia.
- Ver las **notificaciones pendientes** que le afectan.
- Cumplimentar sus **tareas de sanción**.

El resto de módulos (salidas, ausencias y guardias, reservas, incidencias y
calendario) tiene su propio bloque. Todo lo que sigue está disponible para
cualquier docente, sin ser tutor/a ni de la comisión de convivencia.

---


<!-- _class: tight -->

## Registrar un parte de convivencia (paso a paso)

![bg right:35% fit](../manual/img/partes/nuevo-parte-vacio.png)

1. Desde el listado de partes, pulsa **"Nuevo parte"**.
2. Busca al estudiante o usa la **selección rápida**: pulsa un **grupo** y marca a los
   **estudiantes** implicados. Debajo verás sus **antecedentes** (partes del último
   mes, sanción vigente, notas activas).
3. Indica **dónde sucedió**, del catálogo de ubicaciones del centro.
4. Elige la **conducta** del catálogo del centro (o varias, si aplica).
5. Redacta la **descripción de los hechos** en el editor de texto.
6. Guarda el parte: queda visible de inmediato para quien deba notificarlo.

Un mismo parte puede implicar a **varios estudiantes** a la vez si el
incidente los afecta conjuntamente.


---


## Notas diarias: avisos sin abrir un parte

- Sección **Notas**, para incidencias menores del día a día: retraso, uso del
  móvil… (las salidas del aula, al baño incluidas, van en la sección Salidas).
- Una misma nota se puede registrar para **varios estudiantes a la vez**, con la
  **selección rápida** de grupos (una nota independiente para cada uno).
- Cada **tipo de nota** tiene un umbral de ocurrencias que, al alcanzarse, se
  resalta en rojo, y una caducidad opcional tras la que se desactiva sola.
- Al elegir el tipo se muestra al instante el **historial** de ese tipo para
  el estudiante, sin recargar la página.
- Puedes editar o eliminar tus propias notas durante los **30 minutos**
  posteriores al registro.
- La ficha del estudiante muestra el histórico y las ocurrencias acumuladas
  por tipo, sin más — quien registra el parte al alcanzar el umbral es el
  tutor/a del grupo o administración, desde la pestaña **Listado de
  estudiantes**, no cualquier docente.


---


## Consultar y filtrar "Mis partes"

![bg right:40% fit](../manual/img/partes/partes-listado.png)

- El listado muestra los partes **registrados por ti**, con filtros por
  grupo y estudiante, y por **fechas** (ocultas hasta pulsar **Filtrar por
  fechas**), que también se aplican al exportar.
- El **estado de notificación** se ve de un vistazo: notificado o pendiente.
- Puedes ordenar por antigüedad para priorizar los partes más urgentes de
  notificar.
- Desde aquí se accede al detalle de cada parte con un clic.


---


## Ver el detalle de un parte y añadir observaciones

![bg right:40% fit](../manual/img/partes/parte-editar.png)

- El detalle reúne los datos del incidente: estudiantes, conducta, fecha y
  descripción original.
- Se pueden añadir **observaciones posteriores** sin alterar el relato inicial
  de los hechos (por ejemplo, cómo se resolvió).
- Cualquier cambio queda **fechado y registrado**.
- Desde aquí también se genera el **informe en PDF** del parte.


---


## Notificar un parte a la familia

![bg right:35% fit](../manual/img/notificaciones/notificaciones-registrar-parte.png)

1. Entra en **Notificaciones → Pendientes** o accede desde el propio parte.
2. Pulsa **"Notificar"** y elige el **método** utilizado (llamada, correo,
   entrevista presencial…).
3. Indica la **fecha, hora y resultado**: informada o no localizada.
4. Añade observaciones opcionales y registra la comunicación.

El parte pasa a **"Notificado"** y queda en el historial.


---


<!-- _class: tight -->

## Notificar varios partes o sanciones a la vez de un mismo estudiante

![bg right:35% fit](../manual/img/notificaciones/notificaciones-notificar-partes.png)

- Si un estudiante acumula **varios partes o sanciones pendientes de
  notificar**, cualquier docente que pueda notificarlos puede hacerlo **en un
  solo paso**, en lugar de repetir el proceso uno a uno.
- Se seleccionan los elementos que se quieren incluir en la comunicación y se
  registra **un único método, fecha y resultado** para todos ellos.
- Esta opción **no es exclusiva de los tutores/as**: está disponible para
  cualquier docente con permiso de notificación sobre esos partes o
  sanciones, según el ajuste "quién notifica" configurado por el centro.


---


## Ficha del estudiante: qué ve un docente normal

- Cualquier docente puede abrir la ficha de **cualquier estudiante del
  centro**, no solo el suyo.
- **Datos básicos**, accesos directos y **notas diarias**: siempre visibles.
- **Contadores**, datos de contacto e **historial de convivencia** (partes y
  sanciones): solo si le da clase, lo tutoriza o ha registrado algo suyo.
- Para el resto del alumnado, la ficha se reduce a esos datos básicos y las
  notas diarias.
- El botón **Informe en PDF** genera el informe de convivencia del curso (o de
  un rango de fechas) con **solo lo que ese docente puede ver**.
- Los administradores tienen además **Exportar sus datos** (ZIP con JSON,
  informes y adjuntos) para el derecho de acceso del RGPD, y pueden
  **anonimizar** al alumnado de cursos ya terminados.


---


<!-- _class: tight -->

## Tareas de sanción: trabajo durante una expulsión

- Cuando una sanción implica que un estudiante pasa un periodo fuera de su
  aula habitual, cada docente que le da clase en ese grupo recibe una
  **tarea de sanción** por su materia, en la nueva sección **Tareas de
  sanción** del menú lateral.
- Cada tarea se cumplimenta con **instrucciones de trabajo** (texto
  enriquecido y adjuntos, igual que en las actividades de ausencia) o
  marcando que **no procede** para esa materia.
- Un docente solo ve y edita **sus propias tareas**, no el resto de la
  sanción (datos de contacto familiar, observaciones o notificación).
- El panel de inicio avisa con un contador de **tareas pendientes**.
- Al registrar la sanción se puede elegir **No solicitar tareas a los
  docentes** (por defecto se solicitan): entonces no se crean tareas ni se
  avisa al profesorado.


---

<!-- _class: sep -->

# 1.2 Tutoría de grupo

## Bloque 1 · Convivencia

---


## Qué añade el rol de tutor/a de grupo

Sobre todo lo del docente normal, el tutor/a de grupo obtiene una **visión
completa de su grupo**, no solo de los partes que él mismo registra:

- Ve **todos los partes y sanciones** de los estudiantes de su tutoría,
  los haya registrado él/ella u otro docente.
- Puede quedar habilitado como **quien notifica** partes y sanciones del
  grupo, según el ajuste del centro.
- Accede al **seguimiento** de firmas y tareas pendientes de su tutoría.
- Ve el **estado de las sanciones** de su alumnado, aunque crearlas es
  competencia de la comisión de convivencia.
- Tiene una sección propia, **Mi tutoría**, con el listado de su alumnado y
  la posibilidad de editar sus datos de contacto.


---


## Visión de grupo: partes y sanciones de mis estudiantes

- El tutor/a filtra por **su grupo completo**, no solo por lo que él mismo ha
  registrado: ve la actividad de todos los docentes que atienden a su
  alumnado.
- Esto permite detectar **patrones**: un estudiante con partes repetidos de
  distintos docentes, por ejemplo.
- Desde este listado se accede igual que un docente normal al detalle de
  cada parte y a su notificación.


---


## Mi tutoría: alumnado y datos de contacto

- Nueva sección del menú lateral con el alumnado de todos los grupos
  tutorizados, ordenado por apellidos y nombre.
- Cada fila resume su grupo y sus estadísticas: partes totales (con el
  desglose entre normales y graves), sin notificar (sin contar los
  prescritos) y prescritos (y, si el centro deja que las sanciones
  prescriban, sanciones prescritas), y
  sanciones totales y sin notificar.
- Buscador por nombre, filtro por grupo y ordenación por cualquier columna,
  creciente o decreciente.
- El botón **Ver ficha** lleva a la ficha del estudiante, donde el tutor/a
  —y solo el tutor/a del grupo— puede **editar los datos de contacto**
  (tutores legales, teléfonos y observaciones).


---


## Historial de notificaciones del grupo

![bg right:35% fit](../manual/img/notificaciones/notificaciones-registrar-parte-historial.png)

- Registro completo de **todas las comunicaciones** ya realizadas a las
  familias del grupo: método, fecha, resultado y quién la registró.
- Filtros por tipo (parte o sanción), resultado y búsqueda por nombre de
  estudiante, grupo o docente.
- Sirve como evidencia documental ante cualquier consulta posterior de la
  familia, la dirección o la inspección educativa.


---


## Seguimiento de tareas pendientes

- El tutor/a recibe avisos de tareas propias de su grupo, por ejemplo:
  - **Firmas pendientes** próximas a vencer.
  - Partes o sanciones **todavía sin notificar** a la familia.
  - Sanciones de su grupo con alguna **tarea de sanción sin cumplimentar**
    (ver siguiente diapositiva).
  - Estudiantes de su grupo que han **alcanzado el umbral** de un tipo de
    nota diaria activa, y a los que, por tanto, hay que registrarles un parte.
- Estos avisos aparecen tanto en el **panel de inicio** como en la campana de
  notificaciones, que los agrupa por prioridad: primero lo **próximo a
  prescribir**, después partes, sanciones y tareas de sanción.


---


## Sanciones de mi alumnado: seguimiento, no creación

- El tutor/a **ve las sanciones** ya impuestas a su alumnado, con su medida,
  estado y notificación a la familia — igual que ve los partes.
- En las sanciones con rango de fechas, el detalle incluye el bloque
  **Tareas de sanción**: qué materias tienen ya trabajo asignado y cuáles
  siguen pendientes, sin acceder al contenido de las tareas ajenas.
- **Crear una sanción es competencia de la comisión de convivencia**, no del
  tutor/a: así la decisión la valora un grupo, no una sola persona.
- Si el tutor/a forma parte además de la comisión (perfil ampliado, ver
  Bloque 4), sí puede crear sanciones desde su propia cuenta.
- Ante un caso que lo requiera, el tutor/a traslada la situación a la
  comisión para que valore la sanción.


---


## En resumen: el día a día de un tutor/a

- Revisar cada mañana el **panel de inicio**: pendientes de notificar y
  tareas del grupo.
- Consultar el **historial del grupo** para tener contexto antes de hablar
  con una familia o con dirección.
- Notificar partes y sanciones **en cuanto se registran**, para no acumular
  pendientes.
- Usar la **notificación conjunta** cuando un estudiante tenga varios partes
  del mismo periodo.


---

<!-- _class: sep -->

# 1.3 Comisión de convivencia y orientación

## Bloque 1 · Convivencia

---


## Qué ven la comisión y orientación

A diferencia de docentes y tutores/as, estos perfiles tienen **visión de todo
el centro**, no solo de sus propios grupos:

- Todos los **partes de convivencia** registrados en el centro, de cualquier
  grupo y docente.
- Todas las **sanciones** aplicadas, con su motivo y periodo.
- El **historial completo** de notificaciones a las familias.
- Acceso a **informes y exportaciones** para preparar reuniones de
  seguimiento.


---


## Consultar y filtrar todos los partes del centro

- El listado permite filtrar por **grupo, docente, estudiante, conducta y
  fecha**, sin restringirse a un grupo concreto.
- Es la herramienta habitual para preparar las **reuniones de la comisión de
  convivencia**: detectar estudiantes o grupos con más incidencias.
- El acceso de solo consulta no impide que, si el perfil también es docente
  de algún grupo, pueda además registrar partes propios.


---


## Registrar y editar sanciones

- La comisión y orientación pueden registrar sanciones sobre **cualquier
  estudiante del centro**, no solo de sus propios grupos.
- El catálogo de **medidas disciplinarias** es el mismo que usan los
  tutores/as, definido por el centro.
- Las sanciones quedan enlazadas a los partes que las motivaron, de forma que
  el historial del estudiante se lee como un relato completo.


---


<!-- _class: tight -->

## Enlace de tareas para el alumno

- Desde el detalle de una sanción con tareas, el **tutor/a**, la
  **comisión de convivencia** o la directiva generan un enlace corto
  (`/t/ABCDE-FGH23`) para que el estudiante vea y descargue sus tareas
  **sin iniciar sesión**.
- Si entra en `/t` sin código, se le pide que lo escriba (con o sin
  guiones, en mayúsculas o minúsculas).
- Solo ve su nombre, grupo, fechas de la sanción y las tareas (texto,
  adjuntos y **descarga en ZIP**). Deja de funcionar al acabar la sanción.
- Se puede **regenerar** (el anterior deja de valer) o **eliminar**. El PDF
  de la sanción incluye la dirección si el enlace ya existe.


---


<!-- _class: tight -->

## Seguimiento de las tareas de sanción

- El listado de sanciones incorpora el filtro **"Solo con tareas
  pendientes"**, una columna con el ratio de tareas cumplimentadas (p. ej.
  «3/6») y un resaltado sutil mientras queden pendientes; el panel de inicio
  muestra cuántas sanciones tienen alguna materia sin cumplimentar.
- El detalle de la sanción lista el estado de cada tarea (pendiente,
  cumplimentada o no procede) por materia y docente.
- Si la oferta docente del grupo cambia tras generarse las tareas (alta o
  baja de un docente), quien puede editar la sanción puede **refrescar las
  materias**: una vista previa muestra qué se añadiría y qué se eliminaría
  —avisando si alguna baja tiene ya trabajo cumplimentado— antes de
  confirmar.


---


## Historial completo de notificaciones

- Vista de centro de **todas las comunicaciones** registradas: partes y
  sanciones, de todos los grupos.
- Permite comprobar que ninguna familia se ha quedado sin ser informada,
  independientemente de qué docente gestionó el caso.
- Los mismos filtros de búsqueda, tipo y resultado que en la vista de grupo
  del tutor/a, pero sin restricción de grupo.


---


## Informes y exportaciones

- Cada parte y cada sanción se puede **exportar a PDF** con un formato
  homogéneo, listo para archivar o entregar.
- Los datos principales (estudiante, grupo, docente, fecha, estado) aparecen en
  una tabla al comienzo, y las conductas marcadas se agrupan por categoría en
  columnas.
- El centro personaliza **una vez** el encabezado, el pie y el texto final
  de todos sus informes, con sus **logotipos** y los de la administración,
  desde los ajustes de centro.
- Útil para expedientes, reuniones con familias o traslados de expediente
  entre centros.


---

<!-- _class: sep -->

# 1.4 Equipo directivo

## Bloque 1 · Convivencia

---


## Preparar el curso: año académico y oferta formativa

- El administrador de centro **activa el año académico** con el que va a
  trabajar todo el profesorado.
- Se define la **oferta formativa**: los **cursos** del año (por ejemplo,
  «1º ESO», «2º Bachillerato») y los **grupos** de cada curso.
- Cada grupo pertenece a un único curso.
- **Centro educativo › Inicio de curso** es la **lista de comprobación** del
  proceso: detecta sola los pasos hechos (profesorado, alumnado, tutorías…) y
  deja **confirmar a mano** la revisión de catálogos y ajustes. En el Inicio
  aparece una tarjeta con el progreso hasta que está todo lo imprescindible.


---


## Importar docentes y estructurar grupos

- Los **docentes** se dan de alta importando el CSV exportado de Séneca, sin
  introducirlos uno a uno.
- Una **vista previa** permite elegir qué docentes entran, si se rellena su
  correo y si se retira del curso a quienes ya no figuran y no tienen
  ninguna vinculación.
- Un docente nuevo puede **sustituir a otro**: hereda una copia de sus
  perfiles (no el de equipo directivo), tutorías, materias y guardias, y
  **Gestionar sustitución** muestra qué heredó y permite terminarla: qué pasa a
  quien vuelve y quién deja el curso.
- A partir de la oferta formativa se crean los **grupos** (2º ESO A, 1º
  Bachillerato B…); tutores y docentes se asignan desde el panel del grupo.
- La **oferta formativa** se **exporta e importa en JSON** para pasarla al
  curso nuevo o a otro centro, eligiendo qué importar y si se **sustituye o se
  ignora** lo existente.
- Del **XML de horarios de Séneca** se traen los **tramos horarios**, los
  **cursos con sus grupos** y las **ubicaciones**, marcando con casillas qué
  entra; lo que ya existe no se duplica.


---


## Importar estudiantes

- El alumnado se importa igualmente desde un **CSV exportado de Séneca**,
  con columnas obligatorias (nombre, grupo…) y opcionales (datos de
  contacto familiar, si se quieren aprovechar).
- La importación **valida los datos** antes de confirmarlos: avisa de los
  cursos y grupos nuevos que se van a crear, y si un grupo aparece en
  varios cursos distintos pide elegir a cuál se asignará.


---


## Asignar tutores y docentes a grupos

- Se importa, también vía CSV de Séneca, la relación de **qué docente
  imparte en qué grupo** y **quién es el tutor/a** de cada uno.
- Un mismo docente puede impartir en **varios grupos**; un grupo tiene
  **un único tutor/a** de referencia.
- Estas asignaciones son las que determinan qué ve cada docente al entrar en
  la aplicación.


---


## Días no lectivos

![bg right:35% fit](../manual/img/centro/centro-dias-no-lectivos.png)

- Catálogo de festivos, puentes y demás jornadas sin clase del curso, con
  alta y edición manual.
- **Importar** por dos vías: *CSV de Séneca* (recomendado; solo se cargan los
  días que afectan al profesorado) o *iCal* de la Secretaría Virtual.
- Las fechas ya existentes no se duplican: se puede reimportar sin riesgo.
- Se reflejan en toda la aplicación: se marcan en el calendario y el tablón,
  y ningún selector de fecha (sanciones, ausencias, actividades) permite
  elegir un día no lectivo.


---


## Configurar quién notifica partes y sanciones

![bg right:35% fit](../manual/img/notificaciones/ajustes-notificaciones.png)

El centro decide, con un ajuste global, quién se encarga de notificar a las
familias:

- **El docente que registra el parte.**
- **El tutor/a del grupo.**
- **Ambos** (opción por defecto, más flexible en el día a día).

Este ajuste es el que determina si la notificación conjunta de varios partes
está disponible para un docente normal, para el tutor/a, o para ambos.


---


## Métodos de comunicación con las familias

![bg right:35% fit](../manual/img/notificaciones/admin-metodos-comunicacion.png)

- El centro define su propio catálogo de **métodos de comunicación**:
  llamada telefónica, correo electrónico, entrevista presencial, etc.
- Solo los métodos **activos** aparecen como opción al registrar una
  notificación.
- Si el centro no tiene ningún método activo, no se puede registrar ninguna
  comunicación hasta configurarlo.


---


## Tipos de notas diarias

- Catálogo por centro, igual que métodos de comunicación: nombre, activar,
  desactivar, reordenar.
- Cada tipo tiene un umbral de **ocurrencias que dan lugar a parte** (0 =
  nunca lo sugiere) y una **caducidad** en días (0 = no caduca nunca).
- 3 tipos por defecto en un centro nuevo: **Uso del móvil** (2, caduca a los 30
  días), **Retraso a primera hora** (3, no caduca) y **Otros** (0, no caduca).
- Exportable e importable en JSON, igual que el resto de catálogos del
  centro.


---


<!-- _class: tight -->

## Informes: estadísticas por grupo

![bg right:38% fit](../manual/img/informes/informes-estadisticas-grupo.png)

- Sección **Informes** en el grupo **Gestión** del menú lateral, reservada
  al equipo directivo y a los administradores.
- El informe **Estadísticas por grupo** resume, para un rango de fechas
  elegido, los partes de cada grupo del curso —estudiantes únicos, partes
  registrados/notificados/sancionados/prescritos (normales y graves) y
  sanciones distintas—, agrupados por curso con subtotales y un total
  general.
- Se puede **exportar a PDF** (con el mismo encabezado personalizable que
  partes y sanciones) o a una **hoja de cálculo Excel**.


---


<!-- _class: tight -->

## Informes: analítica de convivencia

- La tarjeta **Analítica de convivencia** de Informes muestra los partes y
  las sanciones del centro en **gráficos**: evolución **mensual** (con los
  graves en rojo), por **día de la semana** y por **hora**, las **conductas**
  más registradas, **cursos y grupos** (también por cada 100 estudiantes) y
  **cuántos estudiantes** acumulan uno, dos, tres o más partes.
- Cifras clave arriba: partes, graves, estudiantes con partes, con **3 o más**
  partes (y qué parte del total acumulan), sanciones y expulsiones del aula.
- Sin fechas abarca **todo el curso**; los totales **coinciden** con las
  estadísticas por grupo. Cada gráfico lleva su **tabla de datos** debajo.
- Solo para el equipo directivo y administración; los gráficos se dibujan en
  el servidor, sin cargar nada de fuera.


---


<!-- _class: tight -->

## Personalización de informes PDF

- **Un solo encabezado y un solo pie** para todos los informes: tablas con
  celdas combinadas, colores y bordes, editadas con vista previa.
- **Logotipos** del centro y de la administración educativa: con alguno se
  usa el encabezado con logotipos; sin ninguno, el que no los lleva.
- Un **texto final** común (por defecto, «En Sevilla a … de … de …») en
  partes, sanciones, incidencias, actividades e informe del estudiante.
- Se pueden usar **marcadores** que la aplicación sustituye automáticamente:
  título del informe, nombre del estudiante, centro, curso académico,
  **ciudad**, **fecha**, **página** y total de páginas.
- La marca de agua diagonal **«BORRADOR»** (parte o sanción sin notificar a
  la familia) es opcional, mediante un ajuste booleano desactivado por
  defecto.
- El ajuste admite un valor **global** (para todos los centros) y uno
  **de centro**, que lo sobrescribe si está definido.


---


<!-- _class: tight -->

## Plantillas de informes PDF

![bg right:38% fit](../manual/img/ajustes/ajustes-plantillas-pdf.png)

- Cada centro puede subir un **PDF de una sola página** (p. ej. un membrete
  oficial) que se usa como **fondo de cada página** de sus informes.
- Dos plantillas **generales**, una por orientación (vertical y apaisada), y
  una por cada tipo de informe que sustituye a la general si se sube.
- Se arrastra el fichero al recuadro o se elige con el selector del sistema;
  se valida que sea un PDF de una sola página, de la orientación correcta y
  de hasta 10 MB antes de guardarlo.
- Ajuste exclusivo de centro, sin equivalente global: el membrete es propio
  de cada centro educativo.


---


<!-- _class: tight -->

## Ajustes de centro: candados y catálogos

![bg right:30% fit](../manual/img/partes/admin-conductas.png)

- Cada ajuste puede **bloquearse** a nivel global para impedir que un centro
  lo modifique, o dejarse libre para que cada centro lo personalice.
- Una **barra fija** permite **buscar** un ajuste al escribir (sin distinguir
  tildes), saltar por **categorías** y ver **solo los modificados**.
- El **catálogo de conductas**, el de **medidas disciplinarias**, el de
  **ubicaciones** (dónde sucedió) y el de **métodos de comunicación** también
  se gestionan desde aquí, adaptándolos a las normas de convivencia propias
  del centro.
- Los cuatro catálogos se pueden **exportar e importar en JSON** para copiar
  la configuración entre centros, con la opción de vaciar lo existente antes
  de importar.
- **Salidas, Ausencias, Notas, tareas de sanción, Actividades, Reservas e
  Incidencias** se pueden desactivar por centro o para toda la plataforma;
  vienen activadas y los datos se conservan.


---


## Ajustes de centro: avisos por correo

- Los **avisos por correo** (nueva tutoría asignada, puestos creados,
  recordatorio de firma…) se activan o desactivan por centro.
- Los avisos de parte y de sanción pueden llevar además el **PDF adjunto**,
  con un ajuste independiente para cada uno.
- Cada módulo tiene sus propios avisos (incidencias, reservas…), que cada
  persona puede activar o desactivar en sus ajustes personales.


---


## Perfiles y roles especiales

- Además de docente y tutor/a, el administrador de centro puede conceder los
  roles de **comisión de convivencia**, **orientador/a** y **coordinación de
  actividades** (gestiona todas las actividades de centro) a cualquier
  docente del centro.
- Estos roles amplían el alcance de visibilidad a **todo el centro**, tal y
  como se ha visto en el bloque anterior, sin necesidad de ser tutor/a de
  ningún grupo.
- Un mismo docente puede combinar varios roles a la vez (por ejemplo, ser
  tutor/a de un grupo y además miembro de la comisión).


---


## Registro de actividad y avisos por correo

- El **registro de actividad** deja constancia de las acciones relevantes
  realizadas en la aplicación, disponible para la administración global.
- El **registro de avisos por correo** permite comprobar qué avisos se han
  enviado, a quién y si la entrega ha tenido éxito.
- Ambos registros son la referencia para resolver dudas de tipo "¿esto se
  llegó a notificar de verdad?".
- Los avisos por correo llegan por defecto en un **resumen diario** (un
  único correo al día por centro, a la hora que cada docente elija), no uno
  a uno; quien lo prefiera puede recibirlos de forma inmediata.
- Cada **tipo de aviso** se puede activar o desactivar a nivel **global, de
  centro y de docente** (Mi perfil › Ajustes), y un nivel superior puede
  bloquear el valor para los inferiores.
- La **alerta de reincidencia** avisa a tutoría o dirección cuando un
  estudiante llega a N partes en X días (desactivada por defecto).


---

<!-- _class: sep -->

# Bloque 2

## Salidas

---


## Salidas del aula: quién está fuera ahora

- Sección **Salidas**, pensada para el **móvil**: el botón **Autorizar
  salida** queda fijo abajo y también está en la pantalla de inicio.
- Tres toques: **grupo** (primero los tuyos) → **estudiante** → **motivo**
  (cuadrícula de botones, configurable por el centro) y, si quieres, una
  observación.
- La pantalla muestra **en tiempo real** quién está fuera, con "Hace 12
  minutos"; a partir de los **10 minutos** el tiempo se pone ámbar, naranja y
  rojo.
- Tus salidas van aparte y primero, con el botón **Ha regresado**; en las de
  otros solo lo tienen tutores del grupo, dirección y administración.
- El distintivo **PASE** marca a los estudiantes con **pase prioritario**
  (justificación visible al autorizar su salida).


---

## Salidas: historial, motivos y pase prioritario

![bg right:40% fit](../manual/img/salidas/salidas-historial.png)

- La pestaña **Historial** (dirección y administración) lista todas las
  salidas del curso, con filtros y el tiempo fuera de cada una; la
  administración puede **eliminarlas**.
- En **Centro educativo › Motivos de salida** se configura la lista de
  motivos que ve el profesorado.
- El **pase prioritario** se concede desde la ficha del estudiante.
- El módulo se puede **desactivar** por centro o para toda la plataforma.

---

## Salidas: informe por tipo, grupo y alumnado

![bg right:38% fit](../manual/img/informes/informes-salidas.png)

- **Informes › Salidas del aula**: un rango de fechas y el resumen del
  periodo (salidas, estudiantes, tiempo medio fuera, sin regreso).
- **Por tipo de salida**: cuántas hay de cada una, de cuántos estudiantes y
  grupos, y los **grupos** y el **alumnado** que más la usan.
- **Por grupo y tipo**, agrupado por curso, y el alumnado con más salidas.
- Se exporta a **PDF** y a **hoja de cálculo**.

---

<!-- _class: sep -->

# Bloque 3

## Ausencias y guardias

---


## Ausencias: planificar las clases que vas a perder

- Cualquier docente puede registrar sus propias **ausencias previstas** (días
  fuera del aula) desde el menú lateral, sección **Ausencias**.
- Cada ausencia tiene un **rango de fechas** y, dentro de ella, una o varias
  **actividades**: qué trabajar, en qué grupo y en qué tramo horario.
- Puedes editar o eliminar tus ausencias hasta que pase su fecha de fin;
  después solo quedan consultables. Nadie más ve tus ausencias, salvo la
  administración del centro, que puede registrar, editar o eliminar la
  ausencia de cualquier docente en cualquier momento desde la pestaña
  **Ausencias del centro**.
- Si hay **docente sustituto/a**, se marca en la ausencia: deja de mostrarse
  en calendario, guardias y tablón y no se piden actividades; solo sale en el
  listado de ausencias.


---


<!-- _class: tight -->

## Actividades y ficheros adjuntos

- Cada actividad indica **fecha**, **tramo horario** (filtrado según el día de
  la semana), **grupo** opcional (de entre los que impartes) y una
  **descripción** con las instrucciones para quien cubra la clase.
- Se pueden adjuntar **ficheros** de hasta 10 MB cada uno (configurable) (PDF, imágenes,
  Word, Excel, PowerPoint, OpenDocument, texto o ZIP) con el material necesario.
- Los adjuntos se conservan solo un tiempo limitado tras la fecha de la
  actividad; pasado ese plazo se eliminan automáticamente y queda una nota en
  la descripción con lo que se eliminó y cuándo.


---


## Guardias: qué hacer al cubrir un tramo horario

- Sección **Mis guardias** (cualquier docente con guardia en algún tramo del
  curso) o **Guardias** (administración, que ve todos los tramos).
- Navegación día a día, con el tramo en curso resaltado en vivo.
- Para cada tramo: el **profesorado de guardia** y las **ausencias del día**
  con la actividad encomendada (descripción y adjuntos) o un aviso de que no
  hay nada registrado.
- Al final, el **alumnado sancionado** del día, agrupado por grupo, con sus
  **tareas de sanción** desplegables para entregárselas sobre la marcha.
- Varios adjuntos se descargan juntos en un único **`.zip`**.
- Acceso rápido desde el panel de inicio.


---


## Guardias: repartir y anotar quién cubre qué

![bg right:35% fit](../manual/img/guardias/guardias-reparto-asignar.png)

- Cada tramo tiene una tarjeta por **clase a cubrir** y por **puesto rotatorio**
  (Biblioteca, Aula de convivencia…), con su estado: *Cubierto*, *Faltan X min*,
  *Sin cubrir*.
- **Asignar**: el profesorado de guardia sale de **menos a más tiempo
  acumulado** (en ese tramo y tipo de puesto); el primero es el **recomendado**
  y a igualdad pasa quien lleva más sin turno.
- Minutos de **5 en 5**; nadie suma más que la duración del tramo. Turnos y
  varias personas a la vez.
- **Cubrir una clase** sobrevenida, sin ausencia registrada.


---

## Guardias: plazos, compensaciones e historial

![bg right:35% fit](../manual/img/guardias/guardias-compensar.png)

- Se anota el día de la guardia, días futuros y hasta el **siguiente día
  lectivo**; la dirección, siempre, y solo ella añade **refuerzos**.
- **Compensar minutos**: la dirección iguala con sus compañeros a quien
  vuelve de una ausencia corta, para que no le toquen todos los turnos.
  Con **motivo** obligatorio, y se puede anular.
- **Historial** del tramo y **informe de guardias realizadas** (por docente,
  puesto y mes, con Excel).


---


## Alumnado expulsado: dónde está y quién lo atiende

![bg right:35% fit](../manual/img/expulsiones/expulsiones-pantalla.png)

- Un **destino de expulsión** es un puesto de guardia marcado como tal (aula de
  convivencia, sala de reflexión…): puede haber **varios**.
- Al expulsar, el **parte** pregunta *Adónde va el alumno* y avisa de quién lo
  atiende hoy; una **medida de sanción** con fechas también puede llevar a un
  destino durante todo el rango.
- Quien atiende el destino (el que tiene el puesto en las guardias) ve en el móvil
  a **quién se espera**, con las tareas que dejó el docente: **Ha llegado**, **No
  se ha presentado** (avisa a quien lo envió y a la tutoría), **Sale**, tareas
  hechas y observaciones.
- El docente ve **dónde está el alumno** en el propio parte; la ficha del alumno
  guarda su historial y el tablón indica dónde se atiende a los sancionados.
- **Informe de ocupación** por destino y mes, con Excel; las visitas entran en la
  exportación RGPD y se anonimizan con el resto.


---


## Tramos horarios y docentes de guardia

![bg right:35% fit](../manual/img/centro/centro-tramos.png)

- Tablero de cinco columnas (lunes a viernes) para definir los **tramos horarios** del curso: 1ª
  hora, recreo, 2ª hora…
- El botón **Añadir todos los días** crea el mismo tramo en los cinco días a la vez, sin repetir
  el alta.
- Cada tramo admite asignar varios **docentes de guardia**, mostrados en el tablero como avatares
  con iniciales; a partir de seis se resumen en una burbuja **+N**.
- Cada tramo habilita los **puestos de guardia** del catálogo del centro (con
  atajos para copiarlos a la misma hora de otros días).
- El botón **Generar PDF** exporta el profesorado de guardia de toda la semana en una tabla
  apaisada, con encabezado personalizable como el resto de informes.


---

<!-- _class: sep -->

# Bloque 4

## Reservas

---


## Reservas de recursos

![bg right:40% fit](../manual/img/reservas/reservas-calendario.png)

- La sección **Reservas** muestra un **calendario semanal o mensual** de los
  recursos compartidos (aulas, carros de portátiles, salón de actos), con
  filtros por categoría, recurso, docente y grupo. Se **actualiza sola**.
- **Reservar**: recurso, fecha, tramos, grupos y descripción, con
  **periodicidad semanal** y previsualización de las fechas libres.
- Un recurso solo admite una reserva por día y tramo.
- Un **listado** recoge tus reservas (los responsables y la dirección ven
  también las ajenas).


---

## Reservas: validación y configuración

![bg right:40% fit](../manual/img/centro/centro-recursos.png)

- Algunas categorías piden **validación**: la reserva queda **pendiente** —y
  ocupa el tramo— hasta que un responsable la aprueba o la rechaza.
- Si algo falla, se registra una **incidencia** desde la reserva.

- En **Centro educativo › Recursos compartidos** la dirección define las
  **categorías** y sus recursos, cada una con **responsables** y reglas:
  **restringida**, con **validación**, antelación máxima.
- El catálogo se **exporta e importa en JSON**.
- El módulo se puede **activar o desactivar**.

---

<!-- _class: sep -->

# Bloque 5

## Incidencias

---


## Incidencias del centro

![bg right:40% fit](../manual/img/incidencias/incidencias-nueva.png)

- Para avisar de **averías y desperfectos** (una luz fundida, un aula sin
  wifi): **Nueva incidencia**, desde el menú o el buscador.
- Eliges un **tipo** (que decide **quién la atiende**), una dependencia
  opcional, una **descripción** y **adjuntos**. Desde una **reserva** se
  asocia a ella.
- Ves las que has registrado (y las que te asignen), con estado, prioridad y
  plazo; puedes añadir **observaciones**.
- Te avisan por **correo**, en la **campana** y en el **panel**.
- Pueden registrarlas los docentes y el **personal no docente**, que solo
  accede a este módulo.


---


## Atender incidencias: responsables y asignadas

![bg right:40% fit](../manual/img/incidencias/incidencias-ficha.png)

- Los **responsables** del tipo reciben el aviso, asignan una **prioridad** y
  la ponen **en proceso** o la cierran: **solucionada**, **no procede** o
  **duplicada**.
- Pueden **asignarla a una persona** (docente o personal no docente), que
  podrá observarla y cambiar su prioridad y estado.
- El **listado** tiene cifras, filtros, búsqueda y **cambio de estado en
  bloque**; la dirección también puede **eliminar**.
- Cada incidencia tiene su **informe en PDF**, personalizable.
- Un **recordatorio diario** avisa de las vencidas.


---

## Incidencias: configurar tipos y prioridades

![bg right:40% fit](../manual/img/incidencias/incidencias-ajustes.png)

- En **Centro educativo › Incidencias**, la dirección define los **tipos**
  (lista jerárquica) con sus **responsables**; sin ellos, las atiende la
  dirección.
- Las **prioridades** tienen color y plazos recomendado y máximo.
- Todo se **exporta e importa en JSON**.
- El módulo se puede **desactivar**.

---

## Incidencias: informe de problemas frecuentes

![bg right:38% fit](../manual/img/informes/informes-incidencias.png)

- **Informes › Incidencias**: las registradas en un rango de fechas, **por
  tipo** y **por prioridad**.
- **Tiempos**: medio y mediana de cierre, y hasta la primera gestión.
- **Plazos**: cuántas se cierran dentro del plazo máximo y recomendado, y
  cuántas abiertas ya lo han superado.
- **Cierres** (solucionada, no procede, duplicada) y qué tipos son los más
  **frecuentes**, los más **lentos** y los que más se **retrasan**.
- Se exporta a **PDF** y a **hoja de cálculo**.

---


## Personal no docente

- Cuentas de quienes trabajan en el centro sin dar clase (**conserjería,
  administración, mantenimiento…**), en **Centro educativo › Personal no
  docente**.
- Pertenecen al centro **sin curso académico**, no autentican en Séneca y **no
  aparecen** entre los docentes: solo ven **Incidencias**.
- **Incorporar**: por identificador o correo electrónico. Si no existe, se
  **registra** con contraseña inicial (cambio forzado) o con un **enlace de
  invitación** por correo, válido 7 días.
- Pueden ser **responsables de tipos** de incidencia, registrar las suyas y
  recibir las que se les **asignen**.
- Si el módulo de **Incidencias** está desactivado, **no pueden entrar** en el
  centro: se les explica el motivo.
- La administración de la plataforma también las gestiona en **Administración
  › Usuarios**, en un bloque aparte de los docentes y con sus centros.


---

<!-- _class: sep -->

# Bloque 6

## Calendario

---


## El calendario

![bg right:40% fit](../manual/img/calendario/calendario.png)

- Vista mensual unificada: **sanciones** ya comunicadas (para todo el
  profesorado), **ausencias** del profesorado (solo administradores) y
  **actividades de centro**, cada tipo con su icono y su color.
- **Botones de filtro** para mostrar u ocultar cada tipo; el último visible
  queda deshabilitado para no vaciar el calendario.
- Solo días lectivos (lunes a viernes), con el día actual resaltado.
- Al hacer clic en un día se abre su **vista de detalle**, con navegación al
  día anterior/siguiente y el desglose completo: tramos horarios y guardias,
  sanciones, ausencias y actividades de ese día.


---


## Actividades de centro

- Se gestionan desde **Actividades** en el menú: listado con búsqueda y
  filtros por grupo y por tipo.
- Cada actividad tiene fecha, horario, nombre y **tipo** (complementaria,
  extraescolar u otros, con color), y opcionalmente descripción, enlace,
  **lugar**, **departamento organizador**, **coordinador/a** y profesorado
  acompañante.
- Con **grupos asociados** puede ser **general** (la ve todo el profesorado)
  o **restringida** (solo quien los imparte o tutoriza); sin grupos es general.
- Un **estado** *Publicada* o *Borrador*: en borrador no se muestra en ningún
  sitio.

---

## Actividades: alumnado, informe y dónde se ve

- Opcionalmente, **estudiantes asociados** de entre los de sus grupos, con
  buscador y «seleccionar todos» por curso y grupo.
- Desde su ficha se genera un **informe en PDF** con todos sus datos y el
  alumnado por grupos, con el encabezado y la plantilla del centro.
- Se muestra en el calendario, la vista de día, las guardias, el modo tablón,
  el panel de inicio y dentro del **tramo horario** con el que coincide.
- Cada grupo tiene un **color** (calculado o personalizado en la oferta
  formativa) que se usa como etiqueta en todo lo relacionado con él.


---


## Tu agenda en tu calendario del móvil

- Desde **Calendario › Suscribirme a mi calendario** se activa una
  **dirección personal y secreta** que se añade a Google Calendar, Apple
  Calendar o el calendario del móvil como una suscripción.
- Incluye, con su hora, las **actividades del centro** que ves (generales y
  de tus grupos) y **tus guardias asignadas**.
- Se **actualiza sola** cada pocas horas: no hay que volver a suscribirse.
- La dirección es una llave: quien la tenga ve tu agenda sin iniciar sesión.
  Si crees que otra persona la tiene, **genera una nueva** (la anterior deja de
  valer) o **desactívala**.


---


## Modo tablón

![bg right:40% fit](../manual/img/calendario/calendario-tablon.png)

- Vista a pantalla completa, pensada para dejarse fija en la sala de
  profesorado. Solo lo activan los administradores, con confirmación.
- Rota entre **Hoy** y **Próximos días**, con botones para avanzar sin esperar.
- **Hoy**: el **alumnado sancionado**, el **profesorado ausente** por tramos
  (con el tramo actual resaltado) y las **actividades**.
- **Próximos días**: las cinco jornadas lectivas siguientes, con sanciones,
  ausencias y actividades.
- Es una sesión sin salida: solo se abandona cerrando sesión.


---

## Calendario: configuración

![bg right:40% fit](../manual/img/centro/centro-tipos-actividad.png)

- **Quién publica actividades** es un ajuste: el **equipo directivo** (por
  defecto) o **todo el profesorado**. La **coordinación de actividades** es un
  perfil del centro que las gestiona todas.
- Los **tipos de actividad** (complementaria, extraescolar…) se editan en
  **Centro educativo › Tipos de actividad**, con su color.
- El **modo tablón** se configura desde los ajustes del centro (duraciones,
  tema), por si no se quiere mostrar en pantallas compartidas.
- Las **Actividades** se pueden desactivar por centro o para toda la
  plataforma.

---

<!-- _class: sep -->

# Bloque 7

## Utilidades

---


## Utilidades: generador de calendarios

![bg right:40% fit](../manual/img/utilidades/utilidades-generador-calendarios.png)

- Calendarios **propios en PDF**, con **periodos** y **fechas destacadas**;
  cada docente ve solo los suyos.
- Un periodo puede ser un rango de fechas o **calcularse a partir de las
  horas** (total y horas por día de la semana), saltando fines de semana y
  días no lectivos.
- Una **secuencia** temporaliza una lista de elementos (p. ej. unidades
  didácticas), ver la diapositiva siguiente.
- Vertical o apaisado, con encabezado y pie opcionales y la **plantilla PDF**
  del centro de fondo.
- Se pueden **duplicar**, **exportar** e **importar** (JSON).


---


## Utilidades: temporalizar con secuencias

![bg right:45% fit](../manual/img/utilidades/utilidades-secuencia-pdf.png)

- Reparte una lista de elementos con sus **horas**, uno tras otro, desde
  una fecha de inicio.
- Cada elemento, en uno de **dos colores alternos**, con su **Inicio** y su
  **Fin** en el margen.
- Las **fechas** de cada uno se ven **en directo** al rellenarla; los
  elementos se pueden **pegar** («UD1; 55»).
- Puede **saltar los días de los periodos** y tiene su **propio resumen**.


---


## Utilidades: calculadora de fechas

![bg right:40% fit](../manual/img/utilidades/utilidades-calculadora-fechas.png)

- La misma cuenta que un periodo con horas, **sin guardar nada**: jornadas y
  horas entre dos fechas, o la fecha que cierra un total de horas.
- Resultado descargable en **Excel**, con el detalle de cada jornada.
- La sección **Utilidades** se puede **desactivar** por centro o para toda la
  plataforma.

---


<!-- _class: sep -->

# En resumen

## Siete módulos, un mismo centro


---


## En resumen: siete módulos, un mismo centro

- **Convivencia**: parte → notificación → sanción, el mismo flujo para todo el
  centro. Cada perfil ve exactamente lo que necesita:
  - Docente normal: sus grupos.
  - Tutor/a: todo su grupo.
  - Comisión y orientación: todo el centro.
  - Equipo directivo: la configuración de todo lo anterior.
- **Salidas**, **ausencias y guardias**, **reservas**, **incidencias**,
  **calendario** y **utilidades**: cada uno con su uso diario y su configuración.
- Todo queda **registrado, fechado y trazable**, sin depender de cuadernos ni
  hojas sueltas.


---


## Añadir la aplicación al móvil

- GestConv+ es una **aplicación web progresiva**: se puede añadir a la
  pantalla de inicio del móvil como una app nativa, sin tienda de
  aplicaciones ni instalación aparte.
- **Android (Chrome)**: menú ⋮ → **Instalar aplicación** / **Añadir a
  pantalla de inicio** (o el aviso que ofrece Chrome directamente).
- **iPhone/iPad (Safari)**: icono de compartir → **Añadir a pantalla de
  inicio**. Imprescindible usar Safari; ningún otro navegador puede hacerlo
  en iOS.
- Opcional: **avisos push** (salida abierta más de 30 min, tareas pendientes,
  partes a punto de prescribir) desde **Perfil › Ajustes**, si el servidor tiene
  claves configuradas. En iPhone, solo con la app instalada.
- **Tema oscuro**: en **Perfil › Ajustes › Visualización** puedes elegir tema
  *Claro*, *Oscuro* o *Según el dispositivo* (por defecto), que sigue al del
  sistema.


---


## Recursos y soporte

- El **manual de usuario completo** detalla cada pantalla y cada opción de
  configuración, con capturas paso a paso.
- Para el día a día en el móvil, las **fichas de referencia rápida** resumen
  en una página cada función básica: registrar y notificar un parte,
  registrar una ausencia, cumplimentar tareas de sanción, «Mis guardias»,
  repartir y anotar las guardias, atender el alumnado expulsado,
  editar los datos de contacto de un estudiante como tutor/a de grupo,
  para la comisión de convivencia registrar una sanción, buscar con la
  **paleta de comandos** (⌘K/Ctrl+K), y cómo **añadir la app a la pantalla
  de inicio** del móvil. Para el alumnado y las familias, una ficha explica
  cómo consultar las tareas de una sanción con el enlace. Para el equipo directivo, otra ficha resume cómo
  **configurar un curso académico nuevo**.
- Ante cualquier duda sobre un permiso o un ajuste concreto, consulta primero
  la sección de **ajustes** o el capítulo de **roles y permisos** del manual.
- El equipo del centro que administra GestConv+ es el primer punto de
  contacto para incidencias o solicitudes de cambio de configuración.


---


<!-- _class: lead -->

# Gracias

## GestConv+ · Gestión de la convivencia escolar
