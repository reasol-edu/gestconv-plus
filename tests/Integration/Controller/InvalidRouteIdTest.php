<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Un identificador de la dirección que no es un UUID es una página que no existe (404), no un error del servidor. */
class InvalidRouteIdTest extends ControllerTestCase
{
    /** @return iterable<string, array{string}> */
    public static function urls(): iterable
    {
        yield 'parte' => ['/partes/no-es-uuid'];
        yield 'pdf del parte' => ['/partes/no-es-uuid/pdf'];
        yield 'sanción' => ['/sanciones/no-es-uuid'];
        yield 'estudiante' => ['/alumnado/no-es-uuid'];
        yield 'centro de la dirección' => ['/centro/no-es-uuid/ajustes'];
    }

    #[DataProvider('urls')]
    public function testAnIdThatIsNotAUuidIsNotFound(string $url): void
    {
        $this->loginAs($this->adminOfACentre());

        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(404);
    }

    public function testWithoutSessionTheLoginComesFirst(): void
    {
        $this->client->request('GET', '/partes/no-es-uuid');

        self::assertResponseRedirects();
    }

    /** Si una ruta restringe un `{id}`/`{…Id}`, la restricción tiene que admitir un UUID: si no, el parámetro debe llamarse de otra forma. */
    public function testEveryRestrictedIdParameterAcceptsAUuid(): void
    {
        $router = self::getContainer()->get('router');
        \assert($router instanceof \Symfony\Component\Routing\RouterInterface);
        $uuid = '0193a5b2-7c1e-7d4f-9a6b-3c2d1e0f4a5b';

        foreach ($router->getRouteCollection() as $name => $route) {
            foreach ($route->getRequirements() as $param => $pattern) {
                if (\App\EventSubscriber\InvalidRouteIdSubscriber::isIdParameter($param)) {
                    self::assertMatchesRegularExpression('#^(?:' . $pattern . ')$#', $uuid, sprintf('%s: {%s}', $name, $param));
                }
            }
        }
    }

    private function adminOfACentre(): Teacher
    {
        $centre  = (new EducationalCentre())->setCode('41000001')->setName('IES')->setCity('Sevilla');
        $year    = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $centre->setActiveAcademicYear($year);
        $teacher = (new Teacher(new PersonName('Ana', 'López')))->setUsername('ana');
        $centre->addAdmin($teacher);
        $this->persist($centre, $year, $teacher);

        return $teacher;
    }
}
