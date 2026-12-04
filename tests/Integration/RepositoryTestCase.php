<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class RepositoryTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em       = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->em = $em;

        \App\Tests\Support\TestDatabase::create($this->em);
    }

    protected function tearDown(): void
    {
        \App\Tests\Support\TestDatabase::drop($this->em);
        \App\Tests\Support\RestoreStateCleaner::clean(self::getContainer());

        parent::tearDown();
    }

    /** Persiste todas las entidades pasadas y hace flush. */
    protected function persist(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
    }

    /**
     * Hace flush adicional.
     * Útil para registrar cambios en colecciones ManyToMany después de que
     * las entidades ya están gestionadas (PersistentCollection).
     */
    protected function flush(): void
    {
        $this->em->flush();
    }
}
