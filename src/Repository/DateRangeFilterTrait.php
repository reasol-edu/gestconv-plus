<?php

declare(strict_types=1);

namespace App\Repository;

use App\Service\DateInput;
use Doctrine\ORM\QueryBuilder;

/** El filtro por fechas («desde» y «hasta», ambos días incluidos) de los listados de partes y sanciones y de sus exportaciones. */
trait DateRangeFilterTrait
{
    /**
     * Lee `dateFrom` y `dateTo` (Y-m-d) de los filtros: vacíos o no válidos no filtran, y si llegan al revés se ordenan,
     * como en los informes.
     *
     * @param string               $field   el campo de fecha en la consulta (p. ej. 'r.occurredAt')
     * @param array<string, mixed> $filters
     */
    private function restrictToDates(QueryBuilder $qb, string $field, array $filters): void
    {
        $rawFrom = is_string($filters['dateFrom'] ?? null) ? $filters['dateFrom'] : '';
        $rawTo   = is_string($filters['dateTo'] ?? null) ? $filters['dateTo'] : '';

        $from = DateInput::parse($rawFrom);
        $to   = DateInput::parse($rawTo);
        if ($from !== null && $to !== null && $from > $to) {
            [$rawFrom, $rawTo] = [$rawTo, $rawFrom];
            $from              = $to;
        }

        if ($from !== null) {
            $qb->andWhere($field . ' >= :dateFrom')->setParameter('dateFrom', $from);
        }
        $end = DateInput::exclusiveEnd($rawTo);
        if ($end !== null) {
            $qb->andWhere($field . ' < :dateEnd')->setParameter('dateEnd', $end);
        }
    }
}
