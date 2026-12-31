<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\EndPastSubstitutionsMessage;
use App\Repository\EducationalCentreRepository;
use App\Repository\TeacherSubstitutionRepository;
use App\Service\TeacherReplacement;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Termina las sustituciones que sigan abiertas en un curso que ya no es el activo de su centro.
 *
 * Activar otro curso ya las termina, pero hasta la 1.49.0 no lo hacía: las que quedaron abiertas no se pueden gestionar desde ninguna
 * pantalla y el sustituto/a conservaría los perfiles del centro, que no son del curso.
 */
#[AsMessageHandler]
final class EndPastSubstitutionsHandler
{
    public function __construct(
        private readonly TeacherSubstitutionRepository $substitutions,
        private readonly EducationalCentreRepository $centres,
        private readonly TeacherReplacement $replacement,
        private readonly EntityManagerInterface $em,
    ) {}

    public function __invoke(EndPastSubstitutionsMessage $message): void
    {
        foreach ($this->substitutions->findInactiveYearsWithOpen() as $year) {
            $this->em->wrapInTransaction(function () use ($year): void {
                $this->em->lock($year, LockMode::PESSIMISTIC_WRITE);
                // Alguien ha podido volver a activarlo mientras se esperaba.
                if (!$this->centres->isActiveYear($year->getEducationalCentre(), $year)) {
                    $this->replacement->endAll($year);
                }
            });
        }
    }
}
