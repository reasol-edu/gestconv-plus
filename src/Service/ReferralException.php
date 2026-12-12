<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Una operación sobre un destino de expulsión que no se puede hacer. `reason` es una de las constantes (la pantalla la traduce
 * con «referral.error.<reason>»).
 */
final class ReferralException extends \DomainException
{
    /** Quien lo intenta no atiende este destino (ni es de la dirección). */
    public const string FORBIDDEN = 'forbidden';
    /** El plazo para que el profesorado corrija ese día ya ha pasado (la dirección sí puede). */
    public const string CLOSED = 'closed';
    /** El destino no existe, no está activo o no admite alumnado expulsado, o el alumno no es de este centro. */
    public const string NOT_FOUND = 'not_found';
    /** El cambio de estado no procede (p. ej. dar salida a quien ya salió). */
    public const string INVALID_STATE = 'invalid_state';
    /** El alumno ya tiene su visita anotada en ese destino ese día. */
    public const string ALREADY = 'already';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
