<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use App\Entity\SanctionMeasure;
use App\Entity\SanctionMeasureCategory;
use App\Repository\SanctionMeasureCategoryRepository;
use App\Repository\SanctionMeasureRepository;
use App\Service\SanctionMeasureExporter;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Uuid;

class SanctionMeasureExporterTest extends TestCase
{
    private SanctionMeasureCategoryRepository&Stub $categoryRepo;
    private SanctionMeasureRepository&Stub $measureRepo;
    private SanctionMeasureExporter $exporter;
    private EducationalCentre $centre;

    protected function setUp(): void
    {
        $this->categoryRepo = $this->createStub(SanctionMeasureCategoryRepository::class);
        $this->measureRepo  = $this->createStub(SanctionMeasureRepository::class);

        $this->exporter = new SanctionMeasureExporter($this->categoryRepo, $this->measureRepo, new MockClock());

        $this->centre = (new EducationalCentre())->setName('IES Prueba');
        $this->setId($this->centre);
    }

    public function testExportContainsCentreName(): void
    {
        $this->categoryRepo->method('findByCentreOrdered')->willReturn([]);

        $data = $this->exporter->export($this->centre);

        self::assertSame('IES Prueba', $data['centre']);
    }

    public function testExportContainsExportedAtTimestamp(): void
    {
        $this->categoryRepo->method('findByCentreOrdered')->willReturn([]);

        $data = $this->exporter->export($this->centre);

        self::assertArrayHasKey('exported_at', $data);
        self::assertNotEmpty($data['exported_at']);
    }

    public function testExportReturnsEmptyCategoriesWhenNoneExist(): void
    {
        $this->categoryRepo->method('findByCentreOrdered')->willReturn([]);

        $data = $this->exporter->export($this->centre);

        self::assertSame([], $data['categories']);
    }

    public function testExportIncludesMeasureWithDateRangeAndActiveFlags(): void
    {
        $category = $this->makeCategory('Expulsión');
        $measure  = $this->makeMeasure('Expulsión de 3 días', $category, true, false);
        $this->categoryRepo->method('findByCentreOrdered')->willReturn([$category]);
        $this->measureRepo->method('findByCategoryOrdered')->willReturn([$measure]);

        $data = $this->exporter->export($this->centre);

        $m = $data['categories'][0]['measures'][0];
        self::assertSame('Expulsión de 3 días', $m['name']);
        self::assertTrue($m['has_date_range']);
        self::assertFalse($m['active']);
    }

    public function testExportIncludesTheReferralPostByNameOnlyWhenTheMeasureHasOne(): void
    {
        $category = $this->makeCategory('Expulsión');
        $room     = (new GuardPost())->setEducationalCentre($this->centre)->setName('Aula de convivencia')->setAcceptsReferrals(true);
        $withPost = $this->makeMeasure('Atención en el aula', $category, true, true)->setReferralPost($room);
        $plain    = $this->makeMeasure('Amonestación', $category, false, true);
        $this->categoryRepo->method('findByCentreOrdered')->willReturn([$category]);
        $this->measureRepo->method('findByCategoryOrdered')->willReturn([$withPost, $plain]);

        $measures = $this->exporter->export($this->centre)['categories'][0]['measures'];

        self::assertSame('Aula de convivencia', $measures[0]['referral_post']);
        self::assertArrayNotHasKey('referral_post', $measures[1]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function makeCategory(string $name): SanctionMeasureCategory
    {
        $category = (new SanctionMeasureCategory())
            ->setEducationalCentre($this->centre)
            ->setName($name);
        $this->setId($category);

        return $category;
    }

    private function makeMeasure(string $name, SanctionMeasureCategory $category, bool $hasDateRange, bool $active): SanctionMeasure
    {
        $measure = (new SanctionMeasure())
            ->setEducationalCentre($this->centre)
            ->setCategory($category)
            ->setName($name)
            ->setHasDateRange($hasDateRange)
            ->setActive($active);
        $this->setId($measure);

        return $measure;
    }

    private function setId(object $entity): void
    {
        $class = new \ReflectionClass($entity);
        while (!$class->hasProperty('id')) {
            $class = $class->getParentClass();
        }
        $class->getProperty('id')->setValue($entity, Uuid::v7());
    }
}
