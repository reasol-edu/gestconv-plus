<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\EducationalCentre;
use App\Entity\Teacher;
use Doctrine\ORM\QueryBuilder;

/**
 * La restricción de lo que ve cada docente en las consultas de convivencia, la misma que en las fichas: quien tiene acceso
 * completo ({@see EducationalCentre::grantsFullConductAccess()}) lo ve todo; el resto, solo los partes que registró y los de
 * los grupos que tutoriza (y las sanciones de esos partes).
 */
trait ConductVisibilityTrait
{
    /**
     * @param string      $reportAlias el alias del parte (IncidentReport) en la consulta
     * @param string|null $joinReports si la raíz es una sanción, la asociación con sus partes (p. ej. 's.reports'), que solo se
     *                                 une cuando hace falta restringir
     * @param string      $groupAlias  el alias del grupo (Group)
     */
    private function restrictToViewer(
        QueryBuilder $qb,
        EducationalCentre $centre,
        Teacher $viewer,
        string $reportAlias = 'r',
        ?string $joinReports = null,
        string $groupAlias = 'g',
    ): void {
        if ($centre->grantsFullConductAccess($viewer)) {
            return;
        }

        if ($joinReports !== null) {
            $qb->join($joinReports, $reportAlias);
        }

        $qb->andWhere($qb->expr()->orX(
            $reportAlias . '.registeredBy = :viewer',
            ':viewer MEMBER OF ' . $groupAlias . '.tutors',
        ))->setParameter('viewer', $viewer->getId(), 'uuid');
    }
}
