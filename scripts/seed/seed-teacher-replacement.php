<?php
// Siembra TEMPORAL para las capturas de las sustituciones entre docentes. La ejecuta `capture-teacher-replacement-shots.mjs`, con las
// mismas variables de entorno que el servidor, sobre una BD DESECHABLE con fixtures y `tmp:seed-shots` (ver README.md de esta carpeta):
//
//     php scripts/seed/seed-teacher-replacement.php antes     → qué tienen Beatriz (la sustituida) y Alfonso (el sustituto)
//     php scripts/seed/seed-teacher-replacement.php despues   → a Alfonso se le quita una guardia que había heredado y se le asigna otra
require dirname(__DIR__, 2) . '/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__, 2) . '/.env');
\Symfony\Component\Clock\Clock::set(new \Symfony\Component\Clock\MockClock(getenv('SHOTS_NOW') ?: '2026-10-05 09:30:00', getenv('APP_TIMEZONE') ?: 'Europe/Madrid'));
$kernel = new App\Kernel('dev', true);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine.orm.entity_manager');
use App\Entity\{EducationalCentre, Group, Teacher, TimeSlot};

$centre  = $em->getRepository(EducationalCentre::class)->findOneBy(['name' => 'IES Ada Lovelace']);
$year    = $centre->getActiveAcademicYear();
$teacher = static fn (string $username): Teacher => $em->getRepository(Teacher::class)->findOneBy(['username' => $username]);
$slot    = static fn (int $day, string $name): TimeSlot => $em->getRepository(TimeSlot::class)->findOneBy(['academicYear' => $year, 'dayOfWeek' => $day, 'name' => $name]);
$group   = static fn (string $name): Group => $em->createQuery('SELECT g FROM App\Entity\Group g JOIN g.course c WHERE c.academicYear = :y AND g.name = :n')
    ->setParameter('y', $year->getId(), 'uuid')->setParameter('n', $name)->getSingleResult();

$beatriz = $teacher('beatriz.alonso');
$alfonso = $teacher('alfonso.serrano');
if (($argv[1] ?? '') === 'despues') {
    $slot(3, '3ª hora')->removeGuard($alfonso);
    $slot(2, '2ª hora')->addGuard($alfonso);
} else {
    $centre->addCommitteeMember($beatriz);
    $slot(1, '2ª hora')->addGuard($beatriz);
    $slot(3, '3ª hora')->addGuard($beatriz);
    $group('1ºESO A')->addTeacher($beatriz, 'Matemáticas');
    $group('1ºESO B')->addTeacher($alfonso, 'Taller de lectura');
    $slot(4, '1ª hora')->addGuard($alfonso);
}
$em->flush();
echo "ok\n";
