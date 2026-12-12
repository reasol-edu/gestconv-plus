<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GuardPost;
use App\Entity\PersonName;
use App\Entity\ReferralStatus;
use App\Entity\Student;
use App\Entity\StudentReferral;
use App\Message\CloseFinishedReferralsMessage;
use App\MessageHandler\CloseFinishedReferralsHandler;
use App\Repository\StudentReferralRepository;
use App\Tests\Integration\RepositoryTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

class CloseFinishedReferralsHandlerTest extends RepositoryTestCase
{
    use ClockSensitiveTrait;

    public function testItClosesVisitsStillPresentFromPreviousDaysOnly(): void
    {
        self::mockTime('2026-12-15 01:15:00');
        $centre = (new EducationalCentre())->setCode('48' . substr(md5(uniqid('', true)), 0, 6))->setName('IES')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $course = (new Course())->setName('1º')->setAcademicYear($year);
        $group  = (new Group())->setName('1ºA')->setCourse($course);
        $post   = (new GuardPost())->setEducationalCentre($centre)->setName('Aula de convivencia')->setAcceptsReferrals(true);
        $ana    = (new Student(new PersonName('Ana', 'Pérez')))->setStudentId('NIE' . uniqid('', false));
        $beto   = (new Student(new PersonName('Beto', 'Blanco')))->setStudentId('NIE' . uniqid('', false));
        $this->persist($centre, $year, $course, $group, $post, $ana, $beto);

        $yesterday = new StudentReferral($year, $ana, $group, $post, new \DateTimeImmutable('2026-12-14'), ReferralStatus::Present);
        $today     = new StudentReferral($year, $beto, $group, $post, new \DateTimeImmutable('2026-12-15'), ReferralStatus::Present);
        $this->persist($yesterday, $today);

        /** @var CloseFinishedReferralsHandler $handler */
        $handler = self::getContainer()->get(CloseFinishedReferralsHandler::class);
        $handler(new CloseFinishedReferralsMessage());

        $this->em->clear();
        /** @var StudentReferralRepository $repo */
        $repo = self::getContainer()->get(StudentReferralRepository::class);
        $closed = $repo->findById($yesterday->getId()->toRfc4122());
        $open   = $repo->findById($today->getId()->toRfc4122());
        self::assertSame(ReferralStatus::Left, $closed?->getStatus());
        self::assertNotNull($closed->getAutoClosedAt());
        self::assertNull($closed->getLeftAt());
        self::assertSame(ReferralStatus::Present, $open?->getStatus());
        self::assertNull($open->getAutoClosedAt());
    }
}
