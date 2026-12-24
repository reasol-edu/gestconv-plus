<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** La página a la que se vuelve tras elegir curso llega en la petición: solo puede ser una de la aplicación. */
class YearSelectionControllerTest extends ControllerTestCase
{
    /** @return iterable<string, array{string, string}> dirección pedida => adónde se va */
    public static function provideReturnPaths(): iterable
    {
        yield 'ruta propia'                    => ['/partes', '/partes'];
        yield 'otro servidor sin protocolo'    => ['//example.org/robo', '/'];
        yield 'barra invertida'                => ['/\\example.org', '/'];
        yield 'tabulador intercalado'          => ["/\t/example.org", '/'];
        yield 'salto de línea al final'        => ["/partes\n", '/'];
        yield 'dirección completa'             => ['https://example.org', '/'];
        yield 'código'                         => ['javascript:alert(1)', '/'];
        yield 'vacía'                          => ['', '/'];
    }

    #[DataProvider('provideReturnPaths')]
    public function testOnlyReturnsToPagesOfTheApplication(string $requested, string $expected): void
    {
        $admin  = (new Teacher(new PersonName('Admin', 'Cursos')))->setUsername('admin.year.' . uniqid('', false))->setAdmin(true);
        $centre = (new EducationalCentre())->setCode('41700001')->setName('IES Cursos')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $past   = (new AcademicYear())->setName('2025-2026')->setEducationalCentre($centre);
        $centre->setActiveAcademicYear($year);
        $this->persist($admin, $centre, $year, $past);
        $this->loginAs($admin, $centre);

        $crawler = $this->client->request('GET', '/curso/' . rawurlencode('año') . '?' . http_build_query(['return_to' => $requested]));

        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form')->reduce(static fn ($f): bool => str_ends_with((string) $f->attr('action'), $past->getId()->toRfc4122()));
        self::assertSame($expected, $form->filter('[name="_return_to"]')->attr('value'));

        $this->client->request('POST', (string) $form->attr('action'), [
            '_token'     => $form->filter('[name="_token"]')->attr('value'),
            '_return_to' => $requested,
        ]);

        self::assertResponseRedirects($expected);
    }
}
