<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\PersonName;
use App\Entity\SettingDefinition;
use App\Entity\SettingType;
use App\Entity\Teacher;
use App\Security\TwoFactor\TwoFactorPolicy;
use App\Tests\Integration\ControllerTestCase;
use OTPHP\TOTP;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * La verificación en dos pasos con el formulario de acceso de verdad (loginUser() se la saltaría): opcional y desactivada por
 * defecto; activada, entre la contraseña y el código no se llega a nada más; un código vale una vez; un código de recuperación vale
 * una vez; cinco códigos erróneos paran los intentos; y a los administradores que deben tenerla se les lleva a configurarla.
 */
final class TwoFactorLoginTest extends ControllerTestCase
{
    private const string SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();
        $limiters = self::getContainer()->get('cache.rate_limiter');
        \assert($limiters instanceof CacheItemPoolInterface);
        $limiters->clear();
        // Los códigos ya usados (code_reuse_cache del bundle) viven en cache.app, en disco: un test que usa el código de los 30 s
        // actuales no debe encontrarlo gastado por el anterior.
        $app = self::getContainer()->get('cache.app');
        \assert($app instanceof CacheItemPoolInterface);
        $app->clear();
    }

    private function mode(string $mode): void
    {
        $this->persist((new SettingDefinition())
            ->setKey(TwoFactorPolicy::SETTING)
            ->setType(SettingType::Choice)
            ->setChoices('off,optional,required_admins')
            ->setDefaultValue($mode)
            ->setGlobalScope(true)
            ->setCentreScope(false)
            ->setTeacherScope(false)
            ->setCategory('settings.category.security')
            ->setCategoryOrder(8)
            ->setPosition(20));
    }

    private function teacher(string $username, bool $enrolled, bool $admin = false): Teacher
    {
        $teacher = (new Teacher(new PersonName('Ana', 'Ruiz')))->setUsername($username)->setAdmin($admin);
        $hasher  = self::getContainer()->get(UserPasswordHasherInterface::class);
        \assert($hasher instanceof UserPasswordHasherInterface);
        $teacher->setPassword($hasher->hashPassword($teacher, 'secreto-largo-1'));
        if ($enrolled) {
            $teacher->enableTotp(self::SECRET, [Teacher::backupCodeHash('ABCD-EFGH')], new \DateTimeImmutable('2026-12-01'));
        }
        $this->persist($teacher);

        return $teacher;
    }

    private function login(string $username): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form    = $crawler->filter('form')->form();
        $form['_username'] = $username;
        $form['_password'] = 'secreto-largo-1';
        $this->client->submit($form);
    }

    private function code(string $code): void
    {
        $crawler = $this->client->request('GET', '/2fa');
        $this->client->submit($crawler->filter('form')->first()->form(), ['_auth_code' => $code]);
    }

    private static function now(): string
    {
        return TOTP::createFromSecret(self::SECRET)->now();
    }

    private function location(): string
    {
        return (string) $this->client->getResponse()->headers->get('Location');
    }

    public function testOffTheCodeIsNeverAsked(): void
    {
        $this->teacher('a.ruiz', enrolled: true);
        $this->login('a.ruiz');

        self::assertResponseRedirects('/');
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();
    }

    public function testBetweenThePasswordAndTheCodeNothingElseIsReachable(): void
    {
        $this->mode(TwoFactorPolicy::OPTIONAL);
        $this->teacher('a.ruiz', enrolled: true);
        $this->login('a.ruiz');
        // El acceso responde como siempre (a la portada); la sesión solo tiene el segundo paso, así que acaba en el código.
        $this->client->followRedirect();
        self::assertResponseRedirects('/2fa');

        foreach (['/', '/perfil', '/partes', '/admin/usuarios', '/perfil/verificacion-en-dos-pasos'] as $path) {
            $this->client->request('GET', $path);
            $response = $this->client->getResponse();
            self::assertTrue(
                str_ends_with($this->location(), '/2fa') || $response->getStatusCode() === 403,
                \sprintf('%s no debe servirse antes del código (%d %s)', $path, $response->getStatusCode(), $this->location()),
            );
        }

        $this->code('000000');
        $this->client->followRedirect();
        self::assertSelectorExists('[data-testid="two-factor-error"]');

        $this->code(self::now());
        self::assertStringEndsWith('/perfil/verificacion-en-dos-pasos', $this->location(), 'vuelve a la última página pedida');
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();
    }

    public function testACodeWorksOnlyOnce(): void
    {
        $this->mode(TwoFactorPolicy::OPTIONAL);
        $this->teacher('a.ruiz', enrolled: true);
        $code = self::now();
        $this->login('a.ruiz');
        $this->code($code);
        self::assertResponseRedirects('/');

        $this->client->getCookieJar()->clear();
        $this->login('a.ruiz');
        $this->code($code);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-testid="two-factor-error"]', 'ya se ha usado');
    }

    public function testARecoveryCodeLetsInOnce(): void
    {
        $this->mode(TwoFactorPolicy::OPTIONAL);
        $teacher = $this->teacher('a.ruiz', enrolled: true);
        $this->login('a.ruiz');
        $this->code('abcd-efgh');
        self::assertResponseRedirects('/');

        $this->em->clear();
        $reloaded = $this->em->find(Teacher::class, $teacher->getId());
        self::assertNotNull($reloaded);
        self::assertSame(0, $reloaded->countBackupCodes(), 'gastado');
    }

    public function testFiveWrongCodesStopTheGuessing(): void
    {
        $this->mode(TwoFactorPolicy::OPTIONAL);
        $this->teacher('a.ruiz', enrolled: true);
        $this->login('a.ruiz');
        for ($i = 0; $i < 5; ++$i) {
            $this->code('000000');
        }
        $this->code(self::now());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-testid="two-factor-error"]', 'Demasiados');
    }

    public function testAnAdministratorWhoMustHaveItIsTakenToSetItUpAndThenGoesOn(): void
    {
        $this->mode(TwoFactorPolicy::REQUIRED_ADMINS);
        $this->teacher('jefa', enrolled: false, admin: true);
        $this->login('jefa');
        self::assertResponseRedirects('/', null, 'sin configurar: aún no se pide código');

        $this->client->request('GET', '/admin/usuarios');
        self::assertResponseRedirects('/perfil/verificacion-en-dos-pasos');
        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('[data-testid="two-factor-required"]');
        self::assertSelectorExists('[data-testid="two-factor-qr"] svg');
        $secret = str_replace(' ', '', $crawler->filter('[data-testid="two-factor-secret"]')->text());

        $form = $crawler->filter('[data-testid="two-factor-enable"]')->closest('form')?->form() ?? throw new \LogicException('sin formulario');
        $this->client->submit($form, ['code' => TOTP::createFromSecret($secret)->now(), 'password' => 'secreto-largo-1']);
        self::assertSelectorCount(10, '[data-testid="two-factor-codes"] li');
        self::assertSelectorNotExists('[data-testid="two-factor-disable"]', 'obligatoria: no se puede desactivar');

        $this->client->request('GET', '/admin/usuarios');
        self::assertResponseIsSuccessful();
    }

    public function testAPlainTeacherSetsItUpAndTurnsItOffWithACode(): void
    {
        $this->mode(TwoFactorPolicy::OPTIONAL);
        $teacher = $this->teacher('a.ruiz', enrolled: false);
        $this->login('a.ruiz');
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful('opcional: a nadie se le obliga a configurarla');
        self::assertSelectorExists('[data-testid="profile-two-factor"]');

        $crawler    = $this->client->request('GET', '/perfil/verificacion-en-dos-pasos');
        $secret     = str_replace(' ', '', $crawler->filter('[data-testid="two-factor-secret"]')->text());
        $enableForm = $crawler->filter('[data-testid="two-factor-enable"]')->closest('form')?->form() ?? throw new \LogicException('sin formulario');
        $this->client->submit($enableForm, ['code' => TOTP::createFromSecret($secret)->now(), 'password' => 'otra']);
        self::assertSelectorTextContains('[data-testid="two-factor-error"]', 'contraseña', 'no basta una sesión abierta: también la contraseña');
        $crawler = $this->client->submit($enableForm, ['code' => TOTP::createFromSecret($secret)->now(), 'password' => 'secreto-largo-1']);
        $form    = $crawler->filter('[data-testid="two-factor-disable"]')->closest('form')?->form() ?? throw new \LogicException('sin formulario');

        $this->client->submit($form, ['code' => '000000']);
        self::assertResponseStatusCodeSame(422);
        $this->client->submit($form, ['code' => $crawler->filter('[data-testid="two-factor-codes"] li')->first()->text()]);
        self::assertResponseRedirects('/perfil/verificacion-en-dos-pasos');

        $this->em->clear();
        self::assertFalse($this->em->find(Teacher::class, $teacher->getId())?->isTotpAuthenticationEnabled());
    }

    public function testAnOpenSessionCannotGuessTheCodeToTurnItOff(): void
    {
        $this->mode(TwoFactorPolicy::OPTIONAL);
        $this->teacher('a.ruiz', enrolled: true);
        $this->login('a.ruiz');
        $this->code(self::now());

        $crawler = $this->client->request('GET', '/perfil/verificacion-en-dos-pasos');
        $form    = $crawler->filter('[data-testid="two-factor-disable"]')->closest('form')?->form() ?? throw new \LogicException('sin formulario');
        for ($i = 0; $i < 5; ++$i) {
            $this->client->submit($form, ['code' => '000000']);
        }
        $this->client->submit($form, ['code' => 'ABCD-EFGH']);
        self::assertSelectorTextContains('[data-testid="two-factor-error"]', 'Demasiados', 'ni siquiera un código correcto pasa');
    }

    public function testTheCodeComesBeforeAForcedPasswordChange(): void
    {
        $this->mode(TwoFactorPolicy::OPTIONAL);
        $teacher = $this->teacher('a.ruiz', enrolled: true);
        $teacher->setForcePasswordChange(true);
        $this->flush();

        $this->login('a.ruiz');
        $this->client->followRedirect();
        self::assertResponseRedirects('/2fa', null, 'primero el código, sin dar vueltas entre las dos pantallas');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $this->code(self::now());
        $this->client->request('GET', '/perfil');
        self::assertResponseRedirects('/cambio-contrasena-obligatorio', null, 'ya dentro, el cambio de contraseña pendiente');
    }

    public function testAnAdministratorResetsTheVerificationOfSomeoneWhoLostThePhone(): void
    {
        $teacher = $this->teacher('a.ruiz', enrolled: true);
        $admin   = (new Teacher(new PersonName('Jefa', 'Admin')))->setUsername('jefa')->setAdmin(true);
        $this->persist($admin);
        $id = $teacher->getId()->toRfc4122();

        $this->loginAs($admin);
        $crawler = $this->client->request('GET', "/admin/usuarios/{$id}");
        self::assertSelectorExists('[data-testid="teacher-two-factor"]');
        $this->client->submit($crawler->filter('[data-testid="teacher-two-factor"] form')->form());
        self::assertResponseRedirects("/admin/usuarios/{$id}");

        $this->em->clear();
        self::assertFalse($this->em->find(Teacher::class, $teacher->getId())?->isTotpAuthenticationEnabled());
    }
}
