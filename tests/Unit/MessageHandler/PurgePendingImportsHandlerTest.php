<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Message\PurgePendingImportsMessage;
use App\MessageHandler\PurgePendingImportsHandler;
use App\Schedule;
use App\Service\PendingImportStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Scheduler\Generator\MessageContext;

/** Los ficheros de importación abandonados se borran solos, sin esperar a que alguien vuelva a importar. */
class PurgePendingImportsHandlerTest extends TestCase
{
    public function testAnAbandonedImportIsDeletedAfterAnHourAndARecentOneIsKept(): void
    {
        $tmp   = sys_get_temp_dir() . '/gc-purge-' . bin2hex(random_bytes(4));
        $store = new PendingImportStore($tmp);
        mkdir($store->directory(), 0700, true);
        file_put_contents($old = $store->directory() . '/students-viejo', 'x');
        touch($old, time() - PendingImportStore::TTL_SECONDS - 60);
        file_put_contents($recent = $store->directory() . '/students-reciente', 'x');

        (new PurgePendingImportsHandler($store))(new PurgePendingImportsMessage());

        self::assertFileDoesNotExist($old);
        self::assertFileExists($recent);

        unlink($recent);
        rmdir($store->directory());
        rmdir($tmp);
    }

    public function testThePurgeIsScheduled(): void
    {
        $scheduled = [];
        foreach ((new Schedule(new ArrayAdapter()))->getSchedule()->getRecurringMessages() as $recurring) {
            $context = new MessageContext('default', $recurring->getId(), $recurring->getTrigger(), new \DateTimeImmutable('2026-12-10 10:00'));
            foreach ($recurring->getProvider()->getMessages($context) as $message) {
                $scheduled[] = $message::class;
            }
        }

        self::assertContains(PurgePendingImportsMessage::class, $scheduled);
    }
}
