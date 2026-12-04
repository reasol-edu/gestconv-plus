<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\LiveUrlCleanupSubscriber;
use PHPUnit\Framework\TestCase;

/** La dirección de un listado filtrado lleva solo los filtros que se usan. */
final class LiveUrlCleanupSubscriberTest extends TestCase
{
    public function testEmptyFiltersAreDropped(): void
    {
        self::assertSame(
            '/partes?search=Gil&ownOnly=0',
            LiveUrlCleanupSubscriber::withoutEmptyParameters('/partes?search=Gil&ownOnly=0&groupId=&dateFrom=&dateTo=&serious=&expelled='),
        );
    }

    public function testAZeroIsKeptBecauseSomeFiltersMeanSomethingWithIt(): void
    {
        self::assertSame('/partes?serious=0', LiveUrlCleanupSubscriber::withoutEmptyParameters('/partes?search=&serious=0'));
    }

    public function testWithNothingLeftTheQuestionMarkGoes(): void
    {
        self::assertSame('/partes', LiveUrlCleanupSubscriber::withoutEmptyParameters('/partes?search=&groupId='));
    }

    public function testOtherParametersOfThePageAreKept(): void
    {
        self::assertSame('/notas?tab=notes&search=Ana', LiveUrlCleanupSubscriber::withoutEmptyParameters('/notas?tab=notes&search=Ana&typeId='));
    }
}
