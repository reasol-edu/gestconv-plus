<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Una asignación de guardia que no se puede hacer. `reason` es una de las constantes (el controlador la traduce con
 * «guard.error.<reason>») y `params` lleva lo que el mensaje necesita (p. ej. los minutos libres del docente).
 */
final class GuardRosterException extends \DomainException
{
    /** Quien lo intenta no puede gestionar este tramo. */
    public const string FORBIDDEN = 'forbidden';
    /** El plazo para que el profesorado de guardia edite ese día ya ha pasado (la dirección sí puede). */
    public const string CLOSED = 'closed';
    /** Los minutos no son un múltiplo de 5 o no son positivos. */
    public const string INVALID_MINUTES = 'invalid_minutes';
    /** El docente sumaría más minutos que los del tramo. Parámetro `free`: lo que le queda. */
    public const string OVER_CAPACITY = 'over_capacity';
    /** El docente no está de guardia en el tramo ese día (o está ausente). */
    public const string NOT_AVAILABLE = 'not_available';
    /** Lo pedido no existe o no corresponde (puesto no habilitado en el tramo, etc.). */
    public const string NOT_FOUND = 'not_found';
    /** No se puede borrar una cobertura con asignaciones. */
    public const string IN_USE = 'in_use';
    /** Minutos de compensación negativos, que no son múltiplo de 5 o excesivos. Parámetro `max`. */
    public const string INVALID_COMPENSATION = 'invalid_compensation';
    /** Una compensación que no suma nada en ninguna categoría. */
    public const string NO_MINUTES = 'no_minutes';
    /** Falta el motivo de la compensación. */
    public const string REASON_REQUIRED = 'reason_required';

    /** @param array<string, scalar> $params */
    public function __construct(public readonly string $reason, public readonly array $params = [])
    {
        parent::__construct($reason);
    }
}
