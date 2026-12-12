<?php

declare(strict_types=1);

namespace App\Entity;

/**
 * Qué pasó con un alumno derivado a un destino de expulsión. «Esperado» no es un estado: las llegadas esperadas se calculan a partir
 * de los partes y las sanciones, y la visita solo existe cuando quien atiende el destino actúa.
 */
enum ReferralStatus: string
{
    /** El alumno está en el destino. */
    case Present = 'present';
    /** El alumno estuvo y ya se ha ido. */
    case Left = 'left';
    /** Se le esperaba y no se presentó. */
    case NoShow = 'no_show';
}
