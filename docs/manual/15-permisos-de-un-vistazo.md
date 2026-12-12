# Permisos de un vistazo

Este capítulo es una referencia rápida: qué puede hacer cada perfil, resumido en tablas. Los
capítulos anteriores enlazan aquí cada vez que un permiso entra en juego.

## Los perfiles en una línea

| Perfil | En pocas palabras |
|---|---|
| **Docente** | Registra partes y ve solo los suyos |
| **Tutor/a de grupo** | Además, ve los partes y sanciones de su grupo |
| **Comisión de convivencia** | Ve todo el centro y registra las sanciones |
| **Orientador/a** | Lo consulta todo, sin editar nada |
| **Coordinación de actividades** | Gestiona todas las actividades de centro |
| **Administración de centro** | Configura el centro y tiene acceso completo a sus datos |
| **Administración global** | Mantiene la plataforma y todos los centros del servidor |

Los perfiles de **comisión de convivencia**, **orientador/a** y **coordinación de actividades** se asignan a docentes concretos
desde la tarjeta Perfiles del panel del centro (ver
[Administrar el centro educativo](12-administrar-el-centro.md#perfiles)). La condición de
**tutor/a** viene de la asignación de tutorías en la oferta formativa (ver
[Preparar el curso académico](02-preparar-el-curso-academico.md#4-asignar-las-tutorias-de-grupo)).
El resto del profesorado asignado a un grupo, sin ser su tutor/a, no obtiene por ello visibilidad
adicional sobre los partes del grupo.

## Partes de convivencia

| Acción | Docente | Tutor/a del grupo | Comisión | Orientador/a | Admin de centro | Admin global |
|---|:---:|:---:|:---:|:---:|:---:|:---:|
| Ver la sección Partes | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Registrar un nuevo parte | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Ver sus propios partes | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Ver todos los partes del grupo | — | ✓ | ✓ | ✓ | ✓ | ✓ |
| Ver todos los partes del centro | — | — | ✓ | ✓ | ✓ | ✓ |
| Editar sus propios partes | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Editar partes ajenos | — | — | — | — | ✓ | ✓ |
| Reasignar el docente o el estudiante de un parte | — | — | — | — | ✓ | ✓ |
| Eliminar partes | — | — | — | — | ✓ | ✓ |

La comisión de convivencia y la orientación tienen visibilidad ampliada sobre los partes ajenos,
pero no pueden editarlos ni eliminarlos.

## Sanciones

| Acción | Docente | Tutor/a del grupo | Comisión | Orientador/a | Admin de centro | Admin global |
|---|:---:|:---:|:---:|:---:|:---:|:---:|
| Ver sanciones de partes propios | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Ver sanciones del grupo tutorizado | — | ✓ | ✓ | ✓ | ✓ | ✓ |
| Ver todas las sanciones del centro | — | — | ✓ | ✓ | ✓ | ✓ |
| Registrar una nueva sanción | — | — | ✓ | — | ✓ | ✓ |
| Editar o eliminar sanciones | — | — | ✓ | — | ✓ | ✓ |

Solo la comisión de convivencia comparte con los administradores la capacidad de registrar,
editar y eliminar sanciones de cualquier estudiante. La orientación solo puede consultarlas.

## Notificaciones a las familias

Quién puede registrar una comunicación (ver
[Notificaciones](04-convivencia-profesorado.md#notificaciones)) depende de dos ajustes de centro —
*Quién notifica los partes* y *Quién notifica las sanciones* — con tres valores posibles: **el
docente que registró** el parte o la sanción, **el tutor/a del grupo**, o **ambos** (valor por
defecto). Ver [Ajustes del centro](12-administrar-el-centro.md#ajustes-del-centro).

| Acción | Docente autor | Tutor/a del grupo | Comisión | Orientador/a | Admin de centro | Admin global |
|---|:---:|:---:|:---:|:---:|:---:|:---:|
| Ver la cola de Notificaciones | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Notificar un parte | según ajuste | según ajuste | — | — | ✓ | ✓ |
| Notificar una sanción | según ajuste | según ajuste | ✓ | — | ✓ | ✓ |

La cola de pendientes muestra a cada docente los elementos que puede ver según las reglas de
visibilidad de partes y sanciones; el botón **Notificar** solo aparece en los que además puede
notificar.

## Ausencias

Las [ausencias](08-ausencias-y-guardias.md#ausencias) son privadas para el profesorado normal: cada
docente solo gestiona las suyas, y deja de poder modificarlas en cuanto pasa su fecha de fin. Los
administradores, en cambio, tienen acceso completo a las de cualquier docente del centro.

| Acción | Propietario (antes de la fecha de fin) | Propietario (tras la fecha de fin) | Otro docente | Admin de centro | Admin global |
|---|:---:|:---:|:---:|:---:|:---:|
| Ver la sección Ausencias | ✓ | ✓ | ✓ | ✓ | ✓ |
| Ver la pestaña *Ausencias del centro* | — | — | — | ✓ | ✓ |
| Ver una ausencia y sus actividades | ✓ | ✓ | — | ✓ | ✓ |
| Crear una ausencia (propia o de otro docente) | ✓ | — | — | ✓ | ✓ |
| Editar o eliminar la ausencia | ✓ | — | — | ✓ | ✓ |
| Añadir, editar o eliminar actividades y adjuntos | ✓ | — | — | ✓ | ✓ |

Los administradores de centro y globales pueden registrar una ausencia para cualquier docente que
pertenezca al curso académico visualizado, y su acceso no se ve afectado por el bloqueo de fecha que
sí aplica al profesorado normal. Ningún otro docente, ni siquiera compartiendo grupo, puede ver
las ausencias de otra persona.

## Tareas de sanción

Las [tareas de sanción](04-convivencia-profesorado.md#tareas-de-sancion) solo se generan para sanciones
con una medida de rango de fechas, una por cada docente y materia del grupo.

| Acción | Docente asignado a la tarea | Otro docente de materia | Tutor/a del grupo | Comisión | Orientador/a | Admin de centro | Admin global |
|---|:---:|:---:|:---:|:---:|:---:|:---:|:---:|
| Ver la sección Tareas de sanción (propias) | ✓ | ✓* | — | — | — | — | — |
| Cumplimentar o editar una tarea | ✓ | — | — | — | — | — | — |
| Ver el bloque de seguimiento en el detalle de la sanción | — | — | ✓ | ✓ | ✓ | ✓ | ✓ |
| Ver el contenido de una tarea ajena desde ese bloque | — | — | — | — | — | — | — |
| Refrescar las materias de una sanción | — | — | — | ✓ | — | ✓ | ✓ |
| Generar, regenerar o eliminar el [enlace de tareas para el alumno](05-convivencia-comision.md#enlace-de-tareas-para-el-alumno) | — | — | ✓ | ✓ | — | ✓ | ✓ |

\* La sección es visible para cualquier docente que imparta materia a algún grupo en el curso
visualizado, pero cada uno ve únicamente sus propias tareas.

El bloque de seguimiento del detalle de la sanción muestra el estado de cada tarea (pendiente,
cumplimentada o no procede) a quien ya puede ver esa sanción, siguiendo las mismas reglas de
visibilidad que la [tabla de Sanciones](#sanciones) — pero sin dar acceso al contenido de las
tareas de otros docentes, que sigue siendo exclusivo de quien la tiene asignada. **Refrescar
materias** exige además el permiso de edición sobre la sanción, igual que registrar o eliminarla.

## Salidas

Las [salidas del aula](07-salidas.md#salidas-del-aula) las autoriza cualquier docente del
centro. Quién puede registrar el regreso o gestionar el pase prioritario depende del perfil.

| Acción | Docente | Tutor/a del grupo | Comisión | Orientador/a | Admin de centro | Admin global |
|---|:---:|:---:|:---:|:---:|:---:|:---:|
| Autorizar una salida | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Ver quién está fuera ahora | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Marcar «Ha regresado» en una salida que ha autorizado él mismo | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Marcar «Ha regresado» en la salida de otro docente | — | ✓ (su grupo) | — | — | ✓ | ✓ |
| Ver el historial de salidas de un estudiante en su ficha | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Ver y filtrar todas las salidas del curso (pestaña Historial) | — | — | — | — | ✓ | ✓ |
| Eliminar una salida del historial (con confirmación) | — | — | — | — | ✓ | ✓ |
| Conceder, modificar o retirar el pase prioritario | — | — | — | — | ✓ | ✓ |
| Configurar los motivos de salida | — | — | — | — | ✓ | ✓ |

Las altas, los regresos y los cambios en el pase prioritario quedan en el registro de actividad.

## Guardias

Las [guardias](08-ausencias-y-guardias.md#guardias) muestran, para el tramo horario y día
visualizados, las ausencias con sus actividades y el alumnado sancionado del centro.

| Acción | Docente con guardia ese curso | Docente sin ninguna guardia | Admin de centro | Admin global |
|---|:---:|:---:|:---:|:---:|
| Ver la sección Mis guardias / Guardias | ✓ | — | ✓ | ✓ |
| Ver los tramos horarios propios de un día | ✓ | — | ✓ | ✓ |
| Ver todos los tramos horarios de un día (no solo los propios) | — | — | ✓ | ✓ |
| Descargar adjuntos de actividades y tareas de sanción mostrados en la pantalla | ✓ | — | ✓ | ✓ |
| Modificar los datos de un tramo horario desde el botón junto a su título | — | — | ✓ | ✓ |
| [Repartir las guardias](08-ausencias-y-guardias.md#repartir-las-guardias): asignar, cambiar minutos y dar de alta clases (en los tramos propios, el día de la guardia, los futuros y hasta el siguiente día lectivo) | ✓ | — | ✓ | ✓ |
| Repartir las guardias de cualquier tramo y fuera de plazo | — | — | ✓ | ✓ |
| Añadir a un docente sin guardia en el tramo como refuerzo | — | — | ✓ | ✓ |
| Ver el historial de un tramo | ✓ (de sus tramos) | — | ✓ | ✓ |
| Configurar los [puestos de guardia](12-administrar-el-centro.md#puestos-de-guardia) y habilitarlos por tramo | — | — | ✓ | ✓ |
| Ver el [informe de guardias realizadas](08-ausencias-y-guardias.md#informe-de-guardias-realizadas) | — | — | ✓ | ✓ |
| Ver la pantalla de [alumnado expulsado](08-ausencias-y-guardias.md#alumnado-expulsado) y anotar llegadas, salidas y tareas (solo de los destinos que tiene asignados ese día, el día y el siguiente lectivo) | ✓ | — | ✓ | ✓ |
| Ver y anotar en cualquier destino de expulsión y fuera de plazo | — | — | ✓ | ✓ |
| Ver el [informe de alumnado expulsado](08-ausencias-y-guardias.md#informe-de-alumnado-expulsado) | — | — | ✓ | ✓ |

El acceso a la sección no depende de tener guardia justo el día que se está viendo, sino de tener
guardia en **algún** tramo horario del curso académico visualizado; eso permite navegar a otros días
con fines de consulta. Quien entra por tener guardia en algún tramo, aunque ese día concreto no le
corresponda ninguno, ve la pantalla vacía para ese día en lugar de los tramos de otros docentes.

## Centro educativo

| Acción | Docente | Admin de centro | Admin global |
|---|:---:|:---:|:---:|
| Ver el panel del centro | — | ✓ | ✓ |
| Generar los informes agregados (estadísticas por grupo, [salidas](07-salidas.md#informe-de-salidas), [incidencias](10-incidencias.md#informe-de-incidencias) y [guardias realizadas](08-ausencias-y-guardias.md#informe-de-guardias-realizadas)) | — | ✓ | ✓ |
| Ver la [analítica de convivencia](06-convivencia-administracion.md#analitica-de-convivencia) (gráficos de todo el centro) | — | ✓ | ✓ |
| Ver y confirmar la [lista de inicio de curso](02-preparar-el-curso-academico.md#lista-de-comprobacion-de-inicio-de-curso), y ver su aviso en el Inicio | — | ✓ | ✓ |
| Gestionar docentes del curso | — | ✓ | ✓ |
| Gestionar el [personal no docente](12-administrar-el-centro.md#personal-no-docente) del centro | — | ✓ | ✓ |
| Gestionar oferta formativa | — | ✓ | ✓ |
| Gestionar estudiantes | — | ✓ | ✓ |
| Gestionar conductas, medidas y métodos de comunicación | — | ✓ | ✓ |
| Gestionar días no lectivos, con importación desde iCal y CSV de Séneca | — | ✓ | ✓ |
| Gestionar perfiles (comisión, orientación y coordinación de actividades) | — | ✓ | ✓ |
| Gestionar el catálogo de tipos de [actividad](11-calendario-actividades-y-tablon.md#actividades-de-centro) | — | ✓ | ✓ |
| Gestionar el catálogo de [recursos compartidos](09-reservas.md#recursos-compartidos) (categorías, responsables y recursos) | — | ✓ | ✓ |
| Activar o desactivar [secciones](13-administrar-la-plataforma.md#secciones-de-la-aplicacion) (Salidas, Ausencias, Notas, tareas de sanción, Actividades, Reservas, Incidencias) en el centro, salvo que el valor global esté bloqueado | — | ✓ | ✓ |

### Actividades de centro

| Acción | Docente | Coordinación de actividades | Admin de centro | Admin global |
|---|:---:|:---:|:---:|:---:|
| Ver las actividades en el calendario | Las generales y las de sus grupos | Todas | Todas | Todas |
| [Publicar](11-calendario-actividades-y-tablon.md#quien-puede-publicar-actividades) | Solo con el ajuste «Todos» | ✓ | ✓ | ✓ |
| Listar, modificar y eliminar | Solo las que ha publicado, con el ajuste «Todos» | Todas | Todas | Todas |

### Reservas de recursos

| Acción | Docente | Responsable de la categoría | Admin de centro | Admin global |
|---|:---:|:---:|:---:|:---:|
| Ver el calendario y las reservas de todo el centro | ✓ | ✓ | ✓ | ✓ |
| [Reservar](09-reservas.md#reservas-de-recursos) | ✓, salvo en las categorías restringidas | ✓ | ✓ | ✓ |
| Reservar a nombre de otro docente | — | En los recursos de su categoría | ✓ | ✓ |
| Reservar en el pasado o sin límite de antelación | — | ✓ | ✓ | ✓ |
| Editar y eliminar | Solo las suyas | Las de los recursos de su categoría | Todas | Todas |
| Aprobar o rechazar las reservas pendientes | — | Las de su categoría | Todas | Todas |
| Recibir el aviso de una solicitud pendiente | — | Las de su categoría | Si la categoría no tiene responsables | — |
| Registrar una [incidencia sobre la reserva](09-reservas.md#incidencias-de-las-reservas) | Solo en sus reservas aprobadas | En las reservas aprobadas de su categoría | Todas las aprobadas | Todas las aprobadas |
| Ver la marca de incidencia de una reserva | Las de sus reservas | Las de los tipos que gestiona | Todas | Todas |

### Incidencias

Las [incidencias](10-incidencias.md#incidencias) no dependen de la categoría de un recurso sino
del **tipo** de incidencia: **responsable** es quien tiene asignado el tipo o alguno de los de arriba
en la lista jerárquica.

| Acción | Docente | Responsable del tipo | Admin de centro | Admin global |
|---|:---:|:---:|:---:|:---:|
| Registrar una incidencia (también el personal no docente del centro, que no accede a nada más) | ✓ | ✓ | ✓ | ✓ |
| Ver una incidencia | Las que ha registrado | Las de su tipo y los de debajo | Todas | Todas |
| Añadir observaciones y adjuntos | En las suyas | En las de su tipo | Todas | Todas |
| Modificar la descripción | En las suyas, mientras estén abiertas | En las de su tipo | Todas | Todas |
| Asignar prioridad y cambiar el estado, el tipo o la dependencia (también en bloque) | — | En las de su tipo | Todas | Todas |
| Cerrar por duplicidad y reabrir una cerrada | — | En las de su tipo | Todas | Todas |
| Asignar una incidencia a una persona | — | En las de su tipo | Todas | Todas |
| Ver la incidencia, observar y cambiar su prioridad y su estado, si está **asignada** a esa persona | ✓ | ✓ | ✓ | ✓ |
| Generar el informe PDF de una incidencia | Las que puede ver | Las que puede ver | Todas | Todas |
| Eliminar incidencias, una a una o marcadas en el listado | — | — | Todas | Todas |
| Recibir el aviso de una incidencia nueva y el recordatorio de las vencidas | — | Las de su tipo | Si el tipo no tiene responsables | — |
| Recibir los avisos de cambios | En las suyas | En las de su tipo | Si el tipo no tiene responsables | — |
| Configurar los tipos y las prioridades, con su importación y exportación | — | — | ✓ | ✓ |

## Administración global

Las cuentas de **personal no docente** también las gestiona la administración global, desde
[Administración › Usuarios](13-administrar-la-plataforma.md#usuarios-personal-no-docente), en un bloque
aparte de los docentes y con los centros a los que pertenece cada una.

| Acción | Admin global |
|---|:---:|
| Gestionar centros educativos | ✓ |
| Gestionar los usuarios de la plataforma (docentes y personal no docente) | ✓ |
| Ver el registro de actividad | ✓ |
| Configuración global | ✓ |
| Activar el [modo mantenimiento](13-administrar-la-plataforma.md#modo-mantenimiento), que cierra la aplicación al resto de usuarios | ✓ |

## Otras acciones y permisos generales

- Cualquier docente puede ver y editar su propio perfil (nombre, contraseña, correo electrónico).
- La sección [Utilidades](14-utilidades.md) está abierta a todo el profesorado con un centro
  activo; cada calendario del generador es personal de quien lo crea. El personal no docente no la
  ve.
- Las secciones de **Inicio** y **Calendario** son accesibles para todo el profesorado
  autenticado con un centro seleccionado. El **modo tablón** solo pueden activarlo los
  administradores (ver [Calendario y tablón](11-calendario-actividades-y-tablon.md#modo-tablon)).
- En la [ficha del estudiante](04-convivencia-profesorado.md#ficha-del-estudiante), los **datos de
  contacto de la familia** solo son visibles para los administradores, la comisión de
  convivencia, la orientación y los tutores/as del grupo del estudiante; el historial muestra a
  cada docente únicamente los partes y sanciones que ya puede ver según las tablas anteriores. De
  entre todos ellos, solo el **tutor/a del grupo** puede además **editar** esos datos de contacto.
- La sección [Mi tutoría](04-convivencia-profesorado.md#mi-tutoria) del menú lateral solo es visible
  para quien sea **tutor/a de al menos un grupo** en el curso académico visualizado.
- El botón **Exportar a Excel** de los listados de [partes, sanciones, notas, notificaciones y Mi
  tutoría](03-usar-la-aplicacion.md#exportar-un-listado-a-excel) está disponible para quien puede ver
  ese listado, y la hoja contiene **solo las filas que ese perfil ve en pantalla** y sus mismas columnas
  (sin datos de contacto). La exportación de Mi tutoría exige ser tutor/a de algún grupo; la de notas,
  tener activada la sección Notas.
- El **informe en PDF del estudiante** ([ficha](04-convivencia-profesorado.md#informe-de-convivencia-del-estudiante))
  puede generarlo cualquiera que pueda abrir esa ficha, pero cada docente obtiene únicamente los partes y
  sanciones que ya puede ver; los datos de contacto de la familia solo salen para quien los ve en la ficha.
- Los **avisos push** ([Avisos push al móvil](13-administrar-la-plataforma.md#avisos-push-al-movil)) los activa
  cada docente en su dispositivo, si el servidor tiene claves VAPID, y solo recibe los suyos (salidas que él
  autorizó, sus tareas de sanción y los partes que le corresponde notificar).
- La **búsqueda por número** (`#123`) solo devuelve el parte si el docente tiene permiso para verlo.
