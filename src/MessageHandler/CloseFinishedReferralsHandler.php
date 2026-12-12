<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\CloseFinishedReferralsMessage;
use App\Service\ReferralRoster;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Cierra las visitas a los destinos de expulsión de días anteriores que nadie marcó como terminadas, para que el alumnado no figure
 * allí «presente» para siempre. No inventa una hora de salida (ver {@see ReferralRoster::closeFinishedVisits()}).
 */
#[AsMessageHandler]
final class CloseFinishedReferralsHandler
{
    public function __construct(private readonly ReferralRoster $referrals) {}

    public function __invoke(CloseFinishedReferralsMessage $message): void
    {
        $this->referrals->closeFinishedVisits();
    }
}
