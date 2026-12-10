<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\PersonName;
use App\Entity\Student;
use App\Repository\CourseRepository;
use App\Repository\GroupRepository;
use App\Repository\StudentRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Importación del alumnado desde el CSV de matrícula de Séneca, en dos pasos: la vista previa ({@see preview()}), que cuenta lo
 * que se creará o actualizará por grupo y detecta los grupos nuevos y los ambiguos, y la importación ({@see createGroups()} con lo
 * que se haya elegido y luego {@see import()}), que solo toca los grupos marcados.
 *
 * Un grupo del CSV («Unidad») se busca por su nombre en el curso activo; si hay varios grupos con ese nombre (en cursos distintos),
 * por su curso («Curso»). Un grupo que no existe es nuevo, salvo que el mismo nombre aparezca en el CSV con varios cursos: entonces
 * es un conflicto que resuelve quien importa eligiendo el curso.
 *
 * @phpstan-type Row array<string, string>
 * @phpstan-type Preview array{
 *   created: int,
 *   updated: int,
 *   skipped: int,
 *   newCourses: array<string, array{courseName: string, isNew: bool, groups: array<string, array{key: string, groupName: string, created: int, updated: int}>}>,
 *   existingGroupStats: array<string, array{group: Group, name: string, courseName: string, created: int, updated: int}>,
 *   conflictGroups: array<string, array{groupName: string, courseNames: list<string>, created: int, updated: int}>
 * }
 */
final class StudentImporter
{
    /** Columnas imprescindibles del CSV de Séneca. */
    public const REQUIRED_COLUMNS = ['Estado Matrícula', 'Nº Id. Escolar', 'Primer apellido', 'Segundo apellido', 'Nombre', 'Unidad', 'Curso'];

    /** Separa curso y grupo en la clave de un grupo nuevo que se envía desde la vista previa. */
    public const KEY_SEPARATOR = '|||';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GroupRepository $groups,
        private readonly CourseRepository $courses,
        private readonly StudentRepository $students,
    ) {}

    /**
     * Lo que haría la importación, sin tocar nada.
     *
     * @param list<Row> $rows
     * @return Preview
     */
    public function preview(EducationalCentre $centre, array $rows): array
    {
        $groups    = $this->groupsByName($centre);
        $courses   = $this->coursesByName($centre);
        $known     = array_map(static fn (): bool => true, $this->existingStudents($rows));
        $ambiguous = $this->ambiguousNewGroups($rows, $groups);

        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'newCourses' => [], 'existingGroupStats' => [], 'conflictGroups' => []];

        foreach ($rows as $row) {
            $data = $this->readRow($row);
            if ($data === null) {
                ++$result['skipped'];
                continue;
            }

            $isNew = !isset($known[$data['studentId']]);
            $known[$data['studentId']] = true;
            ++$result[$isNew ? 'created' : 'updated'];

            if ($data['group'] === '' || $data['course'] === '') {
                continue;
            }

            $counter     = $isNew ? 'created' : 'updated';
            $group       = $this->findGroup($groups, $data['group'], $data['course']);
            $groupLower  = mb_strtolower($data['group']);
            $courseLower = mb_strtolower($data['course']);

            if ($group !== null) {
                $id = $group->getId()->toRfc4122();
                $result['existingGroupStats'][$id] ??= [
                    'group'      => $group,
                    'name'       => $group->getName(),
                    'courseName' => $group->getCourse()->getName(),
                    'created'    => 0,
                    'updated'    => 0,
                ];
                ++$result['existingGroupStats'][$id][$counter];
            } elseif (isset($ambiguous[$groupLower])) {
                // El mismo nombre de grupo aparece con varios cursos: decide quien importa.
                $result['conflictGroups'][$groupLower] ??= [
                    'groupName'   => $data['group'],
                    'courseNames' => array_values($ambiguous[$groupLower]),
                    'created'     => 0,
                    'updated'     => 0,
                ];
                ++$result['conflictGroups'][$groupLower][$counter];
            } else {
                $key = $data['course'] . self::KEY_SEPARATOR . $data['group'];
                $result['newCourses'][$courseLower] ??= [
                    'courseName' => $data['course'],
                    'isNew'      => !isset($courses[$courseLower]),
                    'groups'     => [],
                ];
                $result['newCourses'][$courseLower]['groups'][$key] ??= [
                    'key'       => $key,
                    'groupName' => $data['group'],
                    'created'   => 0,
                    'updated'   => 0,
                ];
                ++$result['newCourses'][$courseLower]['groups'][$key][$counter];
            }
        }

        ksort($result['newCourses']);
        ksort($result['conflictGroups']);
        uasort($result['existingGroupStats'], static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $result;
    }

    /**
     * Crea los grupos nuevos elegidos en la vista previa (y su curso si no existe) y devuelve sus ids, para añadirlos a los
     * grupos que se importan. Deja los cambios guardados.
     *
     * @param list<string>                                $newGroupKeys    «curso|||grupo» de los grupos nuevos sin ambigüedad
     * @param list<array{group: string, course: string}> $conflictChoices el curso elegido para cada grupo ambiguo
     * @return list<string>
     */
    public function createGroups(EducationalCentre $centre, array $newGroupKeys, array $conflictChoices): array
    {
        $choices = $conflictChoices;
        foreach ($newGroupKeys as $key) {
            $parts = explode(self::KEY_SEPARATOR, $key, 2);
            if (count($parts) === 2) {
                $choices[] = ['course' => $parts[0], 'group' => $parts[1]];
            }
        }

        $year    = $centre->getActiveAcademicYear();
        $courses = $this->coursesByName($centre);
        $ids     = [];
        foreach ($choices as $choice) {
            $courseName = trim($choice['course']);
            $groupName  = trim($choice['group']);
            if ($courseName === '' || $groupName === '' || $year === null) {
                continue;
            }

            $courseLower = mb_strtolower($courseName);
            if (!isset($courses[$courseLower])) {
                $courses[$courseLower] = (new Course())->setName($courseName)->setAcademicYear($year);
                $this->em->persist($courses[$courseLower]);
            }

            $group = (new Group())->setName($groupName)->setCourse($courses[$courseLower]);
            $this->em->persist($group);
            $ids[] = $group->getId()->toRfc4122();
        }
        $this->em->flush();

        return $ids;
    }

    /**
     * Crea o actualiza el alumnado del CSV en los grupos permitidos (las filas de otros grupos, o de grupos que no existen, se
     * saltan). No guarda: quien llama hace el flush.
     *
     * @param list<Row>    $rows
     * @param list<string> $allowedGroupIds
     * @return array{created: int, updated: int, skipped: int}
     */
    public function import(EducationalCentre $centre, array $rows, array $allowedGroupIds): array
    {
        $groups   = $this->groupsByName($centre);
        $existing = $this->existingStudents($rows);
        $allowed  = array_flip($allowedGroupIds);
        $result   = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($rows as $row) {
            $data = $this->readRow($row);
            if ($data === null) {
                ++$result['skipped'];
                continue;
            }

            $group = $data['group'] !== '' ? $this->findGroup($groups, $data['group'], $data['course']) : null;
            if (($data['group'] !== '' && $group === null) || ($group !== null && !isset($allowed[$group->getId()->toRfc4122()]))) {
                ++$result['skipped'];
                continue;
            }

            $name    = new PersonName($data['firstName'], $data['lastName']);
            $student = $existing[$data['studentId']] ?? null;
            if ($student === null) {
                $student = (new Student($name))->setStudentId($data['studentId']);
                $this->em->persist($student);
                $existing[$data['studentId']] = $student;
                ++$result['created'];
            } else {
                $student->setName($name);
                ++$result['updated'];
            }

            $this->applyContact($student, $row);
            if ($group !== null && !$student->getGroups()->contains($group)) {
                $student->addGroup($group);
            }
        }

        return $result;
    }

    /**
     * Los datos de una fila que se puede importar, o null si se salta (baja en la matrícula o faltan datos imprescindibles).
     *
     * @param Row $row
     * @return array{studentId: string, firstName: string, lastName: string, group: string, course: string}|null
     */
    private function readRow(array $row): ?array
    {
        $studentId = $row['Nº Id. Escolar'] ?? '';
        $firstName = $row['Nombre'] ?? '';
        $lastName1 = $row['Primer apellido'] ?? '';
        $lastName2 = $row['Segundo apellido'] ?? '';

        if (($row['Estado Matrícula'] ?? '') !== '' || $studentId === '' || $firstName === '' || $lastName1 === '') {
            return null;
        }

        return [
            'studentId' => $studentId,
            'firstName' => $firstName,
            'lastName'  => $lastName2 !== '' ? $lastName1 . ' ' . $lastName2 : $lastName1,
            'group'     => $row['Unidad'] ?? '',
            'course'    => $row['Curso'] ?? '',
        ];
    }

    /** @param Row $row */
    private function applyContact(Student $student, array $row): void
    {
        $col      = static fn (string $name): string => $row[$name] ?? '';
        $nullable = static fn (string $v): ?string => $v !== '' ? $v : null;

        // «Apellidos, Nombre» del tutor o tutora («Primer» o «Segundo»), o null si la fila no trae ninguno de los dos.
        $tutorName = static function (string $ordinal) use ($col, $nullable): ?string {
            $first = $col('Nombre ' . $ordinal . ' tutor');
            $last  = trim($col('Primer apellido ' . $ordinal . ' tutor') . ' ' . $col('Segundo apellido ' . $ordinal . ' tutor'));

            return $first === '' && $last === '' ? null : $nullable(trim(implode(', ', array_filter([$last, $first]))));
        };

        // Un nombre que no viene no borra el que ya hay; el correo y los teléfonos se toman tal cual del CSV.
        $name1 = $tutorName('Primer');
        if ($name1 !== null) {
            $student->setTutorName1($name1);
        }
        $name2 = $tutorName('Segundo');
        if ($name2 !== null) {
            $student->setTutorName2($name2);
        }
        $student->setTutorEmail1($nullable($col('Correo Electrónico Primer tutor')));
        $student->setTutorEmail2($nullable($col('Correo Electrónico Segundo tutor')));

        $student->setContactPhone1($nullable($col('Teléfono Primer tutor')));
        $student->setContactPhone2($nullable($col('Teléfono Segundo tutor')));
        $student->setContactPhone3($nullable($col('Teléfono')));

        $observations = $col('Observaciones de la matrícula');
        if ($observations !== '') {
            $student->setDetails($observations);
        }
    }

    /**
     * El grupo de una fila: por su nombre si es único en el curso activo; si varios grupos se llaman igual, el del curso de la fila
     * (y ninguno si no coincide, para no meter a nadie en el grupo de otro curso).
     *
     * @param array<string, list<Group>> $groupsByName
     */
    private function findGroup(array $groupsByName, string $groupName, string $courseName): ?Group
    {
        $candidates = $groupsByName[mb_strtolower($groupName)] ?? [];
        if (count($candidates) === 1) {
            return $candidates[0];
        }

        foreach ($candidates as $group) {
            if (mb_strtolower($group->getCourse()->getName()) === mb_strtolower($courseName)) {
                return $group;
            }
        }

        return null;
    }

    /**
     * Nombres de grupo que no existen y aparecen en el CSV con más de un curso: nombre en minúsculas => cursos.
     *
     * @param list<Row>                  $rows
     * @param array<string, list<Group>> $groups
     * @return array<string, array<string, string>>
     */
    private function ambiguousNewGroups(array $rows, array $groups): array
    {
        $coursesByGroup = [];
        foreach ($rows as $row) {
            $group  = $row['Unidad'] ?? '';
            $course = $row['Curso'] ?? '';
            if ($group === '' || $course === '' || $this->findGroup($groups, $group, $course) !== null) {
                continue;
            }
            $coursesByGroup[mb_strtolower($group)][mb_strtolower($course)] = $course;
        }

        return array_filter($coursesByGroup, static fn (array $courses): bool => count($courses) > 1);
    }

    /** @return array<string, list<Group>> nombre en minúsculas => grupos del curso activo con ese nombre */
    private function groupsByName(EducationalCentre $centre): array
    {
        $map = [];
        foreach ($this->groups->findByActiveYearOfCentreOrderedByName($centre) as $group) {
            $map[mb_strtolower($group->getName())][] = $group;
        }

        return $map;
    }

    /** @return array<string, Course> nombre en minúsculas => curso del curso académico activo */
    private function coursesByName(EducationalCentre $centre): array
    {
        $year = $centre->getActiveAcademicYear();
        if ($year === null) {
            return [];
        }

        $map = [];
        foreach ($this->courses->findByAcademicYearOrdered($year) as $course) {
            $map[mb_strtolower($course->getName())] = $course;
        }

        return $map;
    }

    /**
     * @param list<Row> $rows
     * @return array<string, Student> por «Nº Id. Escolar»
     */
    private function existingStudents(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (($row['Nº Id. Escolar'] ?? '') !== '') {
                $ids[] = $row['Nº Id. Escolar'];
            }
        }

        return $this->students->findByStudentIds(array_values(array_unique($ids)));
    }
}
