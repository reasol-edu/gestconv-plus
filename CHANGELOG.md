# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.51.0] - 2027-01-01

### Added

- **Decidir qué ocurre cuando vuelve el docente.** Al terminar una sustitución se elige el día de la vuelta, que puede ser anterior a hoy. También se decide qué pasa a quien vuelve de lo que se asignó mientras tanto, y qué deja de tener de lo que se le quitó al sustituto/a.
- **Quitar del curso a los sustitutos al volver el docente.** Se propone para todos los que llegaron después que él y no tienen nada más en el curso. Conservan su cuenta y todo lo que registraron, y se les puede volver a añadir.

### Changed

- **Las sustituciones se apilan.** En la plaza de quien falta ejerce siempre el último en llegar. Cuando vuelve alguien, terminan las sustituciones de todos los que llegaron después que él. Las que estén encadenadas al actualizar se convierten solas.
- **Una sola tarea de sanción por materia.** Durante una sustitución, las tareas se piden solo al sustituto/a, que recibe también las que estaban por rellenar. Al volver el docente, todas pasan a él. Antes se pedía también al docente ausente, que no podía rellenarla.
- **Las ausencias tienen en cuenta las sustituciones.** Quien tiene sustituto/a registrado ya no sale como ausente esos días en el calendario, las guardias ni el tablón, aunque su ausencia no tenga marcado «Existe docente sustituto/a».
- Lo que se le quita a un sustituto/a y después se le vuelve a asignar se le quita también al terminar la sustitución.
- Se actualizan todas las bibliotecas que usa la aplicación a sus últimas versiones, entre ellas Symfony 8.2.3 y Tailwind CSS 4.3.5. No hace falta ninguna acción al actualizar.

### Fixed

- Al volver el primer docente después de que alguien dejara el centro, recupera lo suyo y las guardias se le cuentan a él.
- Quien sustituye a dos miembros del equipo directivo desde antes de la versión 1.50.0 conserva ese perfil hasta que termina la segunda sustitución.
- Borrar una cuenta ya no termina otra vez una sustitución que otra persona acababa de cerrar.
- Las sustituciones que quedaron abiertas en un curso que ya no es el activo terminan solas durante la noche.

### Security

- Se actualizan las bibliotecas que generan los PDF y las hojas de cálculo y la que comprueba las direcciones de correo, por avisos de seguridad publicados estos días.

En las sustituciones que ya estén abiertas no se sabe qué se asignó durante ellas: aparece como **Suyo** y hay que repartirlo a mano al terminarlas.

Incluye las migraciones 100 (convierte las sustituciones encadenadas y quita la columna `lost` de `teacher_substitution`) y 101 (añade la columna `own`). No hace falta ninguna acción al actualizar.

## [1.50.0] - 2026-12-27

### Added

- **Gestionar una sustitución.** En la fila del docente sustituido, **Gestionar sustitución** reemplaza al botón de terminarla y abre una pantalla que muestra qué ha heredado el sustituto/a, qué es suyo y qué heredó y ya no tiene. Desde ella se corrige la fecha de comienzo y se termina la sustitución.
- **Sustituciones encadenadas.** Si un sustituto/a al que también sustituyen deja el curso, quien le sustituye pasa a sustituir directamente al primer docente y conserva lo heredado de él, con su tiempo de guardia acumulado.

### Changed

- **El equipo directivo ya no se hereda** al sustituir a un docente. Si el sustituto/a va a encargarse de ello, hay que añadirlo a mano. En las sustituciones ya empezadas lo conserva hasta que terminen.
- **Las sustituciones son de un solo curso académico.** Al activar otro curso terminan las que sigan abiertas. Antes se pide confirmación, porque volver al curso anterior no las recupera.

### Fixed

- Lo que se le quita a un sustituto/a y después se le vuelve a asignar es suyo: al terminar la sustitución ya no se le quita. Repetir **Sustituir** tampoco le devuelve lo que se le había quitado, y avisa de ello.
- Se puede terminar la sustitución de un docente que ya no está en el curso, desde la fila de su sustituto/a.
- Al borrar la cuenta de un docente se terminan antes sus sustituciones, para que el sustituto/a no se quede con lo heredado.
- Si alguien activa otro curso mientras otra persona registra una sustitución o importa docentes, la operación se detiene y lo explica.

Incluye la migración 099 (columna `lost` en `teacher_substitution`). No hace falta ninguna acción al actualizar.

## [1.49.0] - 2026-12-26

### Added

- **Compensar minutos de guardia.** Para quien vuelve de una ausencia corta sin sustituto y se ha quedado atrás en el reparto. En cada tramo, el equipo directivo y los administradores tienen el botón **Compensar minutos**: eligen a un docente y añaden minutos en las aulas y en cada puesto. Se propone lo que le falta para igualar al compañero que menos lleva, y se puede subir o bajar. El motivo es obligatorio y solo lo leen ellos. La compensación queda en el historial del tramo, se puede anular y solo cambia el orden del reparto: no suma en el informe de guardias. El manual incluye un ejemplo práctico. Migración 098 (tabla `guard_compensation`).

No hace falta ninguna acción al actualizar.

## [1.48.0] - 2026-12-26

### Added

- **Sustituciones con el tiempo de guardia acumulado.** Al indicar que un docente sustituye a otro, hereda también los minutos acumulados en cada tramo y tipo de puesto y ocupa su lugar en el reparto. El sustituido deja de salir como candidato. El listado de docentes señala quién sustituye a quién, y el botón **Terminar sustitución** devuelve el acumulado (con lo que haya hecho el sustituto/a) y quita al sustituto/a solo lo que se le añadió. El informe de guardias sigue diciendo quién hizo cada una. Migración 097 (tabla `teacher_substitution`).
- Al pulsar **Sustituir** se puede indicar desde qué día, y si ya se le habían copiado asignaciones antes.

Para una sustitución que ya esté en marcha, pulsa **Sustituir** en la fila del sustituto/a, elige al docente, pon la fecha real de comienzo y marca «Ya se le habían copiado cosas para esta sustitución».

### Changed

- Cada docente solo puede tener un sustituto/a a la vez. Quitar del curso al sustituto/a termina también la sustitución.

### Fixed

- Las listas con viñetas de los textos escritos con el editor anterior ya no aparecen numeradas en las páginas, los PDF y los correos.

### Security

- Los textos con formato ya no admiten estilos, clases ni identificadores. Manipulando el formulario, un texto podía tapar la página o cargar una imagen externa.

## [1.47.6] - 2026-12-24

Versión de correcciones, fruto de una revisión completa del código. No hace falta ninguna acción al actualizar.

### Security

- Al **desactivar una cuenta** se cierra también la sesión que tuviera abierta y dejan de llegarle correos y avisos.
- Ya no se puede registrar un parte de un estudiante que no pertenece al grupo indicado. Manipulando el formulario era posible hacerlo incluso con uno de otro centro.
- El enlace de una actividad tiene que empezar por `http://` o `https://`. Los que ya estuvieran guardados con otro formato dejan de mostrarse.
- Al cambiar de curso académico, un enlace manipulado ya no puede llevar a otra web.

### Fixed

**Partes y sanciones**

- «Vigentes hoy» y la tarjeta del panel incluyen también el **primer día** de la sanción, y el recordatorio de tareas ya no llega un día tarde.
- Al editar un parte o una sanción no se pierden las conductas o medidas que se hayan desactivado después, ni los partes prescritos que ya tuviera la sanción.
- No se admiten partes con fecha u hora futura ni sanciones que terminen antes de empezar.
- El filtro por gravedad ya no mezcla partes de distinta gravedad, y al filtrar o buscar se ven y se exportan todas las conductas de cada parte.
- Si una sanción deja de tener fechas, se retiran las tareas pendientes de entregar. Las ya entregadas se conservan.

**Calendario, reservas y guardias**

- Al corregir una reserva rechazada se comprueba que su hueco siga libre.
- Un tramo horario con guardias, tareas o reservas ya no se puede eliminar ni cambiar de día. Su nombre y su horario sí se pueden modificar.
- Al importar festivos de un fichero iCal se guardan todos los días de los que duran varios, y no solo el primero.
- Dos personas que guardan a la vez ya no pueden quedarse con la misma reserva ni registrar dos veces la salida de un estudiante.

**Centro e incidencias**

- Al intentar eliminar un estudiante o un curso con datos asociados se explica por qué no es posible, en lugar de dar un error.
- Un centro creado entre enero y junio empieza en el curso en marcha, y no en el siguiente.
- La importación de materias ya no confunde grupos con el mismo nombre ni docentes de otros cursos o centros. Si no puede saber de qué grupo se trata, omite la fila y avisa.
- El plazo de las incidencias tiene en cuenta los festivos del curso activo.
- Crear dos incidencias a la vez ya no da un error.

Las reservas o salidas que ya estuvieran duplicadas no se corrigen solas.

## [1.47.5] - 2026-12-23

### Security

- Se actualiza una dependencia de las notificaciones push con un aviso de seguridad de gravedad media (`spomky-labs/pki-framework` 1.6.5). No nos consta que el fallo se pudiera aprovechar en GestConv+. No hace falta ninguna acción al actualizar.

## [1.47.4] - 2026-12-23

### Fixed

- El instalador de Ubuntu configura bien la aplicación cuando hay un **proxy inverso en el mismo servidor** o se usa **Cloudflare Tunnel**. Hasta ahora la web respondía con un error 400.
- En esos dos casos, el registro de actividad guarda siempre la IP de la persona que se conecta, y no a veces la del propio servidor.

El actualizador no modifica `.env.local`. Si tu servidor ya está instalado de una de esas dos formas y la web da ese error, edita `/opt/gestconv-plus/.env.local`, deja `SERVER_ADDR=":8080"` (solo los dos puntos y tu puerto, sin IP) y `SYMFONY_TRUSTED_PROXIES="127.0.0.1,::1"`, y reinicia con `sudo systemctl restart gestconv-plus gestconv-plus-worker`. Mantén ese puerto cerrado en el cortafuegos. En el resto de instalaciones no hace falta ninguna acción.

## [1.47.3] - 2026-12-23

### Fixed

- Al parar, reiniciar o actualizar la aplicación, el proceso que envía los correos en segundo plano **termina el envío que tenga entre manos** antes de cerrarse. Hasta ahora se cortaba, y ese correo podía llegar más tarde o repetido. Afectaba a Ubuntu, a Docker y al paquete para Linux y macOS.
- En Linux y macOS, al cerrar la ventana en la que se ejecuta `start.sh` ya no quedan procesos de la aplicación en marcha.

No hace falta ninguna acción: en Ubuntu, el actualizador ajusta el servicio por sí solo. Con Docker, conviene además descargar el `compose.yaml` nuevo, que da más tiempo al proceso para terminar.

## [1.47.2] - 2026-12-23

### Changed

- La aplicación pasa a **Symfony 8.2**, porque la versión 8.1 deja de recibir parches de seguridad el 31 de enero de 2027. No cambia nada en el uso de la aplicación ni hace falta ninguna acción al actualizar.
- En el registro del servidor, los errores de petición (por ejemplo, un acceso no permitido) se anotan como aviso y ya no vuelcan todo el detalle.

## [1.47.1] - 2026-12-23

### Security

- Se actualizan las dependencias con avisos de seguridad publicados esta semana, algunos de gravedad alta: Symfony 8.1.15, Symfony UX 3.9.1, Twig 3.32.1, phpseclib 3.0.60, scheb/2fa 8.11, FPDI 2.6.12 y OpenSpout 5.16.2. No hace falta ninguna acción al actualizar.
- Los binarios descargables pasan a **FrankenPHP 1.14.2**, que lleva **PHP 8.6.1** (antes, PHP 8.5) y corrige vulnerabilidades del servidor y de PHP, algunas críticas. La imagen Docker sigue con PHP 8.4 y se reconstruye sobre la última imagen base, que ya lleva los mismos parches de PHP. En Plesk o en cualquier instalación con el PHP del sistema, actualiza PHP a la 8.4.29 o posterior (8.5.14 o posterior en 8.5).

### Fixed

- No se veían dos iconos: el del documento en las plantillas PDF de los ajustes y el de la luna en el aviso de día no lectivo del calendario.

## [1.47.0] - 2026-12-22

### Added

- **Filtro por fechas en partes y sanciones.** Los dos listados tienen el botón **Filtrar por fechas**, que muestra los campos «Desde» y «Hasta» y los mismos plazos predefinidos que los informes (última semana, último mes, últimos tres o seis meses, último año y todo el curso). Los partes se filtran por la fecha del suceso y las sanciones, por la de registro. **Exportar a Excel** respeta las fechas elegidas.

### Changed

- En el listado de partes, las fechas ya no están siempre a la vista: aparecen al pulsar **Filtrar por fechas**. Al ocultarlas con **Quitar filtro de fechas**, dejan de aplicarse. Los enlaces guardados con fechas siguen funcionando y abren el filtro desplegado.

## [1.46.0] - 2026-12-14

### Added

- **Importar de Séneca el XML de horarios.** Nueva pantalla **Importar de Séneca** (en Oferta formativa, Tramos horarios y Ubicaciones) que lee la «Exportación de horarios» en XML y, con vista previa y casillas, trae los **tramos horarios** (a elegir jornada, tramos y días de lunes a viernes), los **cursos con sus unidades como grupos** y las **dependencias como ubicaciones** (en una categoría existente o nueva; los aseos, almacenes e instalaciones vienen sin marcar). Lo que ya existe no se duplica ni se modifica y nunca se borra nada. El fichero no trae el horario de cada docente.

## [1.45.0] - 2026-12-13

### Added

- **Calendario personal suscribible.** Cada docente puede activar, desde **Calendario › Suscribirme a mi calendario**, una dirección secreta (`.ics`) para suscribir Google Calendar, Apple Calendar o el calendario del móvil a su agenda de GestConv+: las actividades del centro que ve (generales y de sus grupos) y sus guardias asignadas (desde dos semanas atrás hasta el final del curso), con su hora, lugar y detalles. La suscripción se actualiza sola; la dirección se puede renovar (la anterior deja de valer) o desactivar, y deja de funcionar si la cuenta se desactiva o se pierde el acceso al centro. Migración 095 (tabla `calendar_feed_token`).
- **Tema oscuro.** Nuevo ajuste **Tema de la aplicación** (Visualización): *Según el dispositivo* (por defecto), *Claro* u *Oscuro*. Cada docente elige el suyo y la plataforma fija el valor por defecto (que también ven las pantallas sin sesión, y que se puede bloquear). El modo tablón conserva su propio tema; los PDF y los correos no cambian. Migración 096.

### Fixed

- **Accesibilidad (WCAG 2.1 AA).** Auditoría con axe-core sobre 14 pantallas en tema claro y oscuro: ahora 0 incumplimientos. El texto blanco sobre el azul de marca (`forest-600`) y los enlaces de ese color pasan de 4,1:1 a 5,2:1 (se oscurecen `forest-600`/`forest-700`); los grises de texto secundario y de marcadores de posición (`gray-400`, 2,5:1 sobre blanco) llegan a 4,8:1; los días de otros meses del calendario y la descripción de los accesos rápidos del inicio se leen mejor. Se nombran los botones de búsqueda y de notificaciones (el nombre accesible incluye ahora el texto visible y el número de avisos), los filtros desplegables sin etiqueta, los campos de fichero de los ajustes, y la lista de cifras de la analítica usa una estructura válida. Un pequeño script (`assets/a11y.js`) marca como ocultos los `<select>` que Tom Select sustituye y da nombre a los filtros que solo lo llevan en su primera opción.

### Changed

- El azul de marca y los grises de texto de la interfaz son un paso más oscuros (ver arriba): se nota poco, pero cambia el aspecto de botones, enlaces y textos atenuados.
- El pie de las pantallas de acceso toma el año del reloj de la aplicación y el titular de los derechos sale de las traducciones.
- Un test estático (`NoLiteralTextInTemplatesTest`) impide escribir texto a mano en las plantillas Twig.

## [1.44.0] - 2026-12-13

### Added

- **Destinos de expulsión.** Cualquier puesto de guardia (Aula de convivencia, sala de reflexión…) puede marcarse como destino del alumnado expulsado de clase; puede haber varios. Al marcar «expulsado» en el parte, el docente elige adónde va el alumno (opcional) y ve quién atiende ese destino hoy. Una medida de sanción con rango de fechas también puede llevar a un destino: al alumno se le espera allí todos los días lectivos del rango, una vez notificada la sanción.
- **Pantalla «Alumnado expulsado»** (menú Día a día, para la dirección y el profesorado con guardia), pensada para el móvil. Quien atiende un destino ve a quién se espera, con quién lo envió y las tareas que dejó el docente, y anota **Ha llegado**, **No se ha presentado** (avisa a quien lo envió y a la tutoría), **Sale**, si hizo las tareas (se refleja en el parte) y observaciones; también puede cambiar al alumno de destino, añadir a quien llega sin que nadie lo enviara y deshacer cualquier anotación. Se actualiza sola, anota el profesorado con el destino asignado ese día (hasta el siguiente día lectivo; la dirección, siempre) y los alumnos que siguen presentes al acabar el día se cierran solos por la noche.
- **Seguimiento en el resto de la aplicación.** La ficha del parte muestra dónde está el alumno; la ficha del alumno y su informe en PDF guardan su historial de atención; el tablón y el detalle del día indican dónde se atiende a los sancionados.
- **Informe «Alumnado expulsado»** (Informes): visitas por destino y mes, alumnos distintos, no presentados, estancia media y quién repite, con exportación a Excel.
- Los centros nuevos traen el Aula de convivencia como destino y dos medidas de «Atención educativa en el aula de convivencia» (de 1 a 3 días lectivos y de 4 a 30). Los puestos y las medidas se importan y exportan con su destino.
- **Protección de datos (RGPD).** Las visitas a destinos entran en la exportación de datos de un estudiante y sus observaciones se vacían al anonimizar un curso.
- Ficha rápida «Atender el alumnado expulsado».

### Changed

- Al actualizar, el puesto de guardia que se llame exactamente «Aula de convivencia» queda marcado como destino de expulsión. En los centros que ya existían, la dirección debe crear (o editar) las medidas de sanción con rango de fechas que lleven a un destino; no hace falta ninguna otra acción.
- No se puede borrar un destino de expulsión que tenga visitas, partes o medidas asociadas, ni dejar de marcarlo mientras una medida lo use.

### Fixed

- Se reducen las consultas a la base de datos de varias pantallas (guardias, listado de medidas, ficha de ausencia y exportación de datos de un estudiante), que hacían una consulta por elemento.
- Los totales del informe de guardias se comparan sin depender del orden de las filas en las pruebas.

## [1.43.0] - 2026-12-12

### Added

- **Reparto de las guardias.** En Mis guardias, cada tramo tiene una tarjeta por cada clase a cubrir (la de un docente ausente con actividad, o una clase sobrevenida que se da de alta a mano) y por cada puesto rotatorio habilitado. Se asigna con un toque al profesorado de guardia, ordenado de menos a más tiempo acumulado en ese tramo y tipo de puesto (a igualdad, quien lleva más sin turno), con el recomendado primero. Los minutos se anotan de 5 en 5 y nadie suma más que la duración del tramo; se pueden repartir turnos, ajustar o quitar. Anota quien tiene guardia en el tramo el día de la guardia, en días futuros y hasta el siguiente día lectivo; la dirección, siempre, y solo ella añade refuerzos. Cada cambio queda en un historial del tramo, y la ficha de la ausencia dice quién cubrió cada actividad. Funciona bien en el móvil y la pantalla se actualiza sola.
- **Puestos de guardia** (Centro educativo): catálogo de puestos rotatorios (Aula de convivencia, Biblioteca…) con las personas que necesita cada uno, que se habilitan tramo a tramo en Tramos horarios (con atajos para copiarlos a otros días). Los tramos exportados e importados llevan los puestos habilitados.
- **Informe de guardias realizadas** (Informes): minutos de cada docente por tipo de puesto y por mes en un rango de fechas, con exportación a Excel.
- Ficha rápida «Repartir y anotar las guardias».
- **Alerta de reincidencia de partes.** Si el centro fija un número de partes y un periodo en días, se avisa (a la tutoría, a la dirección o a ambas, por correo o en el resumen diario) cuando un estudiante llega justo a ese número de partes no prescritos. Viene desactivada.
- **Protección de datos (RGPD).** Los administradores pueden exportar todos los datos de un estudiante en el centro (ZIP con un fichero JSON, un informe en PDF por curso y los adjuntos) y anonimizar al alumnado de un curso ya terminado que no sigue en el centro, conservando las estadísticas.
- Las copias de seguridad incluyen los correos y avisos pendientes de enviar. Al restaurar se pregunta si recuperarlos (por defecto no, para que restaurar dos veces la misma copia no duplique los mensajes); en consola, con `--with-messages`.

### Fixed

- Al restaurar una copia hecha con otra versión de la aplicación, los correos y avisos pendientes que había ya no se pierden.
- La lista de cursos académicos se ve bien en el móvil: las acciones de cada curso se ajustan en varias líneas en lugar de solaparse o quedar cortadas.

## [1.42.4] - 2026-12-11

### Security

- Se actualizan dos librerías de las que dependen el segundo factor de autenticación (códigos TOTP) y la firma de tokens, por avisos de seguridad publicados esta semana. Los fallos permitían, con datos manipulados, consumir mucho tiempo de proceso del servidor o saltarse restricciones al validar certificados. No hace falta ninguna acción al actualizar.

## [1.42.3] - 2026-12-11

### Fixed

- Al editar un parte o una sanción, si algo no se puede guardar, el formulario vuelve con lo que se había escrito y no con lo guardado. En «Nueva sanción», el seguimiento también recuerda lo elegido tras un error.
- Una dirección con un identificador mal escrito muestra «Página no encontrada» en lugar de un error del servidor.
- Los ficheros de una importación que se deja a medias (alumnado, docentes, oferta formativa y ajustes de incidencias) solo los puede leer el servidor y se borran solos a la hora, sin esperar a otra importación. Los CSV de Séneca llevan datos de menores y de sus familias.
- El PDF del parte o de la sanción que se adjunta a los correos ya no lleva la marca «BORRADOR» si el centro la tiene desactivada; es el mismo que el de la descarga.
- Al importar el alumnado, si dos cursos tienen un grupo con el mismo nombre (por ejemplo, «A»), cada estudiante va al grupo de su curso.
- En los filtros de fecha de los registros de actividad y de correos, «hasta» incluye todo el día o el minuto indicado, y las fechas que no son válidas se descartan.
- La barra de Guardar y Cancelar que queda fija al pie de los formularios largos (partes y sanciones) se ve por encima del contenido y con el ancho previsto.
- Las páginas de error, la barra del editor de texto, la búsqueda rápida y las fechas, horas y tamaños de fichero que se muestran salen de las traducciones. La página de error genérica ya no muestra el motivo en inglés.

### Changed

- Al editar una sanción, cada parte asociado muestra también dónde ocurrió, como al crearla.
- El pie de los PDF de calendarios dice «Generado con GestConv+ el … a las …», como el resto de documentos.
- En la vista previa de la importación de alumnado, quien aparece repetido en el CSV cuenta una sola vez, igual que al importar.

## [1.42.2] - 2026-12-05

### Fixed

- Los motivos de error de las copias de seguridad (al crear, guardar o restaurar, y por qué una copia no se puede restaurar) se muestran desde traducciones, en Administración › Estado del sistema y en las órdenes `app:backup:create` y `app:backup:restore`.
- El error de fecha y hora no válidas del parte y las instrucciones de `app:push:generate-keys` también son traducciones.

### Changed

- Las prioridades de incidencia que recibe un centro nuevo (Crítica, Alta, Media y Baja, con su color y plazo) se definen en `config/issue_priorities.yaml`, como los demás catálogos.

## [1.42.1] - 2026-12-05

### Changed

- **Encabezado de fábrica de los PDF más limpio:** la fila de abajo dice «Curso 2025-2026» y «Página X de Y», sin la fecha, que ya dice el pie de página («Generado con GestConv+ el …»). Lo que un centro o la plataforma hayan personalizado no cambia.
- El encabezado y el pie de fábrica ya no se guardan en la base de datos: se componen con textos traducibles, así que se mantienen al día con cada versión. «Restaurar el predeterminado» en el editor vuelve a ellos quitando el valor propio, en vez de guardar una copia.

### Fixed

- Entrar y salir del editor del encabezado o del pie sin cambiar nada ya no guarda una copia como valor propio.

## [1.42.0] - 2026-12-05

### Added

- **Logotipos y un solo encabezado y pie para todos los informes PDF.** En Ajustes (de la plataforma o de cada centro), categoría Personalización de informes, se suben el **logotipo del centro** y el **de la administración educativa** (PNG o JPEG) y se configuran, una vez para todos los PDF (partes, sanciones, incidencias, actividades, informe del estudiante, estadísticas, salidas, analítica y profesorado de guardia):
  - el **encabezado con logotipos**, que se usa si hay alguno subido, y el **encabezado sin logotipos**, si no hay ninguno: de fábrica, una tabla con los logotipos a los lados, el centro y la localidad, el título del informe y una fila con el curso, la fecha y «Página X de Y»;
  - el **pie de página** («Generado con GestConv+ el … a las …» por defecto) y el **texto al final del documento** («En Sevilla a … de … de …»);
  - un **margen mínimo** del encabezado: el encabezado se mide en cada PDF y el contenido empieza debajo, sin pisar nunca el membrete de la plantilla PDF de fondo.

  El encabezado y el pie se editan como tablas (celdas combinadas, bordes, colores, alineación, campos como `{centre_name}`, `{page}` o `{logo}`), con una vista previa a escala con los datos y los logotipos del centro. Manual: «Personalización de informes».
- **Verificación en dos pasos, opcional.** Además de la contraseña (propia o de Séneca), un código de seis cifras de una aplicación del móvil (Google Authenticator, Microsoft Authenticator, FreeOTP…). El ajuste global Seguridad › Verificación en dos pasos la deja desactivada (por defecto), opcional (cada uno la activa en Mi perfil) u obligatoria para los administradores de la plataforma y de los centros, a quienes se lleva a configurarla al entrar. Diez códigos de recuperación de un solo uso; cinco intentos cada quince minutos; un código no vale dos veces. Si alguien pierde el móvil y los códigos, un administrador la restablece desde Administración › Usuarios (o, para el único administrador, `php bin/console app:two-factor:reset <usuario>`). Todo queda en el registro de actividad. Manual: «Verificación en dos pasos».

### Changed

- **Los encabezados y pies por tipo de informe desaparecen** (izquierda, derecha, margen y pie de diez informes): los sustituyen los ajustes únicos. Lo que se hubiera personalizado en el **informe de partes** pasa a ellos, en el mismo nivel y con su candado (su encabezado, como tabla de dos columnas sin líneas en el encabezado sin logotipos, con «Página X de Y»; su margen; y su pie, como texto final). **Lo personalizado en los demás informes se pierde**, y si después se suben logotipos, el encabezado con logotipos es el de fábrica. Los calendarios de Utilidades conservan su encabezado propio.
- El editor de texto con formato (partes, sanciones, incidencias, ajustes…) es ahora Tiptap, el de ÁTICA Calidad. Los textos ya guardados se abren igual; sus listas con viñetas antiguas se ven con viñetas.

### Fixed

- **Los ajustes de un centro no se guardaban sin un centro elegido en la sesión.** Quien administra varios centros y abría los ajustes de uno sin haber elegido centro era enviado a elegirlo al guardar (también al subir un logotipo o una plantilla PDF), y el cambio se perdía.
- El esquema de la base de datos y el de la aplicación coinciden: la aplicación conoce ya los borrados en cascada, valores por defecto e índices que solo tenían las migraciones, se quita un índice repetido y el curso de un grupo pasa a ser obligatorio en PostgreSQL y MySQL (migración 087). La integración continua comprueba en PostgreSQL y MySQL que las migraciones y la aplicación describen el mismo esquema.

## [1.41.1] - 2026-12-04

### Security

- Dependencias: `web-token/jwt-library` 4.3.1, por dos avisos de seguridad publicados hoy. `composer audit` vuelve a quedar sin avisos.

## [1.41.0] - 2026-12-04

### Added

- **Los filtros de los listados se guardan en la dirección de la página.** La búsqueda, los filtros y el orden de partes, sanciones, notas, salidas, incidencias, reservas, actividades, Mi tutoría y los listados de administración viajan en la URL: al recargar o volver atrás el listado sigue filtrado, y el enlace se puede guardar o compartir (cada cual ve solo lo que su perfil le permite). Solo aparecen los filtros que se usan.
- **Botones de envío fijos en los formularios largos.** En el nuevo parte, su edición, la nueva sanción y su edición, Cancelar y Guardar quedan fijos al pie de la ventana mientras se rellena.
- **Indicador de «trabajando».** Cuando una pantalla que se actualiza sin recargar tarda en responder, el puntero lo indica y aparece una barra fina en lo alto de la ventana.
- Manual: los filtros en la dirección y una vista de la aplicación en el móvil (capítulo 3); todas las capturas regeneradas con la versión actual.

### Changed

- Listado de partes: en vez de «1 conducta(s)» se ve la conducta (la grave primero), con «+N» si hay más; los desplegables de filtro de partes y notas dicen «Todos los grupos», «Cualquier gravedad» o «Todos los tipos» en lugar de un «Todos» genérico.
- Las plantillas PDF de un centro se gestionan en `/centro/{id}/ajustes/plantillas-pdf/…` (el centro va en la dirección).
- `update-ubuntu.sh` comprueba el paquete contra `SHA256SUMS` antes de parar los servicios y se renueva solo con el script publicado en la última versión, también comprobado; cada versión publica ese script y su suma. `install-ubuntu.sh` ya no acepta una versión sin `SHA256SUMS`. **Si tienes activada la actualización automática con temporizador** (`setup-update-timer.sh`), vuelve a ejecutar `setup-update-timer.sh` una vez tras instalar esta versión: tu copia de `gestconv-update.sh` es anterior y no se renueva sola.

### Fixed

- **Docker: el worker ya no borra el bloqueo de una restauración en curso.** El worker corre en otro contenedor y no ve el proceso que restaura: daba el bloqueo por abandonado y lo borraba en menos de un minuto, con lo que la web dejaba de responder «en mantenimiento» a mitad de la restauración. Introducido en la 1.39.1; las instalaciones nativas (Ubuntu, Plesk) no estaban afectadas.
- **Los ajustes de un centro eran los del centro seleccionado en la sesión, no los de la página.** Quien administra varios centros podía cambiar los de otro sin saberlo, y quien dirige un centro y da clase en otro podía cambiar los de este último. Ahora se usan los del centro de la dirección y cada guardado o bloqueo comprueba los permisos.
- Dependencias actualizadas (Symfony 8.1.12–8.1.13, Symfony UX 3.8, Twig 3.31, Doctrine DBAL 4.6 y ORM 3.8): `composer audit` vuelve a quedar sin avisos (entre ellos, un salto de autorización en Live Components y XSS en ux-icons).
- «Hace N días» en las notificaciones pendientes, los días sin copia de seguridad, la hora propuesta en una comunicación y si una ausencia ya pasó se calculan con el reloj de la aplicación.
- Un id de filtro que no es válido en un listado se descarta en vez de dar un error.

## [1.40.0] - 2026-11-24

### Added

- **El instalador de Ubuntu permite poner GestConv+ detrás de un proxy inverso propio.** `install-ubuntu.sh` pregunta ahora el modo de acceso: HTTPS directo (Let's Encrypt, por defecto), proxy inverso (nginx, Apache, HAProxy, Traefik, balanceador de nube…) o Cloudflare Tunnel. Con proxy, FrankenPHP sirve HTTP plano en un puerto local sin pedir certificado, el cortafuegos no abre 80/443 (si el proxy está en otra máquina, abre el puerto solo para su IP) y la IP del proxy queda en `SYMFONY_TRUSTED_PROXIES` para registrar la IP real del usuario. El manual incluye la variante con ejemplos de nginx y Apache.
- **Suma de verificación del paquete.** Las releases publican un fichero `SHA256SUMS` y el instalador comprueba el paquete descargado contra él antes de extraerlo (si una release anterior no lo trae, avisa y continúa).
- Un test comprueba que toda variable de entorno que el código exige tenga un valor por defecto o la escriba el instalador, para que una instalación nueva con el binario nativo no falle por una variable ausente.

### Fixed

- El worker de la instalación nativa en Ubuntu usa el mismo límite de memoria de `php-cli` que el servidor web.

## [1.39.1] - 2026-11-21

### Fixed

- **El worker deja la base de datos en paz mientras se restaura una copia de seguridad.** Restaurar una copia de una versión anterior borra y vuelve a migrar todas las tablas, y una tarea programada o un correo que se ejecutara a mitad escribiría en un esquema a medias. Ahora, durante la restauración, los turnos del planificador (purgas, avisos, recordatorios) se saltan y los demás mensajes de la cola esperan y se reintentan cada 30 segundos sin gastar reintentos. La señal de vida del *worker* sigue, para que Estado del sistema no lo dé por caído. Si el *worker* consulta la tabla de la cola justo mientras se recrea, termina con error y el supervisor lo relanza (comprobado con un *worker* real); el manual lo explica.

## [1.39.0] - 2026-11-19

### Added

- **Cierre de sesión por inactividad, con aviso en la pantalla de inicio de sesión.** La aplicación cierra la sesión de quien lleva un rato sin actividad (120 minutos por defecto, hasta 1440; 0 lo desactiva) para que un ordenador compartido con la sesión abierta no pueda usarlo la persona siguiente, y la pantalla de inicio de sesión lo explica: «Se ha cerrado tu sesión tras un rato sin actividad». El tiempo se fija en Ajustes globales › Seguridad y cada docente (y el personal no docente) puede ponerse el suyo en Mi perfil › Ajustes › Seguridad; si la administración no quiere que se cambie, **bloquea el valor global** y manda siempre ése. Los refrescos automáticos de las pantallas que se actualizan solas (las salidas en curso y el calendario de reservas) no cuentan como actividad, para que esas pantallas también caduquen, y el modo tablón nunca caduca. Para que el tiempo configurado sea el que manda, la aplicación pide a PHP que no borre las sesiones antes de 25 horas (`gc_maxlifetime`): con el valor por defecto de PHP (24 minutos) se habrían cerrado mucho antes. Manual: «Cierre de sesión por inactividad».

### Changed

- **Cloudflare Tunnel en Docker: `cloudflared` vuelve a usar el protocolo `auto` por defecto** (prueba QUIC y, si falla, cae a HTTP/2), que es el valor de `cloudflared`; la 1.38.1 lo forzaba a `http2`. Se sigue pudiendo cambiar con `CLOUDFLARED_PROTOCOL` (`http2`, `quic` o `auto`) en `.env.local`: en una red que bloquee QUIC («failed to dial to edge with quic»), pon `CLOUDFLARED_PROTOCOL=http2`. Para actualizar basta con volver a levantar el overlay: `docker compose -f compose.yaml -f compose.cloudflare.yaml up -d`.

## [1.38.1] - 2026-11-17

### Fixed

- **Cloudflare Tunnel en Docker: el túnel no conectaba en redes que bloquean QUIC** (`failed to dial to edge with quic`). `cloudflared` usa por defecto QUIC (UDP, puerto 7844), que muchos cortafuegos y hostings bloquean. El overlay `compose.cloudflare.yaml` arranca ahora `cloudflared` con HTTP/2 (TCP), que casi nunca da problemas; si hace falta otro protocolo, se cambia con `CLOUDFLARED_PROTOCOL` (`http2`, `quic` o `auto`) en `.env.local`. El capítulo del manual sobre Cloudflare Tunnel explica el síntoma y cómo hacer lo mismo en Ubuntu Server (variable `TUNNEL_TRANSPORT_PROTOCOL` en el servicio). Para actualizar basta con volver a levantar el overlay: `docker compose -f compose.yaml -f compose.cloudflare.yaml up -d`.

## [1.38.0] - 2026-11-16

### Added

- **Restaurar copias de seguridad hechas con una versión anterior.** Antes, una copia cuya migración no coincidía con la de la base de datos se rechazaba y había que instalar la versión antigua. Ahora, si la migración de la copia es anterior y la aplicación la conoce, la restauración borra las tablas, las recrea ejecutando las migraciones desde cero hasta la versión de la copia (sin ejecutar ningún `down()`), carga los datos y migra hasta la última, con lo que las migraciones que transforman datos se aplican sobre los de la copia. Este camino no es transaccional, así que la **copia previa de los datos actuales es obligatoria** (en la consola también sin `--previous-backup`) y, si la restauración falla después de reconstruir el esquema, se vuelve sola a los datos de antes con esa copia (si tampoco eso es posible, el resultado indica qué copia restaurar a mano). La pantalla de restauración avisa cuando la copia es de este tipo. Una copia de una migración que la aplicación no conoce (de una versión posterior) sigue rechazándose antes de tocar nada. Probado en SQLite, PostgreSQL y MySQL.

## [1.37.0] - 2026-11-15

### Added

- **Copias de seguridad automáticas y aviso de «última copia».** Dos ajustes globales nuevos, en Ajustes globales → Copias de seguridad: una política de conservación (desactivadas por defecto; «Básica» 7 diarias; «Recomendada» 7 diarias, 4 semanales y 3 mensuales; «Ampliada» 14, 8 y 12) y el espacio máximo que pueden ocupar (0 = sin límite). Con ella activada, el planificador guarda una copia cada noche a las 02:30 (antes de las purgas) en la carpeta de copias y poda las antiguas dejando la más reciente de cada día, semana y mes; con tope de espacio borra además las más antiguas hasta que quepan, conservando siempre la última. Solo se tocan los ficheros `gestconv-copia-auto-*.zip`: las copias manuales no se borran nunca. Se escribe primero un `.part` que se renombra al terminar, no se hace mientras hay una restauración en curso y un fallo se anota sin que Messenger lo reintente. Administración y «Copia de seguridad y versión» muestran la fecha de la última copia, con aviso en ámbar si tiene más de 7 días o no hay ninguna, y el resultado de la última copia automática.
- **Estado del sistema en Administración.** Una pantalla nueva y una tarjeta en el panel que muestran si el worker está vivo (el planificador deja una señal cada 5 minutos; con más de 15 sin señal se avisa en rojo), los mensajes de Messenger que fallaron y agotaron sus reintentos (se pueden reintentar, devolviéndolos a la cola, o descartar; ambas acciones con POST y token CSRF y anotadas en el registro de actividad), un botón de correo de prueba a la dirección del propio administrador (envío directo, sin cola, con el motivo del fallo, 3 cada 15 minutos) y el espacio que ocupan la base de datos, las copias y lo que queda libre en el disco. No hay ninguna ruta de salud sin autenticar.

### Fixed

- **Copias de seguridad de bases de datos grandes.** La copia leía las tablas con un único `SELECT *` (pdo_mysql y pdo_pgsql cargan todo el resultado en memoria antes de devolver la primera fila) o con `OFFSET`, que se degrada con las tablas grandes. Ahora se lee por páginas de la clave primaria (de una en una fila en las tablas con ficheros, de 200 en 200 en las demás), de modo que la memoria no crece con el número de adjuntos, y el límite de memoria de PHP se sube a 512 MB durante la copia si era menor.

## [1.36.0] - 2026-11-13

### Changed

- **Las guías de despliegue pasan a ser capítulos del manual** (anexos 18 a 21: despliegue en Plesk, instalación manual en Ubuntu Server, despliegue continuo en Ubuntu Server y exposición con Cloudflare Tunnel). Antes vivían aparte, en `docs/despliegue/`, y solo se leían en GitHub; ahora salen en la web del manual, en su buscador y en el PDF, con los mismos avisos y estilo, y el capítulo de instalación y el de administración de la plataforma enlazan a ellos. La carpeta `docs/despliegue/` desaparece; los comentarios de `dist/`, `compose.cloudflare.yaml` y `.env.example` apuntan a los nuevos capítulos. Se corrigieron además varios enlaces que apuntaban a capítulos con la numeración antigua.

- **Plesk (y cualquier despliegue con Git y Composer): el CSS y los assets se compilan solos.** `composer install --no-dev` (y `composer update --no-dev`) ejecuta ahora `tailwind:build --minify` y `asset-map:compile` al terminar, así que actualizar se reduce a `git pull`, `composer install --no-dev`, migraciones y caché. En desarrollo no hace nada, la imagen Docker y los binarios siguen compilando por su cuenta, y si la compilación falla (sin internet para descargar Tailwind, hosting sin ejecución de procesos) `composer install` no se interrumpe: avisa y dice qué ejecutar a mano. `GESTCONV_SKIP_ASSET_BUILD=1` la omite. Guías de Plesk y del manual actualizadas.

## [1.35.0] - 2026-11-13

### Fixed

- **Botones en el móvil.** Pasada de usabilidad por unas 180 pantallas con un móvil emulado (320–768 px): las filas de botones de las fichas de parte, estudiante, ausencia y sanción se salían de la pantalla (ahora pasan a la línea siguiente); las tablas de «Tareas de sanción» y «Ausencias» recortaban su última columna sin dejar llegar a ella (ahora se desplazan); el desplegable de los ajustes y el botón de «Nuevo personal no docente» desbordaban a 320 px; y en las copias de seguridad el nombre quedaba aplastado por los botones. En pantallas táctiles, los botones compactos miden al menos 40 px y los iconos y etiquetas pequeñas tienen una zona de pulsación mayor, sin cambiar su aspecto.

## [1.34.0] - 2026-11-13

### Added

- Botón **Descargar** en cada copia guardada en el servidor (Administración › Copia de seguridad y versión), para llevarla a otra máquina. Es un POST con token CSRF, anotado en el registro de actividad, y solo sirve ficheros de la carpeta de copias.

### Fixed

- Se elimina un aviso de deprecación de Doctrine DBAL (`Index::getColumns`) que la copia de seguridad escribía en el registro del servidor.

## [1.33.0] - 2026-11-13

### Added

- **Restaurar una copia de seguridad desde el panel de administración.** La página «Copia de seguridad y versión» lista las copias guardadas en el servidor (botón nuevo **Guardar en el servidor**; carpeta `var/backups`, o `APP_BACKUP_DIR`, que en el binario nativo es `data/backups` para que sobreviva a las actualizaciones) y permite restaurar una: pantalla de revisión, confirmación con la contraseña de quien la pide y la palabra «RESTAURAR», y aviso si su usuario no figura en la copia. Las copias no se suben desde el navegador. Mientras dura, la aplicación responde con una página de mantenimiento a todo el mundo (bloqueo en ficheros, sin tocar la base de datos); antes se guarda una copia de los datos actuales, la restauración es una sola transacción (si falla no cambia nada) y al terminar se cierran todas las sesiones. Si el servidor no permite lanzar procesos, la restauración sigue disponible solo por consola.
- `app:backup:restore` pone ahora la aplicación en mantenimiento mientras restaura, cierra las sesiones al terminar, admite `--previous-backup` y `--unlock` (quita un bloqueo atascado). `symfony/process` pasa a ser una dependencia directa.

## [1.32.0] - 2026-11-13

### Added

- **Copia de seguridad descargable** desde Administración › Copia de seguridad y versión (solo administradores globales): un `.zip` portable con todos los datos, igual en SQLite, PostgreSQL y MySQL, sin depender de `pg_dump` ni `mysqldump`. Cada descarga queda en el registro de actividad. También por línea de órdenes: `app:backup:create` (p. ej. desde cron) y `app:backup:restore` (solo CLI; sustituye todos los datos, en una transacción, y exige la misma plataforma y la misma migración). Procedimiento de restauración en el capítulo «Administrar la plataforma».
- **Aviso de versión nueva** en el panel de administración: una franja avisa a los administradores globales si hay una *release* de GitHub más reciente que la instalada. El servidor solo consulta el número de versión (como mucho una vez al día; si falla, se reintenta a la hora) y no envía ningún dato. El ajuste global **Avisar de versiones nuevas** (Mantenimiento) lo desactiva, para servidores sin salida a internet.

## [1.31.0] - 2026-11-13

### Added

- **Fechas de comienzo y de fin del curso académico**. Se indican al crear o editar el curso en Cursos académicos; por defecto, del 15 de septiembre del primer año del nombre al 14 de septiembre del siguiente (`2026-2027` → 15/09/2026 – 14/09/2027). Los cursos existentes las reciben al actualizar, calculadas del mismo modo. Los informes con rangos de fechas las usan como «Todo el curso»: estadísticas por grupo, salidas e incidencias estrenan ese rango rápido, y la analítica de convivencia pasa a abarcar por defecto desde el comienzo del curso hasta hoy (o hasta su fin).

- **Exportar la analítica de convivencia a PDF**, del rango que se está viendo: cifras clave y gráficos (con la tabla de datos del gráfico mensual), con el encabezado, el margen y la plantilla PDF personalizables como en los demás informes. Los ajustes nuevos están en Personalización de informes.

### Changed

- El botón de «Todo el curso» y el rango por defecto de la analítica usan las fechas del curso en lugar del primer y el último parte.
- Al registrar un parte, las **tarjetas de antecedentes** de los estudiantes elegidos aparecen después de la selección rápida, y ya no empujan hacia abajo los grupos y sus estudiantes.
- La barra de desplazamiento de la navegación del panel lateral es fina y no tiene pista blanca en Windows.

## [1.30.2] - 2026-11-13

### Changed

- Las **etiquetas de las selecciones múltiples** se ven igual en toda la aplicación, y llevan un icono distinto según elijas estudiantes (gorro de graduación), docentes (pizarra) u otros usuarios (persona). El buscador de estudiantes de **Notas** ya se ve igual que el del parte de convivencia.
- **«Salida al baño» deja de crearse como tipo de nota** en los centros nuevos: las salidas al baño se registran en la sección Salidas. Los centros que ya tenían ese tipo lo conservan. La ayuda del acceso rápido «Nueva nota» y el manual ya no asocian las salidas al baño con las notas.

### Fixed

- Se eliminan más avisos de deprecación del registro del servidor: el alias antiguo de la ruta del autocompletado, el alias de mapeo de Doctrine y una opción obsoleta del perfilador. No cambia el comportamiento de la aplicación.

## [1.30.1] - 2026-11-13

### Added

- **Aviso de grupos sin tutoría en Oferta formativa**: un cuadro ámbar indica cuántos grupos del curso activo no tienen tutor o tutora. Se despliega para ver los grupos, agrupados por curso, y cada uno es un enlace que abre directamente su configuración. Desaparece solo cuando todos tienen tutoría.

### Fixed

- Se eliminan los avisos de deprecación de Doctrine ORM 3.7 que aparecían en el registro del servidor (sentido de la ordenación y uniones entre entidades). No cambia el comportamiento de la aplicación.

## [1.30.0] - 2026-11-13

### Added

- **Analítica de convivencia** (Informes): los partes y las sanciones del centro en gráficos —evolución mensual con los graves en rojo, partes por día de la semana y por hora, conductas más registradas, cursos y grupos (también por cada 100 estudiantes) y cuántos estudiantes acumulan uno, dos, tres o más partes—, con cifras clave y una tabla de datos bajo cada gráfico. Sin fechas abarca todo el curso y sus totales coinciden con los de las estadísticas por grupo. Solo para el equipo directivo y administración.
- **Lista de inicio de curso** dentro de la aplicación (Centro educativo › Inicio de curso): detecta sola los pasos hechos del curso activo (profesorado, alumnado y grupos, tutorías, asignaciones docente-grupo, tramos horarios, días no lectivos y perfiles), deja confirmar a mano la revisión de catálogos y de ajustes, y distingue lo imprescindible de lo opcional. En el Inicio, el equipo directivo ve una tarjeta con el progreso mientras falten pasos imprescindibles. Requiere aplicar la migración 081 (se aplica sola al arrancar).
- **Informe de convivencia del estudiante en PDF** desde su ficha, con rango de fechas opcional: datos del estudiante, contacto de la familia (solo si se tiene permiso), resumen, partes, sanciones, notas del día y salidas del aula, siempre limitado a lo que la persona puede ver. Su encabezado, margen, pie y plantilla de fondo se personalizan como los de los demás informes.
- **Notas para varios estudiantes a la vez**, con la selección rápida por grupos; el ajuste pasa a llamarse **Selección rápida de alumnado** y gobierna los formularios de parte y de nota.
- **Antecedentes del estudiante al registrar un parte**: al elegirlo se muestran sus partes del último mes, su sanción vigente y sus notas activas.
- **Borrador del parte** guardado solo en el dispositivo: al volver a abrir Nuevo parte se ofrece recuperarlo o descartarlo (nunca se restaura solo). Se borra al guardar el parte y al cerrar sesión. Caduca a las 24 horas; un ajuste global (Visualización) cambia el plazo o desactiva los borradores con 0 horas, y los caducados se eliminan al abrir cualquier pantalla.
- **Exportar a Excel** los listados de partes, sanciones, notas, notificaciones y Mi tutoría, con los filtros puestos y solo con lo que la persona ve.
- **Búsqueda por número**: escribir `#123` en el buscador muestra ese parte (si se tiene permiso para verlo) entre los resultados.
- Filtro **Pendientes de registrar en Séneca** en el listado de sanciones.
- **Cierre automático de las salidas del aula olvidadas**: cada madrugada se cierran las salidas de días anteriores que siguen abiertas, marcadas como «Cierre automático» para no falsear los tiempos medios.
- **Ayuda contextual**: un icono **?** en la cabecera abre el apartado del manual de la pantalla en la que estás. La dirección del manual se puede cambiar con `APP_HELP_URL` para instalaciones sin internet.
- **Avisos push al móvil** (opcionales): salida del aula abierta más de 30 minutos, tareas de sanción pendientes y partes próximos a prescribir, que cada docente activa en su dispositivo desde Perfil › Ajustes. Solo aparecen si el servidor tiene claves VAPID (`php bin/console app:push:generate-keys`, variables `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` y `VAPID_SUBJECT`) y HTTPS. Sin conexión se muestra una página de aviso; no se guarda ninguna pantalla con datos de estudiantes. Al cerrar sesión el dispositivo se da de baja de los avisos.
- Cabeceras de seguridad con una **Content-Security-Policy** que limita la aplicación a su propio origen (Docker, binario nativo y Plesk).

### Changed

- Los filtros de los listados quedan alineados en el móvil y el botón **Exportar a Excel** se coloca a la derecha.
- El tablón calcula el profesorado ausente de los próximos días con una sola consulta.
- Las dependencias de PHP se han actualizado para corregir los avisos de seguridad de `composer audit` (incluye una vulnerabilidad de gravedad alta). Se añaden dos dependencias nuevas: `minishlink/web-push` y `nyholm/psr7`.
- Las migraciones 076 a 081 se aplican solas al arrancar la nueva versión.

### Fixed

- En **Docker Compose**, `MAILER_DSN` y `MAILER_FROM` no llegaban al contenedor, así que el correo no se podía configurar desde `.env.local`. Ahora llegan: quien ya tuviera un `MAILER_DSN` definido empezará a enviar correo real al actualizar. Las variables `VAPID_*` también se pasan.
- La aplicación cargaba un componente de compatibilidad (`es-module-shims`) desde un servidor de terceros; ahora se sirve desde la propia aplicación.

## [1.29.0] - 2026-11-11

### Added

- **Filtro por tipo de contenido en el calendario mensual**: unos botones sobre la cuadrícula permiten mostrar u ocultar las sanciones, las ausencias y las actividades. La elección se mantiene al cambiar de mes. El último tipo visible queda deshabilitado para que el filtro no pueda dejar el calendario vacío; con un solo tipo de contenido, su único botón aparece deshabilitado. Solo afecta a la cuadrícula: la vista de día y el tablón siguen mostrándolo todo.
- **Selección rápida del alumnado en el formulario de nuevo parte**, pensada para elegir con pocos toques desde el móvil: bajo el buscador aparecen los botones de los grupos que la persona imparte o tutoriza (y **Otros** despliega el resto; sin grupos propios se ven todos). Al pulsar un grupo se listan sus estudiantes para marcar uno o varios, con **Marcar todos** y **Quitar todos**. Al escribir en el buscador el bloque se oculta y los estudiantes elegidos siguen como etiquetas; al vaciarlo, vuelve.
- Ajuste **Selección rápida de alumnado implicado en un parte** (categoría Visualización), con ámbito global, de centro y de docente y activado por defecto, para desactivar la selección rápida. Requiere ejecutar las migraciones.

## [1.28.1] - 2026-11-11

### Added

- Cada **secuencia** del generador de calendarios tiene la opción **Excluir de las fechas de la secuencia los días de los periodos definidos en este calendario**: la secuencia salta esos días, igual que los fines de semana y los días no lectivos, y sus fechas se recalculan solas. Las fechas en directo del formulario también tienen en cuenta los periodos aunque aún no se hayan guardado.

### Fixed

- En el formulario de las secuencias, la etiqueta de las horas de cada día de la semana aparecía sin traducir.

## [1.28.0] - 2026-11-11

### Added

- **Secuencias en el generador de calendarios**, para temporalizar: una secuencia tiene un nombre, una fecha de inicio, dos colores, las horas de cada día de la semana y una lista de elementos (por ejemplo, unidades didácticas), cada uno con sus horas, que se reparten uno detrás de otro saltando fines de semana y días no lectivos. En el calendario, cada elemento se pinta alternando los dos colores y lleva en el margen su «Inicio» y su «Fin». Si un elemento acaba a mitad de día, el siguiente empieza ese mismo día; el día se pinta del color del elemento con más horas.
- **Cada secuencia tiene su propio cuadro de resumen** sobre el calendario, con una línea por elemento («UD2 — 11/11/2026 - 18/11/2026 · 10 horas») y el total de horas. Se puede ocultar el resumen de una secuencia, y también mostrar u ocultar las horas de cada día.
- Para rellenar una secuencia con comodidad: añadir, subir, bajar y quitar elementos; **pegar elementos** (una línea por elemento, «UD1; 55», o dos columnas de una hoja de cálculo); y **las fechas de cada elemento en directo** mientras se escribe, con el total de horas y el día en que termina.
- Las secuencias se duplican, exportan e importan junto con el calendario.

## [1.27.0] - 2026-11-11

### Added

- En el **generador de calendarios**, cada periodo con el resumen de jornadas activado tiene una nueva casilla **Resumen compacto**: ese periodo ocupa una sola línea del resumen, con su rango de fechas y el total de horas (por ejemplo, «UD2 — 11/11/2026 - 18/11/2026 · 10 horas»), sin el desglose de jornadas. Se conserva al exportar e importar calendarios.

### Changed

- El resumen de jornadas del PDF de un calendario muestra los periodos **ordenados por su fecha de comienzo**, sea cual sea el orden en que se dieron de alta.

### Fixed

- El resumen de jornadas del PDF concuerda ahora en singular y plural («1 hora», «1 jornada de 4 horas»).
- En el formulario de un calendario, la casilla **Quitar** de cada periodo tiene el mismo tamaño de letra que el resto de casillas.

## [1.26.1] - 2026-11-11

### Fixed

- En el formulario de edición de un **calendario** de Utilidades, los botones de **Exportar**, **Duplicar** y **Eliminar calendario**, que quedaban desalineados, ahora tienen el mismo aspecto y están alineados.

## [1.26.0] - 2026-11-11

### Added

- **Nueva sección «Utilidades»** en el menú, con herramientas personales para todo el profesorado del centro (el personal no docente no la ve):
  - **Generador de calendarios**: crea calendarios en PDF con periodos de colores, fechas destacadas, resumen de jornadas y horas por día. Se pueden guardar, duplicar, exportar a un fichero e importar de nuevo. Admite orientación vertical u horizontal, tamaño de letra y ocultar cabecera y pie.
  - **Calculadora de fechas**: calcula las jornadas y horas lectivas entre dos fechas, o la fecha en que se completa un número de horas, teniendo en cuenta los días no lectivos del curso. El resultado se puede exportar a Excel.
- La sección se puede **activar o desactivar** por centro, o para toda la plataforma, como el resto de secciones. Al desactivarla, los calendarios guardados se conservan.
- Dos nuevos ajustes de **plantillas de fondo para los PDF** de los calendarios (vertical y horizontal), junto a las demás plantillas de informes.
- El manual tiene un capítulo nuevo de **Utilidades**, la presentación un bloque nuevo y hay una ficha de referencia sobre cómo crear un calendario.

### Fixed

- Al indicar un curso académico con un identificador no válido en una dirección, la aplicación ya no falla con un error interno.

## [1.25.2] - 2026-11-10

### Fixed

- El **instalador para Ubuntu Server** ya no falla al configurar Cloudflare Tunnel en las versiones de Ubuntu para las que Cloudflare no publica un repositorio propio: ahora usa el repositorio genérico de `cloudflared`, válido para todas.

## [1.25.1] - 2026-11-07

### Changed

- La gestión de usuarios de Administración pasa de la dirección `/admin/docentes` a `/admin/usuarios`. Las direcciones antiguas (marcadores, enlaces guardados) siguen funcionando: redirigen a las nuevas.

### Fixed

- El listado de **personal no docente** de Administración usa los mismos botones con icono que el de docentes y permite **acceder como** esa persona, para ver la aplicación tal y como la ve ella.

## [1.25.0] - 2026-11-06

### Added

- **La administración de la plataforma gestiona el personal no docente**, en **Administración › Usuarios**. La lista de usuarios separa los **docentes** del **personal no docente**, que tiene su propio bloque, con otro color, y muestra los **centros** a los que pertenece cada persona. Desde ahí se puede crear una cuenta (con contraseña inicial o con enlace de invitación, y marcando a qué centros pertenece, que pueden quedar vacíos), editarla (datos, estado, contraseña y centros), reenviar la invitación y eliminarla. Si a una persona se le quita un centro, deja de ser responsable de sus tipos de incidencia; sus incidencias se conservan. Una cuenta con incidencias u otros datos asociados no se puede eliminar: se desactiva.

### Changed

- La tarjeta y la pantalla **Docentes** de Administración pasan a llamarse **Usuarios**, y la tarjeta cuenta también el personal no docente. La ficha de un docente que en realidad es personal no docente lleva a la ficha de este.
- El correo de invitación nombra los centros de la persona.

## [1.24.0] - 2026-11-06

### Added

- **Informe de salidas del aula**, en **Informes › Salidas del aula**. Para un rango de fechas muestra el resumen (salidas, estudiantes y grupos distintos, tiempo medio fuera, la salida más larga y las salidas sin regreso registrado), el desglose por **tipo de salida** con los grupos y el alumnado que más lo usan, el reparto por grupo y tipo agrupado por curso, y el alumnado con más salidas, con su tiempo fuera y su motivo más frecuente.
- **Informe de incidencias**, en **Informes › Incidencias**, para ver cuáles son los problemas más frecuentes o los más difíciles de arreglar. Para un rango de fechas muestra el tiempo medio y la mediana de cierre, el tiempo hasta la primera gestión, cómo se han cerrado (solucionadas, no procede, duplicadas), el cumplimiento del plazo máximo y del recomendado, el desglose por tipo (agrupado por tipo raíz) y por prioridad, las dependencias con más incidencias, la evolución por mes y los tipos más frecuentes, más lentos en cerrarse y con más retrasos.
- Los dos informes se exportan a **PDF** (el de salidas, apaisado) y a **hoja de cálculo**, y su encabezado, margen y plantilla de fondo se personalizan como los demás informes, en los ajustes de informes. Cada informe solo aparece si su módulo está activado.

### Changed

- La presentación recoge los dos informes y se ajustan las diapositivas cuyo texto se salía por abajo.

## [1.23.0] - 2026-11-06

### Added

- **Incidencias asignadas a una persona.** Quien gestiona una incidencia puede asignarla a cualquier docente del curso o a una persona del personal no docente del centro. La persona asignada la ve, puede añadir observaciones y cambiar su prioridad y su estado, pero no el tipo, la dependencia ni la asignación, ni eliminarla. Recibe un aviso al asignársela (se puede desactivar en sus ajustes personales, junto a los demás avisos de incidencias), y en el listado hay un filtro **Las asignadas a mí**.
- **Informe PDF de una incidencia**, con todos sus datos, los adjuntos, las observaciones y el historial. Se genera desde la ficha con **Informe PDF** y se personaliza como los demás informes: encabezado a izquierda y derecha, margen, pie y plantilla de fondo, en los ajustes de informes.
- **Personal no docente.** Cuentas de quienes trabajan en el centro sin dar clase (conserjería, administración, mantenimiento…), en **Centro educativo › Personal no docente**. Pertenecen al centro sin depender del curso académico, no autentican en Séneca y no aparecen entre los docentes. Solo acceden al módulo de **Incidencias**: pueden registrarlas, ser responsables de tipos y recibir las que se les asignen; no ven ningún otro módulo. Se incorporan por identificador o correo electrónico; si la cuenta no existe, se registra con una contraseña inicial (que deberán cambiar en su primer acceso) o con un **enlace de invitación** por correo, válido 7 días. Si el módulo de Incidencias está desactivado en el centro, no pueden entrar en él: la pantalla de selección de centro lo muestra bloqueado y explica el motivo.
- **Tres fichas rápidas nuevas**: «Atender una incidencia», «Crear una actividad de centro» y «Dar de alta personal no docente».

### Changed

- **El manual está organizado por módulos**: Usar la aplicación, Convivencia (el trabajo del profesorado, la comisión y las sanciones, y la administración), Salidas, Ausencias y guardias, Reservas, Incidencias y Calendario, actividades y tablón. Cada módulo reúne su uso diario y su configuración, que antes estaba repartida en «Administrar el centro».
- **La presentación está organizada en seis bloques** (convivencia por perfiles, salidas, ausencias y guardias, reservas, incidencias y calendario), con una introducción de cada módulo y su configuración al final. Se corrigen las diapositivas cuyo texto se salía por abajo.

## [1.22.0] - 2026-11-06

### Added

- **Cada categoría de ubicaciones indica dónde se ofrece**, con dos opciones al crearla o editarla: **Solo en los partes** (aparece únicamente en «Dónde sucedió» de un parte) o **En todos los sitios** (también como dependencia de las incidencias y como sugerencia del lugar de las actividades). Las categorías solo para partes llevan la etiqueta «Solo partes» en el listado, y el ámbito va incluido al exportar e importar el catálogo. Una categoría nueva es para todos los sitios; la categoría **General** que trae cada centro, con las ubicaciones propias de un parte (*En clase*, *Recreo*…), viene **solo para partes**.
- **El lugar de realización de una actividad sugiere las ubicaciones del centro.** Es un desplegable con buscador que ofrece las ubicaciones disponibles para todos los sitios, pero el valor sigue siendo **texto libre**: se puede escribir cualquier lugar y se guarda tal cual, sin enlazarlo con el catálogo.

### Changed

- «Ubicaciones para los partes» pasa a llamarse **«Ubicaciones del centro»**, porque ya no sirven solo para los partes.
- Al actualizar, la categoría llamada exactamente **General** de cada centro pasa a ser solo para partes, así que sus ubicaciones (*En clase*, *Recreo*…) dejan de ofrecerse como dependencia de una incidencia nueva. Las incidencias que ya las tienen conservan su dependencia. Si un centro quiere seguir ofreciéndolas en las incidencias, basta con cambiar el ámbito de esa categoría a «En todos los sitios» en Centro educativo › Ubicaciones del centro. Una categoría que se renombrara no cambia.

## [1.21.2] - 2026-11-06

### Changed

- **Nuevo diseño de la ficha de la incidencia.** Arriba, en una sola fila, van los datos de la incidencia y, para quien la gestiona, el panel **Gestionar**; debajo, uno bajo otro y a todo el ancho: la descripción, los adjuntos, las observaciones y el historial.
- Los binarios descargables pasan a **FrankenPHP 1.13.5**, otra versión de seguridad que corrige diecisiete vulnerabilidades, entre ellas una de gravedad alta que permitía ejecutar como PHP un fichero subido bajo la raíz web, e incorpora Caddy 2.11.9. Mantiene el PHP 8.5.12. No hace falta ningún paso al actualizar.

### Fixed

- En una incidencia **sin prioridad** ya no se ofrece el estado «en proceso» (en el panel Gestionar ni al añadir una observación), que exige una prioridad; se habilita al elegir una en el panel. Antes se podía elegir y la aplicación lo rechazaba después.

## [1.21.1] - 2026-11-06

### Fixed

- En el listado de incidencias, al marcar varias, la **dirección** ve ahora un botón rojo **Eliminar** que las borra de una vez (con sus observaciones, adjuntos e historial) tras pedir confirmación. Hasta ahora solo se podían eliminar de una en una desde su ficha.

## [1.21.0] - 2026-11-06

### Added

- **Eliminar incidencias.** La dirección (administradores del centro y de la plataforma) tiene en la ficha de la incidencia el botón **Eliminar incidencia**, con confirmación: borra la incidencia con sus observaciones, adjuntos e historial. Las que estaban cerradas como duplicadas de ella se quedan cerradas, sin enlace a la original. Queda constancia en el registro de actividad.
- **Registrar una incidencia desde una reserva** también pueden hacerlo los **responsables de la categoría del recurso** y la **dirección**, no solo quien hizo la reserva. La incidencia queda asociada a la reserva y quien la registra figura como su autor.
- **Zona horaria configurable** con la variable de entorno `APP_TIMEZONE` (`Europe/Madrid` por defecto; para Canarias, `Atlantic/Canary`).

### Changed

- Al cerrar una incidencia por **duplicidad**, la original se elige en un **desplegable con buscador** (por número, tipo o texto) en vez de escribir su número.
- **La aplicación muestra y calcula con la hora local.** Hasta ahora trabajaba en UTC aunque el servidor tuviera bien su zona horaria, porque PHP ignora la del sistema operativo: las horas de registro, los avisos y los resúmenes salían una o dos horas adelantadas o atrasadas, y «hoy» y el tramo horario en curso se calculaban con la hora UTC. Las fechas con hora se siguen guardando en UTC, así que no hace falta ningún paso al actualizar. Hay dos efectos a tener en cuenta: los avisos y recordatorios diarios programados (resumen diario, prescripciones, recordatorio de tareas y de incidencias vencidas) se disparan a su hora en hora local en lugar de en UTC, y en los campos que escribe una persona (hora de un parte, de una comunicación o de una observación) los registros antiguos que se escribieron a mano pueden salir con una o dos horas de diferencia; las fechas no cambian.

## [1.20.0] - 2026-11-06

### Added

- **Módulo de incidencias** (sección **Incidencias**, desactivable en Ajustes › Secciones de la aplicación). Sirve para avisar de averías y desperfectos del centro y seguirlos hasta cerrarlos.
  - **Registrar:** cualquier docente elige un **tipo** de una lista jerárquica (que decide quién la atiende), una dependencia opcional del catálogo de Ubicaciones, una descripción con formato y adjuntos (las imágenes, en miniatura). Desde la ficha de una **reserva** se registra asociada a ella, sin pedir la dependencia.
  - **Atenderla:** los **responsables** de un tipo (los suyos y los de todos los tipos superiores; si no hay ninguno, la dirección) asignan una **prioridad** —con plazos recomendado y máximo en días lectivos— y la ponen **en proceso** o la cierran como **solucionada**, **no procede** o **duplicada** (enlazando la original). Una cerrada se puede reabrir. Todos los implicados añaden **observaciones** con fecha y hora, y cada cambio queda en el **historial** con su valor anterior y el nuevo.
  - **Listado:** paginado, con búsqueda, filtros que se recuerdan, orden, cifras según el rol, solo las abiertas por defecto y **cambio de estado en bloque**. La dirección tiene el botón **Tipos y prioridades**.
  - **Tipos y prioridades** configurables en cada centro (Centro educativo › Incidencias), con exportación e importación en JSON con vista previa, selección, ignorar o sustituir y responsables por su usuario IdEA. Cada centro empieza con las prioridades *Crítica*, *Alta*, *Media* y *Baja*.
  - **Avisos** por correo (o en el resumen diario) de la nueva incidencia, el cambio de estado, la prioridad, las observaciones y los cambios de datos, con un **recordatorio diario de las vencidas** en días lectivos. Cada uno es configurable a nivel global, de centro y de docente. También salen en la campana, el panel de inicio y el buscador global.

### Changed

- Las **incidencias de las reservas** pasan al módulo de incidencias y se retira la función anterior. Las existentes se migran solas a un tipo «Reservas de recursos › categoría» con los responsables de la categoría: las registradas y las recibidas quedan **abiertas** (el comentario de una recibida se conserva como observación) y las solucionadas, **solucionadas**. La reserva sigue mostrando la marca de incidencia, solo a quien puede verla, y el listado de reservas conserva su filtro de incidencias. No hace falta ningún paso manual.
- Los tres avisos «incidencia de reserva registrada, recibida y solucionada» desaparecen de los ajustes de avisos que se reciben, que pasan a ser 25 en cinco categorías; los valores que alguien hubiera fijado en ellos se pierden.

## [1.19.0] - 2026-11-06

### Added

- **Exportar e importar la oferta formativa en JSON** (Centro educativo › Oferta formativa). El fichero lleva los cursos y, en cada uno, sus grupos con el color, los tutores y las materias con su docente; no incluye alumnado. Al importar se abre una **vista previa** en la que se elige qué cursos y grupos importar, qué información (tutores, materias, color) y si lo que ya existe se **ignora** o se **sustituye**; cada curso y grupo indica si es nuevo o ya existe. Se importa siempre en el curso activo. Nunca se borran cursos ni grupos que no estén en el fichero, y al sustituir las materias se conservan las que tienen tareas de sanción.
- Los **docentes** de la exportación se identifican por su **usuario IdEA** (con su nombre solo como referencia), de modo que el fichero sirve entre cursos académicos y entre despliegues distintos. Al importar se buscan entre los docentes del curso de destino; los que no existen se omiten y se avisa de ello.

### Changed

- El catálogo de recursos compartidos exporta ahora a sus responsables de la misma forma (usuario y nombre). Los ficheros anteriores, con solo el usuario, se siguen importando.

## [1.18.1] - 2026-11-06

### Fixed

- En **Centro educativo › Estudiantes**, el grupo de cada estudiante se muestra ahora con el color del grupo (el personalizado en la oferta formativa o el calculado), como en el resto de la aplicación, en vez de con un verde fijo.

## [1.18.0] - 2026-11-06

### Added

- **Incidencias en las reservas.** El docente que hizo una reserva aprobada puede registrar una incidencia (un proyector que no enciende, portátiles que no arrancan…), también después de usar el recurso. Los responsables de la categoría y la dirección la marcan como **recibida** o **solucionada**, siempre con un comentario, y el docente recibe el estado y el comentario. La incidencia y su marca (un icono en el calendario y en el listado) solo las ven el docente de la reserva, los responsables de la categoría y la dirección. Aparecen en la campana y en el panel de inicio, y el listado tiene un filtro de incidencias. Los avisos por correo se agrupan en el resumen diario si así se prefiere.
- **Avisos por correo configurables a nivel global, de centro y de docente.** Cada uno de los 22 tipos de aviso tiene un interruptor «recibir este aviso», con el bloqueo desde los niveles superiores de siempre. Quien lo desactiva no recibe ni el correo ni la línea del resumen diario (la campana y el panel siguen mostrando lo pendiente). Se reparten en cuatro categorías de ajustes: partes, sanciones, tareas y notas, y reservas.
- **Barra de búsqueda y navegación en los ajustes**: buscador instantáneo (sin distinguir tildes, en el nombre, la descripción, la categoría y la clave), acceso directo a cada categoría con su recuento y resaltado de la que se lee, y «solo los modificados», con una etiqueta en los ajustes personalizados.
- **Sanciones con fechas: «No solicitar tareas a los docentes».** Un grupo de opciones (por defecto, solicitarlas) permite no pedir tareas al profesorado. Con «no solicitar» no se crean tareas, no se avisa a nadie y no se ofrece el enlace de tareas para el alumno ni el refresco de materias. Al editar, dejar de solicitar retira las tareas vacías y no se permite si algún docente ya ha cumplimentado alguna.
- Accesos rápidos **Reservar recurso** y **Ver el calendario de reservas** en la búsqueda global, con las reservas habilitadas.
- Ficha rápida **Reservar un recurso** y captura de las nuevas pantallas en el manual.

### Fixed

- En instalaciones con **SQLite**, los cinco ajustes del informe PDF de las actividades (1.16.0) se habían sembrado con un identificador que el ORM no localiza, de modo que se listaban pero no se podían guardar. Una migración los repara.

## [1.17.1] - 2026-11-05

### Changed

- En **Reservas**, los filtros del calendario (categoría, recurso, docente y grupo) son desplegables con buscador, y el de recursos se agrupa por categoría. Al elegir una categoría, el desplegable de recursos se limita a los de esa categoría, tanto en el calendario como en el listado.
- La leyenda de categorías del calendario de reservas filtra al pulsarla, y el «+» de cada día abre el formulario con el recurso filtrado ya elegido.
- Quien dirige el centro o lo administra ve el botón **Gestionar recursos compartidos** en la sección Reservas, que lleva al catálogo.
- Los desplegables con buscador de selección simple ya no crecen en altura al abrirse.

## [1.17.0] - 2026-11-05

### Added

- El **calendario de reservas** marca el **tramo en curso** en la vista semanal de la semana actual (la etiqueta de la hora y la columna de hoy se resaltan en ámbar, y el resaltado avanza solo con el reloj).
- El calendario de reservas **se mantiene al día por sí solo**: cada 30 segundos, y al volver a la pestaña, incorpora las reservas que otras personas hayan hecho, cambiado o dado de baja, sin recargar la página ni perder los filtros.

## [1.16.4] - 2026-11-01

### Changed

- El formulario de **reserva de recursos** ya no deja elegir una fecha no lectiva (fin de semana o festivo del curso): al seleccionarla, el campo vuelve al último valor válido y se muestra un aviso, igual que en las ausencias. La fecha final de la repetición semanal no se restringe.

## [1.16.3] - 2026-11-01

### Changed

- En el formulario de **reserva de recursos**, el recurso y el docente que reserva se eligen ahora con un buscador (Tom Select), que filtra al escribir sin distinguir tildes, igual que el de grupos.

### Fixed

- El chevron de los desplegables ya no queda pegado al margen derecho: los `<select>` normales dibujan uno propio con holgura y el triángulo de los desplegables con buscador también se separa del borde.
- En los desplegables con buscador de selección múltiple (por ejemplo, los grupos de una reserva), la casilla de cada opción tenía el texto pegado; ahora hay un pequeño espacio entre ambos.

## [1.16.2] - 2026-10-27

### Security

- Los binarios descargables pasan a **FrankenPHP 1.13.4**, una versión de seguridad que corrige siete vulnerabilidades, entre ellas una de gravedad alta que podía tumbar el proceso con una sola petición sin autenticar (solo afectaba al modo worker, que esta aplicación no usa), e incluye una biblioteca Brotli parcheada (CVE-2026-111497) y el compilador de Go actualizado en Windows y macOS. Mantiene el mismo PHP 8.5.12, y la compilación sigue publicando los cuatro binarios (Linux x86_64 y ARM64, Mac Apple Silicon y Windows). La imagen Docker se reconstruye sobre la última imagen base de FrankenPHP, así que no requiere cambios.

## [1.16.1] - 2026-10-27

### Fixed

- Al actualizar a la 1.16.0, el arranque del servicio podía fallar con «Allowed memory size of 134217728 bytes exhausted» al precalentar la caché, en instalaciones cuyo script de arranque (`gestconv-start.sh`, generado al instalar) no fija el límite de memoria de PHP. La consola de la aplicación garantiza ahora 512 MB, de modo que se corrige solo al actualizar, sin tocar el script.

## [1.16.0] - 2026-10-27

### Added

- **Reservas de recursos compartidos**: nueva sección «Reservas» (en «Día a día») para reservar dependencias, carros de portátiles y otros recursos por tramos horarios. Calendario semanal y mensual navegable con filtros por categoría, recurso, docente y grupo; reservas con grupos, descripción y **periodicidad semanal** (con previsualización de las fechas libres y ocupadas), edición y baja de «solo esta» o «toda la serie», y una pestaña con el listado paginado y filtrable de las reservas propias (la dirección y los responsables ven y gestionan también las ajenas). Un recurso solo admite una reserva por día y tramo.
- **Catálogo de recursos compartidos** (Centro educativo › Recursos compartidos): categorías con color, **responsables** (uno o varios docentes que gestionan las reservas de su categoría), restricción a responsables y dirección, **validación** obligatoria por un responsable (la reserva pendiente ocupa el tramo hasta aprobarla o rechazarla, con motivo), antelación máxima propia y estado activo o inactivo; y recursos con ubicación y descripción. Se puede **exportar e importar** en JSON como los demás catálogos.
- **Avisos de reservas**: las solicitudes por validar y las respuestas llegan por la campana, el panel de inicio («Reservas por validar») y el correo, que respeta el resumen diario.
- **Ajustes de Reservas**: un interruptor global y de centro para activar o desactivar la sección, y «Antelación máxima de las reservas», que una categoría puede sustituir por la suya.
- **Actividades en borrador**: una actividad puede guardarse como borrador y no se tiene en cuenta para mostrarla en ningún sitio (calendario, vista de día, guardias, tablón, panel de inicio) hasta que se publique; solo aparece, marcada, en el listado de quienes la gestionan.
- **Alumnado asociado a una actividad**: desde la ficha de la actividad, una pantalla propia permite elegir, entre el alumnado de sus grupos, quiénes participan, con buscador y «Seleccionar todos» general y por grupo.
- **Ficha e informe PDF de una actividad**: al pulsar el nombre de una actividad se abre su ficha, con todos sus datos y el alumnado por grupos. Desde ella, quien la registró, la coordinación de actividades, la dirección y los administradores generan un informe PDF; casillas por grupo (todas marcadas por defecto) permiten elegir de cuáles se listan los nombres, y el número de estudiantes de cada grupo sale siempre. Encabezado, pie, margen superior y plantilla de fondo se configuran en los ajustes del centro, con los marcadores `{event_name}` y `{event_date}`.

### Fixed

- Los tests de integración ya pueden crear el esquema en MariaDB/MySQL: la columna `key` de las definiciones de ajustes se entrecomilla por ser palabra reservada.

## [1.15.0] - 2026-10-26

### Changed

- **Actividades en su propia sección**: las actividades tienen ahora su entrada «Actividades» en el menú lateral, bajo «Calendario», en lugar de una pestaña dentro del calendario. Quien puede publicarlas las encuentra en la nueva dirección `/actividades`; con el interruptor de Actividades desactivado, la entrada no aparece.

### Fixed

- Las etiquetas de los grupos seleccionados en el formulario de una actividad se mostraban mal encuadradas; ahora se ven como las de los demás selectores múltiples.

## [1.14.0] - 2026-10-26

### Added

- **Ausencias con docente sustituto/a**: una ausencia puede marcarse como «existe docente sustituto/a». Entonces no aparece en el calendario, no pide actividades y no sale en el panel de inicio ni en el tablón; solo se ve en el listado de ausencias de quien tiene permiso para consultarlas. Tampoco figura de guardia en un tramo quien tiene ese día una ausencia con sustituto/a.
- **Sustituciones de profesorado**: al añadir un docente a mano o importar un fichero (en la vista previa) se puede indicar, con un buscador, a quién sustituye; el nuevo docente hereda sus perfiles, tutorías, materias y guardias. El listado de docentes del centro tiene además la acción «Sustituir», que copia toda esa información de otro docente del curso a uno ya incluido.

## [1.13.0] - 2026-10-26

### Added

- **Actividades de centro** (los antiguos «eventos»): cada actividad tiene ahora un **tipo** obligatorio de un catálogo editable por centro (*Complementaria*, *Extraescolar* y *Otros* por defecto, cada uno con su color), y datos opcionales: lugar, departamento organizador, coordinador/a y profesorado acompañante. El listado se puede filtrar por tipo y los distintivos de tipo se ven en el calendario, la vista de día, las guardias, el panel de inicio y el tablón. Las actividades que ya existían pasan a ser *Complementaria*.
- **Interruptor de Actividades**: un ajuste global y de centro («Actividades de centro», en Secciones de la aplicación) las activa o desactiva de golpe, con el catálogo de tipos, el perfil de coordinación y sus direcciones. Viene activado.
- **Perfil «Coordinación de actividades»** (Centro educativo › Perfiles): gestiona todas las actividades del centro como un administrador.
- **Aula en las ausencias**: las tareas que un docente deja al ausentarse admiten un aula opcional, que se muestra en el tablón.
- **Ajuste de antelación en el tablón** («Días de antelación de las actividades en el tablón», 15 por defecto).

### Changed

- **Modo tablón rediseñado en paneles**: la pantalla «Hoy» reparte al 50 % el alumnado sancionado y el profesorado ausente por tramos horarios (quien no dejó tareas aparece en todos los tramos) y lista debajo las actividades de hoy y de los próximos días. «Esta semana» y «Semana que viene» se sustituyen por **«Próximos días»**: las 5 jornadas lectivas siguientes al día actual. La duración de «Esta semana» se conserva como la de «Próximos días» y el ajuste de «Semana que viene» desaparece.
- **Quién gestiona las actividades**: con el ajuste «Todos», un docente solo lista, modifica y elimina las que ha publicado él (antes gestionaba todas las que veía), y siempre ve las suyas en su calendario aunque las restrinja a grupos en los que no imparte. Las anteriores a esta versión no tienen autor: solo las gestionan la dirección y la coordinación.
- **Direcciones**: `/eventos` pasa a `/actividades` (las antiguas redirigen) y el ajuste «Quién puede publicar eventos» pasa a llamarse «…actividades».
- **Color de grupo**: el color personalizado se activa con la casilla «Color personalizado», que muestra el selector partiendo del color calculado; desmarcarla vuelve al calculado (ya no hay botón de reinicio).

### Fixed

- Editar una actividad ya no pierde a la coordinación ni al profesorado acompañante que dejó de pertenecer al curso.
- El enlace «Editar» de la vista de día solo se ofrece a quien puede modificar esa actividad.

## [1.12.1] - 2026-10-26

### Changed

- **Compilación de los ejecutables**: se desactiva de momento la comprobación de las sumas SHA-256 de los binarios de FrankenPHP, porque upstream vuelve a subir los de una versión ya publicada y la build fallaba sin que hubiera un problema en el repositorio.

## [1.12.0] - 2026-10-26

### Added

- **Secciones desactivables**: Salidas, Ausencias, Notas y tareas de sanción pueden desactivarse para toda la plataforma o para un centro (ajustes globales y de centro, categoría «Secciones de la aplicación»; vienen activadas). Una sección desactivada desaparece del menú, de los accesos rápidos, de la ficha del alumno, del calendario y de las alertas, y sus direcciones —también los catálogos de motivos de salida y tipos de nota— dejan de funcionar. Con las tareas de sanción desactivadas, las sanciones nuevas no piden tareas, no hay recordatorios y el enlace público para el alumno deja de abrirse. Los datos ya registrados se conservan.
- **Quién puede publicar eventos**: un ajuste global y de centro (categoría «Eventos») para elegir entre «Equipo directivo» (por defecto, incluye a los administradores) y «Todos». Con «Todos», cualquier docente del centro puede crear, editar y eliminar los eventos que ve.
- **Color de grupo**: cada grupo puede tener un color personalizado en la oferta formativa. Si no lo tiene, usa uno calculado automáticamente, que se muestra junto a un botón para quitar el personalizado y volver a él. El color se aplica al calendario, el panel de inicio, las guardias, el modo tablón y los listados de partes, sanciones, notas y salidas.
- **Eventos dentro de su tramo horario**: los eventos que coinciden con un tramo se muestran en el propio tramo, en la vista de día, en las guardias y en la pantalla «Hoy» del tablón.

### Changed

- **Eventos y grupos**: un evento puede asociarse a grupos aunque lo vea todo el centro. Sin grupos es general automáticamente y el formulario no muestra nada que elegir; al seleccionar al menos un grupo aparecen «General» (lo ve todo el profesorado) y «Restringido a grupos» (solo quien se relaciona con ellos). Las ayudas explican la nueva semántica.

## [1.11.0] - 2026-10-24

### Added

- **Modo mantenimiento**: un ajuste global (Ajustes globales → Mantenimiento) que cierra la aplicación a todo el mundo salvo a los administradores globales, para actualizar, restaurar una copia o intervenir sin que nadie encuentre datos a medias. El resto del profesorado, con o sin sesión iniciada, recibe una página 503 animada con el estilo de las páginas de error; la pantalla de acceso lo avisa, y los administradores (también con «Acceder como») ven una franja que les recuerda que está activado. Se bloquea todo menos el acceso, la salida y los estáticos, incluidos las actualizaciones en vivo, el enlace público de tareas y la recuperación de contraseña. Los avisos por correo y las tareas automáticas siguen funcionando. Documentado en el manual, con capturas.

### Fixed

- **Instalaciones con SQLite** (el binario nativo y la demostración): guardar cualquier ajuste fallaba con un error de clave foránea, porque el catálogo de ajustes se sembró con ids que Doctrine no reconoce. Además, en las bases que ya tenían centros cuando se ejecutaron las migraciones antiguas, los métodos de comunicación, las ubicaciones, los tipos de nota y las asignaciones de docentes a grupos quedaban sin poder localizarse por su id. Una migración nueva repara todos esos ids y las referencias a ellos; en una base sin el problema no hace nada.
- **Actualizar con SQLite desde antes de la 1.9.0** con algún centro creado: la migración de Salidas fallaba con «FOREIGN KEY constraint failed» y la actualización no se completaba. Corregida.
- El formulario de nueva nota del día compara correctamente el tipo seleccionado al volver a mostrarse con datos, y se eliminan los avisos de obsolescencia de Twig.

### Changed

- Los binarios descargables pasan a **FrankenPHP 1.13.3** (PHP 8.5.12, con PHP2Shell corregido), que corrige el fallo `status=4/ILL` de los binarios de Linux de la 1.13.2 en CPUs sin SHA-NI. La compilación verifica ahora el SHA-256 de cada binario de FrankenPHP que empaqueta.
- Ya no se publica el binario para Mac con procesador Intel: FrankenPHP dejó de ofrecerlo en la 1.13.2. La última versión con descarga para Intel es la 1.10.5; quien lo use puede recurrir a Docker, y el manual lo explica.

## [1.10.5] - 2026-10-23

### Fixed

- Los binarios descargables vuelven a FrankenPHP 1.13.1. Los binarios de Linux de la 1.13.2 (la que llevaban la 1.10.3 y la 1.10.4) se compilaron para la CPU del servidor de CI y hacían que el servicio muriera con `status=4/ILL` en cuanto recibía una petición, en CPUs sin instrucciones SHA-NI (habitual en máquinas virtuales). La 1.13.1 lleva el mismo PHP 8.5.12, así que sigue corrigiendo **PHP2Shell**.

### Changed

- Se vuelve a publicar el binario para Mac con procesador Intel, que la 1.13.1 sí ofrece.

## [1.10.4] - 2026-10-23

### Fixed

- El binario nativo para macOS y Linux vuelve a arrancar: el precalentamiento de la caché con `php-cli` se quedaba sin memoria (128 MB por defecto de PHP) y `start.sh` abortaba. Los scripts de arranque fijan ahora el límite en 256 MB, igual que el servidor. Afectaba también a 1.10.2 y 1.10.3.
- En el formulario de nueva nota del día, el tipo seleccionado se compara ahora correctamente al volver a mostrar el formulario con datos (la expresión carecía de paréntesis).
- Se eliminan los avisos de obsolescencia de Twig: las macros del menú lateral pasan a la raíz de la plantilla.

## [1.10.3] - 2026-10-22

### Security

- Los binarios descargables pasan a FrankenPHP 1.13.2, que lleva PHP 8.5.12, y la imagen Docker se reconstruye siempre sobre la última imagen base de PHP 8.4 (8.4.27 o posterior). Con ello se corrige **PHP2Shell** (CVE-2026-109618 y CVE-2026-109619), dos fallos críticos que permiten ejecutar código en el servidor sin autenticarse. Las versiones anteriores, también las descargables, son vulnerables: actualiza cuanto antes. Cambiar el `php.ini` no lo evita.
- FrankenPHP 1.13.2 corrige además otras vulnerabilidades propias del servidor.

### Changed

- Ya no se publica el binario para Mac con procesador Intel: FrankenPHP dejó de ofrecerlo. Quien lo use puede recurrir a Docker; el manual lo explica.
- Las pruebas automáticas se ejecutan con PHP 8.4 y 8.5, porque los binarios llevan ahora PHP 8.5.

## [1.10.2] - 2026-10-15

### Fixed

- La pantalla de login muestra la versión de la aplicación junto al nombre cuando el viewport es pequeño (en pantallas grandes ya aparecía en el panel lateral).
- En el manual en PDF, los enlaces a títulos numerados, a anclas explícitas y a capítulos cuyo nombre de fichero no coincide con su título ya apuntan a su destino. El filtro de enlaces construye ahora una tabla con los identificadores reales de los encabezados, y los identificadores dejan de contener bytes inválidos.

## [1.10.1] - 2026-10-14

### Fixed

- La administración (global o del centro) puede eliminar una salida del aula desde la pestaña Historial de Salidas, con confirmación previa. Se borra definitivamente de la base de datos, solo en el curso activo, y queda constancia en el registro de actividad.

## [1.10.0] - 2026-10-14

### Changed

- El menú lateral agrupa ahora las secciones por lo que se hace con ellas, con un título para cada grupo: **Día a día** (Salidas, Guardias, Ausencias y Calendario), **Convivencia** (Partes, Notas, Sanciones, Tareas de sanción, Notificaciones y Mi tutoría) y **Gestión** (Informes y Centro educativo, solo para el equipo directivo y la administración). Un grupo sin ninguna entrada visible para el perfil no aparece.
- Los accesos rápidos del inicio siguen los mismos bloques y el mismo orden que el menú. En el móvil son baldosas compactas de dos en dos, para llegar a cada acción con un toque; en pantallas mayores son tarjetas del mismo ancho que se reparten en tantas columnas como caben, sin desbordes ni líneas saturadas.
- La paleta de comandos (`Ctrl+K`) incluye «Ver quién está fuera» y «Nueva nota».
- Se regeneran todas las capturas del manual y de las fichas con el nuevo menú, se añaden las de la sección Salidas y se actualizan el manual y la presentación.

## [1.9.0] - 2026-10-14

### Added

- Nueva sección **Salidas** para controlar qué estudiantes están fuera del aula con permiso de un docente, pensada para usarse desde el móvil. Se autoriza una salida en tres pasos (grupo, con los del docente primero; estudiante, con buscador; y motivo, en una cuadrícula de botones con observaciones opcionales), con un botón fijo «Autorizar salida» también en el inicio y en la paleta de comandos.
- La pantalla de salidas muestra en tiempo real quién está fuera, con estudiante, grupo, docente, motivo, hora de salida y «Hace X minutos»; a partir de los 10 minutos el tiempo pasa a ámbar, naranja (20) y rojo (30). Las salidas propias van aparte con el botón «Ha regresado»; en las de otros solo lo ven el tutor/a del grupo, la dirección y la administración.
- Historial de salidas por estudiante en su ficha y, para el equipo directivo y la administración, una pestaña con todas las del curso, filtrable por estudiante, docente, grupo, motivo, estado y fechas, ordenable y con el tiempo fuera en minutos.
- Catálogo de **motivos de salida** en «Centro educativo» (ordenable, activable, exportable e importable), con los motivos por defecto: Servicio, Fuente, Conserjería, Departamentos, Carro portátiles, Secretaría, Jefat. de Estudios, Dirección y Otros. Los centros existentes los reciben al actualizar.
- **Pase prioritario** por estudiante y curso, que concede la administración desde la ficha con una justificación: el estudiante aparece con el distintivo PASE en los listados de salidas y la justificación se muestra al autorizar su salida.
- Fichas rápidas «Autorizar una salida del aula» y «Quién está fuera y registrar el regreso» para el profesorado.

### Changed

- Al eliminar una materia de un docente que tiene tareas de sanción asociadas, la aplicación ya no lo bloquea: avisa de cuántas tareas se perderían y, si se confirma, borra la materia junto con sus tareas y adjuntos (desde el formulario del grupo y desde las materias del docente).

### Fixed

- Los accesos rápidos del inicio generan las clases de columnas necesarias cuando hay cinco o más.

Incluye la migración `Version20260101000048` (tablas `exit_reason`, `student_exit` y `student_priority_pass`, y siembra de los motivos por defecto en los centros existentes).

## [1.8.1] - 2026-10-14

### Changed

- Al registrar una sanción, el listado de estudiantes se ordena poniendo primero a quienes tienen más partes graves y, en caso de empate, a quienes tienen más partes sancionables.

## [1.8.0] - 2026-10-13

### Changed

- La campana de notificaciones agrupa ahora los avisos en secciones por prioridad: primero los partes y sanciones **próximos a prescribir** (con los días que les quedan; el contador se pone en rojo si hay alguno), después partes pendientes, sanciones pendientes y tareas de sanción. Cada sección muestra sus 4 primeros elementos y un «y N más», para que una sección con muchos avisos no tape a las demás.
- Las notas que alcanzan el umbral para generar un parte solo aparecen en la campana de la administración del centro; los tutores las siguen viendo en el panel de inicio y en su pantalla de notas.
- En la pantalla de gestión de docentes del centro, el formulario «Añadir docente al curso académico» pasa a estar después del listado.

## [1.7.2] - 2026-10-13

### Fixed

- En la ficha de la sanción, el botón de copiar el enlace de tareas y el enlace «Abrir la página del alumno» ya muestran su icono.

## [1.7.1] - 2026-10-13

### Changed

- Quien puede gestionar el enlace de tareas de una sanción (tutor/a del grupo, comisión de convivencia y administradores) puede seguir abriéndolo con su sesión iniciada cuando la sanción ha terminado; el alumno sigue sin acceso pasado el último día. La ficha de la sanción muestra el enlace también cuando ha caducado y el botón de copiar queda junto al propio enlace.

## [1.7.0] - 2026-10-13

### Added

- **Enlace público a las tareas de una sanción.** El tutor/a del grupo, la comisión de convivencia y los administradores pueden generarlo, regenerarlo o eliminarlo desde el detalle de la sanción. El alumno accede sin iniciar sesión mediante una dirección corta (`/t/XXXXX-XXXXX`, un código Base32 de 10 caracteres) o escribiendo el código en `/t`, y ve su nombre, grupo, fechas de la sanción y las tareas de cada materia (texto y adjuntos), con descarga de todo en un ZIP. El acceso se cierra al terminar la sanción y los códigos erróneos se limitan por IP.
- El PDF de la sanción incluye la dirección y el código del enlace cuando la sanción tiene tareas y el enlace ya existe.
- Nueva ficha rápida para el alumnado y las familias sobre cómo consultar las tareas, y apartados nuevos en el manual y la presentación.

**Al actualizar:** hay que ejecutar las migraciones (`make migrate`); añaden una columna a las sanciones.

## [1.6.1] - 2026-10-12

### Changed

- Menos consultas a la base de datos en el menú, las fichas de sanción y de estudiante, los catálogos de conductas, medidas y ubicaciones, la parrilla de tramos horarios y el calendario: el número de consultas ya no crece con la cantidad de datos mostrados. Los papeles del docente en el curso (tutor, docente, guardia) que usa el menú se resuelven ahora con una sola consulta.

### Fixed

- En los ajustes con una plantilla PDF, el botón «Subir» solo aparece cuando se ha seleccionado un fichero.

## [1.6.0] - 2026-10-09

### Added

- Resumen diario de los avisos por correo: en lugar de un correo por cada aviso, el profesorado recibe un único correo al día por centro, con las novedades agrupadas por secciones (próximos a prescribir, partes, sanciones, tareas de sanción y notas) y un enlace a cada una. Se controla con los nuevos ajustes «Forma de recibir los avisos por correo» (resumen diario o inmediata) y «Hora del resumen diario» (7 por defecto), que siguen el esquema global › centro › docente con sus bloqueos.

### Changed

- **El resumen diario es ahora la forma por defecto**: tras actualizar, quien no tenga fijado un valor propio dejará de recibir un correo por aviso y recibirá uno al día. Quien prefiera los correos inmediatos puede elegirlo en sus ajustes (o el administrador fijarlo para todo el centro).
- Los avisos de prescripción próxima de partes y de sanciones y el recordatorio de tareas de sanción pendientes se envían siempre dentro del resumen, también a quien reciba el resto de forma inmediata: un correo diario en lugar de tres.
- En el resumen no se incluyen los PDF adjuntos, solo los enlaces. Los correos de verificación de correo y de recuperación de contraseña siguen enviándose al momento.

## [1.5.0] - 2026-10-09

### Added

- Un administrador puede marcar una sanción como prescrita (o quitar la prescripción) a mano desde su pantalla de edición, en el nuevo apartado «Prescripción», igual que con los partes. Al marcarla se envía el aviso «Sanción prescrita» (si está activado), nombrando a quien la marcó, y queda constancia en el registro de actividad. Está disponible aunque el centro no haya activado la prescripción automática de sanciones, y una sanción prescrita puede volver a notificarse quitando la fecha.

## [1.4.12] - 2026-10-09

### Added

- Las sanciones sin notificar a la familia pueden prescribir. Se controla con el nuevo ajuste «Días para la prescripción automática de sanciones» (global o por centro), que vale 0 por defecto: con ese valor las sanciones no prescriben y todo funciona como hasta ahora. Al activarlo, una tarea diaria marca como prescritas las sanciones fuera de plazo, otro aviso diario («Aviso de prescripción próxima de sanciones», con valor personal por docente) avisa de las que están a punto de prescribir y el nuevo aviso por correo «Sanción prescrita» informa de las prescritas. Las sanciones prescritas salen de las notificaciones pendientes y se muestran atenuadas con la etiqueta «Prescrita».
- Con la prescripción de sanciones activada hay además estadísticas: la columna «Sanciones prescritas» en Mi tutoría, la tarjeta «Sanciones próximas a prescribir» en el inicio y el recuento de sanciones prescritas en las estadísticas por grupo (pantalla, PDF y Excel). La sección roja de Notificaciones muestra también las sanciones próximas a prescribir.

### Changed

- Los ajustes de prescripción de partes se llaman ahora «Días para la prescripción automática de partes» y «Aviso de prescripción próxima de partes», para distinguirlos de los de sanciones.

### Fixed

- Al sancionar a un estudiante cuyos partes tenían observaciones que el usuario podía borrar, el formulario no mostraba el rango de fechas de las medidas que lo requieren ni permitía guardar la sanción. La lista de observaciones se muestra ahora en solo lectura dentro de los formularios de sanción (alta y edición) y de notificación en bloque de partes.

## [1.4.11] - 2026-10-09

### Added

- La pestaña «Notificaciones pendientes» muestra, arriba del todo y sobre fondo rojo, la sección «Partes próximos a prescribir», con los días que quedan a cada parte y los botones «Ver» y «Notificar». Solo aparece si hay partes en esa situación (los mismos que cuenta el inicio y avisa el correo de prescripción próxima).

## [1.4.10] - 2026-10-09

### Fixed

- Los partes prescritos ya no aparecen en las notificaciones pendientes (cola, campana y pantallas de notificación en bloque), ni en el listado de estudiantes con notificaciones pendientes, ni cuentan como «Sin notificar» en Mi tutoría.
- En el listado de estudiantes con notificaciones pendientes, los botones «Notificar partes» y «Notificar sanciones» caben ahora en una sola línea: se estrechan las columnas de recuento y se da más sitio a las acciones.

## [1.4.9] - 2026-10-09

### Fixed

- En ventanas estrechas, las medidas de una sanción con nombre largo ya no se ven como un círculo: se muestran como etiquetas rectangulares de esquinas suaves en el listado de sanciones, la ficha, el panel de inicio y la pantalla de notificar sanciones.
- Las etiquetas de estado del listado de sanciones («Pendiente de notificar», «En Séneca», «No efectiva», «Reclamada») tampoco se ven ovaladas cuando se parten en dos líneas.

## [1.4.8] - 2026-10-09

### Fixed

- El listado de partes muestra ya la columna de acciones en pantallas de 1280 px, sin necesidad de desplazarse hacia los lados.
- El registro de avisos por correo muestra la columna de resultado sin desplazamiento horizontal; el asunto se acorta y el evento puede ocupar dos líneas.
- Los campos numéricos de los ajustes ya no cortan el rango permitido.
- En el móvil, las pantallas de docentes del centro, conductas, ubicaciones, medidas disciplinarias, métodos de comunicación, tipos de nota, días no lectivos y tramos horarios ya no desbordan la página: los botones de la cabecera pasan a otra línea.

## [1.4.7] - 2026-10-09

### Added

- Al abandonar un formulario con cambios sin guardar (partes, sanciones, ausencias, notas, eventos, alumnado…) el navegador pide confirmación.
- Enlace «Saltar al contenido principal» para quien navega con teclado o lector de pantalla.

### Changed

- Las pantallas de edición de los catálogos (métodos de comunicación, conductas, ubicaciones, tipos de nota) tienen ahora un título de pestaña propio, distinto del de su listado.

### Fixed

- El panel de un docente, el listado de sanciones, el de partes, el de notificaciones y el de alumnado cargan mucho más rápido: se han eliminado cientos de consultas repetidas a la base de datos.
- Mejoras de accesibilidad: las etiquetas de los filtros y los ajustes quedan asociadas a sus campos, las cabeceras de las tablas se anuncian como columnas, el buscador rápido y las pantallas de acceso tienen su zona principal y su nombre accesible, y el campo «ir a página» ya no duplica identificadores.
- Los textos del registro de actividad y de la portada de Administración pasan por las traducciones.

## [1.4.6] - 2026-10-08

### Added

- Dos ajustes nuevos en «Subida de ficheros»: tamaño máximo por fichero (10 MB por defecto) y tamaño máximo total por envío (50 MB), para controlar las subidas de varios ficheros a la vez.

### Fixed

- Subir ficheros grandes (por ejemplo, adjuntos de tareas de sanción) ya no deja la pantalla en blanco: la aplicación avisa antes de enviar si se superan los límites y, si aun así llegan al servidor, vuelve al formulario indicando el fichero afectado y el máximo permitido. En el binario nativo, el servidor admite ahora hasta 16 MB por fichero y 64 MB por envío. Al actualizar, sustituye también el `Caddyfile` (o `php.ini`) de la instalación.

## [1.4.5] - 2026-10-04

### Fixed

- El registro de avisos por correo muestra ahora el nombre de los eventos de tarea de sanción asignada, recordatorio de tarea de sanción pendiente y nota que implica registro de parte, que aparecían como una clave sin traducir.

## [1.4.4] - 2026-10-04

### Added

- Los listados «Docentes del centro» y «Administración > Docentes» indican, bajo el correo, si el docente tiene un cambio de correo pendiente de verificar, y su buscador encuentra también por correo electrónico.

### Changed

- En «Docentes del centro» el correo (y el resto de columnas) se ve también en pantallas estrechas: la tabla se adapta a tarjetas, como la de Administración.

### Fixed

- El registro de actividad ya no muestra textos sin traducir: faltaban las etiquetas de varios tipos de acción (inicio y cierre de sesión, notas, ubicaciones, días no lectivos, eventos…), los nombres de los campos modificados y valores como el resultado de una comunicación (`notified`), el origen de una importación o las fechas en formato técnico. El filtro de tipo de acción muestra además la etiqueta junto al código.

## [1.4.3] - 2026-10-04

### Changed

- El manual, las fichas rápidas y la presentación tienen todas las capturas de pantalla actualizadas (menú lateral con la sección activa destacada, listado de notificaciones con sanciones, registro de actividad legible…) y nuevas pantallas: la vista previa de la importación de docentes, la notificación de partes y sanciones en bloque y el detalle de una sanción con sus tareas. El manual describe además la columna «Datos» del registro de actividad.

## [1.4.2] - 2026-10-04

### Added

- La importación de docentes desde Séneca muestra ahora una **vista previa** antes de importar: se elige qué docentes se crean o añaden al curso (todos marcados por defecto, con «Seleccionar todo» y «Seleccionar nada») y se ve qué ocurrirá con cada uno.
- Si el fichero incluye la columna «Cuenta Google/Microsoft», se puede importar como correo electrónico del docente. Solo se rellena el de quien no tiene ninguno: nunca se sobrescribe un correo existente ni se asigna uno que ya use otro docente.
- Opción de retirar del curso a los docentes que no figuran en el listado de Séneca y no tienen ninguna vinculación este curso (no tutorizan ni imparten en ningún grupo, no tienen guardias ni ausencias previstas, no han registrado partes, sanciones ni notas y no tienen un rol en el centro). Siguen existiendo en el sistema y en otros cursos.

## [1.4.1] - 2026-10-03

### Changed

- Los informes en PDF (partes, sanciones, estadísticas por grupo y profesorado de guardia) usan ahora el tipo de letra Source Sans Pro en lugar de DejaVu Sans, con el mismo tamaño de texto que antes.
- En el menú lateral, la sección en la que estás se destaca ahora con una franja de color a la izquierda, además del fondo.
- La sección "Tramos horarios" pasa a llamarse "Tramos horarios y guardias".

## [1.4.0] - 2026-09-24

### Changed

- El registro de actividad (administración) muestra ahora el detalle de cada entrada como una lista legible de campo y valor, con las claves traducidas y los valores formateados (booleanos, listas, ausencia de dato), en vez del JSON crudo truncado de antes.

## [1.3.3] - 2026-09-24

### Added

- El listado "Estudiantes con partes pendientes de notificar" de la sección Notificaciones pasa a llamarse "Estudiantes con notificaciones pendientes" e incluye una columna de sanciones pendientes junto a la de partes, mostrando también a los estudiantes que solo tienen sanciones sin notificar. Cada fila ofrece un botón "Notificar sanciones" (además del ya existente "Notificar partes") para notificar en bloque todas las sanciones pendientes de ese estudiante.

## [1.3.2] - 2026-09-24

### Fixed

- En la ficha de sanción, los badges de estado de las tareas ("Pendiente", "Cumplida", "No aplica") ya quedan alineados verticalmente entre sí, en vez de desplazarse a izquierda o derecha según si esa fila tenía o no el botón de editar.

## [1.3.1] - 2026-09-24

### Fixed

- En la pantalla de creación/edición de sanciones, el listado de partes seleccionables ya muestra la insignia roja de "Grave" junto al número de parte cuando tienen alguna conducta grave asociada, en vez de estar oculta dentro del desplegable de detalles.

## [1.3.0] - 2026-09-22

### Added

- El PDF de **profesorado de guardia** (en "Centro educativo › Tramos horarios") muestra ahora una pantalla previa de opciones antes de generarse: permite elegir qué tramos horarios incluir (todos seleccionados por defecto) y el tamaño del texto de los nombres del profesorado (80%, 90%, 100%, 110% o 120%, siendo 100% el valor por defecto).

### Changed

- En el PDF de profesorado de guardia, la tabla incorpora líneas verticales entre columnas para separar mejor los días de la semana, y los nombres del profesorado pasan a mostrarse como «Nombre Apellidos» en vez de «Apellidos, Nombre».

## [1.2.2] - 2026-09-21

### Fixed

- En **Oferta formativa**, los mensajes de confirmación (guardado, eliminado…) ya no se quedaban ocultos hasta cambiar de sección: aparecían todos de golpe al abrir otra pantalla en vez de mostrarse al momento. Ahora se muestran de inmediato, igual que en el resto de la aplicación.

## [1.2.1] - 2026-09-21

### Fixed

- En la ficha del alumno, las notas diarias de un tipo de nota ya desactivado en la configuración del centro dejan de mostrarse en el historial y en los contadores por tipo.

## [1.2.0] - 2026-09-20

### Added

- Las búsquedas y filtros por texto (partes, sanciones, estudiantes, docentes, centros, notas diarias, eventos de centro, ubicaciones, comunicaciones y registro de avisos por correo) ya no distinguen tildes en PostgreSQL: buscar «Jose» encuentra también a «José». No requiere ninguna acción manual — se activa solo al actualizar, y si por algún motivo no puede activarse (permisos insuficientes en el servidor de base de datos), la aplicación sigue funcionando con normalidad, simplemente sin esta mejora. No aplica a instalaciones que usen SQLite.

## [1.1.0] - 2026-09-13

### Added

- Nuevo ajuste **Prefijo del asunto de los correos** (categoría «Avisos por correo», global y de centro, vacío por defecto): el texto configurado se antepone, seguido de un espacio, al asunto de todos los avisos por correo sobre partes, sanciones, tareas de sanción y notas diarias. Un centro con valor propio anula el prefijo global para sus correos; si ninguno de los dos está definido, el asunto no cambia. No afecta a los correos de restablecimiento de contraseña ni de verificación de email.

## [1.0.4] - 2026-09-12

### Fixed

- El desplegable de docente con búsqueda, recién añadido en Oferta formativa, no filtraba correctamente: al hacer clic se precargaba una lista de docentes sin filtrar que nunca desaparecía, y cada búsqueda solo añadía resultados encima en vez de sustituirla. Se corrige en ese desplegable y en los otros 9 sitios de la aplicación que usan el mismo componente de búsqueda de docente (ausencias, notas diarias, partes, perfiles de centro, administradores de centro, listado de ausencias y registro de actividad).

## [1.0.3] - 2026-09-11

### Fixed

- Al añadir un docente a un grupo desde **Centro educativo › Oferta formativa**, el botón "+" no hacía nada: el mini-formulario de alta rápida (docente + materia) estaba anidado dentro del formulario del panel de detalle del grupo, y un `<form>` anidado es HTML inválido, así que el navegador lo ignoraba y el botón acababa enviando el formulario exterior en vez de dar de alta al docente. Se aprovecha además para sustituir el desplegable de docente por uno con búsqueda, igual que en el resto de la aplicación.
- `dist/update-ubuntu.sh` no borraba, al actualizar, los ficheros que ya no formaban parte de una versión más reciente (p. ej. una clase eliminada en un refactor): al extraer con `tar` solo se añaden o sobrescriben ficheros, nunca se borran los sobrantes, así que se iban acumulando en el servidor y podían hacer fallar el arranque de la aplicación («Expected to find class ... but it was not found»). Ahora la actualización compara lo instalado con el paquete nuevo y borra lo que ya no exista en este último.

## [1.0.2] - 2026-09-11

### Fixed

- `dist/update-ubuntu.sh` fallaba con «Cannot open: Permission denied» al extraer el paquete descargado: el fichero temporal lo crea `mktemp` con permisos 600 propiedad de `root`, y hacerlo legible con `chmod 644` no bastaba en todos los servidores (p. ej. si `/tmp` tiene un ACL por defecto que anula el bit «other») para que el usuario `gestconvplus` pudiera abrirlo por su cuenta al extraerlo. Ahora es `root` quien abre el fichero descargado y le pasa el descriptor ya abierto al `tar` que corre como `gestconvplus`, sin que este necesite permiso propio sobre el fichero.

## [1.0.1] - 2026-09-11

### Fixed

- Un docente dado de alta en el curso académico activo pero que todavía no tenía ningún grupo asignado (ni como profesorado ni como tutor/a) no veía ningún centro en la pantalla de selección de centro y no podía acceder a la aplicación. Ahora basta con estar incorporado al curso académico activo del centro para poder acceder, independientemente de si ya se tiene grupo asignado.

## [1.0.0] - 2026-08-05

### Fixed

- El script de instalación automatizada (`install-ubuntu.sh`) fallaba al ejecutarse vía `curl | bash`. Cuando bash lee el script desde la tubería de curl, cualquier `read` ve EOF en cuanto curl termina. Redirigir stdin globalmente con `exec </dev/tty` tampoco funciona: bash lee el script en fragmentos y, tras el `exec`, intenta leer las siguientes líneas del script desde el terminal en lugar de desde curl. La solución correcta es añadir `</dev/tty` a cada uno de los cinco `read` interactivos; así bash sigue leyendo el script desde curl y solo los prompts toman la entrada del terminal.
- La sentencia `CREATE DATABASE` en el heredoc SQL del mismo script omitía el nombre de la base de datos en el `SELECT` pasado a `\gexec`, lo que provocaba «syntax error at end of input» al intentar crear la base de datos.
- El fichero `.env.local` generado por `install-ubuntu.sh` escribía `DATABASE_URL` (y el resto de valores interpolados) sin comillas. Como este fichero se carga con `source` en bash, el `&` sin comillas de `serverVersion=16&charset=utf8` se interpretaba como el operador de segundo plano: la asignación de `DATABASE_URL` se ejecutaba en una subshell en segundo plano y nunca llegaba al proceso padre, provocando «DATABASE_URL: Falta DATABASE_URL en .env.local» al arrancar el servicio. Ahora todos los valores del `.env.local` generado van entre comillas dobles, y la validación de la contraseña de base de datos rechaza también comillas dobles, barra invertida, signo dólar y acento grave, no solo la comilla simple.
- `doctrine:fixtures:load --append` (usado para recargar los datos de demostración, p. ej. con `LOAD_FIXTURES=true` en Docker) fallaba con un error de clave foránea si la base de datos ya tenía ausencias, tramos horarios o días no lectivos registrados: `AppFixtures::wipeDatabase()` no incluía esas tablas, más recientes que el resto, en su lista de borrado. Se añaden `absence`, `time_slot` y `non_working_day` en el orden correcto.
- `gestconv-start.sh`/`gestconv-worker.sh` (generados por `install-ubuntu.sh`) comprobaban con `-f` si `data/.secret` existía antes de generar `APP_SECRET`, sin comprobar que tuviera contenido. Una ejecución anterior interrumpida a mitad de camino podía dejar ese fichero creado pero vacío (0 bytes), y el secreto vacío se propagaba a `app/.env` en cada arranque posterior sin regenerarse nunca, provocando «A non-empty secret is required.» al renderizar cualquier página con componentes UX Live. Ahora se comprueba con `-s` (existe y no está vacío), que se autorregenera solo en el siguiente arranque si detecta el fichero vacío.
- Las páginas de error (404, 403, 500 y la genérica) tenían su propia paleta `--forest-*` embebida en el `<style>`, congelada en el verde bosque original de la aplicación; el tema real (`assets/styles/app.css`) migró hace tiempo a una paleta azul/pizarra bajo el mismo nombre. Se actualizan los 8 tonos y los `rgba()` de brillos/sombras en los cuatro ficheros para que coincidan exactamente con la paleta actual.
- El fragmento de script de actualización de la [guía de despliegue continuo](docs/despliegue/despliegue-continuo.md) tenía dos bugs: anteponía una `v` extra a un `.version` que ya la incluía (por lo que la comparación de versiones nunca coincidía y reinstalaba en cada disparo del timer) y construía la URL de descarga sin el prefijo `v` en el nombre del paquete (404 al descargar). Ambos se corrigen en `dist/update-ubuntu.sh` (ver «Added»). La sección «Actualización en Ubuntu Server» del manual tenía el mismo bug del prefijo `v` en su comando de ejemplo.
- Al registrar un parte, un administrador de centro con permiso para elegir el docente pero que no imparte clase en el curso académico activo (no está dado de alta como profesorado de ese curso) veía el desplegable de «Registrado por» preseleccionado con su propio usuario. Como ese usuario no es un docente válido del curso, guardar el parte sin cambiar la selección fallaba con «El docente seleccionado no es válido.». Ahora solo se preselecciona al usuario actual si es un docente válido del curso activo; en caso contrario el desplegable aparece vacío y, si se guarda sin elegir a nadie, se muestra el mismo error de validación en vez de crear el parte.
- El radio de tipo del listado de estudiantes de Notas usaba `data-action`+`data-live-id-param` en vez de `data-model`: al hacer clic, el navegador cambiaba la propiedad `checked` del radio al instante, pero el morphing de la respuesta del servidor comparaba esa misma propiedad para decidir si actualizaba el atributo `checked` y el resaltado de la etiqueta, así que a veces se quedaban anclados en el tipo anterior aunque los datos mostrados ya fueran los del tipo recién seleccionado. Se corrige usando `data-model`, igual que el resto de filtros del mismo componente.
- `NonWorkingDayChecker::isNonWorkingDay()`/`descriptionFor()` consultaban la base de datos por cada día visible de la cuadrícula del calendario (hasta ~75 consultas por vista mensual). Ahora cargan los días no lectivos del curso en una sola consulta, memoizada por curso académico durante el resto de la petición.

### Added

- **Plantillas PDF de informes**: cada centro puede subir un PDF de una sola página (por ejemplo, un membrete oficial ya maquetado) que se usa como fondo de cada página de sus informes. Dos nuevos ajustes de centro son las plantillas **generales**, una por orientación (vertical y apaisada); cuatro ajustes más permiten sustituir, solo para un tipo de informe concreto (parte, sanción, estadísticas por grupo o profesorado de guardia), la plantilla general de su orientación. Si un informe no tiene plantilla propia se usa la general de la orientación que necesita; si tampoco hay ninguna, se genera sin fondo, igual que hasta ahora. La subida admite arrastrar el fichero a un recuadro o elegirlo con el selector del sistema, y se valida antes de guardarlo: debe ser un PDF legible de una sola página (una plantilla de varias páginas se repetiría de forma confusa como fondo de todas las páginas del informe), de hasta 10 MB, y con la orientación que corresponde al ajuste. Mientras un ajuste tenga una plantilla guardada, se muestra su nombre y tamaño con botones para verla o eliminarla, en vez del recuadro de subida — hay que eliminarla primero para poder sustituirla por otra.

  Técnicamente, se introduce un nuevo tipo de ajuste (`pdf`) cuyo valor no es un texto sino la referencia a un fichero, almacenado en una tabla genérica y deduplicada por hash de contenido (si el mismo PDF se sube en más de un ajuste, solo se guarda una vez; al reemplazar o eliminar una referencia, el fichero se borra si queda huérfano). El fondo se aplica en la generación del PDF mediante la función de mPDF para importar páginas de otro documento, sin necesitar ninguna dependencia nueva.

- **Calendario unificado y eventos de centro**: las antiguas pestañas «Calendario de sanciones» y «Calendario de ausencias» se fusionan en una sola cuadrícula mensual (sanciones para todo el profesorado, ausencias solo para administradores, como hasta ahora, ahora en la misma vista), cada tipo de elemento con su propio icono y color. Al hacer clic en un día se abre su **vista de detalle**, con navegación al día anterior/siguiente y el desglose completo (tramos horarios y guardias, sanciones, ausencias y eventos de ese día). Nuevo catálogo de **eventos de centro** (fecha, hora de inicio y fin, nombre, descripción y enlace opcionales, y visibilidad general o restringida a uno o varios grupos, elegida con radio buttons descriptivos), gestionado por administradores desde la nueva pestaña **Eventos** (listado paginado con búsqueda y filtro por grupo). Los eventos se muestran también en el modo tablón (pantalla «Hoy», incluso en días no lectivos) y en una nueva tarjeta **Eventos de hoy** del panel de inicio.
- Nueva sección **Notas**, para registrar y gestionar avisos de comportamiento del día a día (retraso, salida al baño, uso del móvil…) sin necesidad de un parte de convivencia formal:
  - Catálogo de **tipos de nota**, administrable por centro en **Centro educativo › Tipos de notas diarias** (nombre, reordenar, activar/desactivar, exportar/importar en JSON), con un umbral configurable de **ocurrencias que dan lugar a parte** por tipo (0 = nunca) y una **caducidad** en días (0 = no caduca nunca); pasados esos días desde su registro, una nota activa se desactiva sola mediante una tarea programada diaria. Los centros ya existentes reciben automáticamente los 4 tipos iniciales (Salida al baño: 0 ocurrencias/no caduca, Uso del móvil: 2/30 días, Retraso a primera hora: 3/no caduca, Otros: 0/no caduca); los centros nuevos los reciben igual que el resto de catálogos por defecto.
  - Al registrar una nota nueva, los tipos se muestran como opciones y se resaltan en rojo aquellos que, de añadirse un nuevo aviso, alcanzarían el umbral; al elegir un tipo, se muestra sin recargar la página el historial de ese tipo para el estudiante seleccionado (fecha/hora, docente y observaciones, con las notas desactivadas atenuadas). Si un administrador registra la nota y no es docente del curso activo, el campo de docente se deja en blanco para forzar una selección válida, igual que en los partes. Tras guardar, la pantalla de resumen muestra cuántas ocurrencias lleva el estudiante de ese tipo.
  - La pestaña **Listado de notas** admite búsqueda, filtro por grupo (solo los que tienen avisos) y por tipo, y los botones **Mis notas** y, si se tutoriza algún grupo, **De mi tutoría**. La visibilidad sigue el mismo criterio que los partes: cada docente ve las suyas y las de los grupos que tutoriza; solo los administradores ven todas.
  - Un docente puede editar las observaciones o eliminar sus propias notas durante los 30 minutos posteriores al registro; los tutores del grupo del estudiante pueden marcar cualquier aviso como **desactivado** (no cuenta para el umbral); los administradores pueden modificar o eliminar cualquier nota sin límite de tiempo.
  - La ficha del alumno muestra, justo antes del historial de convivencia, un histórico paginado de notas diarias y, tras él, las ocurrencias acumuladas por tipo. El botón **Nueva nota** aparece junto al de **Nuevo parte**, tanto en la ficha del alumno como entre los accesos rápidos del panel de inicio.
  - Nueva pestaña **Listado de estudiantes** (solo para quien tutoriza algún grupo o es administrador/a de centro): una fila por estudiante y grupo con notas del tipo elegido con radio buttons, con el número de notas activas/desactivadas y el rango de fechas de las activas; resaltada en rojo si se alcanza el umbral y en gris si todas las notas de ese tipo están desactivadas. Dos botones por fila: **Desactivar todo** (con confirmación) y **Registrar parte**, que abre el alta de un parte con el estudiante y el grupo ya fijados y, al guardarlo, desactiva automáticamente todas las notas activas del estudiante (de cualquier tipo), indicando cuántas en la pantalla de éxito. Con esto, quien decide registrar el parte al alcanzar el umbral es el tutor/a del grupo o administración, no cualquier docente.
  - Nuevo ajuste de correo **Nota que implica registro de parte** (nadie / tutor de grupo / equipo directivo / ambos), que avisa la primera vez que un estudiante alcanza o supera el umbral de un tipo, con el detalle completo de las notas activas de ese tipo. La campana de notificaciones y una nueva tarjeta **Notas que implican parte** del panel de inicio muestran también estos estudiantes a quien tutoriza su grupo o es administrador/a.
- La **búsqueda global** (⌘K/Ctrl+K) muestra ahora el grupo de cada estudiante encontrado, y separa los resultados entre **Tu alumnado** (a quienes se imparte clase o se tutoriza) y **Otro alumnado**: antes esta búsqueda solo devolvía el propio alumnado y ocultaba por completo al resto.
- La **ficha del estudiante** es ahora accesible para cualquier docente del centro, no solo para quien lo tutoriza, le da clase o ha registrado algo suyo: quien no tiene ninguna de esas relaciones con el estudiante ve una versión reducida, sin contadores, datos de contacto ni historial de convivencia, con solo las notas diarias y los accesos directos para registrar un parte o una nota.
- La campana **Tareas pendientes** de la cabecera muestra ahora también las [tareas de sanción](docs/manual/03-el-trabajo-diario.md#tareas-de-sancion) propias todavía sin cumplimentar, junto a los partes y sanciones pendientes de notificar que ya mostraba; cada una enlaza directamente a su formulario.
- Nuevo script `dist/update-ubuntu.sh`, pensado para ejecutarse con `curl ... | sudo bash` igual que `install-ubuntu.sh`: compara la versión instalada (fichero `.version`) con la última publicada en GitHub Releases y, si hay una más reciente, para los servicios, descarga y extrae el paquete nuevo (conservando `data/` y `.env.local`) y los vuelve a arrancar. Si ya está actualizado, no hace nada y termina en `0`, así que es seguro invocarlo repetidamente desde un cron o un systemd timer. Admite `--force` para reinstalar aunque la versión publicada parezca igual (útil tras una re-release que mueve la misma etiqueta a otro commit). La [guía de despliegue continuo](docs/despliegue/despliegue-continuo.md) ahora reutiliza este script en vez de duplicar su lógica.

  El paquete se descarga primero a un fichero temporal (`mktemp`, propiedad de `root` con permisos `600`) y luego se extrae ejecutando `tar` como `gestconvplus` (para que los ficheros extraídos queden con el propietario correcto); sin `chmod 644` sobre ese temporal, `gestconvplus` no tenía permiso para leerlo y la extracción fallaba con «Permission denied». Se corrige haciendo el temporal legible antes de extraer.

- Nuevo script `dist/setup-update-timer.sh`, que activa la opción de despliegue continuo por sondeo periódico (sin webhooks) descrita en la [guía de despliegue continuo](docs/despliegue/despliegue-continuo.md): descarga `update-ubuntu.sh`, crea el servicio y el timer de systemd (`gestconv-update.service`/`.timer`, cada 15 minutos) y activa el timer. Es idempotente, igual que el resto de scripts de `dist/`. Se ejecuta igual que `install-ubuntu.sh`/`update-ubuntu.sh`, tanto localmente como con `curl ... | sudo bash`.
- Nueva opción de exposición a Internet mediante **Cloudflare Tunnel**, para servidores detrás de un NAT o cortafuegos sin posibilidad de abrir los puertos 80/443: `install-ubuntu.sh` pregunta si usarlo y, en ese caso, instala y registra `cloudflared`, deja el servidor escuchando solo en local y ajusta `SYMFONY_TRUSTED_PROXIES` automáticamente; el despliegue con Docker incorpora el overlay opcional `compose.cloudflare.yaml`, que añade el sidecar `cloudflared` sin modificar `compose.yaml`. La nueva [guía de Cloudflare Tunnel](docs/despliegue/cloudflare-tunnel.md) detalla ambas vías, incluyendo el caso de un centro que solo dispone de un subdominio delegado dentro del dominio de su organización (Consejería, ayuntamiento…).

- Cada release incluye ahora un `gestconv-plus-documentacion-<versión>.zip` con todos los PDF publicados (manual, presentación y las fichas de referencia rápida) en un único archivo, además de seguir publicándose cada uno por separado.

- Los **días no lectivos** se pueden importar ahora también desde el CSV que genera Séneca en **Centro › Organización del centro › Calendario y Jornada › Calendario escolar › Días festivos**. Solo se importan los días marcados con «Sí» en la columna *Afecta al personal docente*; las filas restantes se contabilizan como descartadas. La pantalla de importación ofrece ambas vías (CSV de Séneca e iCal) y acepta ficheros en UTF-8 y Windows-1252.
- Nuevo catálogo de **días no lectivos** (festivos, puentes…), gestionado por los administradores de centro en **Centro educativo › Días no lectivos** con ámbito de curso académico: alta, edición y borrado manual (fecha y descripción opcional), o importación masiva desde un fichero **iCal (.ics)**, con enlace directo desde la propia pantalla de importación a la Secretaría Virtual de la Consejería de Educación, donde se puede descargar el calendario escolar oficial del centro en ese formato. Al importar, las fechas que ya existan en el curso se cuentan como ya existentes y no se duplican, por lo que el mismo fichero puede volver a importarse sin riesgo.
- Los días no lectivos se tienen en cuenta ahora en el resto de la aplicación: el calendario y el modo tablón los marcan visualmente, con un aviso en la pantalla «Hoy» del tablón y en guardias cuando el día no es lectivo (con la descripción del festivo si existe), y la navegación día a día de guardias salta el fin de semana. El alta y edición de una sanción muestra un contador de días lectivos entre el inicio y el fin de vigencia (con botones de incrementar/decrementar) que se recalcula al cambiar cualquiera de las tres fechas. Ningún selector de fecha de sanciones, ausencias de docente o actividades dentro de una ausencia permite ya elegir una fecha no lectiva: el formulario revierte la selección con un aviso, y el servidor repite la misma validación de forma autoritativa.
- Widget en el panel de inicio con las **sanciones notificadas y vigentes** de la semana actual y la siguiente, filtradas a los grupos donde el docente imparte clase o es tutor/a. Si el docente no pertenece a ningún grupo del curso activo, el widget no aparece.
- **Seguimiento de sanciones**: nuevos campos opcionales en el formulario de sanción («¿Las medidas tuvieron efecto?», «¿La familia reclamó?», «Actitud de la familia» y «¿Registrada en Séneca?») que permiten completar el resultado de la sanción una vez ejecutada; solo editable por quien tenga permiso de vista sobre la sanción.
- **Observaciones en sanciones**: cualquier docente o administrador con acceso a una sanción puede añadir anotaciones de texto enriquecido; el autor puede modificarlas o eliminarlas durante la hora siguiente a su creación, y los administradores en cualquier momento.
- Badges de estado en el listado de sanciones bajo el nombre del alumno: **En Séneca**, **Sin efecto** y **Familia reclamó**, derivados de los nuevos campos de seguimiento.
- El comando `app:setup` ya no crea por defecto el centro educativo de demostración «IES Test»: solo crea el usuario `admin`, pensado para despliegues en producción reales. La nueva opción `--demo-data` recupera el comportamiento anterior (crea también el centro de demostración con sus catálogos) para quien quiera probar la aplicación (ver [Comandos de consola](docs/manual/01-instalacion-y-puesta-en-marcha.md#comandos-de-consola)). Además, la pantalla de selección de centro ofrece ahora a los administradores globales, cuando todavía no hay ningún centro creado, un enlace directo a **Administración › Centros › Nuevo centro** y, en el pie, un acceso a **Administrar centros**.
- Los administradores globales pueden marcar en el formulario de un docente, tarjeta **Docentes** del panel de administración, un **cambio de contraseña obligatorio** que solo aplica a cuentas con contraseña propia (no a las de autenticación externa). El docente marcado queda confinado, la próxima vez que inicie sesión, a una pantalla dedicada de cambio de contraseña (contraseña actual, nueva contraseña y su repetición) hasta completarlo, con la única salida posible de cerrar sesión; el resto de la aplicación permanece inaccesible mientras tanto. Los comandos `app:setup` y `app:create-admin` fuerzan este cambio por defecto en las cuentas de administrador que crean, con la nueva opción `--no-force-password-change` para omitirlo (ver [Comandos de consola](docs/manual/01-instalacion-y-puesta-en-marcha.md#comandos-de-consola)).
- Nuevo catálogo de **ubicaciones** (dónde sucedió), configurable por los administradores de centro en **Centro educativo › Ubicaciones** y organizado en categorías igual que las conductas contrarias y las medidas disciplinarias (activar/desactivar, reordenar, editar, eliminar, y exportar/importar en JSON). Al registrar o editar un parte, el nuevo campo obligatorio **Dónde sucedió** ofrece este catálogo agrupado por categoría en un desplegable de búsqueda. Al crear un centro se siembra automáticamente un catálogo por defecto (*En clase*, *En el intercambio de clases*, *Entrada/Salida*, *Recreo*, *Durante las actividades extraescolares* y *Otros*); los centros ya existentes reciben el mismo catálogo por defecto al actualizar, y sus partes anteriores a esta funcionalidad se marcan como *Otros*. La ubicación se muestra en el detalle del parte y en su PDF.
- Los PDF de partes y sanciones admiten ahora un pie de contenido personalizado, añadido una sola vez al final del documento (a diferencia del encabezado, que se repite en cada página): dos nuevos ajustes de texto enriquecido (globales y de centro), **Pie de contenido de informe de partes** y **Pie de contenido de informe de sanciones**, en la categoría **Personalización de informes**, con una fecha y localidad de generación por defecto («En {city} a {current_day} de {current_month_name} de {current_year}», por ejemplo «En Sevilla a 10 de julio de 2026») que puede sustituirse por cualquier otro texto o vaciarse por completo. Se añaden además cinco marcadores nuevos, disponibles en los encabezados y pies de todos los tipos de informe (partes, sanciones y estadísticas por grupo): `{city}` (ciudad del centro educativo), `{current_date}` (fecha de generación del PDF), `{current_time}` (hora de generación), `{current_day}`, `{current_month_name}` y `{current_year}` (día, mes y año de generación por separado). Cada campo de texto enriquecido de esta categoría incorpora un icono de información que muestra, en un popover, la lista completa de marcadores disponibles y dónde se puede usar cada uno.
- Nueva sección **Informes** en la barra de navegación, tras Calendario, con el primer informe disponible: **Estadísticas por grupo**. A partir de un rango de fechas, muestra para cada grupo del curso académico activo —agrupados por enseñanza— el número de alumnos únicos con partes, y los partes registrados, notificados, sancionados y prescritos (desglosados entre normales y graves) junto con el total de sanciones distintas (una sanción asociada a varios partes cuenta una sola vez); cada enseñanza muestra un subtotal y el informe termina con el total general del centro. El informe puede exportarse a PDF (con el mismo encabezado personalizable que los partes y sanciones) o a una hoja de cálculo Excel. Los encabezados y el margen del PDF se configuran con tres nuevos ajustes (globales y de centro) en la categoría **Personalización de informes**.
- Mejoras de navegación: el nombre/logotipo de la aplicación en la cabecera (barra lateral y cabecera móvil) enlaza ahora al panel de inicio, y todas las migas de pan incorporan al principio un icono de inicio con el mismo enlace. Además, todas las pantallas del hub de centro educativo comparten ahora el prefijo de ruta `/centro/*` y una nomenclatura de ruta coherente (`app_centre_*`), y la sección **Centro educativo** de la barra de navegación se resalta correctamente en todas ellas.
- Los avisos por correo de partes y sanciones pueden llevar ahora el PDF del elemento adjunto, con dos nuevos ajustes booleanos (globales y de centro, desactivados por defecto) en la categoría **Avisos por correo**: **Enviar parte adjunto al correo** (se aplica a los seis avisos de un parte) y **Enviar sanción adjunta al correo** (al aviso de sanción notificada). Solo afecta al correo enviado, no al registro de avisos.
- Los encabezados de los PDF de partes y sanciones son ahora personalizables mediante seis nuevos ajustes (globales y de centro) de la nueva categoría **Personalización de informes**: contenido izquierdo y derecho de cada tipo de informe —con formato enriquecido y marcadores sustituibles como `{title}`, `{report_nr}`, `{student_name}`, `{group_name}`, `{centre_name}` o `{academic_year}`— y el margen superior de la página en milímetros (10-80, 22 por defecto). El título por defecto del encabezado pasa a ser genérico («Informe de parte de convivencia» / «Informe de sanción de convivencia») en lugar de repetir el número de parte que ya encabeza el cuerpo del documento. Para estos ajustes se estrena un nuevo tipo de campo de texto enriquecido con editor visual en la pantalla de ajustes.
- La marca de agua diagonal «BORRADOR» que se mostraba en el PDF de un parte o una sanción mientras no se hubiera notificado a la familia pasa a ser opcional, mediante un nuevo ajuste booleano (global y de centro, **Marca de agua de borrador**, en la categoría **Personalización de informes**) desactivado por defecto.
- El registro de actividad detalla ahora las acciones de negocio principales (altas, modificaciones, eliminaciones, notificaciones, comunicaciones y observaciones de partes y sanciones, cambios de datos de estudiantes y docentes —incluidos los de contacto—, y gestión de catálogos y estructura académica) en lugar de solo la ruta y el código de estado HTTP: cada entrada indica qué se creó, modificó o eliminó y, en las modificaciones, el valor antes/después de cada campo cambiado. Los borrados en cascada solo generan la entrada de la acción principal.
- El detalle de un parte y el de una sanción muestran ahora un botón **Notificar** junto a los de editar y eliminar mientras estén pendientes de notificar a la familia (y, en el caso del parte, no esté prescrito), visible solo para quien tenga permiso para registrar esa comunicación.
- Al crear o editar una sanción, y al notificar uno o varios partes, se muestran también las conductas contrarias seleccionadas del parte junto al resto de su información; la pantalla de notificar un parte concreto muestra además el docente que lo registró.
- Avisos por correo electrónico sobre los partes y sanciones: parte registrado, notificado a la familia, modificado, eliminado, prescrito o incorporado a una sanción, y sanción notificada a la familia. Cada tipo de aviso tiene su propio ajuste (global y de centro) para elegir si se envía a nadie, al docente que registró el elemento, al tutor/a de grupo o a ambos; están desactivados por defecto. Además, la comisión de convivencia puede recibir un aviso cuando un parte queda notificado a la familia y todavía puede ser sancionado.
- Una tarea programada diaria prescribe automáticamente los partes que llevan sin notificar a la familia más días de los indicados en el nuevo ajuste **Días para la prescripción automática** (global y de centro, 0-365, 14 por defecto; 0 desactiva la prescripción automática), contados desde la fecha en la que ocurrió el incidente. Si el aviso de «Parte prescrito» está activado, se envía igual que si lo hubiera marcado un administrador, pero sin nombrar a ningún docente como autor.
- Otra tarea programada diaria avisa con antelación de los partes próximos a prescribir: cada docente que puede notificar partes recibe un único correo diario con los que le corresponden y prescribirán en el número de días indicado en el nuevo ajuste **Aviso de prescripción próxima** (global, de centro y de docente, 0-365, 7 por defecto; 0 lo desactiva) o menos. No se envía en el momento en que un parte se marca como prescrito ni incluye partes ya prescritos.
- Nuevo **registro de avisos por correo**, visible desde la card **Registro de avisos por correo** del hub de centro educativo (solo administradores): historial paginado y filtrable (por texto libre, tipo de evento, resultado y rango de fechas, con accesos rápidos a las últimas 24 horas, la última semana o el último mes) de cada aviso enviado sobre partes y sanciones, con su resultado —entregado o fallido, con el motivo del error en este último caso—. Se activa o desactiva con el nuevo ajuste **Registrar los avisos por correo** (global y de centro, activado por defecto).
- Las entradas del registro de avisos por correo se purgan ahora automáticamente cada semana, igual que el registro de actividad, según el número de días indicado en el nuevo ajuste **Retención de los registros** (exclusivamente global, 0-3650, 90 por defecto; 0 desactiva la purga). Este mismo ajuste sustituye a la antigua variable de entorno `APP_LOG_RETENTION_DAYS`, que controlaba solo la retención del registro de actividad.
- La pestaña **Notificaciones pendientes** muestra ahora, al principio, un listado de estudiantes con partes pendientes de notificar (los que el docente puede notificar, ordenados de más a menos partes); al hacer clic se abre la pantalla **Notificar partes**, donde se marcan (todos por defecto) los partes a comunicar, con el detalle completo de cada uno —incluidas sus observaciones, desplegable— para rellenar una sola vez los datos de la comunicación y aplicarlos a todos los seleccionados. La pantalla de notificar un solo parte muestra también ahora todo su detalle y observaciones. Los tres listados de la pestaña (estudiantes, partes y sanciones pendientes) paginan.
- La sección **Notificaciones** incorpora una pestaña de **Historial de notificaciones** con el listado paginado y filtrable (por alumno, grupo o docente que realizó la comunicación, tipo de elemento y resultado) de todas las comunicaciones registradas en el curso académico activo sobre los partes y sanciones del docente o de los grupos que tutoriza; los administradores, la comisión de convivencia y orientación ven el historial completo del centro.
- Las observaciones de un parte pueden editarse o eliminarse: el docente que las registró puede modificarlas o eliminarlas durante la hora siguiente a su creación, y los administradores pueden editarlas o eliminarlas en cualquier momento. Solo un administrador puede corregir la fecha y hora de una observación ya registrada; el resto del profesorado solo puede editar el texto.
- El detalle de un parte permite añadir observaciones (anotaciones con la fecha/hora actual —no editable—, el docente que las registra y un texto que admite formato enriquecido) a cualquier docente o administrador con acceso al parte; se muestran en orden cronológico inverso justo antes del historial de comunicaciones.
- Al registrar una comunicación sobre un parte o una sanción se muestran ahora los datos de contacto completos del alumno (tutores legales, teléfonos y observaciones): los ve quien tenga esa visibilidad en la ficha del alumno (equipo directivo, comisión de convivencia, orientación y tutores/as del grupo) y, además, siempre el propio docente que registró el parte o la sanción.
- El detalle de un parte y el de una sanción muestran ahora, al final de la página, el historial completo de comunicaciones con la familia (fecha, método, docente, resultado y observaciones), el mismo que ya se veía al registrar una notificación.
- Las listas de conductas (formularios de parte) y de medidas (formularios de sanción) incorporan un filtro de texto local que oculta al instante las casillas que no coinciden (sin distinguir mayúsculas ni tildes) y un contador de elementos seleccionados junto al título de la sección. Además, los bloques de conductas graves se destacan con un recuadro rojo para localizarlos de un vistazo.
- La paleta de búsqueda (Ctrl+K / ⌘K) incluye ahora un grupo de **Acciones** con accesos directos a «Nuevo parte», «Ir a notificaciones» y «Cambiar de curso». Las acciones aparecen al abrir la paleta y se filtran al escribir, sin distinguir mayúsculas ni tildes.
- Nueva ficha del alumno con sus datos básicos, contadores de partes y sanciones, el historial cronológico de convivencia con el estado de notificación de cada elemento y accesos directos para registrar un nuevo parte o una nueva sanción con el alumno ya seleccionado. Se llega a ella desde el buscador global, el listado y el detalle de partes, el detalle de sanciones y la lista «Alumnado con más partes» del inicio. Los datos de contacto de la familia solo se muestran al equipo directivo, comisión de convivencia, orientación y tutores/as del grupo.
- El listado de sanciones incorpora búsqueda por alumno o grupo, filtros de «vigentes hoy» y «pendientes de notificar», paginación y una columna con el estado de la notificación a la familia, con enlace directo para registrar la comunicación.
- Al registrar un parte, una pantalla de confirmación muestra los partes creados (uno por alumno) con acceso directo para notificar a la familia, crear otro parte o volver al listado.
- Nuevos perfiles especiales de centro, asignables desde la card **Perfiles** del hub de centro educativo: **Comisión de convivencia** (acceso a todos los partes del centro y permiso para registrar sanciones de cualquier estudiante, con los mismos permisos que un administrador de centro) y **Orientador/a** (visibilidad de todos los partes y sanciones del centro, sin permiso para modificarlos si no los ha registrado).
- Importación y exportación en JSON de conductas contrarias, medidas disciplinarias y métodos de comunicación, con opción de vaciar las categorías o los métodos existentes antes de importar (los métodos con comunicaciones registradas se conservan aunque se marque esta opción).
- El calendario muestra las sanciones con fecha del curso académico activo como barras, con el nombre del alumno, su grupo y el detalle de la sanción; el color de cada barra depende del grupo. Solo se muestran los días lectivos (lunes a viernes) y el día actual se resalta.
- Modo tablón del calendario: vista a pantalla completa con una semana (lunes a viernes) a la vez, con las sanciones agrupadas por grupo e indicando fechas de inicio y fin. Si el contenido de un día no cabe en pantalla, se desplaza automáticamente sin que el profesorado tenga que hacer scroll. La semana actual y la siguiente se alternan automáticamente con una transición suave; la duración de cada una es configurable (ajustes globales y de centro, 0-3600 segundos, 15 y 5 por defecto) y un valor de 0 en cualquiera de las dos desactiva la semana siguiente. Al activarse bloquea el resto de la aplicación en esa sesión del navegador hasta que se cierra sesión con el botón de encendido/apagado.
- Nueva sección **Notificaciones**: cola de partes y sanciones pendientes de comunicar a la familia, con registro de cada intento de comunicación (método, docente, fecha y hora, descripción y resultado) e historial completo por elemento. Un parte sin comunicación exitosa no puede incorporarse a una sanción, y una sanción sin notificar no aparece en el calendario ni en el modo tablón aunque tenga fechas de vigencia.
- Catálogo de **métodos de comunicación** configurable por centro (llamada telefónica, Pasen, correo, SMS, WhatsApp…), gestionable desde el hub de centro educativo igual que las conductas y medidas.
- Dos nuevos ajustes (global y de centro) que determinan quién puede notificar los partes y las sanciones: el docente que los registró, el tutor/a del grupo o ambos. Los administradores siempre pueden.
- Nueva sección de **Partes de convivencia** con listado filtrable, vista de detalle y edición.
- La importación de estudiantes desde el CSV de Séneca rellena también el correo electrónico de los tutores legales, además de teléfonos y observaciones.
- Los administradores pueden reasignar el docente y el estudiante de un parte ya registrado.
- Al crear o editar una sanción, cada parte asociado o disponible muestra ahora siempre la fecha y hora, el docente que lo registró y la descripción completa de lo acontecido; un desplegable permite consultar además sus observaciones (si las tiene) y su historial de notificaciones a la familia, en lugar de una descripción truncada a una línea.
- Nueva sección **Ausencias** en el menú lateral, disponible para cualquier docente: permite registrar las propias ausencias previstas (un rango de fechas) y, dentro de cada una, una o varias **actividades** —fecha (con la de inicio de la ausencia sugerida por defecto), tramo horario (filtrado dinámicamente según el día de la semana de la fecha elegida), grupo/asignatura opcional de entre los que imparte y una descripción con instrucciones en texto enriquecido— para dejar organizado el trabajo de quien cubra la clase. Cada actividad admite adjuntar ficheros (hasta 10 MB cada uno; PDF, imágenes, Word, Excel, PowerPoint, OpenDocument, texto o ZIP) con el material necesario, descargables junto a su tamaño desde el propio detalle de la actividad. Cada docente propietario puede crear, editar o eliminar sus propias ausencias, pero deja de poder modificarlas (aunque sí consultarlas) en cuanto pasa su fecha de fin; el resto del profesorado no tiene acceso a las ausencias ajenas. Los administradores globales y los de centro, en cambio, pueden registrar, editar y eliminar una ausencia de cualquier docente en cualquier momento, sin verse afectados por ese bloqueo de fecha, desde una nueva pestaña **Ausencias del centro** —filtrable por fecha de hoy, rango de fechas o docente (solo se ofrecen quienes tienen alguna ausencia registrada en el curso), y ordenada de más a menos reciente por fecha de fin— que se muestra junto a la de **Ausencias propias** cuando el administrador también pertenece al curso académico activo. La escritura queda bloqueada mientras se consulta un curso académico distinto del activo, igual que en el resto de la aplicación. Todas las altas, modificaciones y bajas quedan reflejadas en el registro de actividad.
- Los ficheros adjuntos a las actividades de una ausencia se purgan automáticamente cada semana (domingos a las 5:00), según el número de días transcurridos desde la fecha de la actividad indicado en el nuevo ajuste **Retención de adjuntos de actividades** (global y de centro, 0-3650, 7 por defecto; 0 desactiva la purga para ese ámbito). La actividad y su descripción no se eliminan: al purgar un adjunto se añade al final de la descripción una nota con la fecha, hora, nombre y tamaño del fichero eliminado, para dejar constancia de que existió.
- Nueva pestaña **Calendario de ausencias**, disponible solo para administradores junto a la de **Calendario de sanciones**: reutiliza la misma vista mensual para mostrar las ausencias del profesorado del curso activo, cada una como una barra de color con únicamente el nombre del docente.
- El modo tablón incorpora una nueva pantalla **Hoy**, con los tramos horarios del día, el profesorado de guardia y las ausencias con actividad de cada tramo (descripción y adjuntos descargables), el alumnado sancionado y un reloj en tiempo real; el tramo horario en curso se resalta automáticamente sin recargar la pantalla. Activar el tablón pide ahora confirmación (advirtiendo de que hay que cerrar sesión para salir), y aparecen botones para avanzar o retroceder de pantalla sin esperar a la rotación automática cuando hay más de una activa.
- Nueva sección **Mi tutoría** en la barra lateral, visible para cualquier docente que sea tutor de al menos un grupo en el curso académico visualizado: lista el alumnado de esos grupos —apellidos, nombre, grupo, partes totales (desglosados entre normales y graves), partes sin notificar, partes prescritos, sanciones totales y sanciones sin notificar—, con buscador por nombre/apellidos, filtro por grupo, y ordenación por cualquier columna (creciente/decreciente). Desde cada fila se accede a la ficha del alumno, donde el tutor puede editar sus datos de contacto (tutores, teléfonos y observaciones) mediante un nuevo diálogo, no disponible para el resto de docentes ni administradores de centro que no sean tutores del grupo; el cambio queda reflejado en el registro de actividad y bloqueado mientras se consulta un curso académico distinto del activo.
- Rediseño del panel de inicio: los accesos rápidos incorporan **Cumplimentar tareas** (docentes de materia, con el número de tareas de sanción pendientes) y **Registrar ausencia** (todo el profesorado que pertenece al curso activo o los administradores de centro, para anotar la propia o la de otro docente respectivamente), y las tarjetas de estadísticas dejan de duplicar la información ya visible en los propios botones (se eliminan **Estudiantes**, **Pendientes de notificar** y **Tareas de sanción pendientes** propias) e incorporan una nueva tarjeta **Partes próximos a prescribir**, calculada con los mismos ajustes de prescripción automática y aviso de prescripción próxima que ya existían. El bloque de sanciones en vigor en los grupos del docente pasa a mostrarse justo a continuación de las tarjetas de estadísticas.
- Nueva sección **Guardias**/**Mis guardias** en la barra lateral —el nombre depende de si quien accede es administrador de centro o no—, visible para cualquier docente que tenga guardia en algún tramo horario del curso académico visualizado, además de para los administradores (que ven todos los tramos, no solo los propios). Muestra, con navegación día a día y el tramo en curso resaltado igual que en el modo tablón cuando se visualiza el día de hoy, una sección por cada tramo horario con el profesorado de guardia asignado y las ausencias del día —descripción de la actividad registrada y sus adjuntos descargables cuando la hay— y, una sola vez para todo el día, el alumnado sancionado agrupado por grupo con sus tareas de sanción desplegables (materia, estado, detalle y adjuntos). Cuando hay más de un tramo ese día, o alumnado sancionado que mostrar, un grupo de botones al principio de la página permite saltar directamente a cada uno. Quien administra el centro ve además, junto al título de cada tramo, un botón para modificar sus datos —incluida la asignación de docentes de guardia— sin salir de la pantalla. Un acceso rápido a esta pantalla se añade al panel de inicio, justo después de **Registrar un parte**. Cuando hay varios adjuntos que descargar juntos, aparece un botón para bajarlos en un único `.zip`: por actividad (con más de un adjunto), por tramo horario (agrupando los de todos los docentes ausentes ese tramo en una carpeta por cada uno) y por sanción (agrupando los de todas las tareas en una carpeta por materia).
- **Tareas de sanción**: cuando una sanción lleva asociada una medida con rango de fechas (el alumno pasa un periodo fuera de su aula habitual), se genera automáticamente una tarea por cada docente y materia del grupo, para que cada uno deje constancia del trabajo asignado —texto enriquecido y adjuntos, hasta 10 MB cada uno con el mismo catálogo de tipos admitidos que en las actividades de ausencia— o indique explícitamente que no procede. Cada docente ve y cumplimenta únicamente sus propias tareas desde una nueva sección **Tareas de sanción** en la barra lateral, sin acceso a la pantalla completa de la sanción; el tutor, la comisión de convivencia y los administradores hacen el seguimiento desde un nuevo bloque en el detalle de la sanción y un nuevo filtro «Solo con tareas pendientes» en el listado. El panel de inicio muestra un contador a cada lado: tareas propias pendientes para el docente de materia, y sanciones con alguna materia sin cumplimentar para tutor/comisión/administración. Un administrador con permiso de edición sobre la sanción puede **refrescar las materias** de sus tareas para que reflejen la oferta docente actual del grupo, con una vista previa de altas y bajas (avisando si alguna baja tiene datos ya cumplimentados) antes de confirmar. Los adjuntos de las tareas se purgan automáticamente cada semana (domingos a las 5:30) según el nuevo ajuste **Retención de adjuntos de tareas de sanción** (global y de centro, 0-3650, 30 por defecto), contando desde el fin de la sanción. Dos avisos por correo nuevos, activables en **Avisos por correo**: al asignar tareas nuevas a un docente, y un recordatorio diario configurable (**Días de antelación del recordatorio de tareas de sanción**, 0-365, 3 por defecto) mientras queden pendientes cerca de empezar la sanción. El listado de sanciones muestra, junto a cada una con tareas generadas, una columna con el ratio de tareas cumplimentadas sobre el total (por ejemplo «3/6»), resaltando sutilmente la fila mientras queden pendientes.
- Nueve **fichas de referencia rápida** en PDF: ocho para el profesorado (una por función básica —registrar un parte, notificar un parte, registrar una ausencia, cumplimentar tareas de sanción, registrar una sanción, la sección «Mis guardias», editar los datos de contacto de un estudiante desde la tutoría de grupo y añadir la app a la pantalla de inicio—) con capturas de tamaño móvil pensadas para consultarse desde el teléfono, más una para el equipo directivo sobre cómo configurar un curso académico nuevo, con capturas de escritorio. Se generan junto al manual y la presentación (`make docs`/`make cheatsheets`) y se publican en cada release junto a ellos.
- Los formularios para adjuntar ficheros (actividades de ausencia y tareas de sanción) permiten ahora arrastrar y soltar los ficheros desde el explorador, además de seleccionarlos con el buscador habitual del sistema; cada fichero añadido se muestra en una vista previa con su nombre y tamaño, con la opción de quitarlo antes de enviar el formulario, y se avisa al momento si alguno supera el tamaño máximo de 10 MB. Este límite sigue siendo por fichero, no por el conjunto de todos los adjuntos: se han revisado los límites de subida de PHP para que puedan enviarse varios ficheros sin toparse con un error de envío ajeno al tamaño de cada uno.

### Changed

- La relación entre grupos y cursos pasa de **muchos-a-muchos a muchos-a-uno**: cada grupo pertenece ahora a un único curso. La oferta formativa muestra los cursos en la columna izquierda y los grupos del curso seleccionado en la derecha, sin casillas de verificación de pertenencia múltiple. Se eliminan las entidades `Programme` y `ProgrammeYear`, que duplicaban esta estructura (migración v29).
- La vista previa de importación de estudiantes, cuando un mismo nombre de grupo aparece en el CSV bajo cursos distintos, muestra ahora **botones de radio** (uno por cada curso detectado) y un campo de texto editable al final; al seleccionar un radio se copia su valor en el campo para que pueda personalizarse. Antes se usaba un desplegable de búsqueda Tom Select.
- Los desplegables de selección de tutores y docentes en la oferta formativa muestran el mensaje **«Sin resultados»** en español cuando ningún docente coincide con el texto buscado.
- En el formulario de un docente, las opciones **Administrador global** y **Cuenta activa** pasan de casillas de verificación a pares de botones de radio en cajas, igual que el resto de opciones del formulario (modo de acceso y cambio de contraseña obligatorio).
- Los PDF de partes y sanciones tienen un aspecto más formal: los datos principales (alumno, grupo, docente, fecha y estado) se muestran en una única tabla al comienzo, y las conductas contrarias marcadas se agrupan por categoría en columnas, con el nombre de la categoría como cabecera y las conductas concretas debajo en una lista.
- La pantalla de ajustes agrupa ahora cada ajuste en secciones por categoría (Visualización, Correo electrónico, Modo tablón, Notificaciones a familias y Avisos por correo), en lugar de mostrarlos todos en un único listado alfabético.
- El modo tablón del calendario incorpora un tema claro, además del oscuro existente, y un nuevo ajuste (global y de centro) para elegir entre claro, oscuro o según el sistema; este último sigue en todo momento la preferencia de color del navegador o sistema operativo, incluidos los cambios mientras la pantalla permanece abierta. El tema claro es ahora el valor por defecto.
- Una vez notificado a la familia, un parte solo puede ser modificado por un administrador; el docente que lo registró conserva la posibilidad de añadir y gestionar sus propias observaciones, pero ya no puede editar los datos del parte. Las sanciones ya funcionaban así: su edición y eliminación han sido siempre exclusivas de administradores y comisión de convivencia.
- Los mensajes de error permanecen en pantalla hasta que se cierran manualmente; los de éxito siguen desapareciendo solos a los cuatro segundos.
- Las migas de navegación de las páginas de detalle, creación y edición (partes, sanciones y notificaciones) muestran ahora la página actual («Parte #123», «Nueva sanción»…) en lugar de terminar en una flecha sin destino.
- El título de la pestaña del navegador en el detalle y la edición de partes y sanciones incluye ahora el número de parte y el nombre del alumno, lo que facilita distinguir varias pestañas abiertas y mejora el historial de navegación.
- En pantallas pequeñas, el listado de sanciones, la selección de alumno para una sanción y las colas de notificaciones muestran ahora cada fila como una tarjeta con sus etiquetas, igual que el listado de partes, en lugar de una tabla con desplazamiento horizontal.
- La búsqueda de alumnado al registrar una sanción filtra en vivo mientras se escribe, sin botón «Filtrar», igual que el resto de listados.
- Los formularios de parte y de sanción marcan con un asterisco los campos obligatorios y muestran cada error de validación junto al campo afectado, llevando el foco al primero; el resumen de errores de la parte superior se mantiene.
- Tras registrar una comunicación se vuelve a la cola de notificaciones, lista para continuar con el siguiente elemento pendiente. Además, la cola muestra la antigüedad de cada elemento, destacada en ámbar a partir de tres días y en rojo a partir de siete.
- La tarjeta «Pendientes de notificar» del inicio se muestra siempre: en verde cuando no queda nada por comunicar a las familias.
- El listado de partes muestra ahora una pastilla de notificación (notificado/pendiente, con enlace directo para notificar) y otra de prescrito («no sancionable»); los partes prescritos se atenúan visualmente en toda la fila para indicar que ya no tienen efecto real.
- En el registro y edición de un parte, la casilla "El estudiante fue expulsado del aula" se
  sustituye por un selector Sí/No de dos tarjetas, más cómodo de usar en móvil.
- La pantalla **Centro educativo › Docentes › Grupos asignados** pasa a llamarse **Materias**: en vez de un formulario con casillas para marcar grupos, permite añadir, modificar o eliminar cada asignación de grupo y materia una a una. Al modificar o eliminar una asignación con tareas de sanción cumplimentadas o con adjuntos, se bloquea esa operación en concreto y se muestra un aviso indicando que hay que usar «Refrescar materias» desde la sanción correspondiente, igual que ya ocurre al quitar la asignación desde la oferta formativa.
- Los despliegues Docker y binario nativo (Caddy) cachean ahora los ficheros estáticos igual que ya hacía Apache/Plesk: `public/assets/` indefinidamente (el hash de contenido en el nombre de fichero garantiza que un cambio siempre genera una URL nueva) y `public/static/` (favicons, logo, fuentes, sin hash) durante 30 días.

### Fixed

- El texto de ayuda del campo de alumnado del formulario de parte repetía el placeholder; ahora explica que se crea un parte por cada alumno seleccionado.
- El acceso rápido «Nuevo parte» del inicio solo aparecía al equipo directivo; ahora lo ve todo el profesorado, como describe el manual.
- SQLite ahora aplica las restricciones de clave ajena (`PRAGMA foreign_keys = ON`), por lo que los borrados en cascada (por ejemplo, al eliminar una categoría) ya no dejan registros huérfanos en despliegues con SQLite.
- El inicio y la pantalla de «Nueva sanción» ya no muestran alumnado con 0 partes pendientes de sanción: un parte solo cuenta como pendiente de sanción cuando la familia ya ha sido notificada, y ese mismo criterio se aplicaba al recuento pero no al filtro que decidía qué alumnado aparecía en la lista.
- El inicio, el listado de partes y sanciones, y la sección de notificaciones (pendientes e historial) mostraban datos de otros cursos académicos del mismo centro además del curso que se está viendo; ahora cada curso académico queda completamente aislado de los demás en estas pantallas.
- La ficha del alumno mostraba el historial de convivencia y los grupos de todos los cursos académicos del centro en lugar de limitarse al curso que se está viendo; ahora queda aislada igual que el resto de listados.
- El modo tablón bloqueaba la descarga de los adjuntos de una actividad de ausencia al no tener su ruta en la lista de rutas permitidas dentro de esa sesión.
- La descarga de un adjunto con nombre de archivo no-ASCII fallaba por falta de un nombre de reserva válido para la cabecera `Content-Disposition`.
- Al crear un centro educativo desde el panel de administración no se sembraba su catálogo de ubicaciones por defecto, a diferencia del resto de catálogos (conductas contrarias, medidas y vías de comunicación).
- La barra lateral no reflejaba las secciones del centro educativo al crear el primer centro (cuando no existía ninguno) ni al eliminar el centro activo mientras quedaba otro registrado: en ambos casos había que navegar manualmente a otra pantalla para que se seleccionara el centro correspondiente.
- El editor de tramos horarios no mostraba el mensaje de confirmación al guardar o eliminar un cambio hasta navegar a otra pantalla, por tratarse de una recarga parcial (LiveComponent) que no repinta el resto de la página.
- La administración (global o de centro) no podía editar las tareas de guardia de sanciones asignadas a otro docente; ahora tiene acceso completo aunque no sean propias, igual que ya ocurría con las actividades de una ausencia.

### Security

- El contenido HTML introducido con el editor de texto enriquecido (descripción de los partes, detalle y motivo de las sanciones) se sanea ahora al mostrarse, eliminando cualquier etiqueta o atributo no permitido.
- Actualizadas dependencias con avisos de seguridad: `symfony/ux-icons` 3.2.0 (CVE-2026-55877) y `lodash-es` 4.18.0.
- Nueva cabecera `X-Frame-Options: DENY` en las configuraciones de Caddy incluidas (Docker y binario nativo) para impedir el embebido de la aplicación en iframes de terceros.
- Nuevo `robots.txt` que excluye toda la aplicación de los indexadores de los buscadores.

