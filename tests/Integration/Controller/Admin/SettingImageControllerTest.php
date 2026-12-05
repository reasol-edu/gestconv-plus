<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Admin;

use App\Entity\AcademicYear;
use App\Entity\CentreSettingValue;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\PersonName;
use App\Entity\SettingDefinition;
use App\Entity\SettingFile;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Los logotipos de los documentos (ajustes de tipo imagen): se suben a la plataforma o a un centro — el de la dirección, no el de la
 * sesión —, solo PNG o JPEG reconocidos por su contenido, no por encima de un candado de la plataforma, y la vista previa de un centro
 * ve el de la plataforma si no tiene el suyo.
 */
final class SettingImageControllerTest extends ControllerTestCase
{
    /** Un PNG de 1×1. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private static int $counter = 0;

    public function testTheSettingsPagesOfferTheLogosAndTheHeaderEditor(): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/ajustes');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action$="/ajustes/imagenes/centre.logo/subir"] input[type="file"][accept="image/png,image/jpeg"]');
        self::assertSelectorExists('#setting-layout-reports_document_header_logos[data-controller="doc-layout-editor"]');
        self::assertSelectorExists('#setting-layout-reports_document_footer');

        $this->client->request('GET', '/admin/ajustes');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="/admin/ajustes/imagenes/centre.education_authority_logo/subir"]');
    }

    public function testAnAdministratorUploadsThePlatformLogoAndACentreSeesIt(): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);

        $this->upload('/admin/ajustes', '/admin/ajustes/imagenes/centre.education_authority_logo/subir', $this->png('junta.png'));
        self::assertResponseRedirects('/admin/ajustes');

        $value = $this->em->getRepository(GlobalSettingValue::class)->findOneBy(['definition' => $this->definition('centre.education_authority_logo')]);
        self::assertNotNull($value?->getFile());
        self::assertSame('image/png', $value->getFile()->getMimeType());
        self::assertSame('junta.png', $value->getValue());

        $this->client->request('GET', '/centro/' . $centre->getId()->toRfc4122() . '/ajustes/imagenes/centre.education_authority_logo/efectiva');
        self::assertResponseIsSuccessful();
        self::assertSame('image/png', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame('nosniff', $this->client->getResponse()->headers->get('X-Content-Type-Options'));
    }

    public function testACentreUploadsItsOwnLogoAndDeletesIt(): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);
        $base = '/centro/' . $centre->getId()->toRfc4122() . '/ajustes';

        $this->upload($base, $base . '/imagenes/centre.logo/subir', $this->png('escudo.png'));
        self::assertResponseRedirects($base);
        $value = $this->em->getRepository(CentreSettingValue::class)->findOneBy(['centre' => $centre, 'definition' => $this->definition('centre.logo')]);
        self::assertNotNull($value?->getFile());

        $token = (string) $this->client->request('GET', $base)->filter('form[action$="/imagenes/centre.logo/eliminar"] [name="_token"]')->attr('value');
        $this->client->request('POST', $base . '/imagenes/centre.logo/eliminar', ['_token' => $token]);
        self::assertResponseRedirects($base);
        $this->em->clear();
        self::assertNull($this->em->getRepository(CentreSettingValue::class)->findOneBy(['definition' => $this->definition('centre.logo')]));
        self::assertSame([], $this->em->getRepository(SettingFile::class)->findAll(), 'sin referencias, el fichero se borra');
    }

    public function testACentreLogoIsUploadedWithoutACentreSelectedInTheSession(): void
    {
        // Dos centros a su alcance y ninguno elegido: la subida no se desvía a elegir centro (el centro va en la dirección).
        [$admin, $centre] = $this->scenario();
        [, $other]        = $this->scenario();
        $this->loginAs($admin);
        $base = '/centro/' . $centre->getId()->toRfc4122() . '/ajustes';

        $this->upload($base, $base . '/imagenes/centre.logo/subir', $this->png('escudo.png'));
        self::assertResponseRedirects($base);
        self::assertNotNull($this->em->getRepository(CentreSettingValue::class)->findOneBy(['centre' => $centre, 'definition' => $this->definition('centre.logo')]));
        self::assertNull($this->em->getRepository(CentreSettingValue::class)->findOneBy(['centre' => $other, 'definition' => $this->definition('centre.logo')]));

        $this->client->request('GET', $base . '/imagenes/centre.logo/efectiva');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', $base . '/imagenes/centre.logo/ver');
        self::assertResponseIsSuccessful();
    }

    public function testOnlyPngAndJpegByContent(): void
    {
        [$admin, $centre] = $this->scenario();
        $this->loginAs($admin, $centre);
        $base = '/centro/' . $centre->getId()->toRfc4122() . '/ajustes';

        $path = tempnam(sys_get_temp_dir(), 'svg_') . '.png';
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->upload($base, $base . '/imagenes/centre.logo/subir', new UploadedFile($path, 'logo.png', 'image/png', null, true));

        self::assertResponseRedirects($base);
        self::assertNull($this->em->getRepository(CentreSettingValue::class)->findOneBy(['definition' => $this->definition('centre.logo')]));
    }

    public function testATeacherWhoDoesNotRunTheCentreCannotUpload(): void
    {
        [, $centre] = $this->scenario();
        $teacher = (new Teacher(new PersonName('Doc', 'Ente')))->setUsername('docente.logo.' . self::$counter);
        $this->persist($teacher);
        $this->loginAs($teacher, $centre);

        $this->client->request('POST', '/centro/' . $centre->getId()->toRfc4122() . '/ajustes/imagenes/centre.logo/subir', ['_token' => 'x'], ['file' => $this->png('x.png')]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/ajustes/imagenes/centre.logo/subir', ['_token' => 'x'], ['file' => $this->png('x.png')]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testALogoLockedByThePlatformCannotBeReplacedByACentre(): void
    {
        [$admin, $centre] = $this->scenario();
        $base = '/centro/' . $centre->getId()->toRfc4122() . '/ajustes';
        $this->loginAs($admin, $centre);
        $token = (string) $this->client->request('GET', $base)->filter('form[action$="/imagenes/centre.logo/subir"] [name="_token"]')->attr('value');

        $file = new SettingFile(hash('sha256', 'png'), (string) base64_decode(self::PNG), 'image/png', 70);
        $this->persist($file, (new GlobalSettingValue())->setDefinition($this->definition('centre.logo'))->setValue('junta.png')->setFile($file)->setLocked(true));

        $this->client->request('POST', $base . '/imagenes/centre.logo/subir', ['_token' => $token], ['file' => $this->png('mio.png')]);
        self::assertResponseStatusCodeSame(403);
    }

    /** @return array{0: Teacher, 1: EducationalCentre} */
    private function scenario(): array
    {
        $suffix = (string) ++self::$counter;
        $admin  = (new Teacher(new PersonName('Admin', 'Logo')))->setUsername('admin.logo.' . $suffix)->setAdmin(true);
        $centre = (new EducationalCentre())->setCode('46' . str_pad($suffix, 6, '0', STR_PAD_LEFT))->setName('IES Logo')->setCity('Sevilla');
        $year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $this->persist($admin, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();

        return [$admin, $centre];
    }

    private function definition(string $key): SettingDefinition
    {
        return $this->em->getRepository(SettingDefinition::class)->findOneBy(['key' => $key]) ?? throw new \LogicException($key);
    }

    private function upload(string $page, string $action, UploadedFile $file): void
    {
        $token = (string) $this->client->request('GET', $page)->filter('form[action="' . $action . '"] [name="_token"]')->attr('value');
        $this->client->request('POST', $action, ['_token' => $token], ['file' => $file]);
    }

    private function png(string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'png_') . '.png';
        file_put_contents($path, (string) base64_decode(self::PNG));

        return new UploadedFile($path, $name, 'image/png', null, true);
    }
}
