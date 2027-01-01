<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Teacher;

/** Lo que hay que decidir al volver un docente: qué pasa a ser suyo, qué deja de tener y quién deja el curso. */
final readonly class SubstitutionEnding
{
    /**
     * @param array<string, InheritableAssignment> $gained   lo que se asignó a sus sustitutos durante la sustitución, por clave
     * @param array<string, true>                  $proposed las claves de `gained` que lo normal es que pasen a quien vuelve
     * @param array<string, InheritableAssignment> $lost     lo que se les quitó y quien vuelve conserva, por clave
     * @param list<Teacher>                        $leavers  quienes pueden dejar el curso
     * @param list<Teacher>                        $leaving  quienes lo normal es que lo dejen: los que no tienen nada más en él
     */
    public function __construct(
        public array $gained = [],
        public array $proposed = [],
        public array $lost = [],
        public array $leavers = [],
        public array $leaving = [],
    ) {}
}
