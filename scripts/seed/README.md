# Siembra y servidor para las capturas

Material **temporal** para regenerar las capturas del manual, de las fichas y de la presentación
(`scripts/capture-*.mjs`). No forma parte de la aplicación y no se autocarga.

- `TmpSeedShotsCommand.php` — comando `tmp:seed-shots`: partes (graves y no, notificados y pendientes),
  sanciones (pendiente, vigente con tareas, antigua con seguimiento), notas, tramos con guardias (con los puestos rotatorios habilitados y un histórico de la 2ª hora), ausencias con
  actividad y adjunto, eventos (la excursión con alumnado asociado y una actividad en borrador), categorías de recursos compartidos con sus reservas (y tramos de martes a viernes)
  y entradas del registro de actividad, todo fechado alrededor de «hoy» (lunes
  2026-10-05). **Cópialo a `src/Command/` para usarlo y bórralo después**: allí rompe PHPStan (regla que prohíbe
  `getRepository()`/`find()` fuera de los repositorios) y no debe commitearse.
- `TmpSeedExitsCommand.php` — comando `tmp:seed-exits`: salidas del aula (propias, ajenas con más de 10, 20
  y 30 minutos fuera, y ya terminadas) y un pase prioritario, fechadas respecto a `SHOTS_NOW` (por defecto, el
  mismo lunes 2026-10-05 09:30, hora de la aplicación: `APP_TIMEZONE`, Europe/Madrid por defecto). Se ejecuta **después** de `tmp:seed-shots` y se copia a `src/Command/` igual
  que aquel. Lo usan `capture-exits-manual-shots.mjs` (manual) y `capture-exits-shots.mjs` (fichas móviles).
- `TmpSeedIssuesCommand.php` — comando `tmp:seed-issues`: el árbol de tipos de incidencia (con responsables: Beatriz para
  Mantenimiento y Rafael para Informática, que son del curso activo) y ocho incidencias en todos los estados, con
  observaciones, historial, un adjunto con miniatura, una asociada a una reserva y una vencida. Se ejecuta **después** de
  `tmp:seed-shots` (usa sus reservas) y se copia a `src/Command/` igual que aquel. Lo usa `capture-issues-shots.mjs`.
- `seed-referrals.php` — script (no comando; se ejecuta con `php scripts/seed/seed-referrals.php` y las mismas
  variables de entorno que la aplicación) que siembra los destinos de expulsión: «Aula de convivencia» y «Aula de
  reflexión», el aula asignada a `roberto.guerrero` en la 2ª hora de «hoy», cinco partes con destino (una llegada y
  una ausencia ya anotadas), una sanción de tres días a la sala y dos semanas de visitas anteriores. Se ejecuta
  **después** de `tmp:seed-shots`. Lo usa `capture-referrals-shots.mjs` (manual y ficha
  `atender-expulsados.md`), que necesita `SHOTS_REPORT_ID`, `SHOTS_STUDENT_ID` y `SHOTS_CENTRE_ID`.
- `seed-teacher-replacement.php` — qué tienen la docente sustituida y su sustituto para la pantalla «Gestionar sustitución».
  La ejecuta el propio `capture-teacher-replacement-shots.mjs`, que por eso necesita las variables de entorno del servidor.
- `router-clock.php` + `index-clock.php` — router del servidor PHP integrado con el reloj de la aplicación fijado
  (`Clock::set(MockClock)`, variable `SHOTS_NOW`), para que «hoy» sea un día lectivo aunque se capture en fin de
  semana. Usar con `php -S ... -t public scripts/seed/router-clock.php`.

El procedimiento completo (BD desechable, plantillas de instantánea, CSS, correo anulado…) está en
[`skills/screenshots.md`](../../skills/screenshots.md).
