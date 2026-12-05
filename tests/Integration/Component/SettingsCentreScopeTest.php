<?php

declare(strict_types=1);

namespace App\Tests\Integration\Component;

use App\Entity\CentreSettingValue;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\PersonName;
use App\Entity\SettingDefinition;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * Los ajustes de `/centro/{id}/ajustes` son los de ese centro, no los del seleccionado en la sesión, y cada acción comprueba
 * que quien la hace dirige ese centro.
 */
class SettingsCentreScopeTest extends ControllerTestCase
{
    use InteractsWithLiveComponents;

    public function testTheCentreSettingsPageEditsTheCentreInTheUrlNotTheSelectedOne(): void
    {
        $admin = (new Teacher(new PersonName('Admin', 'Varios')))->setUsername('admin.varios')->setAdmin(true);
        $a     = $this->centre('41990011', 'IES A');
        $b     = $this->centre('41990012', 'IES B');
        $this->persist($admin, $a, $b);
        $this->loginAs($admin, $b);

        $this->client->request('GET', '/centro/' . $a->getId()->toRfc4122() . '/ajustes');
        self::assertResponseIsSuccessful();

        $component = $this->createLiveComponent('SettingsComponent', ['scope' => 'centre', 'centre' => $a], $this->client);
        $component->call('save', ['key' => 'email.notifications', 'value' => 'false']);

        self::assertNotNull($this->stored($a), 'Se guarda en el centro de la página.');
        self::assertNull($this->stored($b), 'Y no en el seleccionado en la sesión.');
    }

    public function testTheCentreSettingsSaveWithoutACentreSelectedInTheSession(): void
    {
        // Con dos centros a su alcance y ninguno elegido, cualquier otra página lleva a elegir centro; los ajustes de un centro no.
        $admin = (new Teacher(new PersonName('Admin', 'Sin centro')))->setUsername('admin.sincentro')->setAdmin(true);
        $a     = $this->centre('41990041', 'IES A');
        $b     = $this->centre('41990042', 'IES B');
        $this->persist($admin, $a, $b);
        $this->loginAs($admin);

        $this->client->request('GET', '/centro/' . $a->getId()->toRfc4122() . '/ajustes');
        self::assertResponseIsSuccessful();

        $component = $this->createLiveComponent('SettingsComponent', ['scope' => 'centre', 'centre' => $a], $this->client);
        $component->call('save', ['key' => 'email.notifications', 'value' => 'false']);
        self::assertNotNull($this->stored($a), 'Se guarda sin pedir antes elegir centro.');

        $this->client->request('GET', '/partes');
        self::assertResponseRedirects('/seleccion/centro', null, 'el resto de la aplicación sigue pidiendo centro');
    }

    public function testAManagerOfAnotherCentreCannotSaveTheseSettings(): void
    {
        $user = (new Teacher(new PersonName('Ana', 'Directiva')))->setUsername('ana.directiva');
        $a    = $this->centre('41990021', 'IES A');
        $b    = $this->centre('41990022', 'IES B');
        $a->getAdmins()->add($user);
        $this->persist($user, $a, $b);
        $this->loginAs($user, $a);

        $this->assertDenied(fn () => $this->createLiveComponent('SettingsComponent', ['scope' => 'centre', 'centre' => $b], $this->client)
            ->call('save', ['key' => 'email.notifications', 'value' => 'false']));
        self::assertNull($this->stored($b));
    }

    public function testATeacherCannotSaveGlobalSettings(): void
    {
        $teacher = (new Teacher(new PersonName('Doc', 'Ente')))->setUsername('docente.global');
        $centre  = $this->centre('41990031', 'IES C');
        $this->persist($teacher, $centre);
        $this->loginAs($teacher, $centre);

        $this->assertDenied(fn () => $this->createLiveComponent('SettingsComponent', ['scope' => 'global'], $this->client)
            ->call('save', ['key' => 'email.notifications', 'value' => 'false']));
        $def = $this->em->getRepository(SettingDefinition::class)->findOneBy(['key' => 'email.notifications']);
        self::assertNull($this->em->getRepository(GlobalSettingValue::class)->findOneBy(['definition' => $def]));
    }

    /** Se deniega al pintar el componente o al llamar a la acción (Twig envuelve la excepción si es al pintar). */
    private function assertDenied(callable $attempt): void
    {
        try {
            $attempt();
        } catch (\Throwable $e) {
            for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof AccessDeniedException) {
                    return;
                }
            }

            throw $e;
        }

        self::fail('Se esperaba un acceso denegado.');
    }

    private function centre(string $code, string $name): EducationalCentre
    {
        return (new EducationalCentre())->setCode($code)->setName($name)->setCity('Sevilla');
    }

    private function stored(EducationalCentre $centre): ?CentreSettingValue
    {
        $def = $this->em->getRepository(SettingDefinition::class)->findOneBy(['key' => 'email.notifications']);

        return $this->em->getRepository(CentreSettingValue::class)->findOneBy(['definition' => $def, 'centre' => $centre]);
    }
}
