<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventSubscriber;

use App\Entity\EducationalCentre;
use App\Entity\EmailDigestItem;
use App\Entity\PersonName;
use App\Entity\PushSubscription;
use App\Entity\Teacher;
use App\Service\EmailDelivery;
use App\Service\EmailDigestSender;
use App\Service\Push\PushNotifier;
use App\Tests\Integration\ControllerTestCase;
use App\Tests\Support\RecordingPushDispatcher;

/** Al desactivar una cuenta se cierran las sesiones que tuviera abiertas y deja de recibir avisos. */
final class InactiveAccountSubscriberTest extends ControllerTestCase
{
    private EducationalCentre $centre;

    protected function setUp(): void
    {
        parent::setUp();
        RecordingPushDispatcher::reset();
        $this->centre = (new EducationalCentre())->setCode('12345678')->setName('Centro')->setCity('Ciudad');
        $this->persist($this->centre);
    }

    protected function tearDown(): void
    {
        RecordingPushDispatcher::reset();
        parent::tearDown();
    }

    public function testTheOpenSessionOfADeactivatedAccountIsClosed(): void
    {
        $teacher = $this->teacher('docente');
        $this->loginAs($teacher, $this->centre);
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();

        $this->deactivate($teacher);
        $this->client->request('GET', '/perfil');

        self::assertResponseRedirects('/login?sesion=desactivada');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Tu cuenta está desactivada');
        $this->client->request('GET', '/perfil');
        self::assertResponseRedirects('/login', null, 'la sesión se ha cerrado de verdad');
    }

    public function testAnAdministratorCanActAsADeactivatedAccountButLosesAccessIfTheirsIsDeactivated(): void
    {
        $admin   = $this->teacher('admin')->setAdmin(true);
        $teacher = $this->teacher('docente')->setActive(false);
        $this->flush();
        $this->loginAs($admin, $this->centre);

        $this->client->request('GET', '/perfil?_switch_user=docente');
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('first_name', $teacher->getName()->getFirstName());

        $this->deactivate($admin);
        $this->client->request('GET', '/perfil');

        self::assertResponseRedirects('/login?sesion=desactivada');
    }

    public function testADeactivatedAccountReceivesNoEmailOrPushNotices(): void
    {
        RecordingPushDispatcher::$configured = true;
        $active   = $this->teacher('activa');
        $inactive = $this->teacher('inactiva')->setActive(false);
        $this->persist(
            new PushSubscription($active, 'https://push.example/activa', 'k', 'a'),
            new PushSubscription($inactive, 'https://push.example/inactiva', 'k', 'a'),
        );
        /** @var EmailDelivery $delivery */
        $delivery = self::getContainer()->get(EmailDelivery::class);
        /** @var PushNotifier $push */
        $push = self::getContainer()->get(PushNotifier::class);

        foreach ([$active, $inactive] as $teacher) {
            $delivery->queueDigestItem($this->centre, $teacher, 'report_created', [], null);
            $push->test($teacher);
        }

        $items = $this->em->getRepository(EmailDigestItem::class)->findAll();
        self::assertCount(1, $items);
        self::assertSame($active, $items[0]->getRecipient());
        self::assertSame([['https://push.example/activa']], array_column(RecordingPushDispatcher::$sent, 'endpoints'));
    }

    public function testWhatWasQueuedBeforeDeactivatingTheAccountIsNotSent(): void
    {
        $teacher = $this->teacher('docente');
        /** @var EmailDelivery $delivery */
        $delivery = self::getContainer()->get(EmailDelivery::class);
        $delivery->queueDigestItem($this->centre, $teacher, 'report_created', [], null);
        $teacher->setActive(false);
        $this->flush();

        /** @var EmailDigestSender $sender */
        $sender = self::getContainer()->get(EmailDigestSender::class);
        $sender->sendDue(ignoreHour: true);

        self::assertEmailCount(0);
    }

    private function teacher(string $username): Teacher
    {
        $teacher = (new Teacher(new PersonName(ucfirst($username), 'Apellido')))->setUsername($username)->setEmail($username . '@example.org');
        $this->persist($teacher);

        return $teacher;
    }

    private function deactivate(Teacher $teacher): void
    {
        $managed = $this->em->find(Teacher::class, $teacher->getId());
        self::assertNotNull($managed);
        $managed->setActive(false);
        $this->flush();
        $this->em->clear();
    }
}
