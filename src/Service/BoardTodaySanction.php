<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Group;
use App\Entity\Sanction;
use App\Entity\Student;

final readonly class BoardTodaySanction
{
    /** @param string|null $destination dónde se espera al alumno mientras dure la sanción (aula de convivencia…), si alguna medida lo indica */
    public function __construct(
        public Student $student,
        public Group $group,
        public string $label,
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
        public ?string $destination = null,
    ) {}

    /** El destino de expulsión al que llevan las medidas de la sanción (si son varios, todos), o null si ninguna lo tiene. */
    public static function destinationOf(Sanction $sanction): ?string
    {
        $names = [];
        foreach ($sanction->getMeasures() as $measure) {
            $post = $measure->getReferralPost();
            if ($post !== null) {
                $names[$post->getName()] = true;
            }
        }

        return $names === [] ? null : implode(', ', array_keys($names));
    }
}
