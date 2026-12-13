<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\CalendarFeedToken;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GuardCoverage;
use App\Entity\GuardCoverageKind;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\PersonName;
use App\Entity\SchoolEvent;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use App\Repository\CalendarFeedTokenRepository;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** El calendario personal suscribible: el contenido del .ics y la gestión de su dirección. Hoy es el miércoles 10 de enero de 2024. */
final class CalendarFeedControllerTest extends ControllerTestCase
{
    use ClockSensitiveTrait;

    private EducationalCentre $centre;
    private AcademicYear $year;
    private Teacher $teacher;
    private Teacher $other;
    private Group $group;
    private string $previousTimezone;

    protected function setUp(): void
    {
        self::mockTime('2024-01-10 09:30:00');
        parent::setUp();
        $this->previousTimezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Madrid');

        $this->centre = (new EducationalCentre())->setCode('60' . substr(md5(uniqid('', true)), 0, 6))->setName('IES Ada, Lovelace')->setCity('Sevilla');
        $this->year   = (new AcademicYear())->setName('2023-2024')->setEducationalCentre($this->centre);
        $this->year->setDates(new \DateTimeImmutable('2023-09-15'), new \DateTimeImmutable('2024-06-30'));
        $this->centre->setActiveAcademicYear($this->year);
        $course      = (new Course())->setName('1º ESO')->setAcademicYear($this->year);
        $this->group = (new Group())->setName('1ºA')->setCourse($course);

        $this->teacher = $this->makeTeacher('Nora', 'Docente');
        $this->other   = $this->makeTeacher('Otro', 'Docente');
        $this->teacher->addAcademicYear($this->year);
        $this->other->addAcademicYear($this->year);
        $this->persist($this->centre, $this->year, $course, $this->group, $this->teacher, $this->other);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->previousTimezone);
        parent::tearDown();
    }

    private function makeTeacher(string $first, string $last): Teacher
    {
        return (new Teacher(new PersonName($first, $last)))->setUsername(strtolower($first) . substr(md5(uniqid('', true)), 0, 6));
    }

    private function event(string $name, string $date, bool $general = true, bool $draft = false): SchoolEvent
    {
        $event = (new SchoolEvent())->setAcademicYear($this->year)->setName($name)->setDate(new \DateTimeImmutable($date))
            ->setStartTime(new \DateTimeImmutable('10:00'))->setEndTime(new \DateTimeImmutable('12:30'))
            ->setGeneral($general)->setDraft($draft);
        $this->persist($event);

        return $event;
    }

    private function subscribe(Teacher $teacher): CalendarFeedToken
    {
        $feed = new CalendarFeedToken($teacher, $this->centre, new \DateTimeImmutable());
        $this->persist($feed);

        return $feed;
    }

    private function fetch(CalendarFeedToken $feed): string
    {
        $this->client->request('GET', '/calendario/feed/' . $feed->getToken() . '.ics');
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    public function testTheFeedListsTheTeachersEventsAndGuardsWithoutALogin(): void
    {
        $event = $this->event('Salida; al museo, con lluvia', '2024-01-24');
        $event->setLocation('Museo, sala 2')->setDescription('<p>Llevar <strong>bocadillo</strong></p><p>Y agua</p>');
        $slot = (new TimeSlot())->setName('3ª')->setDayOfWeek(2)->setStartTime(new \DateTimeImmutable('10:15'))->setEndTime(new \DateTimeImmutable('11:10'))->setAcademicYear($this->year);
        $post = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setPosition(0);
        $this->persist($slot, $post);
        $coverage = (new GuardCoverage($slot, new \DateTimeImmutable('2024-01-17'), GuardCoverageKind::Post))->setGuardPost($post);
        $this->persist($coverage, new GuardShift($coverage, $this->teacher, 55));
        $feed = $this->subscribe($this->teacher);

        $body = $this->fetch($feed);

        self::assertStringStartsWith('text/calendar', (string) $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString("BEGIN:VCALENDAR\r\n", $body);
        self::assertStringContainsString('X-WR-CALNAME:GestConv+ · IES Ada\, Lovelace', $body);
        // 10:00 en Madrid (invierno) son las 09:00 UTC.
        self::assertStringContainsString("DTSTART:20240124T090000Z\r\n", $body);
        self::assertStringContainsString("DTEND:20240124T113000Z\r\n", $body);
        self::assertStringContainsString('SUMMARY:Salida\; al museo\, con lluvia', $body);
        self::assertStringContainsString('LOCATION:Museo\, sala 2', $body);
        self::assertStringContainsString('Llevar bocadillo\nY agua', $body);
        self::assertStringContainsString('UID:event-' . $event->getId()->toRfc4122() . '@gestconv-plus', $body);
        // La guardia: 10:15 → 09:15 UTC.
        self::assertStringContainsString("DTSTART:20240117T091500Z\r\n", $body);
        self::assertStringContainsString('SUMMARY:Guardia: Biblioteca', $body);
        self::assertSame(2, substr_count($body, 'BEGIN:VEVENT'));
    }

    public function testOnlyWhatTheTeacherSeesAppears(): void
    {
        $this->event('General', '2024-02-01');
        $this->event('Borrador', '2024-02-02', draft: true);
        $this->event('De otro grupo', '2024-02-03', general: false)->addGroup($this->group);
        $slot = (new TimeSlot())->setName('3ª')->setDayOfWeek(2)->setStartTime(new \DateTimeImmutable('10:15'))->setEndTime(new \DateTimeImmutable('11:10'))->setAcademicYear($this->year);
        $post = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setPosition(0);
        $this->persist($slot, $post);
        $coverage = (new GuardCoverage($slot, new \DateTimeImmutable('2024-01-17'), GuardCoverageKind::Post))->setGuardPost($post);
        $this->persist($coverage, new GuardShift($coverage, $this->other, 55));
        $feed = $this->subscribe($this->teacher);

        $body = $this->fetch($feed);

        self::assertStringContainsString('SUMMARY:General', $body);
        self::assertStringNotContainsString('Borrador', $body);
        self::assertStringNotContainsString('De otro grupo', $body, 'las actividades de grupos que no tiene no salen');
        self::assertStringNotContainsString('Guardia', $body, 'la guardia es de otro docente');
    }

    public function testOldGuardsDropOutOfTheFeed(): void
    {
        $slot = (new TimeSlot())->setName('3ª')->setDayOfWeek(2)->setStartTime(new \DateTimeImmutable('10:15'))->setEndTime(new \DateTimeImmutable('11:10'))->setAcademicYear($this->year);
        $post = (new GuardPost())->setEducationalCentre($this->centre)->setName('Biblioteca')->setPosition(0);
        $this->persist($slot, $post);
        $old = (new GuardCoverage($slot, new \DateTimeImmutable('2023-10-04'), GuardCoverageKind::Post))->setGuardPost($post);
        $recent = (new GuardCoverage($slot, new \DateTimeImmutable('2024-01-03'), GuardCoverageKind::Post))->setGuardPost($post);
        $this->persist($old, $recent, new GuardShift($old, $this->teacher, 55), new GuardShift($recent, $this->teacher, 55));
        $feed = $this->subscribe($this->teacher);

        $body = $this->fetch($feed);

        self::assertSame(1, substr_count($body, 'BEGIN:VEVENT'));
        self::assertStringContainsString('DTSTART:20240103T', $body);
    }

    public function testLongLinesAreFoldedWithinSeventyFiveOctets(): void
    {
        $this->event('Jornada de convivencia con las familias y el alumnado de todos los cursos del centro educativo', '2024-03-01');
        $feed = $this->subscribe($this->teacher);

        $body = $this->fetch($feed);

        foreach (explode("\r\n", $body) as $line) {
            self::assertLessThanOrEqual(75, \strlen($line), $line);
        }
        self::assertStringContainsString("\r\n ", $body);
    }

    public function testAnUnknownOrMalformedTokenIs404(): void
    {
        $this->client->request('GET', '/calendario/feed/' . str_repeat('a', 48) . '.ics');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/calendario/feed/corto.ics');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnInactiveTeachersFeedIs404(): void
    {
        $feed = $this->subscribe($this->teacher);
        $this->teacher->setActive(false);
        $this->persist($this->teacher);

        $this->client->request('GET', '/calendario/feed/' . $feed->getToken() . '.ics');

        self::assertResponseStatusCodeSame(404);
    }

    public function testATeacherWhoLostAccessToTheCentreGetsA404(): void
    {
        $feed = $this->subscribe($this->teacher);
        $this->teacher->removeAcademicYear($this->year);
        $this->persist($this->teacher);

        $this->client->request('GET', '/calendario/feed/' . $feed->getToken() . '.ics');

        self::assertResponseStatusCodeSame(404);
    }

    public function testGeneratingCreatesTheAddressAndRegeneratingRevokesTheOldOne(): void
    {
        $this->loginAs($this->teacher, $this->centre);
        $crawler = $this->client->request('GET', '/calendario/suscripcion');
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->filter('form[action$="/calendario/suscripcion/generar"]')->form());
        self::assertResponseRedirects('/calendario/suscripcion');

        /** @var CalendarFeedTokenRepository $tokens */
        $tokens = self::getContainer()->get(CalendarFeedTokenRepository::class);
        $this->em->clear();
        $first = $tokens->findFor($this->em->find(Teacher::class, $this->teacher->getId()), $this->em->find(EducationalCentre::class, $this->centre->getId()));
        self::assertNotNull($first);
        $old = $first->getToken();

        $crawler = $this->client->request('GET', '/calendario/suscripcion');
        self::assertStringContainsString($old, $crawler->filter('#feed-url')->attr('value') ?? '');
        self::assertStringStartsWith('webcal://', (string) $crawler->filter('a[href^="webcal://"]')->attr('href'));

        $this->client->submit($crawler->filter('form[action$="/calendario/suscripcion/generar"]')->form());
        $this->em->clear();
        self::assertNull($tokens->findByToken($old));

        $this->client->request('GET', '/calendario/feed/' . $old . '.ics');
        self::assertResponseStatusCodeSame(404);
    }

    public function testDisablingDeletesTheToken(): void
    {
        $feed  = $this->subscribe($this->teacher);
        $token = $feed->getToken();
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('GET', '/calendario/suscripcion');
        $this->client->submit($crawler->filter('form[action$="/calendario/suscripcion/desactivar"]')->form());

        $this->em->clear();
        /** @var CalendarFeedTokenRepository $tokens */
        $tokens = self::getContainer()->get(CalendarFeedTokenRepository::class);
        self::assertNull($tokens->findByToken($token));
    }

    public function testEachTeacherOnlyTouchesTheirOwnAddress(): void
    {
        $others = $this->subscribe($this->other);
        $token  = $others->getToken();
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('GET', '/calendario/suscripcion');
        self::assertStringNotContainsString($token, $crawler->html());
        $this->client->submit($crawler->filter('form[action$="/calendario/suscripcion/generar"]')->form());

        $this->em->clear();
        /** @var CalendarFeedTokenRepository $tokens */
        $tokens = self::getContainer()->get(CalendarFeedTokenRepository::class);
        self::assertNotNull($tokens->findByToken($token), 'la dirección del otro docente sigue funcionando');
    }

    public function testAnActionWithoutAValidCsrfTokenIsRefused(): void
    {
        $this->loginAs($this->teacher, $this->centre);

        $this->client->request('POST', '/calendario/suscripcion/generar', ['_token' => 'falso']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheCalendarPageLinksToTheSubscription(): void
    {
        $this->loginAs($this->teacher, $this->centre);

        $crawler = $this->client->request('GET', '/calendario');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('a[href="/calendario/suscripcion"]'));
    }
}
