<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * En desarrollo y en los tests, un icono que no está en `assets/icons/` se descarga de Iconify y nadie nota que falta; en
 * producción no se descarga nada y el icono, sencillamente, no aparece. Se arregla con `php bin/console ux:icons:import <icono>`.
 */
final class IconsAreBundledTest extends TestCase
{
    public function testEveryIconMentionedInTheCodeIsInTheRepository(): void
    {
        $root = dirname(__DIR__, 3);

        $found = 0;
        $missing = [];
        foreach ((new Finder())->files()->in([$root . '/templates', $root . '/src'])->name(['*.twig', '*.php']) as $file) {
            preg_match_all('/[\'"]heroicons:([a-z0-9-]+)[\'"]/', $file->getContents(), $matches);
            foreach ($matches[1] as $icon) {
                ++$found;
                if (!is_file($root . '/assets/icons/heroicons/' . $icon . '.svg')) {
                    $missing[] = $icon . ' (' . $file->getRelativePathname() . ')';
                }
            }
        }

        self::assertGreaterThan(0, $found);
        self::assertSame([], $missing, 'Iconos sin importar en assets/icons/heroicons/.');
    }
}
