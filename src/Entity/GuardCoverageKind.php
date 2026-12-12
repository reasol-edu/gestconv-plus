<?php

declare(strict_types=1);

namespace App\Entity;

/** Qué se cubre en una guardia: la clase de un grupo (por una ausencia o sobrevenida) o un puesto rotatorio. */
enum GuardCoverageKind: string
{
    case ClassRoom = 'class';
    case Post      = 'post';
}
