<?php
// Siembra TEMPORAL para las capturas de los destinos de expulsión (manual, ficha y presentación). Se ejecuta sobre una BD
// DESECHABLE que ya tenga fixtures y `tmp:seed-shots` (ver README.md de esta carpeta):
//
//     DATABASE_URL=… MAILER_DSN=null://null php scripts/seed/seed-referrals.php
//
// Deja: «Aula de convivencia» y «Aula de reflexión» como destinos; al aula de convivencia asignado a roberto.guerrero en la 2ª hora del
// lunes 2026-10-05 («hoy»); cinco partes de hoy con destino (una llegada y una ausencia ya anotadas), uno hacia la otra aula, una sanción de
// tres días a la sala y dos semanas de visitas anteriores para el informe y la ficha del alumno.
require dirname(__DIR__, 2) . '/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__, 2) . '/.env');
$kernel = new App\Kernel('dev', true);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine.orm.entity_manager');
use App\Entity\{Communication, CommunicationMethod, CommunicationResult, EducationalCentre, GuardCoverage, GuardCoverageKind, GuardPost, GuardShift, IncidentReport, ReferralStatus, Sanction, SanctionMeasure, SanctionMeasureCategory, StudentReferral, Teacher, TasksCompletionStatus};

$centre = $em->getRepository(EducationalCentre::class)->findOneBy(['name' => 'IES Ada Lovelace']);
$year   = $centre->getActiveAcademicYear();
$room   = $em->getRepository(GuardPost::class)->findOneBy(['educationalCentre' => $centre, 'name' => 'Aula de convivencia']);
$room->setAcceptsReferrals(true);
$reflection = (new GuardPost())->setEducationalCentre($centre)->setName('Aula de reflexión')->setAcceptsReferrals(true)->setPosition(5);
$em->persist($reflection);

$guard = $em->getRepository(Teacher::class)->findOneBy(['username' => 'roberto.guerrero']);
$slot  = $em->createQuery('SELECT t FROM App\Entity\TimeSlot t WHERE t.academicYear = :y AND t.dayOfWeek = 0 AND t.name = :n')->setParameter('y', $year->getId(), 'uuid')->setParameter('n', '2ª hora')->getSingleResult();
$slot->addGuard($guard);
$day = new DateTimeImmutable('2026-10-05');
$cov = (new GuardCoverage($slot, $day, GuardCoverageKind::Post))->setGuardPost($room);
$em->persist($cov);
$em->persist(new GuardShift($cov, $guard, 55));

// Alumnado del curso activo con su grupo.
$rows  = $em->createQuery('SELECT s, g FROM App\Entity\Student s JOIN s.groups g JOIN g.course c WHERE c.academicYear = :y ORDER BY s.name.lastName')->setParameter('y', $year->getId(), 'uuid')->setMaxResults(40)->getResult();
$pairs = [];
foreach ($rows as $s) {
    foreach ($s->getGroups() as $g) {
        if ($g->getCourse()->getAcademicYear() === $year) {
            $pairs[] = [$s, $g];
            break;
        }
    }
}
$teachers = $em->getRepository(Teacher::class)->findBy([], null, 6);
$n        = 900;
$times    = ['08:50', '09:05', '09:20', '08:40', '09:10'];
$reports  = [];
foreach (array_slice($pairs, 0, 5) as $i => [$student, $group]) {
    $report = (new IncidentReport())->setAcademicYear($year)->setNumber(++$n)->setStudent($student)->setGroup($group)
        ->setRegisteredBy($teachers[$i % count($teachers)])->setOccurredAt(new DateTimeImmutable('2026-10-05 ' . $times[$i]))
        ->setDescription('<p>Interrumpe la clase.</p>')->setExpelledFromClass(true)->setReferralPost($room)
        ->setAssignedTasks($i % 2 === 0 ? "Ejercicios 3 a 7 de la página 45.\nResumen del tema en el cuaderno." : null);
    $em->persist($report);
    $reports[] = $report;
}
[$other, $otherGroup] = $pairs[5];
$em->persist((new IncidentReport())->setAcademicYear($year)->setNumber(++$n)->setStudent($other)->setGroup($otherGroup)->setRegisteredBy($teachers[0])
    ->setOccurredAt(new DateTimeImmutable('2026-10-05 09:00'))->setDescription('x')->setExpelledFromClass(true)->setReferralPost($reflection));

[$sanctioned, $sanctionedGroup] = $pairs[6];
$category = (new SanctionMeasureCategory())->setEducationalCentre($centre)->setName('Aula de convivencia (prueba)')->setPosition(9);
$measure  = (new SanctionMeasure())->setEducationalCentre($centre)->setCategory($category)->setName('Atención educativa en el aula de convivencia (1 a 3 días lectivos)')->setHasDateRange(true)->setReferralPost($room)->setPosition(0);
$sanction = (new Sanction())->setAcademicYear($year)->setStudent($sanctioned)->setGroup($sanctionedGroup)->setRegisteredBy($teachers[1])
    ->setDetails('Atención en el aula de convivencia')->setNoMeasureApplied(false)
    ->setEffectiveFrom($day)->setEffectiveTo(new DateTimeImmutable('2026-10-07'));
$sanction->addMeasure($measure);
$method = $em->getRepository(CommunicationMethod::class)->findOneBy(['educationalCentre' => $centre]);
$em->persist($category);
$em->persist($measure);
$em->persist($sanction);
$em->flush();
$comm = Communication::forSanction($sanction, $method, $teachers[1], new DateTimeImmutable('2026-10-02'), CommunicationResult::Notified);
$em->persist($comm);
$sanction->setNotifiedCommunication($comm);

// Hoy: el primero ya ha llegado (con sus tareas) y el segundo no se ha presentado; los demás siguen esperándose.
$arrived = (new StudentReferral($year, $reports[0]->getStudent(), $reports[0]->getGroup(), $room, $day, ReferralStatus::Present))
    ->setIncidentReport($reports[0])->setArrivedAt(new DateTimeImmutable('2026-10-05 09:02'))->setAttendedBy($guard)->setCreatedBy($guard);
$absent = (new StudentReferral($year, $reports[1]->getStudent(), $reports[1]->getGroup(), $room, $day, ReferralStatus::NoShow))
    ->setIncidentReport($reports[1])->setAttendedBy($guard)->setCreatedBy($guard);
$em->persist($arrived);
$em->persist($absent);

// Las dos semanas anteriores: visitas ya cerradas para el informe de ocupación y la ficha del alumno.
$history = ['2026-09-21', '2026-09-22', '2026-09-23', '2026-09-24', '2026-09-25', '2026-09-28', '2026-09-29', '2026-09-30', '2026-10-01', '2026-10-02'];
$notes   = [null, null, 'Ha trabajado bien durante toda la hora.', null, 'Ha estado inquieto; se ha negado a empezar las tareas.', null];
foreach ($history as $d => $date) {
    foreach ([0, 1, 2] as $k) {
        if (($d + $k) % 3 === 1) {
            continue; // no todos los días hay el mismo número
        }
        [$student, $group] = $pairs[($d * 2 + $k * 3) % 8];
        $post   = ($d + $k) % 5 === 0 ? $reflection : $room;
        $status = ($d + $k) % 7 === 3 ? ReferralStatus::NoShow : ReferralStatus::Left;
        $visit  = (new StudentReferral($year, $student, $group, $post, new DateTimeImmutable($date), $status))->setAttendedBy($guard)->setCreatedBy($guard);
        if ($status === ReferralStatus::Left) {
            $from = new DateTimeImmutable(sprintf('%s %02d:05', $date, 8 + $k));
            $visit->setArrivedAt($from)->setLeftAt($from->modify('+' . (25 + 7 * (($d + $k) % 5)) . ' minutes'))
                ->setTasksDone(($d + $k) % 3 === 0 ? TasksCompletionStatus::No : TasksCompletionStatus::Yes)
                ->setObservations($notes[($d + $k) % 6]);
        }
        $em->persist($visit);
    }
}
$em->flush();
echo "seed ok\n";
