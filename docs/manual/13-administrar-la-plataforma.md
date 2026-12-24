# Administrar la plataforma {#administrar-la-plataforma}

Este capítulo es para quien mantiene el servidor donde está instalada la aplicación: la
**administración global**. Un mismo servidor puede alojar varios centros educativos con datos
completamente separados, y el administrador global es quien los crea y los mantiene. La
instalación inicial se explica en
[Instalación y puesta en marcha](01-instalacion-y-puesta-en-marcha.md).

## El panel de administración

La sección **Administración** del menú lateral, visible solo para los administradores globales,
reúne en tarjetas la gestión de toda la plataforma: centros educativos, usuarios (docentes y
personal no docente), registro de actividad, copia de seguridad y versión instalada, estado del
sistema (si el worker funciona y si hay mensajes fallidos) y ajustes globales.

![Panel de Administración con las tarjetas de usuarios, centros, registro de actividad, copia de seguridad y versión (con la fecha de la última copia), estado del sistema y ajustes globales](img/admin/admin-sistema-tarjeta.png)

### Centros educativos

La tarjeta **Centros educativos** lista los centros alojados en el servidor y permite crearlos,
editarlos y eliminarlos.

- **Crear un centro** solo requiere tres datos: código, nombre y localidad. Al crearlo, la
  aplicación genera automáticamente su primer curso académico (el que está en marcha o, desde julio, el
  siguiente; ya marcado como activo) y sus catálogos por defecto de conductas, medidas y métodos de comunicación (ver
  [Catálogos del centro](12-administrar-el-centro.md#catalogos-del-centro)).
- **Editar un centro** permite, además de corregir sus datos, designar qué docentes son sus
  **administradores de centro**.
- **Eliminar un centro** borra en cascada todos sus datos: cursos, estudiantes, partes, sanciones
  y comunicaciones. No se puede deshacer.

### Usuarios

La tarjeta **Usuarios** gestiona las cuentas del servidor y las separa en dos bloques: **Docentes**
y, aparte y con otro color, **Personal no docente** (ver más abajo).

#### Docentes

Permite crear y editar cualquier cuenta de docente del servidor, con
independencia del centro al que pertenezca. El listado muestra el nombre, el usuario, el **correo
electrónico** y los roles de cada docente; si un docente ha pedido cambiar su correo y aún no lo ha
verificado, se indica debajo como *Pendiente de verificar*. El buscador encuentra por nombre,
apellidos, usuario o correo (también el pendiente).

![Formulario de alta de un docente](img/admin/admin-docente-formulario.png)

El formulario de alta y edición incluye, además del nombre, apellidos, usuario y correo
electrónico, tres opciones:

- **Modo de acceso** — contraseña propia o autenticación externa vía usuario IdEA (Séneca). Con
  autenticación externa, la aplicación no gestiona ninguna contraseña para esa cuenta.
- **Administrador global** — concede acceso total a todos los centros, todos los cursos y toda la
  configuración del sistema.
- **Cuenta activa** — una cuenta inactiva no puede iniciar sesión ni recibe avisos. Al desactivarla se
  cierran también las sesiones que tuviera abiertas.

Por seguridad, un administrador no puede quitarse a sí mismo el rol de administrador global ni
desactivar su propia cuenta desde este formulario.

#### Forzar cambio de contraseña

Al crear o editar un docente con acceso por contraseña, una opción adicional permite **forzar el
cambio de contraseña** en el próximo acceso: la próxima vez que ese docente inicie sesión queda
confinado a una pantalla dedicada de cambio de contraseña hasta que la cambie (o cierre sesión).
Es la vía recomendada para entregar una contraseña provisional a un docente nuevo o para forzar
la renovación de una contraseña que se sospeche comprometida.

#### Personal no docente {#usuarios-personal-no-docente}

El segundo bloque de **Usuarios** lista todas las cuentas de [personal no docente](12-administrar-el-centro.md#personal-no-docente)
del servidor, con los **centros** a los que pertenece cada una. Los docentes no aparecen en él y estas
cuentas no aparecen entre los docentes.

![Bloque de personal no docente en Usuarios, con los centros de cada persona](img/admin/admin-usuarios-no-docentes.png)

Desde aquí se puede:

- **Crear** una cuenta (**Nuevo personal no docente**): nombre, apellidos, usuario, correo electrónico
  (obligatorio) y los **centros** a los que pertenecerá, que pueden quedar vacíos y asociarse más
  tarde. El acceso inicial es una **contraseña** (la persona deberá cambiarla en su primer acceso)
  o un **enlace de invitación** por correo, válido 7 días.
- **Editar** nombre, usuario, correo, contraseña, estado y **centros**. Si se le quita un centro, deja
  de ser responsable de sus tipos de incidencia; sus incidencias se conservan.
![Formulario de alta de personal no docente, con los centros y el acceso inicial](img/admin/admin-no-docente-formulario.png)

- **Enviar la invitación** otra vez, si caducó o no llegó.
- **Eliminar** la cuenta. Si tiene incidencias u otros datos asociados no se puede eliminar: en ese
  caso, se desactiva.

La dirección de cada centro puede, además, incorporar y gestionar a su personal no docente desde
Centro educativo; esta pantalla es la vía para quien administra varios centros o para crear cuentas
antes de asignarlas.

### Registro de actividad

El registro de actividad recoge las acciones relevantes realizadas en la plataforma. Solo es
visible para los administradores globales.

![Registro de actividad con el listado de acciones](img/admin/admin-registro-actividad.png)

- **Qué se registra** — inicios y cierres de sesión (incluidos los intentos fallidos), cualquier
  operación de escritura y las importaciones y exportaciones de datos.
- **Datos** — la última columna detalla cada acción como una lista de **campo y valor** con las
  etiquetas traducidas (el elemento afectado, el estudiante o el grupo, el método y el resultado
  de una comunicación, cuántos registros se han importado…). En las modificaciones muestra cada
  cambio con su valor anterior y el nuevo (*Descripción: texto anterior → texto nuevo*). Las
  acciones sin datos asociados, como un inicio de sesión, muestran un guion.
- **Filtros** — por usuario, centro educativo, curso académico, tipo de acción y rango de fechas,
  con ordenación por fecha ascendente o descendente.
- **Retención** — las entradas anteriores al número de días del ajuste **Retención de los
  registros** (ver [Notificaciones a familias](#notificaciones-a-familias), 90 días por defecto)
  se purgan automáticamente cada semana mediante una tarea programada.

## Correo electrónico del servidor

!!! note "No confundir con la sección «Notificaciones» de la aplicación"
    Esta sección trata de los **correos electrónicos automáticos** que envía la aplicación
    (verificación de dirección, restablecimiento de contraseña, avisos al profesorado). El
    registro de las **comunicaciones con las familias** sobre partes y sanciones se hace desde la
    sección Notificaciones del menú lateral y se explica en
    [El trabajo diario del profesorado](04-convivencia-profesorado.md#notificaciones).

### Activar el correo

El envío de correo está **desactivado por defecto** (`MAILER_DSN=null://null`: los mensajes se
descartan). Para activarlo, define en el entorno (o en `.env.local`):

```bash
# Servidor SMTP propio o de tu proveedor
MAILER_DSN=smtp://usuario:clave@servidor:587
# Dirección remitente de los correos automáticos
MAILER_FROM=no-responder@tucentro.example.org
```

Configura también `DEFAULT_URI` con la URL pública de la aplicación: es la que se usa para
construir los enlaces incluidos en los correos.

Con el correo activo, la aplicación envía dos tipos de mensaje que no se pueden desactivar:

- **Verificación de email** — cuando un docente añade o cambia su dirección en su perfil, recibe
  un enlace para confirmarla.
- **Restablecimiento de contraseña** — enlace de un solo uso con caducidad de 1 hora, solicitado
  desde la pantalla de acceso.

Además, envía los [avisos de partes y
sanciones](06-convivencia-administracion.md#avisos-de-partes-y-sanciones), que sí son configurables.

### Usar una cuenta de Gmail

Para pruebas o centros pequeños puede usarse una cuenta de Gmail con una
[contraseña de aplicación](https://support.google.com/accounts/answer/185833):

```bash
MAILER_DSN=gmail://USUARIO:CONTRASEÑA_DE_APLICACION@default
```

Gmail impone límites de envío diarios y puede bloquear la cuenta ante usos intensivos, así que
**no es recomendable en producción**: usa el SMTP institucional o un proveedor transaccional.

### Envío asíncrono

Los correos no se envían durante la petición web: se encolan y los procesa un *worker* en segundo
plano (el contenedor `worker` en Docker, o el proceso que lanzan los scripts de arranque del
binario nativo). El correo de restablecimiento de contraseña es la excepción: se envía al momento
por la urgencia del token. Los detalles de la cola, los reintentos y los comandos de diagnóstico
están en [Correos en cola (Messenger)](#correos-en-cola-messenger).

## Sistema de ajustes {#sistema-de-ajustes}

La pantalla de **Ajustes** existe en tres sitios, uno por ámbito: la tarjeta **Ajustes globales**
del panel de administración (todo el servidor), la tarjeta **Ajustes** del panel de
[Centro educativo](12-administrar-el-centro.md#ajustes-del-centro) (un centro concreto) y el
apartado **Ajustes** del perfil de cada docente (valores personales).

Cuando un ajuste tiene valor en varios niveles, se resuelve en este orden de prioridad:

**docente > centro > global > valor por defecto**

### Buscar y moverse por los ajustes {#buscar-en-los-ajustes}

Como hay muchos ajustes, la parte superior de la pantalla lleva una **barra fija** (se queda visible
al desplazarse) para encontrarlos sin recorrer la lista entera:

![Ajustes globales con la barra de búsqueda, las categorías y los candados](img/ajustes/ajustes-candados.png)

- **Buscador.** Escribe una o varias palabras y la lista se reduce al momento a los ajustes que
  las contienen todas, sin importar mayúsculas ni tildes: se busca en el nombre, la descripción, la
  categoría y la clave interna del ajuste. Debajo se indica cuántos quedan («4 de 28 ajustes») y,
  si ninguno coincide, se avisa. La tecla **/** lleva el cursor al buscador desde cualquier punto
  de la pantalla y **Esc** borra la búsqueda.

  ![«Mis ajustes» filtrados al buscar «prescripción»](img/ajustes/ajustes-busqueda.png)

- **Categorías.** La fila de pestañas muestra cada categoría con su número de ajustes; pulsar una
  lleva a su sección, y la que se está leyendo queda resaltada al desplazarse. Con una búsqueda
  activa, cada pestaña indica cuántos resultados tiene y las que no tienen ninguno se atenúan. Los
  [avisos por correo que se reciben](#avisos-que-se-reciben) se reparten en cinco categorías (partes,
  sanciones, tareas y notas, reservas e incidencias) para no formar una lista interminable.

  ![Categoría «Recibir avisos de reservas» seleccionada en la barra](img/ajustes/ajustes-categorias.png)

- **Solo los modificados.** En cuanto hay algún ajuste con un valor propio en ese nivel, aparece
  esta casilla con su recuento, y los ajustes personalizados llevan la etiqueta **Modificado**.
  Marcarla deja solo esos ajustes: la forma más rápida de ver qué se ha cambiado respecto de los
  valores por defecto.

  ![«Solo los modificados» marcado, con un único ajuste personalizado](img/ajustes/ajustes-modificados.png)

El filtro sigue aplicado cuando se guarda un ajuste. Al pulsar una categoría, la dirección de la
página se actualiza (termina en algo como `#settings-cat-settings_category_bookings`), de modo que se
puede copiar para llevar a alguien directamente a esa categoría.

### Bloqueo de ajustes

Un administrador global o de centro puede **bloquear** el valor de un ajuste con el icono del
candado, junto al campo. El bloqueo invierte el orden de prioridad habitual para forzar un valor
concreto en todos los niveles inferiores:

![Pantalla de ajustes con candados junto a los campos](img/ajustes/ajustes-candados.png)

- Un ajuste **global bloqueado** se aplica siempre, sin excepción: ignora cualquier valor de
  centro o de docente.
- Un ajuste **de centro bloqueado** se aplica a todos los docentes de ese centro, ignorando
  cualquier valor personal — pero sigue por debajo de un bloqueo global, si lo hay.

Solo se puede bloquear un ajuste que ya tiene un valor guardado explícitamente en ese nivel (no
el valor por defecto): el candado aparece deshabilitado hasta que se guarda un valor. Desbloquear
no borra el valor guardado; simplemente deja de forzarlo sobre los niveles inferiores.

## Ajustes disponibles

La pantalla de ajustes agrupa cada uno en una de estas categorías, en este mismo orden:
Mantenimiento, Secciones de la aplicación, Visualización, Correo electrónico, Modo tablón, Actividades,
Reservas, Notificaciones a familias, Avisos por correo, Recibir avisos de partes, de sanciones, de tareas y notas
de reservas y de incidencias, Personalización de informes, Plantillas de informes,
Ausencias, Tareas de sanción y Subida de ficheros.

### Visualización

| Ajuste | Ámbito | Tipo | Rango | Por defecto |
|---|---|---|---|---|
| Resultados por página | Docente | Entero | 5-100 | 20 |

Número de elementos que se muestran en los listados paginados (partes, sanciones, estudiantes,
etc.). Es un ajuste exclusivamente personal: cada docente configura el suyo desde su propio
perfil, y no admite valor global ni de centro.

| Ajuste | Ámbito | Tipo | Opciones | Por defecto |
|---|---|---|---|---|
| Tema de la aplicación | Global, docente | Opción | Según el dispositivo, Claro, Oscuro | Según el dispositivo |

Combinación de colores de la aplicación (ver [Tema claro y oscuro](03-usar-la-aplicacion.md#tema-claro-y-oscuro)).
Cada docente elige el suyo en sus ajustes; el valor global es el que ven quienes no han elegido y las pantallas
sin sesión (el acceso, la recuperación de contraseña). Se puede **bloquear** el valor global para imponerlo a
todo el servidor. No tiene valor por centro, y el [modo tablón](11-calendario-actividades-y-tablon.md#modo-tablon)
conserva su propio tema.

| Ajuste | Ámbito | Tipo | Por defecto |
|---|---|---|---|
| Selección rápida de alumnado (formularios de parte y de nota) | Global, centro, docente | Booleano (sí/no) | Activado |

Activa o desactiva la **selección rápida** del formulario de
[nuevo parte](04-convivencia-profesorado.md#registrar-un-nuevo-parte): los botones de grupo bajo el buscador
de estudiantes, pensados para elegir con pocos toques desde el móvil. Un administrador global puede
desactivarla para todo el servidor, uno de centro para su centro, y cada docente para sí mismo
(por ejemplo, quien prefiere buscar siempre por nombre). Desactivada, el formulario conserva el
buscador, que funciona igual.

| Ajuste | Ámbito | Tipo | Rango | Por defecto |
|---|---|---|---|---|
| Caducidad de los borradores de partes (horas) | Global | Entero | 0-168 | 24 |

Tiempo que se conserva, en el dispositivo de cada docente, el
[borrador de un parte](04-convivencia-profesorado.md#registrar-un-nuevo-parte) sin enviar. Pasado ese
tiempo se elimina solo al abrir cualquier pantalla de la aplicación. **Con 0 los borradores quedan
desactivados**: no se guarda nada y se borra el que hubiera. Los borradores contienen datos del alumnado y
nunca salen del dispositivo; un centro con equipos compartidos o con una política de protección de datos
estricta puede acortar el plazo o desactivarlos. Es un ajuste solo global: afecta a toda la plataforma.

### Correo electrónico

| Ajuste | Ámbito | Tipo | Por defecto |
|---|---|---|---|
| Activar notificaciones automáticas | Global, centro, docente | Booleano (sí/no) | Activado |

Activa o desactiva todos los correos automáticos de avisos de la aplicación (ver
[Avisos de partes y sanciones](06-convivencia-administracion.md#avisos-de-partes-y-sanciones)). Tiene los
tres ámbitos disponibles: un administrador global puede desactivarlos para todo el servidor, uno de
centro para su centro, y cada docente para sí mismo.

### Actividades

| Ajuste | Ámbito | Tipo | Por defecto |
|---|---|---|---|
| Quién puede publicar actividades | Global, centro | Todos / Equipo directivo | Equipo directivo |

Decide quién puede crear, editar y eliminar las
[actividades de centro](11-calendario-actividades-y-tablon.md#quien-puede-publicar-actividades): solo la
dirección y los administradores (valor por defecto) o cualquier docente del centro, que entonces
solo gestiona las que ha publicado él. La coordinación de actividades, un perfil del centro,
gestiona todas en cualquier caso.

### Reservas {#reservas}

| Ajuste | Ámbito | Tipo | Rango | Por defecto |
|---|---|---|---|---|
| Antelación máxima de las reservas (días) | Global, centro | Entero | 0-365 | 0 (sin límite) |

Cuántos días por delante de hoy, como máximo, puede [reservar](09-reservas.md#reservas-de-recursos) un
docente un recurso compartido. Cada categoría de recursos puede fijar su propio límite
([Recursos compartidos](09-reservas.md#recursos-compartidos)), que sustituye a este; la
dirección y los responsables de la categoría no tienen límite.

### Modo tablón

Cuatro ajustes de ámbito global o de centro controlan la duración de las pantallas, los días de
antelación de las actividades y el tema de colores del modo tablón. Se describen en
[Ajustes del modo tablón](11-calendario-actividades-y-tablon.md#ajustes-del-modo-tablon).

### Notificaciones a familias

| Ajuste | Ámbito | Tipo | Rango | Por defecto |
|---|---|---|---|---|
| Quién notifica los partes de convivencia | Global, centro | Opciones (El docente del parte / El tutor/a de grupo / Ambos) | — | Ambos |
| Quién notifica las sanciones | Global, centro | Opciones (El docente de la sanción / El tutor/a de grupo / Ambos) | — | Ambos |
| Días para la prescripción automática de partes | Global, centro | Entero (días) | 0-365 | 14 |
| Aviso de prescripción próxima de partes | Global, centro, docente | Entero (días) | 0-365 | 7 |
| Días para la prescripción automática de sanciones | Global, centro | Entero (días) | 0-365 | 0 (no prescriben) |
| Aviso de prescripción próxima de sanciones | Global, centro, docente | Entero (días) | 0-365 | 7 |
| Partes que indican reincidencia | Global, centro | Entero (partes) | 0-50 | 0 (desactivada) |
| Días de la alerta de reincidencia | Global, centro | Entero (días) | 1-365 | 30 |
| Registrar los avisos por correo | Global, centro | Booleano | — | Activado |
| Retención de los registros | Global | Entero (días) | 0-3650 | 90 |

Los dos primeros determinan, además de los administradores, qué docentes pueden registrar una
comunicación con la familia (ver
[Notificaciones](04-convivencia-profesorado.md#notificaciones)).

El tercero y el cuarto controlan la
[prescripción automática](06-convivencia-administracion.md#prescripcion-automatica-de-partes-sin-notificar)
y el
[aviso de prescripción próxima](06-convivencia-administracion.md#aviso-de-prescripcion-proxima) de los
partes; el quinto y el sexto, los equivalentes para las
[sanciones](06-convivencia-administracion.md#prescripcion-de-sanciones-sin-notificar), que **por
defecto no prescriben** (0 días): hasta que se les asigne un plazo, la aplicación se comporta
como si esa función no existiera. En todos ellos, un valor de 0 desactiva la tarea para ese
nivel. Los avisos de prescripción próxima son los únicos que admiten también un valor personal de
docente, que prevalece sobre el de su centro.

El séptimo activa o desactiva el
[registro de avisos por correo](06-convivencia-administracion.md#registro-de-avisos-por-correo): si
está desactivado, los avisos se siguen enviando con normalidad, pero no queda constancia de
ellos.

El octavo controla cuántos días se conservan las entradas del
[registro de actividad](#registro-de-actividad) y del
[registro de avisos por correo](06-convivencia-administracion.md#registro-de-avisos-por-correo) antes
de que una tarea programada semanal (domingos a las 3:00) las elimine. Es el único de los ocho
con ámbito exclusivamente global, ya que también gobierna la retención del registro de actividad,
que no está asociado a ningún centro. Un valor de 0 desactiva esta eliminación automática.

### Avisos por correo

| Ajuste | Opciones | Por defecto |
|---|---|---|
| Forma de recibir los avisos por correo (global, centro y docente) | Resumen diario / Inmediata | Resumen diario |
| Hora del resumen diario (global, centro y docente) | Entero 0-23 (hora del servidor) | 7 |
| Parte registrado | A nadie / Al docente que lo registra / Al tutor/a de grupo / A ambos | A nadie |
| Parte notificado a la familia | A nadie / Al docente que lo registró / Al tutor/a de grupo / A ambos | A nadie |
| Parte modificado | A nadie / Al docente que lo registró / Al tutor/a de grupo / A ambos | A nadie |
| Parte eliminado | A nadie / Al docente que lo registró / Al tutor/a de grupo / A ambos | A nadie |
| Parte prescrito | A nadie / Al docente que lo registró / Al tutor/a de grupo / A ambos | A nadie |
| Parte incorporado a una sanción | A nadie / Al docente que lo registró / Al tutor/a de grupo / A ambos | A nadie |
| Sanción notificada a la familia | A nadie / A los docentes de los partes / Al tutor/a de grupo / A ambos | A nadie |
| Sanción prescrita (automática o marcada por un administrador) | A nadie / Al docente que la registró / Al tutor/a de grupo / A ambos | A nadie |
| Parte sancionable (comisión de convivencia) | A nadie / A la comisión de convivencia | A nadie |
| Nota que implica registro de parte | A nadie / Al tutor/a de grupo / Al equipo directivo / A ambos | A nadie |
| Reincidencia de partes | A nadie / Al tutor/a de grupo / Al equipo directivo / A ambos | A nadie |
| Enviar parte adjunto al correo | Sí / No | No |
| Enviar sanción adjunta al correo | Sí / No | No |
| Tareas de sanción asignadas | Sí / No | Sí |
| Prefijo del asunto de los correos | Texto libre (máx. 50 caracteres) | *(vacío)* |

Los dos primeros controlan **cuándo** llegan los avisos: por defecto, todos juntos en un único
[resumen diario](06-convivencia-administracion.md#resumen-diario) por docente y centro, a la hora
indicada; cada docente puede preferir la forma inmediata (un correo por aviso), salvo que un
administrador bloquee el ajuste. El resto de la tabla indica **qué** avisos se envían.

Uno por cada evento de un parte o una sanción; determinan si se envía un correo y a quién. El
aviso de parte modificado no se dispara al marcar un parte como prescrito, que tiene su propio
ajuste independiente, y el aviso a la comisión de convivencia solo se envía cuando un parte queda
notificado a la familia y todavía puede ser sancionado. El aviso de **nota que implica registro de
parte** se envía la primera vez que un estudiante alcanza o supera el umbral de un tipo de
[nota diaria](04-convivencia-profesorado.md#notas) activa; si se sigue por encima del umbral con notas
nuevas no se repite, y el correo incluye el detalle completo de las notas activas de ese tipo. El
aviso de **reincidencia de partes** se explica en
[Alerta de reincidencia](06-convivencia-administracion.md#alerta-de-reincidencia-de-partes). Los
dos ajustes de adjuntar PDF al correo adjuntan el PDF del parte o de la sanción a los correos
anteriores. Estos ajustes deciden **a quién** se envía cada aviso y se fijan a nivel global o de
centro; que cada persona **reciba o no** un aviso concreto se configura aparte, en
[Avisos que se reciben](#avisos-que-se-reciben). Salvo **Tareas de
sanción asignadas**, todos están desactivados o vacíos por defecto. El detalle de cada aviso está
en [Avisos de partes y sanciones](06-convivencia-administracion.md#avisos-de-partes-y-sanciones).

Los avisos de las [incidencias](10-incidencias.md#avisos-de-incidencias) llegan a quien la
registró y a sus responsables (o a la dirección, si el tipo no tiene), salvo a quien hace el cambio;
no dependen de estos ajustes de «a quién» sino solo de los interruptores de
[Avisos que se reciben](#avisos-que-se-reciben).

El **prefijo del asunto** se antepone, seguido de un espacio, al asunto de todos los correos de
esta tabla (partes, sanciones, tareas de sanción y notas diarias) — por ejemplo, con el prefijo
`[GestConv+]`, un aviso de parte registrado llegaría con el asunto `[GestConv+] Nuevo parte de
convivencia: Ana García` en vez de `Nuevo parte de convivencia: Ana García`. Si se deja vacío, el
asunto no cambia. Un centro con un valor propio anula el prefijo global para sus correos; si
ninguno de los dos está definido, no se añade ningún prefijo.

**Tareas de sanción asignadas**, a diferencia de los anteriores, está **activado por defecto**: en
cuanto se generan las tareas de una sanción (ver
[Tareas de sanción](04-convivencia-profesorado.md#tareas-de-sancion)), cada docente afectado recibe un
correo con las materias pendientes. Junto a él, el ajuste **Días de antelación del recordatorio de
tareas de sanción** (entero, global y de centro, 0-365, por defecto 3) controla un segundo aviso:
una tarea programada diaria (a las 6:00) envía un recordatorio a quien todavía tenga tareas
pendientes cuya sanción empiece dentro de ese número de días. Un valor de 0 desactiva el
recordatorio para ese ámbito; no afecta al correo de asignación, que se rige solo por el ajuste
booleano anterior.

### Avisos que se reciben {#avisos-que-se-reciben}

Cada **tipo de aviso por correo** tiene un interruptor **Sí / No** (activado por defecto) que decide
si el aviso llega a una persona, ya sea como correo o como línea del
[resumen diario](06-convivencia-administracion.md#resumen-diario). Son 27 ajustes, uno por tipo, con los
mismos nombres que en el registro de correos: parte registrado, notificado, modificado, eliminado,
prescrito (a mano y automático), incorporado a una sanción y sancionable (comisión de convivencia);
sanción notificada, prescrita (a mano y automática); tarea de sanción asignada y su recordatorio;
nota que implica registro de parte; reincidencia de partes; aviso de parte o sanción próximos a prescribir; reserva pendiente
de validar, aprobada y rechazada; e incidencias: nueva, cambio de estado, prioridad asignada, nueva
observación, cambios en los datos, incidencia asignada a ti y recordatorio de las vencidas.

Se pueden fijar en **los tres niveles** (ámbito global, de centro y de docente), con la misma regla
que el resto de ajustes:

- El **docente** elige los suyos en **Mi perfil › Ajustes**, en las categorías **Recibir avisos de
  partes**, **de sanciones**, **de tareas y notas**, **de reservas** y **de incidencias**.
- El **centro** puede fijar un valor para todo su profesorado. Si lo **bloquea**, ningún docente
  puede cambiarlo.
- La **plataforma** puede fijarlo para todos los centros y, igualmente, bloquearlo.
- Un valor sin bloquear actúa como valor por defecto: el nivel inferior puede cambiarlo.

Estos interruptores **no sustituyen** a los ajustes de [Avisos por correo](#avisos-por-correo): estos
deciden **a quién** se envía cada aviso (por ejemplo, «al tutor/a de grupo»); aquellos, si esa persona
lo recibe o no. Para recibir un aviso hacen falta las dos cosas. Quien desactiva un tipo no recibe
ni el correo ni la línea del resumen diario, pero **la campana y el panel de inicio siguen
mostrando** lo pendiente (partes por notificar, próximos a prescribir, reservas por validar,
incidencias…): son un recuento de trabajo, no un correo.

### Personalización de informes

Todos los informes PDF (partes, sanciones, estadísticas por grupo, salidas, incidencias, analítica
de convivencia, informe de un estudiante, actividades y profesorado de guardia; ver
[Informes](06-convivencia-administracion.md#informes) y
[Tramos horarios](12-administrar-el-centro.md#tramos-horarios)) comparten **un solo encabezado, un
solo pie de página y un solo texto final**, que se configuran una vez para la plataforma o para cada
centro:

| Ajuste | Ámbito | Tipo | Por defecto |
|---|---|---|---|
| Logotipo del centro | Global, centro | Imagen PNG o JPEG (hasta 2 MB) | Sin logotipo |
| Logotipo de la administración educativa | Global, centro | Imagen PNG o JPEG (hasta 2 MB) | Sin logotipo |
| Encabezado de los documentos (con logotipos) | Global, centro | Tabla | Ver abajo |
| Encabezado de los documentos (sin logotipos) | Global, centro | Tabla | Ver abajo |
| Pie de página de los documentos | Global, centro | Tabla | «Generado con GestConv+ el {current_date} a las {current_time}» |
| Margen mínimo del encabezado | Global, centro | Entero (mm, 10-80) | 22 |
| Texto al final del documento | Global, centro | Texto enriquecido | «En {city} a {current_day} de {current_month_name} de {current_year}» |
| Marca de agua de borrador | Global, centro | Booleano | Desactivada |

**Logotipos.** Se suben arrastrando la imagen sobre el recuadro o haciendo clic en él; solo se
admiten PNG y JPEG. El de la plataforma vale para los centros que no suban el suyo (por ejemplo, el
de la Junta de Andalucía como logotipo de la administración educativa para todos). Se dibujan donde
el encabezado o el pie dicen `{logo}` (el del centro) y `{logo2}` (el de la administración), a no
más de 1,6 cm de alto y ajustados al ancho de su celda.

**Dos encabezados.** Si hay **algún logotipo** (del centro o de la plataforma), los PDF usan el
**encabezado con logotipos**; si no hay **ninguno**, el **encabezado sin logotipos**. Así, un centro
que aún no ha subido logotipos no tiene huecos vacíos en sus documentos. De fábrica, los dos son una
tabla como la de los documentos habituales de los centros:

- con logotipos: el logotipo del centro, el texto en tres filas («Centro - Localidad» sobre fondo
  de color, el título del informe y, abajo, «Curso 2025-2026» y «Página X de Y») y el logotipo de la
  administración, cada logotipo tan alto como las tres filas;
- sin logotipos, solo las columnas centrales.

La fecha en que se genera el PDF no va en el encabezado: la dice el pie de página.

![El encabezado con logotipos en el editor, con la vista previa con los datos y los logotipos del centro](img/ajustes/ajustes-encabezado-documentos.png)

Y así queda en el PDF de un parte:

![Primera página del PDF de un parte con el encabezado de fábrica y los dos logotipos](img/informes/pdf-encabezado-logotipos.png)

El encabezado y el pie se editan con un **editor de tablas**: se pueden añadir y quitar filas y
columnas, combinar celdas, quitar las líneas de la tabla, dar color de fondo a una celda, alinear el
texto, cambiar su color y su tamaño, e insertar campos con el desplegable **Insertar campo…**.
Debajo del editor, una **vista previa** muestra cómo quedará con los datos del centro (o de un centro
de ejemplo, en los ajustes globales) y sus logotipos. **Restaurar el predeterminado** vuelve a la
tabla de fábrica.

El **margen mínimo** es la altura, en milímetros desde el borde superior, por debajo de la cual
empieza siempre el contenido. El encabezado se mide en cada PDF: si es más alto, el contenido
empieza debajo de él sin tener que tocar nada. Conviene subir el margen si la
[plantilla PDF](#plantillas-de-informes) del centro tiene un membrete que el texto no debe pisar.

El **texto al final del documento** se añade una sola vez, al final del contenido, en los PDF de
partes, sanciones, incidencias, actividades y el informe de un estudiante. Por defecto es la fecha y
la localidad de generación (por ejemplo, «En Sevilla a 10 de julio de 2026»); se puede sustituir por
otro texto o vaciar.

!!! note "Al actualizar desde una versión anterior"
    Antes cada informe tenía su propio encabezado (izquierda y derecha), margen y pie. Al actualizar,
    lo que se hubiera personalizado en el **informe de partes** pasa a los ajustes únicos, en el mismo
    nivel y con su candado: su encabezado, como una tabla de dos columnas sin líneas en el
    **encabezado sin logotipos** (con «Página X de Y» a la derecha); su margen; y su pie, como texto
    final. Lo personalizado en los demás informes se pierde. Si después se suben logotipos, el
    encabezado con logotipos es el de fábrica: se puede ajustar a mano.

La **marca de agua de borrador**, cuando está activada, superpone el texto «BORRADOR» en diagonal
sobre el PDF de un parte o una sanción mientras no se haya notificado a la familia; desaparece en
cuanto se registra la notificación. También se aplica al informe de una [actividad](11-calendario-actividades-y-tablon.md#informe-de-una-actividad)
mientras esté en borrador.

Dentro del encabezado, el pie y el texto final se pueden escribir **marcadores** que se sustituyen
por los datos reales al generar el PDF. Los de un informe concreto (como `{student_name}`) quedan
vacíos en los informes que no los tienen. Un marcador desconocido (por ejemplo, con una errata) no
rompe el informe: se muestra tal cual en el PDF, lo que facilita detectar el error. Esta misma tabla
está disponible sin salir de la pantalla de ajustes, en el popover del icono ⓘ que acompaña a estos
ajustes. El informe de actividad tiene además `{event_name}` (nombre de la actividad) y
`{event_date}` (su fecha), y el de una [incidencia](10-incidencias.md#informe-de-una-incidencia),
`{issue_nr}` (su número) y `{issue_type}` (su tipo, con la ruta completa).

| Marcador | Se sustituye por | Disponible en |
|---|---|---|
| `{title}` | Título genérico del informe («Informe de parte de convivencia» / «Informe de sanción de convivencia» / «Estadísticas por grupo» / «Profesorado de guardia» / «Informe de incidencia») | Todos |
| `{report_nr}` | Número del parte | Solo partes |
| `{student_name}` | Nombre completo del estudiante | Partes, sanciones e informe del estudiante |
| `{group_name}` | Nombre del grupo (en el informe del estudiante, todos sus grupos separados por comas) | Partes, sanciones e informe del estudiante |
| `{centre_name}` | Nombre del centro educativo | Todos |
| `{academic_year}` | Nombre del curso académico | Todos |
| `{date_from}` / `{date_to}` | Fechas de inicio y fin del rango consultado (en el informe del estudiante quedan vacías si no se indicó fecha) | Solo estadísticas por grupo, salidas, incidencias, analítica de convivencia e informe del estudiante |
| `{issue_nr}` | Número de la incidencia | Solo incidencias |
| `{issue_type}` | Tipo de la incidencia, con su ruta completa | Solo incidencias |
| `{city}` | Ciudad del centro educativo | Todos |
| `{current_date}` | Fecha de generación del PDF (dd/mm/aaaa) | Todos |
| `{current_time}` | Hora de generación del PDF (hh:mm) | Todos |
| `{current_day}` | Día del mes de generación del PDF, sin ceros a la izquierda | Todos |
| `{current_month_name}` | Nombre del mes de generación del PDF, en minúscula (p. ej. «julio») | Todos |
| `{current_year}` | Año de generación del PDF | Todos |
| `{page}` / `{pages}` | Número de la página y total de páginas | Encabezado y pie |
| `{logo}` / `{logo2}` | Logotipo del centro y de la administración educativa (no ocupa sitio si no hay) | Encabezado y pie |

### Plantillas de informes

| Ajuste | Ámbito | Tipo | Por defecto |
|---|---|---|---|
| Plantilla PDF general (vertical) | Centro | Fichero PDF | Sin plantilla |
| Plantilla PDF general (apaisada) | Centro | Fichero PDF | Sin plantilla |
| Plantilla PDF de informe de partes | Centro | Fichero PDF | Sin plantilla |
| Plantilla PDF de informe de sanciones | Centro | Fichero PDF | Sin plantilla |
| Plantilla PDF de estadísticas por grupo | Centro | Fichero PDF | Sin plantilla |
| Plantilla PDF de profesorado de guardia | Centro | Fichero PDF | Sin plantilla |
| Plantilla PDF del informe de salidas | Centro | Fichero PDF | Sin plantilla |
| Plantilla PDF del informe de incidencias | Centro | Fichero PDF | Sin plantilla |
| Plantilla PDF de informe de actividad | Centro | Fichero PDF | Sin plantilla |
| Plantilla PDF de informe de incidencia | Centro | Fichero PDF | Sin plantilla |
| Plantilla PDF de informe del estudiante | Centro | Fichero PDF | Sin plantilla |

Además del encabezado, el pie y el margen, cada centro puede subir un **PDF de una sola página**
que se usa como fondo de cada página de sus informes — por ejemplo, un membrete oficial ya
maquetado. Solo tiene ámbito de centro, sin equivalente global: es un elemento gráfico propio de
cada centro educativo, no un valor de texto que tenga sentido compartir entre centros.

Las dos primeras filas son las plantillas **generales**, una por orientación (vertical y
apaisada); las siguientes permiten sustituir, solo para ese tipo de informe en concreto,
la plantilla general de su orientación. Si un tipo de informe no tiene plantilla propia, se usa la
general de la orientación que necesita (vertical para partes, sanciones, estadísticas por grupo, incidencias, actividades
y el informe de convivencia de un estudiante;
apaisada para profesorado de guardia y para el informe de salidas); si tampoco hay ninguna general, el informe se genera sin
fondo, igual que antes de existir este ajuste.

![Ajustes de plantillas de informes](img/ajustes/ajustes-plantillas-pdf.png)

Para subir una plantilla, se arrastra el fichero sobre el recuadro punteado o se hace clic para
elegirlo con el selector del sistema, y se confirma con el botón **Subir**. El PDF se valida antes
de guardarlo:

- Debe ser un PDF legible, de **una sola página** (si tuviera varias, se repetiría de forma
  confusa como fondo de todas las páginas del informe) y del tamaño máximo por fichero ([Subida de ficheros](#subida-de-ficheros), 10 MB por defecto).
- Su orientación debe coincidir con la del ajuste: un PDF apaisado no se admite en una plantilla
  vertical, y viceversa.

Un ajuste con plantilla ya subida muestra su nombre y tamaño junto a los botones **Ver** (la
descarga tal cual se subió) y **Eliminar**; mientras haya una plantilla guardada, el recuadro de
subida no se muestra — hay que eliminarla primero para poder sustituirla por otra. Si el mismo
fichero se sube en más de un ajuste, se almacena una sola vez.

### Ausencias

| Ajuste | Ámbito | Tipo | Rango | Por defecto |
|---|---|---|---|---|
| Retención de adjuntos de actividades | Global, centro | Entero (días) | 0-3650 | 7 |

Controla cuántos días se conservan los ficheros adjuntos a las actividades registradas durante una
ausencia. Una vez transcurridos desde la fecha de la actividad, una tarea programada semanal
(domingos a las 5:00) los elimina automáticamente; la actividad y su descripción no se ven
afectadas. Un valor de 0 desactiva esta eliminación automática para ese ámbito.

Al eliminar un adjunto, la tarea añade al final de la descripción de la actividad una nota con la
fecha y hora de la eliminación y el nombre y tamaño del fichero eliminado, para dejar constancia
de que existió.

### Subida de ficheros

| Ajuste | Ámbito | Tipo | Rango | Por defecto |
|---|---|---|---|---|
| Tamaño máximo por fichero (MB) | Global | Entero | 1-1024 | 10 |
| Tamaño máximo total por envío (MB) | Global | Entero | 1-2048 | 50 |

![Ajustes globales de subida de ficheros](img/ajustes/ajustes-subida-ficheros.png)

Limitan los ficheros que se suben en adjuntos de actividades y de tareas de sanción, plantillas PDF
e importaciones. El **total por envío** cubre el caso de seleccionar varios ficheros de una vez.
Si se supera cualquiera de los límites, la aplicación lo avisa antes de enviar el formulario y, si
aun así llegara al servidor, vuelve al formulario con un mensaje que indica el fichero afectado y
el máximo permitido, sin perder la sesión.

Estos ajustes no pueden superar los límites de PHP del servidor (`upload_max_filesize`,
`post_max_size`, `max_file_uploads`); si éstos son menores, prevalecen y el aviso muestra el máximo
real. Los despliegues los traen configurados (16 MB por fichero y 64 MB por envío): en el binario
nativo, en la directiva `php_ini` del `Caddyfile`; en Docker y Windows, en `php.ini`. Si se suben
los ajustes por encima de esos valores, hay que subir también los del servidor. Un envío muy
superior a `post_max_size` puede cortarse en el navegador sin mensaje, por eso conviene respetar el
aviso previo.

### Tareas de sanción

| Ajuste | Ámbito | Tipo | Rango | Por defecto |
|---|---|---|---|---|
| Retención de adjuntos de tareas de sanción | Global, centro | Entero (días) | 0-3650 | 30 |

Igual que en Ausencias, controla cuántos días se conservan los ficheros adjuntos a las
[tareas de sanción](04-convivencia-profesorado.md#tareas-de-sancion). La diferencia está en el punto de
partida: aquí la cuenta empieza en la **fecha de fin de la sanción**, no en la de la propia tarea,
así que todas las tareas de una misma sanción caducan a la vez. Una tarea programada semanal
(domingos a las 5:30, media hora después de la de Ausencias) elimina los adjuntos vencidos y añade
al final de la descripción de la tarea una nota con la fecha, hora, nombre y tamaño del fichero
eliminado. Un valor de 0 desactiva esta eliminación automática para ese ámbito.

### Seguridad: cierre de sesión por inactividad {#cierre-de-sesion-por-inactividad}

Para que un ordenador compartido (la sala de profesores, conserjería) con la sesión abierta no pueda
usarlo la persona siguiente, la aplicación **cierra la sesión tras un rato sin actividad** y, al
volver a la pantalla de inicio de sesión, lo explica:

![Pantalla de inicio de sesión con el aviso «Se ha cerrado tu sesión tras un rato sin actividad»](img/admin/login-sesion-caducada.png)

| Ajuste | Qué hace | Por defecto |
|---|---|---|
| Cierre de sesión por inactividad (minutos) | Minutos sin actividad tras los que se cierra la sesión; **0** lo desactiva (máximo 1440, un día) | 120 |

Es un ajuste de **dos niveles**, global y de docente (no de centro), con la regla de siempre:
**docente > global > valor por defecto**.

- La **plataforma** lo fija en **Administración › Ajustes globales**, categoría **Seguridad**; vale
  para todo el profesorado.

  ![El ajuste «Cierre de sesión por inactividad (minutos)» en Ajustes globales, categoría Seguridad, con su candado](img/ajustes/ajustes-seguridad.png)

- Cada **docente** (y el personal no docente) puede ponerse un tiempo propio en **Mi perfil › Ajustes**,
  categoría **Seguridad**: por ejemplo, 0 para una pantalla que debe quedarse abierta, o menos minutos si
  quiere más prudencia.

  ![El mismo ajuste en Mi perfil › Ajustes](img/ajustes/ajustes-seguridad-perfil.png)

- Si la administración **no quiere** que cada docente lo cambie, **bloquea el valor global** con el
  candado: entonces manda siempre el global y el docente lo ve bloqueado, sin poder modificarlo.

Qué cuenta como actividad:

- Cualquier petición de la persona: abrir una página, guardar un formulario, usar un buscador o una
  acción de las pantallas dinámicas.
- **No cuentan** los refrescos automáticos de las pantallas que se actualizan solas (las salidas en curso
  y el calendario de reservas): si contaran, una pantalla así no caducaría nunca. Una pantalla de salidas
  que nadie toca se cierra a su hora, igual que cualquier otra; para un ordenador de conserjería que
  debe quedarse siempre abierto, la cuenta que se usa ahí puede ponerse un tiempo mayor (hasta 1440
  minutos) o un 0 en su perfil, si el valor global no está bloqueado.
- El **modo tablón** (la pantalla de pasillo) **nunca caduca**.

!!! note "Duración de las sesiones en el servidor"
    La aplicación configura PHP para que no borre las sesiones antes de 25 horas (`gc_maxlifetime`),
    de modo que el tiempo de este ajuste, de hasta 1440 minutos, es el que manda. Con un 0 (sin límite),
    la sesión del servidor sí acaba borrándose pasado ese día entero sin ninguna actividad.

### Seguridad: verificación en dos pasos (opcional) {#verificacion-en-dos-pasos}

> **Es opcional y viene desactivada.** Mientras el ajuste esté en «Desactivada», nadie ve nada
> distinto y se entra solo con la contraseña.

Con la verificación activada, al iniciar sesión se pide, además de la contraseña (propia o de
Séneca), un **código de seis cifras** que genera una aplicación del móvil y cambia cada 30 segundos:
Google Authenticator, Microsoft Authenticator, FreeOTP, Aegis… Quien averigüe una contraseña no puede
entrar sin el móvil de su dueño.

![Segundo paso del inicio de sesión: el código de la aplicación del móvil](img/admin/login-verificacion-dos-pasos.png)

Se elige en **Administración › Ajustes globales**, categoría **Seguridad**, ajuste **Verificación en
dos pasos** (solo global):

- **Desactivada** (por defecto): no se pide a nadie.
- **Opcional.** Cada persona la activa si quiere en **Mi perfil › Verificación en dos pasos**:
  1. escanea el código QR con la aplicación, o escribe la clave que aparece debajo;
  2. confirma con el primer código que muestra y con su contraseña. La contraseña evita que, en un
     ordenador con la sesión abierta, otra persona vincule la cuenta a su propio móvil.

  En ese momento recibe **diez códigos de recuperación**. Cada uno sirve una sola vez para entrar sin
  el móvil, y solo se muestran entonces, así que hay que guardarlos. Desde la misma página se generan
  otros nuevos o se desactiva la verificación; las dos cosas piden un código actual.

  ![Mi perfil › Verificación en dos pasos: el código QR, la clave y la confirmación](img/admin/perfil-verificacion-dos-pasos.png)

- **Obligatoria para administradores.** Igual que «Opcional», pero los administradores de la
  plataforma y de los centros deben tenerla activa. Si alguno no la tiene, al entrar se le lleva a
  configurarla antes de poder hacer nada más. No se le bloquea: ya ha entrado con su contraseña. Una
  vez activada, no puede desactivarla.

Desactivar el ajuste no borra lo que cada uno configuró: simplemente deja de pedirse el código, y si
se vuelve a activar, cada uno sigue con su aplicación. Cuando un administrador **actúa como** otro
usuario no se le pide el código de esa persona: ya pasó por el suyo.

Tras cinco códigos incorrectos hay que esperar quince minutos, y un código ya usado no vale otra vez.
Se anotan en el [registro de actividad](#registro-de-actividad):

- activarla y desactivarla;
- usar un código de recuperación;
- generar códigos nuevos;
- restablecerla.

**Si alguien pierde el móvil y los códigos de recuperación**, un administrador de la plataforma abre
su ficha en **Administración › Usuarios** y pulsa **Restablecer** en «Verificación en dos pasos». A
partir de ahí esa persona entra solo con su contraseña y puede volver a configurarla.

Si quien la ha perdido es el único administrador de la plataforma, se restablece desde la consola
del servidor:

```bash
php bin/console app:two-factor:reset <usuario>
```

### Modo mantenimiento {#modo-mantenimiento}

| Ajuste | Ámbito | Tipo | Por defecto |
|---|---|---|---|
| Modo mantenimiento | Solo global | Activado / Desactivado | Desactivado |
| Avisar de versiones nuevas | Solo global | Activado / Desactivado | Activado |

![Categoría «Mantenimiento» de los ajustes globales: los ajustes «Modo mantenimiento» y «Avisar de versiones nuevas», cada uno con su desplegable en «Por defecto»](img/admin/admin-mantenimiento-ajuste.png)

**Modo mantenimiento** (en **Administración → Ajustes globales**, categoría **Mantenimiento**,
la primera de la lista) cierra la aplicación a todo el mundo salvo a los **administradores
globales**. Sirve para trabajar sin que nadie se encuentre datos a medias: antes de
[actualizar](#actualizacion), de restaurar una
[copia de seguridad](#copias-de-seguridad) o de
cualquier otra intervención delicada. Es un ajuste **solo global**: no existe a nivel de centro ni
personal, porque afecta a todos los centros del servidor. Viene **desactivado**; el cambio se
guarda al instante y rige desde la petición siguiente.

Mientras está activado:

- **Los administradores globales** siguen trabajando con normalidad. En la parte superior de cada
  pantalla ven un aviso ámbar —**«Modo mantenimiento activado»**— con un enlace a los ajustes para
  desactivarlo, de modo que no se quede puesto por descuido. Un administrador que usa
  **Acceder como** para ver la aplicación como otro docente conserva el acceso: cuenta quien
  suplanta, no el docente suplantado.

  ![Pantalla de Administración vista por un administrador global con el modo mantenimiento activado: una franja ámbar «Modo mantenimiento activado. El resto del profesorado no puede acceder a la aplicación mientras esté así. Desactivarlo en Ajustes globales»](img/admin/admin-mantenimiento-aviso.png)
- **El resto del profesorado**, tenga o no la sesión iniciada, recibe la página
  **«Aplicación en mantenimiento»** (respuesta HTTP 503, con la cabecera `Retry-After`) en cualquier
  dirección de la aplicación. Si tenía la sesión abierta, la página ofrece **Cerrar sesión**. Es una
  página animada, con el mismo estilo que las de error: dos engranajes giran en sentidos contrarios
  y los círculos del fondo se desplazan suavemente con el ratón. Quien tenga activada en su sistema
  la opción de «reducir movimiento» la ve sin animaciones.

  ![Página «Aplicación en mantenimiento» que ve un docente: sobre un fondo oscuro con círculos y rombos, dos engranajes entrelazados (uno ámbar y otro azul), la etiqueta «Mantenimiento», el título, el texto «solo pueden entrar los administradores de la plataforma», tres puntos de progreso, el botón Cerrar sesión y el nombre y la versión de la aplicación](img/admin/admin-mantenimiento-pagina.png)
- **Quien aún no ha iniciado sesión** llega a la pantalla de acceso, que lo explica en un aviso
  encima del formulario. El acceso (y la salida) sigue abierto precisamente para que los
  administradores puedan entrar. Un docente que no sea administrador puede iniciar sesión, pero se
  encuentra a continuación la página de mantenimiento.

  ![Pantalla de acceso con un aviso ámbar encima del formulario: «La aplicación está en mantenimiento: solo pueden entrar los administradores de la plataforma»](img/admin/admin-mantenimiento-login.png)
- **Las demás vías de entrada también se cierran**: las actualizaciones en vivo de las pantallas,
  el enlace público de tareas del alumnado y la recuperación de contraseña.
- **Los avisos por correo y las demás tareas automáticas siguen funcionando**: el modo
  mantenimiento solo limita el acceso de las personas, no detiene el servidor.

### Secciones de la aplicación {#secciones-de-la-aplicacion}

| Ajuste | Ámbito | Tipo | Por defecto |
|---|---|---|---|
| Salidas del aula | Global, centro | Activado / Desactivado | Activado |
| Ausencias del profesorado | Global, centro | Activado / Desactivado | Activado |
| Notas del día | Global, centro | Activado / Desactivado | Activado |
| Tareas de sanción | Global, centro | Activado / Desactivado | Activado |
| Actividades de centro | Global, centro | Activado / Desactivado | Activado |
| Reservas de recursos | Global, centro | Activado / Desactivado | Activado |
| Incidencias | Global, centro | Activado / Desactivado | Activado |
| Utilidades | Global, centro | Activado / Desactivado | Activado |

Permiten que un centro (o toda la plataforma) no use una parte de la aplicación. Todas vienen
**activadas**, así que nada cambia hasta que alguien las desactiva. Siguen las reglas de cualquier
otro ajuste: el valor de un centro prevalece sobre el global, salvo que el global esté bloqueado.

Con una sección desactivada:

- **Desaparece de la interfaz**: del menú lateral, de los accesos rápidos del inicio, de la
  paleta de comandos y de las pantallas donde aparecía (la ficha del alumno, el calendario, las
  alertas de la campana).
- **Sus direcciones dejan de funcionar**: quien las escriba a mano o las tenga guardadas recibe
  una página «no encontrada». Lo mismo ocurre con los catálogos de la sección (los motivos de
  salida y los tipos de nota), que además desaparecen del panel del centro.
- **Los datos se conservan**: volver a activarla deja todo como estaba.

Qué incluye cada una:

- **Salidas del aula**: la autorización y el registro de salidas, y el **pase prioritario** del
  alumnado, que depende de ellas.
- **Ausencias del profesorado**: el registro de ausencias y sus actividades, y su apartado en el
  calendario y en el tablón. La pantalla de **Guardias** no se desactiva con
  ella: sigue disponible y sigue mostrando las ausencias que ya estuvieran registradas, pero sin
  ausencias nuevas que cubrir no tendrá apenas nada que enseñar.
- **Notas del día**: las anotaciones diarias sobre el alumnado y las alertas por umbral de parte.
- **Tareas de sanción**: la petición de tareas al profesorado del grupo al sancionar a un alumno.
  Con la sección desactivada, las sanciones nuevas no generan tareas ni sus avisos por correo, no
  se envían los recordatorios y el enlace público para el alumno deja de abrirse. Las sanciones y
  las tareas ya creadas no se borran.
- **Actividades de centro**: la publicación y gestión de
  [actividades](11-calendario-actividades-y-tablon.md#actividades-de-centro), su entrada del menú lateral, sus
  avisos en el panel de inicio, la vista de día, las guardias y el tablón, el catálogo de tipos de
  actividad y el perfil de coordinación de actividades. Se desactiva de una vez, entera.
- **Reservas de recursos**: la sección [Reservas](09-reservas.md#reservas-de-recursos) (calendario y
  listado), sus avisos en la campana y en el panel de inicio, y el catálogo de
  [recursos compartidos](09-reservas.md#recursos-compartidos) del centro. Los recursos y
  las reservas ya registrados se conservan.
- **Incidencias**: la sección [Incidencias](10-incidencias.md#incidencias) (listado, alta y
  fichas), sus avisos en la campana y en el panel de inicio, su búsqueda global, la configuración de
  [tipos y prioridades](10-incidencias.md#incidencias-del-centro) y el botón de registrar
  incidencias de la ficha de una reserva. Las incidencias ya registradas se conservan.

## Copias de seguridad

Lo único imprescindible de respaldar es la **base de datos**: contiene todos los partes,
sanciones, comunicaciones, estudiantes y ajustes. La carpeta `data/var` (caché, logs y sesiones)
se regenera sola y no necesita copia, **salvo la subcarpeta de copias** (`var/backups`) si guardas
copias en el servidor: ahí sí hay que cuidar que sobreviva a las actualizaciones (ver
[Carpeta de copias del servidor](#carpeta-de-copias)). Los adjuntos de las incidencias y de las actividades, y las
plantillas PDF de los informes, también están en la base de datos.

### Copia desde el panel de administración {#copia-desde-el-panel}

**Administración › Copia de seguridad y versión** (solo para administradores globales) descarga un
fichero `gestconv-copia-AAAAMMDD-HHMM.zip` con **todos los datos** de la plataforma, sin parar la
aplicación y sin importar qué base de datos use el servidor: es igual en SQLite, PostgreSQL y
MySQL/MariaDB, y no necesita `pg_dump` ni `mysqldump`. Dentro hay un `manifest.json` (versión de la
aplicación, plataforma, fecha y filas de cada tabla) y un fichero por tabla. Los correos y avisos que
estuvieran **pendientes de enviar** (la cola) van en un fichero aparte: al restaurar se decide si se
recuperan o no (ver [Restaurar desde la web](#restaurar-desde-la-web)). Queda fuera el registro interno
de migraciones. Cada descarga se anota en el [registro de actividad](#registro-de-actividad).

![Página «Copia de seguridad y versión»: versión instalada, botones para descargar o guardar la copia, fecha de la última copia y estado de las copias automáticas](img/admin/admin-copia-seguridad.png)

!!! warning "La copia contiene datos personales"
    Incluye datos del alumnado y los *hashes* de las contraseñas. Guárdala cifrada y en otra máquina,
    no la compartas y bórrala cuando ya no la necesites.

También se puede generar desde la línea de órdenes, por ejemplo con una tarea programada:

```bash
php bin/console app:backup:create                      # gestconv-copia-AAAAMMDD-HHMMSS.zip en la carpeta de copias
php bin/console app:backup:create -o /ruta/copia.zip   # en la ruta indicada
```

(En Docker, `docker compose exec app php bin/console …`; en el binario nativo,
`./frankenphp php-cli bin/console …`.)

#### Carpeta de copias del servidor {#carpeta-de-copias}

El botón **Guardar en el servidor** (y la orden `app:backup:create` sin `-o`) deja la copia en la
**carpeta de copias**: `var/backups` por defecto, o la que indique la variable de entorno
`APP_BACKUP_DIR`. Tiene que ser una carpeta que **sobreviva a las actualizaciones**, o la copia que
hagas antes de actualizar se perdería con ellas:

- **Docker**: `var/` es un volumen (`./data/var`), así que `var/backups` ya persiste.
- **Binario nativo**: los scripts de arranque usan `data/backups`, junto a la base de datos, fuera de la
  carpeta `app/` que se sustituye al actualizar.
- **Ubuntu Server y Plesk**: `var/backups` dentro de la instalación se conserva al actualizar; si prefieres
  otra ubicación (otro disco, un recurso montado), define `APP_BACKUP_DIR`.

#### Copias automáticas {#copias-automaticas}

Si no quieres depender de acordarte, la aplicación puede guardar **una copia cada noche** (a las 02:30,
antes de las purgas nocturnas) en esa misma carpeta. Vienen **desactivadas** y se activan en
**Administración › Ajustes globales › Copias de seguridad** (solo ámbito global):

| Ajuste | Qué hace | Por defecto |
|---|---|---|
| Copias automáticas | Política de conservación: *Desactivadas*, *Básica* (7 diarias), *Recomendada* (7 diarias, 4 semanales y 3 mensuales, unos tres meses atrás) o *Ampliada* (14 diarias, 8 semanales y 12 mensuales, hasta un año atrás) | Desactivadas |
| Espacio máximo de las copias automáticas (MB) | Tope de espacio entre todas ellas; 0 = sin límite | 0 |

![Ajustes globales, categoría «Copias de seguridad»: política «Recomendada» y espacio máximo sin límite](img/admin/admin-copias-automaticas.png)

Con el tiempo, la poda va dejando la copia más reciente de cada día, de cada semana y de cada mes que
pida la política y borra el resto, de modo que se puede volver atrás aunque un problema se descubra tarde.
Si se fija un tope de espacio y se supera, se borran las más antiguas hasta que quepan; **la más reciente
se conserva siempre**. La poda solo toca los ficheros `gestconv-copia-auto-AAAA-MM-DD-HHMMSS.zip`: las
copias que guardas a mano o dejas por SSH **no se borran nunca**. Cada copia ocupa lo que la base de
datos, ficheros incluidos, y se guarda **sin cifrar en el mismo disco**: no sustituye a una copia fuera
del servidor.

La copia se escribe con un nombre provisional (`.part`) y solo se renombra al terminar, así que una
interrupción no deja un fichero a medias que parezca una copia. El resultado de cada ejecución (hora y
nombre, o el motivo del fallo) se ve en **Copia de seguridad y versión**, y no se hace mientras hay una
restauración en curso.

!!! note "Hace falta el worker"
    Las copias automáticas las lanza el planificador, que corre dentro del worker de Messenger
    (ver [Correos en cola](#correos-en-cola-messenger)). Si el worker está parado, no se hacen.
    [Estado del sistema](#estado-del-sistema) avisa cuando eso ocurre.

**Aviso de «última copia».** Tanto en el panel de Administración como en **Copia de seguridad y
versión** se muestra la fecha de la última copia guardada (manual o automática) y, si tiene más de 7 días
o no hay ninguna, un aviso en ámbar para que guardes una.

#### Restaurar desde la web {#restaurar-desde-la-web}

En la misma página, **Copias guardadas en el servidor** lista las copias de esa carpeta con su fecha,
tamaño, versión y plataforma, y señala las que **no se pueden restaurar en esta base de datos** (y por
qué). Las copias **no se suben desde el navegador**, a propósito: así no hay un fichero ajeno que pueda
colarse en la base de datos ni límites de tamaño de subida que molesten. Para restaurar una copia hecha
en otro servidor, déjala en la carpeta de copias (por SSH, por ejemplo). El botón **Descargar** de cada
copia la baja a tu equipo (para guardarla en otra máquina, como se recomienda); es una descarga como
la de una copia nueva, con su anotación en el registro de actividad, y sirve también para las
`gestconv-antes-de-restaurar-…`.

![Resultado de la última restauración y lista de copias guardadas en el servidor, con los botones Restaurar, Descargar y Eliminar; una copia de otra plataforma aparece con su motivo en rojo y sin botón Restaurar](img/admin/admin-copias-servidor.png)

**Restaurar** abre una pantalla de revisión con los datos de la copia y lo que va a pasar. Para
confirmar hay que escribir **tu contraseña** y la palabra **RESTAURAR**; una cuenta sin contraseña propia
(la que accede por otro sistema) no puede confirmar desde la web y tiene que usar la consola. Si tu
usuario **no figura en la copia**, la pantalla lo avisa: al terminar entrarás con las cuentas de la copia.

![Pantalla «Restaurar una copia de seguridad»: datos de la copia, el aviso de que se sustituyen todos los datos y los campos de contraseña y palabra de confirmación](img/admin/admin-restaurar-copia.png)

**Mensajes pendientes de la copia.** Si cuando se hizo la copia había correos o avisos por enviar, la
pantalla de revisión pregunta si quieres **recuperarlos**:

- **No recuperarlos** (lo que viene marcado): la cola de ahora se queda como está. Es lo más seguro,
  sobre todo si ya restauraste esa misma copia antes, porque los mensajes que ya salieron no se
  enviarían otra vez.
- **Recuperarlos**: los mensajes de la copia **sustituyen** a los pendientes de ahora y se envían en
  cuanto termina la restauración. Restaurar dos veces la misma copia no los duplica en la cola, pero si
  ya habían salido (después de hacer la copia o de una restauración anterior), quienes los recibieron
  los recibirán repetidos.

Si la copia no llevaba mensajes pendientes (o es de una versión que no guardaba la cola), la pregunta
no aparece.

Al confirmar:

1. La aplicación se pone en **mantenimiento para todo el mundo**, también para quien restaura: durante
   unos minutos todas las páginas muestran «Restaurando una copia de seguridad» y se recargan solas.
   Este bloqueo está en un fichero (`var/restore/`), no en la base de datos, que es lo que se sustituye.

   ![Página «Restaurando una copia de seguridad» sobre fondo oscuro, con un indicador de progreso](img/admin/admin-restaurando.png)
2. Se guarda automáticamente una **copia de los datos actuales** (`gestconv-antes-de-restaurar-…`) en la
   carpeta de copias, por si hay que volver atrás.
3. Se restauran los datos en una sola transacción: si algo falla, **no se cambia nada**. (Si la copia es
   de una versión anterior de la aplicación, el proceso es otro: ver
   [Copias de versiones anteriores](#copias-de-versiones-anteriores).)
4. Al terminar bien se **cierran todas las sesiones** (los usuarios de la copia pueden ser otros) y hay
   que volver a iniciar sesión. La página **Copia de seguridad y versión** muestra el resultado de la
   última restauración, y el servidor la anota en su registro (`var/log`), porque el registro de
   actividad de la aplicación es una de las tablas que se sustituyen.

La restauración la hace un proceso aparte, que sigue aunque cierres el navegador. Algunos hostings
compartidos (Plesk) desactivan el lanzamiento de procesos: entonces la página lo indica y la
restauración solo se puede hacer desde la consola.

!!! note "Colas y tareas programadas"
    Mientras dura la restauración, el *worker* **deja la base de datos en paz**: las tareas programadas
    (purgas, avisos, recordatorios) se saltan ese turno, porque vuelven a salir en el siguiente, y los
    demás mensajes de la cola (los correos pendientes) esperan y se reintentan cada 30 segundos, sin gastar
    sus reintentos. Lo único que sigue es la señal de vida del *worker* (solo escribe un fichero), para que
    Estado del sistema no lo dé por caído en una restauración larga. No hace falta parar el *worker*.

    Una excepción: al restaurar una copia de una versión anterior, la tabla de la cola desaparece unos
    segundos mientras se reconstruye el esquema. Si el *worker* la consulta justo entonces, termina con un
    error (`no such table: messenger_messages` o equivalente) y el supervisor lo relanza (`restart:
    unless-stopped` en Docker, o la tarea programada en Plesk); en cuanto la restauración acaba, el nuevo
    *worker* arranca con normalidad. No es un fallo de la restauración.

#### Restaurar desde la consola {#restaurar-desde-la-consola}

```bash
php bin/console app:backup:restore /ruta/copia.zip
```

Muestra de qué versión y de cuándo es la copia y pide confirmación (`--force` para no pedirla, necesario
en tareas sin interacción; `--previous-backup` guarda antes una copia de los datos actuales). Si la copia
lleva mensajes pendientes, pregunta también si quieres recuperarlos (por defecto, no); en tareas sin
interacción se recuperan solo con `--with-messages`. Como en la
web, pone la aplicación en mantenimiento mientras dura, la hace en una sola transacción y cierra las
sesiones al terminar. Antes de tocar nada comprueba que:

- la copia es de la **misma plataforma** de base de datos (no se puede pasar de SQLite a PostgreSQL con
  esta herramienta);
- la migración de la copia es **una que esta versión de la aplicación conoce**. Si es la misma que la de
  la base de datos, se restaura en una transacción; si es anterior, se actualiza sola como se explica
  abajo; si es de una versión posterior a la instalada, se rechaza (actualiza primero la aplicación).

Para restaurar en un servidor nuevo: instala la aplicación (la misma versión de la copia o una posterior),
arranca la aplicación una vez (crea el esquema) y ejecuta la orden.

#### Copias de versiones anteriores {#copias-de-versiones-anteriores}

Una copia hecha con una versión anterior de GestConv+ se puede restaurar en la versión actual: no hace
falta instalar la versión antigua. Como la estructura de las tablas ha cambiado desde entonces, el proceso
es distinto del de una copia actual:

1. **Se guarda siempre una copia previa** de los datos actuales (`gestconv-antes-de-restaurar-…`). Aquí no
   es opcional, aunque en la consola no pases `--previous-backup`.
2. Se **borran todas las tablas** y se vuelven a crear ejecutando las migraciones desde cero hasta la
   versión de la copia (sin deshacer ninguna migración).
3. Se cargan los datos de la copia.
4. Se ejecutan las **migraciones que faltan** hasta la última, que transforman los datos de la copia a la
   estructura actual.

La pantalla de restauración avisa cuando la copia es de este tipo:

![Pantalla «Restaurar una copia de seguridad» con una copia de la versión 1.36.0: entre los avisos, el de que se reconstruye la base de datos con la estructura de esa versión y después se actualiza](img/admin/admin-restaurar-copia-antigua.png)

Tiene una diferencia importante con la
restauración normal: **no es transaccional** (en MySQL, cada cambio de estructura se confirma solo), así
que si algo falla a medias la base de datos no se queda como estaba. Por eso la aplicación intenta volver
sola a los datos de antes con la copia previa; si tampoco eso funciona, el resultado de la última
restauración dice qué copia previa hay que restaurar a mano (`php bin/console app:backup:restore <copia>`).
Una copia de una versión **posterior** a la instalada no se puede restaurar: actualiza antes la aplicación.

!!! note "La cola de correos se conserva"
    Como se borran y se recrean **todas** las tablas, la aplicación aparta la cola de Messenger (los
    correos y avisos pendientes de enviar y los mensajes fallidos) y la devuelve al terminar, así que no se
    pierde nada. Si eliges **recuperar los mensajes de la copia**, la cola de ahora se sustituye por la de la
    copia. Si la restauración falla y se vuelve a los datos de antes, la cola de antes también vuelve. Las
    copias hechas con versiones que no guardaban la cola no la traen: con ellas solo se conserva la de ahora.

**Si la aplicación se queda en «Restaurando…» sin que haya nada en marcha** (el proceso murió, se apagó
el servidor), el bloqueo se da por abandonado solo cuando su proceso ya no existe o tras unas horas; para
quitarlo ya:

```bash
php bin/console app:backup:restore --unlock
```

### Despliegue con Docker (PostgreSQL)

Si prefieres las herramientas del propio gestor de base de datos, genera un volcado consistente sin
parar la aplicación:

```bash
docker compose exec database pg_dump -U gestconv -Fc gestconv > gestconv-$(date +%F).dump
```

Para restaurarlo sobre una base de datos vacía:

```bash
docker compose exec -T database pg_restore -U gestconv -d gestconv --clean --if-exists < gestconv-2026-07-02.dump
```

### Binario nativo (SQLite)

La base de datos es el fichero `data/gestconv-plus.db`. Puedes copiarlo en caliente de forma
segura con:

```bash
sqlite3 data/gestconv-plus.db ".backup 'gestconv-$(date +%F).db'"
```

o simplemente copiar el fichero con la aplicación parada.

### Recomendaciones

- Automatiza la copia: activa las [copias automáticas](#copias-automaticas) con la política
  *Recomendada* (7 diarias, 4 semanales y 3 mensuales) o, si prefieres, una tarea programada (cron)
  **diaria** con tu propia rotación.
- Guarda las copias en una máquina distinta de la del servidor.
- Al contener datos personales de menores, **cifra las copias** o almacénalas en un soporte
  cifrado.
- Prueba la restauración de vez en cuando: una copia que nunca se ha restaurado no es una copia.
- Haz siempre una copia manual **antes de actualizar** la aplicación.

## Correos en cola (Messenger)

Los correos automáticos se **encolan en la base de datos** y los procesa un *worker* en segundo
plano:

- **Docker** — el servicio `worker` de `compose.yaml` los procesa automáticamente.
- **Binario nativo** — los scripts de arranque (`start.sh`, `start.bat`, `start.ps1` y el
  servicio de `install-ubuntu.sh`) lanzan el worker junto con la aplicación.

Si un envío falla, se reintenta hasta 3 veces con esperas crecientes; agotados los reintentos,
pasa a la cola de fallidos. Comandos útiles:

```bash
php bin/console messenger:stats          # mensajes pendientes por cola
php bin/console messenger:failed:show    # ver los envíos fallidos
php bin/console messenger:failed:retry   # reintentarlos
```

(En el binario nativo, usa `./frankenphp php-cli bin/console …` en lugar de `php bin/console …`.)

### Estado del sistema {#estado-del-sistema}

**Administración › Estado del sistema** (solo administradores globales) reúne en una pantalla lo que
antes obligaba a abrir una consola:

- **Tareas en segundo plano.** El planificador deja una señal de vida cada 5 minutos. Si la última tiene
  más de 15 minutos, la pantalla avisa en rojo de que el worker no responde: mientras no se reinicie no
  se envían correos ni recordatorios ni se hacen las copias automáticas. Si todavía no hay ninguna señal
  (la aplicación acaba de arrancar o el worker nunca se ha lanzado) lo indica, sin alarma.
- **Mensajes fallidos.** Los correos o tareas que fallaron y agotaron sus reintentos. Cada uno se puede
  **reintentar** (vuelve a la cola y lo procesa el worker; no se ejecuta durante la petición web) o
  **descartar**. Ambas acciones quedan en el [registro de actividad](#registro-de-actividad). La tarjeta
  de Administración avisa cuando hay alguno.
- **Correo de prueba.** Envía un mensaje a **tu propia dirección** (la de tu perfil), directamente y no
  por la cola, para que un fallo de configuración del correo aparezca al instante con el motivo que
  devuelve el servidor. Se limita a 3 envíos cada 15 minutos.
- **Espacio.** Tamaño de la base de datos (ficheros incluidos), de las copias de seguridad guardadas y
  espacio libre en el disco donde se guardan. Cada copia ocupa tanto como la base de datos.
- **Copias de seguridad.** El aviso de «última copia» y el resultado de la última copia automática.

![Pantalla «Estado del sistema»: worker en marcha, un mensaje fallido con los botones Reintentar y Descartar, correo de prueba, espacio ocupado y estado de las copias](img/admin/admin-estado-sistema.png)

No existe ninguna ruta de salud sin autenticar: todo esto requiere iniciar sesión como administrador global.

## Actualización

**Aviso de versión nueva.** En **Administración** (y con más detalle en **Copia de seguridad y versión**),
los administradores globales ven una franja cuando existe una versión publicada más reciente que la
instalada, con un enlace a sus novedades en GitHub. Para saberlo, el servidor consulta —como mucho una vez
al día, con un tiempo máximo de pocos segundos, y una hora después si falló— la última *release* del
repositorio del proyecto; solo recibe el número de versión y **no envía ningún dato** del centro ni de las
personas. Si el servidor no tiene salida a internet, o no quieres esa consulta, desactiva el ajuste global
**Avisar de versiones nuevas** (categoría **Mantenimiento**): entonces no se hace ninguna petición.

![Panel de Administración con una franja «Hay una versión nueva de GestConv+» y el enlace «Cómo actualizar»](img/admin/admin-version-nueva-panel.png)

La página **Copia de seguridad y versión** da el detalle —cuál es la versión nueva, con un enlace a sus
novedades— o indica que ya tienes la última, que no se pudo consultar (se reintenta una hora después) o que
el aviso está desactivado.

![Página «Copia de seguridad y versión» con el aviso de la versión nueva y el enlace a sus novedades en GitHub](img/admin/admin-version-nueva-pagina.png)

1. Haz una **copia de seguridad** de la base de datos (ver arriba; lo más rápido es descargarla desde
   [Administración › Copia de seguridad y versión](#copia-desde-el-panel)). Si quieres que nadie use la
   aplicación mientras tanto, activa antes el [modo mantenimiento](#modo-mantenimiento).
2. Actualiza según el tipo de despliegue:
    - **Docker** — `docker compose pull && docker compose up -d`.
    - **Binario nativo** — sigue los pasos de
      [Actualizar a una nueva versión](01-instalacion-y-puesta-en-marcha.md#actualizar-a-una-nueva-version).
    - **Ubuntu Server** — ejecuta el script de actualización:
      ```bash
      curl -fsSL https://raw.githubusercontent.com/reasol-edu/gestconv-plus/main/dist/update-ubuntu.sh \
        | sudo bash
      ```
      Ver [Actualización en Ubuntu Server](01-instalacion-y-puesta-en-marcha.md#actualizacion-en-ubuntu-server)
      para el flag `--force` y la alternativa manual.
    - **Plesk** — `git pull` y `composer install --no-dev --optimize-autoloader`, que **recompila solo el
      CSS y los assets**; después, las migraciones y la caché (ver la
      [Despliegue en Plesk](18-despliegue-en-plesk.md#actualizar-a-una-nueva-version)).
3. En Docker, el binario nativo y Ubuntu Server, las **migraciones de base de datos se aplican
   automáticamente** al arrancar la nueva versión; en Plesk se ejecutan a mano (paso anterior).
4. Comprueba que la aplicación arranca y revisa el
   [CHANGELOG](https://github.com/reasol-edu/gestconv-plus/blob/main/CHANGELOG.md) por si alguna
   novedad requiere ajustar la configuración.

## Avisos push al móvil {#avisos-push-al-movil}

Además del correo, la aplicación puede mandar **notificaciones push** al móvil u ordenador de cada docente
que las active. Son opcionales y **están desactivadas mientras el servidor no tenga claves VAPID**; en ese caso
no aparece nada en la aplicación y el resto funciona igual.

Los avisos que se envían, a quien tenga el dispositivo suscrito, son:

- **Salida del aula abierta más de 30 minutos**: al docente que la autorizó, una sola vez por salida (una
  comprobación programada, cada minuto, de las salidas de hoy; solo en centros con la sección Salidas activa).
- **Tareas de sanción pendientes**: con el recordatorio diario de tareas por cumplimentar.
- **Partes próximos a prescribir**: con el aviso diario de prescripción próxima.

**Cómo activarlo en el servidor**

1. Genera el par de claves: `php bin/console app:push:generate-keys` (en Docker, dentro del contenedor).
2. Pon `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` y `VAPID_SUBJECT` (un correo de contacto con `mailto:`) en el
   fichero de entorno y reinicia (ver [Variables de entorno](01-instalacion-y-puesta-en-marcha.md#variables-de-entorno-opcionales)).
   La clave privada es un secreto, igual que `APP_SECRET`.
3. Requisitos: la aplicación servida por **HTTPS** (salvo `localhost`), **salida a internet** desde el servidor
   hacia los servicios de push de los navegadores (Google, Mozilla, Apple, Microsoft) y la extensión `curl` de PHP. El
   binario nativo con SQLite en un portátil suele no cumplir lo de HTTPS y la salida a internet: allí no se usa.
4. Debe estar en marcha el planificador de tareas (el mismo que envía los correos y las prescripciones).

**Cómo lo activa cada docente.** En **Perfil › Ajustes** aparece la tarjeta **Avisos en este dispositivo**, con
**Activar avisos**, **Enviar aviso de prueba** y **Desactivar avisos**. La activación es de cada dispositivo y
es el consentimiento: quien no la activa no recibe nada. Al **cerrar sesión** con el botón de la aplicación,
el dispositivo se da de baja de los avisos (en un equipo compartido, la siguiente persona no vería en la pantalla
de bloqueo avisos con nombres de estudiantes); quien los use en su móvil personal vuelve a activarlos desde
Perfil › Ajustes al entrar de nuevo. En **iPhone o iPad** solo funciona si antes se ha
añadido la aplicación a la pantalla de inicio (ver [La aplicación en el móvil](03-usar-la-aplicacion.md#la-aplicacion-en-el-movil)).

**Seguridad y privacidad.** El texto de cada aviso es breve (nombre del estudiante y minutos, o un número de
tareas o partes) y pasa por el servicio de push del navegador. Las direcciones de suscripción se validan contra
una lista cerrada de esos servicios y se exige HTTPS, para que nadie pueda hacer que el servidor llame a otras
direcciones. Las altas y bajas de dispositivos quedan en el [registro de actividad](#registro-de-actividad).

**Uso sin conexión.** La aplicación instala un *service worker* que, sin conexión, muestra una página de aviso
(«Sin conexión») en lugar del error del navegador. **No guarda en el dispositivo ninguna pantalla de la
aplicación ni datos de estudiantes**: solo recursos estáticos públicos (hojas de estilo, iconos).

## Protección de datos (RGPD)

La aplicación trata datos personales de menores (identidad, grupo, incidencias de convivencia y
comunicaciones con las familias), por lo que el centro educativo —o la entidad que la aloje—
actúa como **responsable del tratamiento** y debe desplegarla conforme a su política de
protección de datos.

Medidas que la aplicación aporta de serie:

- **Acceso restringido** — solo el profesorado registrado puede entrar, y cada perfil ve
  únicamente lo que le corresponde (ver
  [Permisos de un vistazo](15-permisos-de-un-vistazo.md)). Los datos de cada centro están
  separados.
- **Registro de actividad** — con `APP_LOG=true` (valor por defecto) queda traza de las acciones
  de los usuarios. Para las acciones de negocio principales (altas, modificaciones y bajas de
  partes, sanciones, comunicaciones, observaciones, estudiantes, docentes, catálogos y estructura
  académica), la entrada registra qué se creó, modificó o eliminó y el valor antes/después de
  cada campo cambiado; solo se registran los campos relevantes para la auditoría (nunca, por
  ejemplo, la contraseña de un docente). Las entradas se purgan automáticamente según el ajuste
  **Retención de los registros** (ver
  [Notificaciones a familias](#notificaciones-a-familias)).
- **Contraseñas** almacenadas con algoritmos de *hashing* modernos, y verificación TLS activada
  por defecto en la autenticación externa contra iSéneca.
- **Cabeceras de seguridad y Content-Security-Policy** — el servidor web de la aplicación (los ficheros
  `Caddyfile` de Docker y del binario nativo, y `public/.htaccess` en Plesk) envía HSTS, `X-Frame-Options`,
  `X-Content-Type-Options` y una **CSP** que limita todo al propio origen: la aplicación no carga nada de
  terceros, así que no puede enviar datos a otro dominio, incrustarse en otra web ni cargar scripts ajenos.
  Si pones un proxy inverso delante, no hace falta repetirlas; si el proxy añade las suyas, que no sean más
  restrictivas que estas o la aplicación dejará de funcionar. La CSP admite `'unsafe-inline'` en scripts y
  estilos porque las pantallas llevan scripts y estilos en línea, y `data:` en scripts porque la
  aplicación carga sus hojas de estilo mediante módulos de ese tipo: quitarlo deja la aplicación sin
  JavaScript.
- **Borradores en el dispositivo** — el borrador de un parte contiene datos del alumnado y solo se guarda
  en el navegador de quien lo escribe; caduca (24 horas por defecto, configurable o desactivable en
  [Visualización](#visualizacion)) y se borra al cerrar sesión.

Responsabilidades del centro al desplegar:

- Servir la aplicación **siempre sobre HTTPS** (ver
  [Instalación y puesta en marcha](01-instalacion-y-puesta-en-marcha.md#https-con-lets-encrypt)).
- Limitar el número de administradores y revisar el registro de actividad periódicamente.
- Cifrar o custodiar adecuadamente las copias de seguridad y definir su plazo de conservación.
- Atender los derechos de acceso, rectificación y supresión: los datos de un estudiante pueden
  consultarse y corregirse desde su ficha, y la eliminación de un estudiante, curso o centro
  borra en cascada sus datos asociados.
