<?php

declare(strict_types=1);

namespace App\Service;

/** Una categoría (las aulas o un puesto) en el formulario de compensación de un docente. */
final readonly class GuardCompensationRow
{
    public function __construct(
        /** {@see \App\Entity\GuardCompensation::CLASSES} o el id del puesto. */
        public string $key,
        /** Nombre del puesto (null: las aulas a cubrir). */
        public ?string $name,
        /** Lo que lleva acumulado el docente. */
        public int $current,
        /** Lo que lleva quien menos tiene de sus compañeros del tramo (null: no tiene compañeros). */
        public ?int $lowest,
    ) {}

    /** Lo que le falta para igualar al compañero que menos lleva. */
    public function proposal(): int
    {
        return max(0, ($this->lowest ?? 0) - $this->current);
    }
}
