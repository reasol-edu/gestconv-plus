<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StudentReferral;
use App\Entity\Teacher;
use App\Service\Push\PushNotifier;

/** Los avisos de los destinos de expulsión: hoy, solo cuando alguien al que se esperaba no se presenta. */
class ReferralNotifier
{
    public function __construct(private readonly PushNotifier $push) {}

    /** Avisa a quien envió al alumno y a la tutoría de su grupo, salvo a quien lo ha anotado. */
    public function noShow(StudentReferral $visit, Teacher $actor): void
    {
        $recipients = [];
        $add        = static function (?Teacher $teacher) use (&$recipients, $actor): void {
            if ($teacher !== null && !$teacher->getId()->equals($actor->getId())) {
                $recipients[$teacher->getId()->toRfc4122()] = $teacher;
            }
        };

        $add($visit->getIncidentReport()?->getRegisteredBy());
        $add($visit->getSanction()?->getRegisteredBy());
        foreach ($visit->getGroup()->getTutors() as $tutor) {
            $add($tutor);
        }

        if ($recipients !== []) {
            $this->push->referralNoShow($visit, array_values($recipients));
        }
    }
}
