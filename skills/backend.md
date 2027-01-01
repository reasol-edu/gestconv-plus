# GestConv+ — backend services, security, and async

*Read this file before touching a Security Voter (`src/Security/Voter/`), a
Messenger message/handler (`src/Message/`, `src/MessageHandler/`), an
`EventSubscriber`, the settings-resolution service (`AppSettings`), PDF
generation (`PdfRenderer`), routes with ids, imports, filters or email
notifications.*

## Settings resolution precedence (`AppSettings`)

`src/Service/AppSettings.php`'s resolution methods (`get`, `getForCentre`,
`getForTeacher`, `getForTeacherInCentre`, `getGlobal`, `getFileForCentre`, the
internal `load()`) each hand-implement the **same** precedence chain: a
**locked** value at a higher level (global > centre > teacher) always wins
outright over any lower level, and only when nothing relevant is locked does the
most specific *unlocked* value apply, falling back to the setting definition's
default. There's no shared helper enforcing this — any new resolution method
(a new scope, or a new value type alongside the existing file-valued settings)
must replicate this exact `match(true)` order. Copy an existing method rather
than improvising; a subtly different order silently breaks lock semantics.

## Security voters (`src/Security/Voter/`)

Every voter follows the same check order in `voteOnAttribute()`, by convention
only — there's no shared base class enforcing it, so copy an existing voter
(e.g. `SanctionVoter`) rather than writing the order from scratch:

1. Global admin (`$user->isAdmin()`) short-circuits to `true` first.
2. Centre-level admin/committee-member membership short-circuits next.
3. Only then does subject-specific logic run (ownership, tutoring, notification
   settings…).

Some attributes are **deliberately** hardcoded to always deny — e.g.
`SanctionVoter`'s `EDIT`/`DELETE` return `false` unconditionally because a
sanction becomes immutable once notified (only `EDIT_FOLLOWUP`'s narrow fields
stay editable). Don't "complete" a voter attribute that looks unimplemented
without first confirming the underlying business rule actually changed.

## Async email and Messenger routing

`config/packages/messenger.yaml` routes `SendEmailMessage` to the `async`
transport for every transactional email (report/sanction notifications,
tutorship, verification) **except password reset**, which is sent synchronously
outside the bus on purpose — the reset token is only valid 1h and can't wait on
a queue. `when@test` forces `SendEmailMessage` routing to `sync`. This is the
actual root cause behind the "double `MessageEvent` (queued + sent)" testing
gotcha in `testing.md` — cross-reference it there if you hit that again.

## Tenant context and admin/centre routes (`TenantContextSubscriber`)

`TenantContextSubscriber` skips the "must have a centre selected" redirect for
any route name starting with `app_admin` or `app_centre` (they resolve their
centre from the URL `{id}` path parameter via a value resolver, not session
state) plus a small `EXCLUDED_ROUTES` allowlist (login, centre selection,
profile). A teacher with access to exactly one centre gets it auto-selected
silently on first request; a session pointing at a since-deleted centre is
cleared rather than treated as an error. **When adding a new admin/centre-hub
controller, don't assume `TenantContext::getSelectedCentre()` is populated** —
it deliberately isn't for these routes.

## Order of the `kernel.request` listeners

The app's request listeners form a chain (firewall → invalid ids, maintenance,
oversized uploads → idle session → kiosk → centre → non-teaching staff →
disabled sections → forced password change → 2FA enrolment). Each one declares
its place with `#[AsEventListener(before: …, after: …)]`, naming the neighbour,
**never with a numeric priority**: the container works the numbers out and fails
to compile if the constraints contradict each other. The first listener that sets
a response stops the rest. After adding or moving one, check the result with
`php bin/console debug:event-dispatcher kernel.request`.

## Twig functions and filters (`src/Twig/`)

Declare them with `#[AsTwigFunction]` / `#[AsTwigFilter]` on a public method of a
plain class (no `AbstractExtension`, no `getFunctions()`): Symfony then creates
the class, and the services it needs, only when a template calls it.

## CSRF checks in controllers

They are written as `isCsrfTokenValid()` in the action, not with
`#[IsCsrfTokenValid]`: most token ids depend on a route parameter
(`'delete_sanction_' . $id`), and the attribute can only express that with a
string expression or with a closure, which needs PHP 8.5 (the Docker image runs
8.4). Revisit when the minimum PHP version goes up.

## Route ids are UUIDs (`InvalidRouteIdSubscriber`)

Every route parameter named `id` or ending in `Id` (`{centreId}`, `{attachmentId}`…)
is treated as a UUID: `InvalidRouteIdSubscriber` answers 404 when the value
isn't one (same check as Doctrine's `uuid` type, `Uuid::fromString`), instead of
letting the repository query fail with a 500. **A parameter that isn't a UUID
must be named something else** (e.g. `{messageNumber}` for the numeric ids of
failed Messenger messages). `InvalidRouteIdTest` guards explicit requirements,
but an unrestricted `{id}` that receives an int would silently 404.

## Who sees all the conduct data (`grantsFullConductAccess`)

Administrators (global or of the centre), the coexistence committee and
counsellors see every report, sanction and communication of the centre; anyone
else only sees what they registered and what belongs to the groups they tutor.
That rule lives in `EducationalCentre::grantsFullConductAccess()` and, for
queries, in `ConductVisibilityTrait::restrictToViewer()` (repositories of
reports, sanctions and sanction tasks). Use them rather than re-listing the
roles. Voters keep their own per-attribute rules (e.g. notifying a sanction
does **not** include counsellors).

## Imports with a preview (`PendingImportStore`)

The four imports that show a preview before applying (students, teachers,
programme offer, issue settings) keep the uploaded file with
`PendingImportStore` between both steps: folder 0700 / files 0600, a UUID bound
to the session, one-hour expiry (measured with `time()`, not the app clock,
because it is compared with `filemtime`) and a purge every 15 minutes
(`PurgePendingImportsMessage`). Seneca CSVs contain minors' and families'
personal data — never write them anywhere else.

## Dates typed in filters (`DateInput`)

Filter and range inputs are read with `DateInput::parse()` (only the browser
formats `Y-m-d` and `Y-m-d\TH:i`, nothing relative like "tomorrow"); an "until"
on a datetime column uses `DateInput::exclusiveEnd()` with `<`, so the whole
day/minute written is included.

## Email notifications (`EmailDelivery`)

`EmailDelivery` does the sending common to every notifier (per-teacher
"receive" settings, daily digest, subject prefix, email log). The notifiers only
decide recipients and content: `IncidentEmailNotifier` (reports, sanctions,
tasks, daily-note threshold), `ResourceBookingNotifier`, `IssueNotifier`.

## Edit forms keep what was typed

A "new" and an "edit" page share their form partial and read every value from a
`formData` array built by the form's DTO: `blank()` for "new",
`fromReport()`/`fromSanction()` for the first load of "edit", and `fromRequest()`
after a failed submit — never from the entity directly, or a validation error
throws away what the user typed (see `IncidentReportFormData`,
`SanctionFormData`).

## PDF generation (`PdfRenderer`)

The incident report and sanction PDFs are composed by `Pdf\IncidentReportPdf` and
`Pdf\SanctionPdf`, used both by the download and by the email attachment — don't
build them again elsewhere. Names in documents and lists use
`PersonName::sortable()` («Apellidos, Nombre») or `full()` («Nombre Apellidos»).

`PdfRenderer::applyDocTemplate()` writes the centre's configured PDF background
template (stored as bytes via the generic file-storage pattern, see
`database.md`) to a temp file (`tempnam()`) before calling mPDF's
`SetDocTemplate()`, because mPDF's API needs a real filesystem path, not raw
bytes — and cleans it up in a `finally` block. Any new PDF feature that reuses
mPDF templates must follow the same temp-file-then-unlink pattern rather than
trying to pass content directly.

## Substitutions and accumulated guard time (`TeacherSubstitution`)

`TeacherReplacement::start()`/`end()` record who replaces whom and what was added, so ending it removes that and only
that. Guard shifts are **never rewritten**: `GuardAccumulation` works out, from the substitutions, who each shift counts
for on a given date. Order candidates with `GuardAccumulation`, not with `GuardShiftRepository::accumulated()` directly;
the guard report uses the raw shifts on purpose (who actually did each one).

Substitutions are a **stack per post** (`SubstitutionStacks`): `replaced` is always the holder of the post, and whoever
arrived last does the job. If Nico replaces Ana and then Quim replaces Nico, both rows say Ana. When someone comes back,
everyone who arrived after them leaves (`above()`); when someone in the middle leaves the year, only their own rows end. If
Nico also had something of his own, that is another post (his), and Quim takes it too with a second row. Never point a row at
the previous substitute: ask `below()`/`over()` who directly replaces whom. Rows are ordered by id (UUID v7). No method of
`TeacherReplacement` flushes and all of them query the database: **flush between two calls that depend on each other**,
inside a transaction with a pessimistic lock on the year.

- **General roles are not inherited** (centre admins = «equipo directivo», global admin). `profile:admin` is still understood
  when withdrawing, because older substitutions did copy it; it moves to the substitute's other open substitution if that
  one replaces a centre admin too (older versions only recorded it in the first).
- **A substitution belongs to one academic year**: activating another one ends those still open (`endAll()`), because the copied
  profiles belong to the centre and would otherwise stay with the substitute. Those left open by versions up to 1.49.0 are ended
  overnight (`EndPastSubstitutionsHandler`); a profile the substitute also needs in the active year moves to that substitution.
- **`inherited` is what was given, not what is left**: if something is taken away by hand during the substitution the key stays,
  so the earlier guard shifts still count for the holder and calling `start()` again doesn't give it back (it returns how many
  things as `withheld`). What the substitute no longer has is worked out by comparing it with their current assignments.
- **`own`** is a snapshot of what the substitute had when they started, so «assigned meanwhile» is current − `inherited` − `own` (null in
  rows created before that column: unknown, never guessed). `ending()` computes what there is to decide and `end()` only accepts what
  `ending()` offers: what passes to whoever returns, what they lose too, and which substitutes leave the year
  (`removeTeacher()`, never disabling the account: it may be in use at another centre). Passing something = adding it to the
  returner and to `inherited`, so withdrawal and guard attribution need no special case.
- `endedOn` is the day they return, not the day it was recorded; it can be before `startsOn` (someone who arrived later never
  covered them).
- `changeStart()` corrects the date without touching any assignment. `breakdown()` feeds the «Gestionar sustitución» page.
- **A substituted teacher counts as covered on those days**, whatever the absence's `hasSubstitute` says: `AbsenceRepository` and
  `ActivityRepository` leave them out day by day, the calendar gets `UncoveredAbsence` stretches, and `AbsenceCover` (Twig:
  `absence_covered()`) says whether a whole absence is covered. Don't check `hasSubstitute()` on its own.
- **One sanction task per subject**: `SanctionTaskMover` hands pending tasks to whoever starts teaching and all of them back when they
  stop (blank duplicates are merged, and if both wrote something nothing is lost: the substitute keeps the subject).
  Generating and refreshing tasks goes through `SubstitutionStacks::taught()`, not through the group's raw assignments.
- **After waiting for the lock, check the year is still the active one** (`EducationalCentreRepository::isActiveYear()`, which
  asks the database): the entity in memory was read before waiting.
- **Whatever deletes a teacher must end their open substitutions first** (`TeacherController::endSubstitutionsOf()`): the row,
  with the record of what to take away, is deleted in cascade.
- **Lock the year before loading its substitutions**: Doctrine doesn't refresh the ones already in memory, so one that someone
  else ended while waiting would still look open. Look for the years first (`findYearsWithOpenInvolving()`), outside the
  transaction: with MySQL's isolation level its first plain read fixes what the rest will see.
