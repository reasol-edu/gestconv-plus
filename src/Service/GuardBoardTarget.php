<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Activity;
use App\Entity\GuardCoverage;
use App\Entity\GuardPost;
use App\Entity\GuardShift;

/**
 * Una tarjeta del reparto de un tramo: la clase de un docente ausente (con actividad dejada), una clase dada de alta a mano o un
 * puesto rotatorio, con quien la cubre. La cobertura puede no existir todavía: se crea con la primera asignación.
 */
final readonly class GuardBoardTarget
{
    public const string ACTIVITY = 'activity';
    public const string CLASS_ROOM = 'coverage';
    public const string POST = 'post';

    /**
     * @param self::ACTIVITY|self::CLASS_ROOM|self::POST $type
     * @param list<GuardShift>                            $shifts
     * @param int                                         $neededMinutes minutos que hay que cubrir (0: no se avisa de que falten)
     */
    public function __construct(
        public string $type,
        public ?Activity $activity,
        public ?GuardCoverage $coverage,
        public ?GuardPost $post,
        public array $shifts,
        public int $neededMinutes,
    ) {}

    /** Identificador de la tarjeta para las acciones: «activity:<id>», «coverage:<id>» o «post:<id>». */
    public function key(): string
    {
        return match ($this->type) {
            self::ACTIVITY   => 'activity:' . $this->activity?->getId()->toRfc4122(),
            self::CLASS_ROOM => 'coverage:' . $this->coverage?->getId()->toRfc4122(),
            default          => 'post:' . $this->post?->getId()->toRfc4122(),
        };
    }

    public function coveredMinutes(): int
    {
        return array_sum(array_map(static fn (GuardShift $shift): int => $shift->getMinutes(), $this->shifts));
    }

    /** Los minutos que faltan por cubrir (varias personas pueden turnarse hasta llegar a los necesarios). */
    public function missingMinutes(): int
    {
        return max(0, $this->neededMinutes - $this->coveredMinutes());
    }

    public function isCovered(): bool
    {
        return $this->neededMinutes > 0 && $this->missingMinutes() === 0;
    }

    public function isPost(): bool
    {
        return $this->type === self::POST;
    }
}
