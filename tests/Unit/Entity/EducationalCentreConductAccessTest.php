<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\EducationalCentre;
use App\Entity\PersonName;
use App\Entity\Teacher;
use PHPUnit\Framework\TestCase;

/** Quién ve toda la convivencia del centro: administración, comisión de convivencia y orientación; el resto, no. */
class EducationalCentreConductAccessTest extends TestCase
{
    public function testTheRolesWithFullAccess(): void
    {
        $centre    = new EducationalCentre();
        $admin     = $this->teacher('admin');
        $committee = $this->teacher('comision');
        $counselor = $this->teacher('orientacion');
        $global    = $this->teacher('global')->setAdmin(true);
        $centre->addAdmin($admin)->addCommitteeMember($committee)->addCounselor($counselor);

        foreach ([$admin, $committee, $counselor, $global] as $teacher) {
            self::assertTrue($centre->grantsFullConductAccess($teacher), $teacher->getUsername());
        }
        self::assertFalse($centre->grantsFullConductAccess($this->teacher('docente')));
    }

    private function teacher(string $username): Teacher
    {
        return (new Teacher(new PersonName('Nombre', 'Apellido')))->setUsername($username);
    }
}
