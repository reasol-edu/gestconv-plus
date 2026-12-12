<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Absence;
use App\Entity\AcademicYear;
use App\Entity\Activity;
use App\Entity\ActivityAttachment;
use App\Entity\ActivityLog;
use App\Entity\CommunicationMethod;
use App\Entity\CommunicationResult;
use App\Entity\Communication;
use App\Entity\DailyNote;
use App\Entity\DailyNoteType;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GroupTeacher;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\IncidentBehavior;
use App\Entity\IncidentReport;
use App\Entity\LocationOption;
use App\Entity\ResourceBooking;
use App\Entity\ResourceBookingStatus;
use App\Entity\ResourceCategory;
use App\Entity\Sanction;
use App\Entity\SanctionMeasure;
use App\Entity\SchoolEvent;
use App\Entity\SharedResource;
use App\Entity\Student;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Repository\IncidentReportRepository;
use App\Service\SanctionTaskGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Uid\Uuid;

/**
 * TEMPORAL — datos de demostración para las capturas del manual, las fichas y la presentación
 * (scripts/capture-*.mjs). Se ejecuta tras migrate + fixtures (--append) sobre una BD desechable.
 * Las fechas se calculan alrededor de «hoy» (lunes 2026-10-05 por defecto) para que casen con el
 * reloj fijado en el router de capturas. No debe commitearse en src/Command: ver scripts/seed/.
 */
#[AsCommand(name: 'tmp:seed-shots', description: 'Siembra datos de demostración para las capturas (desechable).')]
final class TmpSeedShotsCommand extends Command
{
    private AcademicYear $year;
    private CommunicationMethod $method;
    /** @var list<IncidentBehavior> */
    private array $normal = [];
    private ?IncidentBehavior $serious = null;
    /** @var list<LocationOption> */
    private array $locations = [];
    private int $nextBehavior = 0;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SanctionTaskGenerator $taskGenerator,
        private readonly IncidentReportRepository $reports,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('today', null, \Symfony\Component\Console\Input\InputOption::VALUE_REQUIRED, 'Fecha «de hoy» (lunes lectivo)', '2026-10-05');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $today  = new \DateTimeImmutable((string) $input->getOption('today'));
        $centre = $this->em->getRepository(EducationalCentre::class)->findOneBy(['name' => 'IES Ada Lovelace']);
        \assert($centre instanceof EducationalCentre);
        $year = $centre->getActiveAcademicYear();
        \assert($year instanceof AcademicYear);
        $this->year = $year;

        $roberto = $this->teacher('roberto.guerrero');
        $beatriz = $this->teacher('beatriz.alonso');
        $carmen  = $this->teacher('carmen.diaz');
        $pedro   = $this->teacher('pedro.fernandez');
        $maria   = $this->teacher('mariajose.alvarez');
        $rafael  = $this->teacher('rafael.exposito');

        $method = $this->em->getRepository(CommunicationMethod::class)->findOneBy(['educationalCentre' => $centre, 'name' => 'Correo electrónico'])
            ?? $this->em->getRepository(CommunicationMethod::class)->findOneBy(['educationalCentre' => $centre]);
        \assert($method instanceof CommunicationMethod);
        $this->method = $method;

        foreach ($this->em->getRepository(IncidentBehavior::class)->findBy(['educationalCentre' => $centre, 'active' => true]) as $b) {
            if ($b->isSerious()) {
                $this->serious ??= $b;
            } else {
                $this->normal[] = $b;
            }
        }
        $this->locations = array_values($this->em->getRepository(LocationOption::class)->findBy(['educationalCentre' => $centre]));

        $groupA   = $this->group('1ºESO A');
        $groupB   = $this->group('1ºESO B');
        $groupBac = $this->group('1ºBachillerato');
        $groupDaw = $this->group('1ºDAW');
        $group2   = $this->group('2ºESO A');

        // Beatriz cotutora de 1ºESO A (puede notificar sus partes y sanciones); Roberto y Pedro dan clase allí.
        $groupA->addTutor($beatriz);
        $groupA->addTeacher($roberto, 'Matemáticas');
        // Rafael coordina las actividades del centro (perfil que se ve en la pantalla de perfiles).
        $centre->addActivityCoordinator($rafael);
        $groupA->addTeacher($pedro, 'Lengua Castellana');
        $groupBac->addTeacher($pedro, 'Lengua Castellana');
        $this->em->flush();

        $carla  = $this->student('Gil Cabrera', $groupA);
        $mario  = $this->students($groupA)[5];
        $marta  = $this->student('Rodríguez Navarro', $groupBac);
        $pablo  = $this->students($groupBac)[7];
        $others = [
            [$this->students($groupA)[9], $groupA], [$this->students($groupA)[12], $groupA],
            [$this->students($groupB)[2], $groupB], [$this->students($groupB)[8], $groupB],
            [$this->students($groupBac)[11], $groupBac], [$this->students($groupDaw)[3], $groupDaw],
            [$this->students($groupDaw)[6], $groupDaw], [$this->students($group2)[4], $group2],
        ];

        // ── Carla: sanción pendiente de notificar (R1, R2), dos partes sancionables (R3, R4) y un parte pendiente (R5)
        $r1 = $this->report($carla, $groupA, $roberto, '2026-09-21 10:05', 'El alumno se levantó de su sitio en varias ocasiones y molestó a sus compañeros.', true, $carmen, false);
        $r2 = $this->report($carla, $groupA, $beatriz, '2026-09-23 12:20', 'Insultó a un compañero durante el recreo y se negó a pedir disculpas.', true, $carmen, true);
        $r3 = $this->report($carla, $groupA, $roberto, '2026-09-28 09:10', 'Utilizó el teléfono móvil en clase tras ser advertido en dos ocasiones.', true, $carmen);
        $r4 = $this->report($carla, $groupA, $pedro, '2026-09-30 11:40', 'Amenazó a un compañero en el patio y le impidió el paso hacia la clase.', true, $carmen, true);
        $this->report($carla, $groupA, $beatriz, '2026-10-02 08:55', 'Llegó tarde por tercera vez esta semana y entró sin permiso al aula.', false);

        $s1 = $this->sanction($carla, $groupA, $carmen, [$r1, $r2], 'Se aplica una amonestación escrita y la realización de tareas en el aula de convivencia por la reiteración de conductas contrarias.', '2026-10-08', '2026-10-09', 'Aula de convivencia');
        $this->em->flush();
        $this->taskGenerator->generateFor($s1);

        // ── Mario: sanción ya notificada y vigente hoy (para guardias, calendario y tareas de roberto)
        $m1 = $this->report($mario, $groupA, $roberto, '2026-09-24 10:30', 'Agredió verbalmente a un profesor de guardia.', true, $carmen, true);
        $m2 = $this->report($mario, $groupA, $pedro, '2026-09-25 13:15', 'Se enfrentó al profesorado y abandonó el aula sin permiso.', true, $carmen);
        $s2 = $this->sanction($mario, $groupA, $carmen, [$m1, $m2], 'Expulsión del centro durante tres días lectivos con realización de tareas en casa.', '2026-10-05', '2026-10-07', 'Expulsión 3 días');
        $this->em->flush();
        $this->notifySanction($s2, $carmen);
        $tasks = $this->taskGenerator->generateFor($s2);
        foreach ($tasks as $task) {
            if ($task->getGroupTeacher()->getTeacher() === $beatriz) {
                $task->setDescription('Resumen del tema 3 y ejercicios 1 a 8.')->setCompletedAt(new \DateTimeImmutable('2026-10-02 12:00'));
            }
        }

        // ── Un alumno de 1ºESO B con una expulsión notificada que empieza el jueves (se ve en «Próximos días» del tablón)
        $lucas = $this->students($groupB)[5];
        $l1    = $this->report($lucas, $groupB, $beatriz, '2026-09-28 11:10', 'Agredió a un compañero durante el recreo.', true, $carmen, true);
        $l2    = $this->report($lucas, $groupB, $roberto, '2026-09-30 09:40', 'Se negó a salir del aula tras ser expulsado de clase.', true, $carmen);
        $s4    = $this->sanction($lucas, $groupB, $carmen, [$l1, $l2], 'Expulsión del centro durante dos días lectivos.', '2026-10-08', '2026-10-09', 'Expulsión 2 días');
        $this->em->flush();
        $this->notifySanction($s4, $carmen);

        // ── Marta (1ºBach): dos partes notificados y sancionables + uno pendiente; sanción antigua con seguimiento
        $this->report($marta, $groupBac, $roberto, '2026-09-22 09:50', 'Interrumpió la explicación de forma reiterada.', true, $carmen);
        $this->report($marta, $groupBac, $pedro, '2026-09-29 12:05', 'Faltó al respeto a la profesora delante del grupo.', true, $carmen, true);
        $this->report($marta, $groupBac, $roberto, '2026-10-01 10:00', 'Usó el móvil durante un examen.', false);
        $p1 = $this->report($pablo, $groupBac, $roberto, '2026-09-15 11:00', 'Deterioro intencionado del mobiliario del aula.', true, $carmen, true);
        $p2 = $this->report($pablo, $groupBac, $pedro, '2026-09-16 12:30', 'Reincidió en el mismo comportamiento tras ser amonestado.', true, $carmen);
        $s3 = $this->sanction($pablo, $groupBac, $carmen, [$p1, $p2], 'Reparación del daño causado y tarea de convivencia durante una semana.', '2026-09-21', '2026-09-25', 'Tareas de convivencia', '2026-09-18 11:00');
        $s3->setMeasuresEffective(true)->setFamilyClaimed(false)->setRegisteredInSeneca(true);
        $this->em->flush();
        $this->notifySanction($s3, $carmen);

        // ── Relleno: más partes (notificados y pendientes) para que listados y estadísticas tengan cuerpo
        $descs = [
            'No respetó el turno de palabra y provocó la risa del grupo.',
            'Salió del aula sin permiso durante la clase.',
            'Se negó a realizar la actividad y desafió al profesor.',
            'Escribió en la mesa y en la pared del aula.',
            'Empujó a un compañero en el pasillo entre clases.',
            'Estuvo hablando durante toda la sesión pese a los avisos.',
            'Llegó con retraso y sin justificante en varias ocasiones.',
            'Comió en clase y dejó el aula sucia.',
        ];
        $days = ['2026-09-17 09:05', '2026-09-18 10:20', '2026-09-22 13:00', '2026-09-24 08:45', '2026-09-25 11:55', '2026-09-29 09:30', '2026-09-30 12:40', '2026-10-01 13:10'];
        foreach ($others as $i => [$student, $group]) {
            $teacher = [$roberto, $beatriz, $pedro, $rafael][$i % 4];
            $this->report($student, $group, $teacher, $days[$i], $descs[$i], $i % 3 !== 0, $carmen, $i === 2);
        }
        $this->report($this->students($groupA)[20], $groupA, $roberto, '2026-10-02 10:15', 'Se negó a guardar el móvil y contestó de malas maneras.', false);
        $this->report($this->students($groupB)[14], $groupB, $beatriz, '2026-10-02 12:25', 'Molestó de forma continuada a un compañero.', false);

        // ── Notas diarias: dos retrasos previos de Carla (la tercera, en la captura, alcanza el umbral)
        $retraso = $this->em->getRepository(DailyNoteType::class)->findOneBy(['educationalCentre' => $centre, 'name' => 'Retraso a primera hora']);
        $movil   = $this->em->getRepository(DailyNoteType::class)->findOneBy(['educationalCentre' => $centre, 'name' => 'Uso del móvil']);
        \assert($retraso instanceof DailyNoteType && $movil instanceof DailyNoteType);
        foreach ([[$carla, $retraso, '2026-09-30 08:20'], [$carla, $retraso, '2026-10-02 08:25'], [$this->students($groupB)[2], $movil, '2026-10-01 11:00']] as [$s, $type, $at]) {
            $group = $s === $carla ? $groupA : $groupB;
            $this->em->persist((new DailyNote())->setAcademicYear($this->year)->setStudent($s)->setGroup($group)->setType($type)
                ->setRegisteredBy($roberto)->setOccurredAt(new \DateTimeImmutable($at))->setActive(true));
        }

        // ── Guardias y ausencias del día (lunes) con actividad y adjunto
        $slots = [];
        foreach ([['1ª hora', '08:15', '09:15', [$roberto, $carmen]], ['2ª hora', '09:15', '10:15', [$roberto, $rafael]], ['3ª hora', '10:15', '11:15', [$carmen, $rafael]]] as [$name, $from, $to, $guards]) {
            $slot = (new TimeSlot())->setAcademicYear($this->year)->setName($name)->setDayOfWeek((int) $today->format('N') - 1)
                ->setStartTime(new \DateTimeImmutable("2000-01-01 $from"))->setEndTime(new \DateTimeImmutable("2000-01-01 $to"));
            foreach ($guards as $g) {
                $slot->addGuard($g);
            }
            $this->em->persist($slot);
            $slots[] = $slot;
        }

        // Los puestos rotatorios de guardia (los de ejemplo del centro) se habilitan en los tres tramos; la 2ª hora lleva además a Carmen y un
        // histórico de lunes anteriores (Roberto 60 min y Carmen 30 en la Biblioteca, Rafael ninguno) para que el ranking tenga qué ordenar.
        $posts = $this->em->getRepository(GuardPost::class)->findBy(['educationalCentre' => $centre], ['position' => 'ASC']);
        foreach ($slots as $slot) {
            foreach ($posts as $post) {
                $slot->addGuardPost($post);
            }
        }
        $slots[1]->addGuard($carmen);
        if (isset($posts[1])) {
            foreach ([['2026-09-14', $roberto, 55], ['2026-09-21', $roberto, 5], ['2026-09-28', $carmen, 30]] as [$day, $teacher, $minutes]) {
                $coverage = (new GuardCoverage($slots[1], new \DateTimeImmutable($day), GuardCoverageKind::Post))->setGuardPost($posts[1]);
                $this->em->persist($coverage);
                $this->em->persist(new GuardShift($coverage, $teacher, $minutes));
            }
        }
        $this->em->flush();

        $pedroGt = $this->groupTeacher($groupA, $pedro);
        $mariaGt = $this->groupTeacher($groupBac, $pedro);
        $abs1    = (new Absence())->setTeacher($pedro)->setAcademicYear($this->year)->setStartDate($today)->setEndDate($today);
        $this->em->persist($abs1);
        $act1 = (new Activity())->setAbsence($abs1)->setDate($today)->setTimeSlot($slots[0])
            ->setDescription('<p>Ejercicios del tema 4, páginas 32 y 33. Corregir en la próxima clase.</p>')->setClassroom('8')->addSubject($pedroGt);
        $abs1->addActivity($act1);
        $this->em->persist($act1);
        $this->em->flush();
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/MediaBox[0 0 200 200]/Parent 2 0 R>>endobj\ntrailer<</Root 1 0 R>>";
        $this->em->persist(new ActivityAttachment($act1, 'ejercicios-tema-4.pdf', 'application/pdf', \strlen($pdf), $pdf));
        $act2 = (new Activity())->setAbsence($abs1)->setDate($today)->setTimeSlot($slots[1])
            ->setDescription('<p>Lectura del capítulo 2 y resumen de media página.</p>')->setClassroom('3')->addSubject($mariaGt);
        $abs1->addActivity($act2);
        $this->em->persist($act2);
        $abs2 = (new Absence())->setTeacher($maria)->setAcademicYear($this->year)->setStartDate($today)->setEndDate($today->modify('+1 day'));
        $this->em->persist($abs2);

        // ── Actividades del centro (calendario, tablón y listados)
        $types = [];
        foreach ($this->em->getRepository(\App\Entity\SchoolEventType::class)->findBy(['educationalCentre' => $centre]) as $type) {
            $types[$type->getName()] = $type;
        }
        foreach ([
            ['Reunión de claustro', '2026-10-07', '16:00', '17:30', true, [], 'Otros', 'Sala de profesorado', null, $carmen],
            ['Visita a la biblioteca municipal', '2026-10-06', '10:15', '11:15', false, [$groupA], 'Complementaria', 'Biblioteca municipal', 'Lengua Castellana', $pedro],
            ['Excursión a la Sierra de Aracena', '2026-10-15', '08:30', '15:00', false, [$groupA, $groupB], 'Extraescolar', 'Sierra de Aracena', 'Geografía e Historia', $rafael],
            ['Elecciones de delegados', '2026-10-20', '11:30', '12:30', true, [], 'Complementaria', 'Aulas de tutoría', 'Orientación', $beatriz],
        ] as [$name, $date, $from, $to, $general, $groups, $typeName, $location, $department, $coordinator]) {
            $event = (new SchoolEvent())->setAcademicYear($this->year)->setName($name)->setDate(new \DateTimeImmutable($date))
                ->setStartTime(new \DateTimeImmutable("2000-01-01 $from"))->setEndTime(new \DateTimeImmutable("2000-01-01 $to"))->setGeneral($general)
                ->setType($types[$typeName] ?? null)->setLocation($location)->setOrganizingDepartment($department)->setCoordinator($coordinator)
                ->setCreatedBy($carmen);
            foreach ($groups as $g) {
                $event->addGroup($g);
            }
            // La excursión lleva alumnado asociado de sus dos grupos (ficha e informe PDF de la actividad).
            if ($name === 'Excursión a la Sierra de Aracena') {
                foreach ([...array_slice($this->students($groupA), 0, 5), ...array_slice($this->students($groupB), 0, 3)] as $student) {
                    $event->addStudent($student);
                }
            }
            $this->em->persist($event);
        }
        // Una actividad en borrador: solo aparece en el listado de gestión.
        $this->em->persist((new SchoolEvent())->setAcademicYear($this->year)->setName('Jornada de puertas abiertas')->setDate(new \DateTimeImmutable('2026-11-12'))
            ->setStartTime(new \DateTimeImmutable('2000-01-01 17:00'))->setEndTime(new \DateTimeImmutable('2000-01-01 19:00'))->setGeneral(true)
            ->setType($types['Otros'] ?? null)->setLocation('Salón de actos')->setCoordinator($carmen)->setCreatedBy($carmen)->setDraft(true));

        // ── Registro de actividad: una entrada de cada forma que muestra la lista legible
        $admin = $this->teacher('admin');
        $log = [
            ['session.login', $roberto, null],
            ['incident_report.created', $roberto, ['entityId' => $r3->getId()->toRfc4122(), 'studentId' => $carla->getId()->toRfc4122(), 'groupId' => $groupA->getId()->toRfc4122(), 'number' => $r3->getNumber()]],
            ['incident_report.updated', $beatriz, ['entityId' => $r2->getId()->toRfc4122(), 'changes' => ['description' => ['before' => 'Insultó a un compañero.', 'after' => 'Insultó a un compañero durante el recreo.'], 'expelledFromClass' => ['before' => false, 'after' => true]]]],
            ['communication.registered', $carmen, ['entityId' => $r3->getId()->toRfc4122(), 'reportId' => $r3->getId()->toRfc4122(), 'method' => 'Correo electrónico', 'result' => 'notified']],
            ['sanction.created', $carmen, ['entityId' => $s2->getId()->toRfc4122(), 'studentId' => $mario->getId()->toRfc4122(), 'groupId' => $groupA->getId()->toRfc4122(), 'reportIds' => [$m1->getId()->toRfc4122(), $m2->getId()->toRfc4122()], 'taskCount' => 3]],
            ['student.imported', $carmen, ['created' => 12, 'updated' => 3, 'skipped' => 1]],
            ['teacher.created', $admin, ['entityId' => $pedro->getId()->toRfc4122(), 'username' => 'pedro.fernandez']],
            ['absence.created', $pedro, ['entityId' => $abs1->getId()->toRfc4122()]],
        ];
        $minute = 0;
        foreach ($log as [$action, $user, $data]) {
            $this->em->persist(new ActivityLog($today->modify('-1 day')->setTime(18, 30 + $minute++), '192.168.1.' . (20 + $minute), $action, $user, null, $this->year, $data));
        }

        $this->seedBookings($centre, $today, $slots, [
            'roberto' => $roberto, 'beatriz' => $beatriz, 'carmen' => $carmen, 'pedro' => $pedro, 'maria' => $maria, 'rafael' => $rafael,
        ], ['A' => $groupA, 'B' => $groupB, 'Bac' => $groupBac, 'Daw' => $groupDaw]);

        $this->em->flush();
        $output->writeln('Datos de demostración sembrados.');

        return Command::SUCCESS;
    }

    /**
     * Reservas de recursos compartidos: dos categorías (una con validación), sus recursos y reservas en la semana de «hoy»
     * y en las siguientes, con una serie semanal y varias solicitudes pendientes. Los tramos del lunes ya existen; se crean
     * los de martes a viernes con los mismos nombres y horas.
     *
     * @param list<TimeSlot>         $mondaySlots
     * @param array<string, Teacher> $t
     * @param array<string, Group>   $g
     */
    private function seedBookings(EducationalCentre $centre, \DateTimeImmutable $today, array $mondaySlots, array $t, array $g): void
    {
        $byDay = [0 => $mondaySlots];
        foreach ([1, 2, 3, 4] as $day) {
            foreach ([['1ª hora', '08:15', '09:15'], ['2ª hora', '09:15', '10:15'], ['3ª hora', '10:15', '11:15']] as [$name, $from, $to]) {
                $slot = (new TimeSlot())->setAcademicYear($this->year)->setName($name)->setDayOfWeek($day)
                    ->setStartTime(new \DateTimeImmutable("2000-01-01 $from"))->setEndTime(new \DateTimeImmutable("2000-01-01 $to"));
                $this->em->persist($slot);
                $byDay[$day][] = $slot;
            }
        }

        $dependencias = (new ResourceCategory())->setEducationalCentre($centre)->setName('Dependencias')->setColor('#2563eb')->addManager($t['rafael']);
        $carros       = (new ResourceCategory())->setEducationalCentre($centre)->setName('Carros de portátiles')->setColor('#16a34a')
            ->setRequiresApproval(true)->setMaxAdvanceDays(30)->addManager($t['beatriz']);
        $this->em->persist($dependencias);
        $this->em->persist($carros);
        $res = [];
        foreach ([
            ['inf1', $dependencias, 'Aula de informática 1', 'Planta 2'],
            ['inf2', $dependencias, 'Aula de informática 2', 'Planta 2'],
            ['salon', $dependencias, 'Salón de actos', 'Planta baja'],
            ['carro1', $carros, 'Carro de portátiles 1', 'Conserjería'],
            ['carro2', $carros, 'Carro de portátiles 2', 'Conserjería'],
        ] as [$key, $category, $name, $location]) {
            $res[$key] = (new SharedResource())->setCategory($category)->setName($name)->setLocation($location);
            $this->em->persist($res[$key]);
        }
        $this->em->flush();

        $book = function (string $resource, string $who, int $dayOffset, array $slotIdx, array $groups, string $description = '', ResourceBookingStatus $status = ResourceBookingStatus::Approved, ?Uuid $series = null) use ($res, $t, $today, $byDay): void {
            $date = $today->modify("+$dayOffset days");
            $day  = (int) $date->format('N') - 1;
            $booking = (new ResourceBooking())->setAcademicYear($this->year)->setResource($res[$resource])->setTeacher($t[$who])->setDate($date)
                ->setTimeSlots(array_map(static fn (int $i): TimeSlot => $byDay[$day][$i], $slotIdx))->setGroups($groups)
                ->setDescription($description !== '' ? $description : null)->setStatus($status)->setSeriesId($series);
            $this->em->persist($booking);
        };

        // Semana de «hoy» (lunes)
        $book('inf1', 'roberto', 0, [0, 1], [$g['A']], 'Práctica de hojas de cálculo');
        $book('carro1', 'pedro', 0, [2], [$g['Bac']], 'Comentario de texto en línea', ResourceBookingStatus::Pending);
        $book('salon', 'rafael', 1, [1, 2], [], 'Charla de orientación académica');
        $book('inf2', 'beatriz', 1, [0], [$g['B']]);
        $book('inf1', 'carmen', 2, [1], [$g['Daw']], 'Instalación de entornos de desarrollo');
        $book('carro2', 'roberto', 2, [0], [$g['A']]);
        $book('inf1', 'pedro', 3, [0, 1], [$g['Bac']]);
        $book('carro1', 'maria', 3, [2], [$g['B']], 'Evaluación inicial', ResourceBookingStatus::Pending);
        $book('salon', 'carmen', 4, [0, 1, 2], [], 'Jornada de convivencia');
        // Serie semanal de los lunes
        $series = Uuid::v7();
        foreach ([0, 7, 14, 21] as $offset) {
            $book('inf2', 'roberto', $offset, [1], [$g['A']], 'Taller de programación', ResourceBookingStatus::Approved, $series);
        }
        // Semanas siguientes
        $book('carro2', 'beatriz', 8, [0], [$g['B']], '', ResourceBookingStatus::Pending);
        $book('salon', 'rafael', 10, [1, 2], [], 'Reunión con familias');
        $book('inf1', 'pedro', 9, [2], [$g['Bac']]);
        $book('inf1', 'carmen', 16, [0, 1], [$g['Daw']]);
        $book('carro1', 'pedro', 17, [1], [$g['A']]);
    }

    private function teacher(string $username): Teacher
    {
        $t = $this->em->getRepository(Teacher::class)->findOneBy(['username' => $username]);
        \assert($t instanceof Teacher, $username);

        return $t;
    }

    private function group(string $name): Group
    {
        foreach ($this->em->getRepository(Group::class)->findBy(['name' => $name]) as $g) {
            if ($g->getCourse()->getAcademicYear() === $this->year) {
                return $g;
            }
        }
        throw new \RuntimeException("Grupo no encontrado: $name");
    }

    /** @return list<Student> */
    private function students(Group $group): array
    {
        $students = $group->getStudents()->toArray();
        usort($students, static fn (Student $a, Student $b): int => [$a->getName()->getLastName(), $a->getName()->getFirstName()] <=> [$b->getName()->getLastName(), $b->getName()->getFirstName()]);

        return $students;
    }

    private function student(string $lastName, Group $group): Student
    {
        foreach ($this->students($group) as $s) {
            if (str_starts_with($s->getName()->getLastName(), $lastName)) {
                return $s;
            }
        }
        throw new \RuntimeException("Estudiante no encontrado: $lastName");
    }

    private function groupTeacher(Group $group, Teacher $teacher): GroupTeacher
    {
        foreach ($group->getTeacherAssignments() as $gt) {
            if ($gt->getTeacher() === $teacher) {
                return $gt;
            }
        }
        throw new \RuntimeException('GroupTeacher no encontrado');
    }

    private function report(Student $student, Group $group, Teacher $by, string $at, string $text, bool $notified, ?Teacher $notifier = null, bool $serious = false): IncidentReport
    {
        $behavior = $serious && $this->serious !== null ? $this->serious : $this->normal[$this->nextBehavior++ % \count($this->normal)];
        $report   = (new IncidentReport())
            ->setAcademicYear($this->year)
            ->setNumber($this->reports->nextNumberForYear($this->year))
            ->setStudent($student)->setGroup($group)->setRegisteredBy($by)
            ->setOccurredAt(new \DateTimeImmutable($at))
            ->setDescription('<p>' . $text . '</p>')
            ->setExpelledFromClass($serious);
        if ($this->locations !== []) {
            $report->setLocation($this->locations[$this->nextBehavior % \count($this->locations)]);
        }
        $report->addBehavior($behavior);
        $this->em->persist($report);
        $this->em->flush();

        if ($notified) {
            $comm = Communication::forIncidentReport($report, $this->method, $notifier ?? $by, new \DateTimeImmutable($at . ' +1 day'), CommunicationResult::Notified, 'Se informa a la familia por correo electrónico.');
            $this->em->persist($comm);
            $report->setNotifiedCommunication($comm);
            $this->em->flush();
        }

        return $report;
    }

    /** @param list<IncidentReport> $reports */
    private function sanction(Student $student, Group $group, Teacher $by, array $reports, string $details, ?string $from, ?string $to, ?string $label = null, string $createdAt = '2026-10-02 12:30'): Sanction
    {
        $measure = null;
        foreach ($this->em->getRepository(SanctionMeasure::class)->findBy(['educationalCentre' => $this->year->getEducationalCentre()]) as $candidate) {
            if ($candidate->hasDateRange() === ($from !== null)) {
                $measure = $candidate;
                break;
            }
        }
        $s = (new Sanction())->setAcademicYear($this->year)->setStudent($student)->setGroup($group)->setRegisteredBy($by)
            ->setDetails('<p>' . $details . '</p>')->setNoMeasureApplied($measure === null);
        if ($measure instanceof SanctionMeasure) {
            $s->addMeasure($measure);
        }
        if ($from !== null) {
            $s->setEffectiveFrom(new \DateTimeImmutable($from))->setEffectiveTo(new \DateTimeImmutable((string) $to))->setCalendarLabel($label);
        }
        (new \ReflectionProperty($s, 'createdAt'))->setValue($s, new \DateTimeImmutable($createdAt));
        $this->em->persist($s);
        foreach ($reports as $r) {
            $r->setSanction($s);
            $s->getReports()->add($r);
        }
        $this->em->flush();

        return $s;
    }

    private function notifySanction(Sanction $s, Teacher $by): void
    {
        $comm = Communication::forSanction($s, $this->method, $by, new \DateTimeImmutable('2026-10-02 12:00'), CommunicationResult::Notified, 'Se informa a la familia de la sanción.');
        $this->em->persist($comm);
        $s->setNotifiedCommunication($comm);
        $this->em->flush();
    }
}
