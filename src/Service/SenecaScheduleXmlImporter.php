<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AcademicYear;
use App\Entity\Course;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\LocationOption;
use App\Entity\LocationOptionCategory;
use App\Entity\TimeSlot;
use App\Repository\CourseRepository;
use App\Repository\GroupRepository;
use App\Repository\LocationOptionCategoryRepository;
use App\Repository\LocationOptionRepository;
use App\Repository\TimeSlotRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Importa los datos básicos del XML «Exportación de horarios» de Séneca (módulo HORARIOS): los tramos horarios, los
 * cursos con sus unidades (grupos) y las dependencias (aulas y demás espacios). El fichero no lleva las sesiones de
 * clase de cada docente, solo estos catálogos.
 *
 * Como en los demás importadores, {@see parse()} lee el fichero, {@see preview()} calcula qué haría con cada elemento y
 * {@see import()} lo aplica solo a lo que se marcó. Nunca borra nada: lo que ya existe (mismo nombre) se omite.
 *
 * - Tramos: el modelo de GestConv+ no distingue jornadas, así que se importa una sola (la que se elige) y, de ella, los
 *   tramos y los días de la semana marcados.
 * - Cursos y grupos: cada curso de Séneca que tiene unidades es un curso, y cada unidad un grupo de ese curso.
 * - Dependencias: pasan a ser ubicaciones de una categoría (existente o nueva).
 *
 * @phpstan-type SlotData array{name: string, start: string, end: string}
 * @phpstan-type ShiftData array{name: string, start: ?\DateTimeImmutable, end: ?\DateTimeImmutable, slots: list<SlotData>}
 * @phpstan-type CourseData array{name: string, groups: list<string>}
 * @phpstan-type LocationData array{name: string, suggested: bool}
 * @phpstan-type SenecaFile array{year: ?string, start: ?\DateTimeImmutable, end: ?\DateTimeImmutable, shifts: list<ShiftData>, defaultShift: int, courses: list<CourseData>, locations: list<LocationData>}
 * @phpstan-type SenecaPreview array{shifts: list<list<int>>, courses: list<array{status: string, groups: list<string>}>, locations: list<string>}
 * @phpstan-type SenecaResult array{slots: int, courses: int, groups: int, locations: int, categoryCreated: bool}
 */
final class SenecaScheduleXmlImporter
{
    /** Lunes (0) a viernes (4): los días en que Séneca aplica los tramos de la jornada. */
    public const DAYS = [0, 1, 2, 3, 4];

    /**
     * Dependencias que casi nunca se usan como «lugar de los hechos» (aseos, almacenes, instalaciones…): vienen sin
     * marcar. Es solo una sugerencia; la persona decide.
     */
    private const UNLIKELY_LOCATION = '/\b(aseos?|almac[eé]n|caldera|motores|aljibe|limpieza|vestuarios?|casa|servidores|ascensor|asociaci[oó]n)\b/iu';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TimeSlotRepository $timeSlots,
        private readonly CourseRepository $courses,
        private readonly GroupRepository $groups,
        private readonly LocationOptionRepository $locations,
        private readonly LocationOptionCategoryRepository $categories,
    ) {}

    /**
     * Lee el XML. Devuelve null si no es una exportación de horarios de Séneca.
     *
     * @return SenecaFile|null
     */
    public function parse(string $content): ?array
    {
        // Sin DTD ni entidades: un fichero de Séneca no los lleva y así no hay nada que expandir.
        if (preg_match('/<!(DOCTYPE|ENTITY)/i', $content) === 1) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $dom      = new \DOMDocument();
        $loaded   = $dom->loadXML($content, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->documentElement;
        if (!$loaded || $root === null || $root->nodeName !== 'SERVICIO' || $root->getAttribute('modulo') !== 'HORARIOS') {
            return null;
        }

        $xpath = new \DOMXPath($dom);

        $year = $this->block($xpath, 'ANNO_ACADEMICO');

        $shifts = $this->parseShifts($xpath);

        return [
            'year'         => $year['C_ANNO'] ?? null,
            'start'        => $this->date($year['F_INIHORREG'] ?? null),
            'end'          => $this->date($year['F_FINHORREG'] ?? null),
            'shifts'       => $shifts,
            'defaultShift' => $this->defaultShift($shifts),
            'courses'      => $this->parseCourses($xpath),
            'locations'    => $this->parseLocations($xpath),
        ];
    }

    /**
     * ¿Trae el fichero algo que importar?
     *
     * @param SenecaFile $parsed
     */
    public function isEmpty(array $parsed): bool
    {
        $slots = 0;
        foreach ($parsed['shifts'] as $shift) {
            $slots += count($shift['slots']);
        }

        return $slots === 0 && $parsed['courses'] === [] && $parsed['locations'] === [];
    }

    /**
     * Qué pasaría con cada elemento: por tramo, en cuántos días de lunes a viernes ya existe; por curso y grupo, «new» o
     * «exists»; por dependencia, «new» o «exists».
     *
     * @param SenecaFile $parsed
     * @return SenecaPreview
     */
    public function preview(array $parsed, EducationalCentre $centre, AcademicYear $year): array
    {
        $existingSlots = $this->existingSlotSignatures($year);
        $shifts        = [];
        foreach ($parsed['shifts'] as $shift) {
            $row = [];
            foreach ($shift['slots'] as $slot) {
                $count = 0;
                foreach (self::DAYS as $day) {
                    if (isset($existingSlots[$this->slotSignature($slot['name'], $day, $slot['start'], $slot['end'])])) {
                        ++$count;
                    }
                }
                $row[] = $count;
            }
            $shifts[] = $row;
        }

        $existingCourses = $this->existingCourses($year);
        $courses         = [];
        foreach ($parsed['courses'] as $course) {
            $existing = $existingCourses[mb_strtolower($course['name'])] ?? null;
            $groups   = $existing !== null ? $this->existingGroups($existing) : [];
            $courses[] = [
                'status' => $existing !== null ? 'exists' : 'new',
                'groups' => array_map(
                    static fn (string $name): string => isset($groups[mb_strtolower($name)]) ? 'exists' : 'new',
                    $course['groups'],
                ),
            ];
        }

        $existingLocations = $this->existingLocationNames($centre);
        $locations         = array_map(
            static fn (array $location): string => isset($existingLocations[mb_strtolower($location['name'])]) ? 'exists' : 'new',
            $parsed['locations'],
        );

        return ['shifts' => $shifts, 'courses' => $courses, 'locations' => $locations];
    }

    /**
     * @param SenecaFile            $parsed
     * @param int|null              $shiftIndex      jornada de la que se importan tramos (null: ninguno)
     * @param list<int>             $slotIndexes     tramos elegidos de esa jornada
     * @param list<int>             $days            días de la semana (0 = lunes)
     * @param list<int>             $courseIndexes   cursos elegidos; elegir un grupo implica importar su curso
     * @param array<int, list<int>> $groupIndexes    grupos elegidos de cada curso
     * @param list<int>             $locationIndexes dependencias elegidas
     * @param LocationOptionCategory|string|null $category categoría de las ubicaciones, o el nombre de una nueva
     * @return SenecaResult
     */
    public function import(
        array $parsed,
        EducationalCentre $centre,
        AcademicYear $year,
        ?int $shiftIndex,
        array $slotIndexes,
        array $days,
        array $courseIndexes,
        array $groupIndexes,
        array $locationIndexes,
        LocationOptionCategory|string|null $category,
    ): array {
        $result = ['slots' => 0, 'courses' => 0, 'groups' => 0, 'locations' => 0, 'categoryCreated' => false];

        // ── Tramos ───────────────────────────────────────────────────────────
        $shift = $shiftIndex !== null ? ($parsed['shifts'][$shiftIndex] ?? null) : null;
        if ($shift !== null) {
            $existing = $this->existingSlotSignatures($year);
            foreach (array_unique($slotIndexes) as $slotIndex) {
                $slot = $shift['slots'][$slotIndex] ?? null;
                if ($slot === null) {
                    continue;
                }
                foreach (array_unique($days) as $day) {
                    $signature = $this->slotSignature($slot['name'], $day, $slot['start'], $slot['end']);
                    if (!in_array($day, self::DAYS, true) || isset($existing[$signature])) {
                        continue;
                    }
                    $start = \DateTimeImmutable::createFromFormat('!H:i', $slot['start']);
                    $end   = \DateTimeImmutable::createFromFormat('!H:i', $slot['end']);
                    if ($start === false || $end === false) {
                        continue;
                    }
                    $existing[$signature] = true;
                    $this->em->persist(
                        (new TimeSlot())->setAcademicYear($year)->setName($slot['name'])->setDayOfWeek($day)->setStartTime($start)->setEndTime($end),
                    );
                    ++$result['slots'];
                }
            }
        }

        // ── Cursos y grupos ──────────────────────────────────────────────────
        $existingCourses = $this->existingCourses($year);
        $wanted          = array_unique([...$courseIndexes, ...array_keys(array_filter($groupIndexes, static fn (array $list): bool => $list !== []))]);
        sort($wanted);
        foreach ($wanted as $courseIndex) {
            $courseData = $parsed['courses'][$courseIndex] ?? null;
            if ($courseData === null) {
                continue;
            }

            $course = $existingCourses[mb_strtolower($courseData['name'])] ?? null;
            if ($course === null) {
                $course = (new Course())->setName($courseData['name'])->setAcademicYear($year);
                $this->em->persist($course);
                $existingCourses[mb_strtolower($courseData['name'])] = $course;
                ++$result['courses'];
                $existingGroups = [];
            } else {
                $existingGroups = $this->existingGroups($course);
            }

            foreach (array_unique($groupIndexes[$courseIndex] ?? []) as $groupIndex) {
                $name = $courseData['groups'][$groupIndex] ?? null;
                if ($name === null || isset($existingGroups[mb_strtolower($name)])) {
                    continue;
                }
                $group = (new Group())->setName($name)->setCourse($course);
                $this->em->persist($group);
                $existingGroups[mb_strtolower($name)] = $group;
                ++$result['groups'];
            }
        }

        // ── Dependencias ─────────────────────────────────────────────────────
        $existingNames = $this->existingLocationNames($centre);
        $pending       = [];
        foreach (array_unique($locationIndexes) as $index) {
            $location = $parsed['locations'][$index] ?? null;
            if ($location !== null && !isset($existingNames[mb_strtolower($location['name'])])) {
                $pending[mb_strtolower($location['name'])] = $location['name'];
            }
        }
        if ($pending !== [] && $category !== null) {
            if (is_string($category)) {
                $category = (new LocationOptionCategory())
                    ->setEducationalCentre($centre)
                    ->setName($category)
                    ->setPosition(count($this->categories->findBy(['educationalCentre' => $centre])));
                $this->em->persist($category);
                $result['categoryCreated'] = true;
            }
            $position = count($this->locations->findByCategoryOrdered($category));
            foreach ($pending as $name) {
                $this->em->persist(
                    (new LocationOption())->setEducationalCentre($centre)->setCategory($category)->setName($name)->setPosition($position++),
                );
                ++$result['locations'];
            }
        }

        $this->em->flush();

        return $result;
    }

    // ── lectura del XML ─────────────────────────────────────────────────────

    /** @return array<string, string> los datos del primer grupo con ese nombre (los que cuelgan directamente de él) */
    private function block(\DOMXPath $xpath, string $seq): array
    {
        $data = [];
        foreach ($xpath->query(sprintf('//grupo_datos[@seq="%s"]/dato', $seq)) ?: [] as $dato) {
            if ($dato instanceof \DOMElement) {
                $data[$dato->getAttribute('nombre_dato')] = trim($dato->textContent);
            }
        }

        return $data;
    }

    /** @return list<array<string, string>> un elemento por cada grupo hijo, con sus datos por nombre */
    private function rows(\DOMXPath $xpath, string $seq): array
    {
        $rows = [];
        foreach ($xpath->query(sprintf('//grupo_datos[@seq="%s"]/grupo_datos', $seq)) ?: [] as $group) {
            if (!$group instanceof \DOMElement) {
                continue;
            }
            $row = [];
            foreach ($xpath->query('dato', $group) ?: [] as $dato) {
                if ($dato instanceof \DOMElement) {
                    $row[$dato->getAttribute('nombre_dato')] = trim($dato->textContent);
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return list<ShiftData> */
    private function parseShifts(\DOMXPath $xpath): array
    {
        $slotsByShift = [];
        foreach ($this->rows($xpath, 'TRAMOS_HORARIOS') as $row) {
            $start = $this->minutes($row['N_INICIO'] ?? null);
            $end   = $this->minutes($row['N_FIN'] ?? null);
            $name  = $row['T_HORCEN'] ?? '';
            if ($name === '' || $start === null || $end === null || $start >= $end) {
                continue;
            }
            $slotsByShift[$row['X_PLAJORESCCEN'] ?? ''][] = ['name' => $name, 'start' => $start, 'end' => $end];
        }

        $shifts = [];
        foreach ($this->rows($xpath, 'JORNADAS_ESCOLARES') as $row) {
            $slots = $slotsByShift[$row['X_PLAJORESCCEN'] ?? ''] ?? [];
            if ($slots === []) {
                continue;
            }
            usort($slots, static fn (array $a, array $b): int => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);
            $shifts[] = [
                'name'  => $row['C_NOMBRE'] ?? '',
                'start' => $this->date($row['F_INIHORREG'] ?? null),
                'end'   => $this->date($row['F_FINHORREG'] ?? null),
                'slots' => $slots,
            ];
        }

        return $shifts;
    }

    /**
     * La jornada que más dura (la de «curso normal», frente a la de los días antes de empezar las clases).
     *
     * @param list<ShiftData> $shifts
     */
    private function defaultShift(array $shifts): int
    {
        $best     = 0;
        $bestSpan = -1;
        foreach ($shifts as $index => $shift) {
            $span = $shift['start'] !== null && $shift['end'] !== null ? $shift['end']->getTimestamp() - $shift['start']->getTimestamp() : 0;
            if ($span > $bestSpan) {
                $best     = $index;
                $bestSpan = $span;
            }
        }

        return $best;
    }

    /** @return list<CourseData> solo los cursos que tienen alguna unidad */
    private function parseCourses(\DOMXPath $xpath): array
    {
        $names = [];
        foreach ($this->rows($xpath, 'CURSOS_DEL_CENTRO') as $row) {
            if (($row['X_OFERTAMATRIG'] ?? '') !== '' && ($row['D_OFERTAMATRIG'] ?? '') !== '') {
                $names[$row['X_OFERTAMATRIG']] = $row['D_OFERTAMATRIG'];
            }
        }

        $groupsByCourse = [];
        foreach ($this->rows($xpath, 'UNIDADES') as $row) {
            $course = $row['X_OFERTAMATRIG'] ?? '';
            $unit   = $row['T_NOMBRE'] ?? '';
            if ($unit !== '' && isset($names[$course])) {
                $groupsByCourse[$course][mb_strtolower($unit)] = $unit;
            }
        }

        $courses = [];
        foreach ($names as $id => $name) {
            if (isset($groupsByCourse[$id])) {
                $groups = array_values($groupsByCourse[$id]);
                sort($groups, SORT_NATURAL | SORT_FLAG_CASE);
                $courses[] = ['name' => $name, 'groups' => $groups];
            }
        }

        return $courses;
    }

    /** @return list<LocationData> */
    private function parseLocations(\DOMXPath $xpath): array
    {
        $locations = [];
        foreach ($this->rows($xpath, 'DEPENDENCIAS') as $row) {
            $name = $row['D_DEPENDENCIA'] ?? '';
            if ($name !== '' && !isset($locations[mb_strtolower($name)])) {
                $locations[mb_strtolower($name)] = ['name' => $name, 'suggested' => preg_match(self::UNLIKELY_LOCATION, $name) !== 1];
            }
        }
        $locations = array_values($locations);
        usort($locations, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $locations;
    }

    /** «HH:MM» a partir de los minutos desde las 00:00. */
    private function minutes(?string $value): ?string
    {
        if ($value === null || !ctype_digit($value) || (int) $value >= 24 * 60) {
            return null;
        }

        return sprintf('%02d:%02d', intdiv((int) $value, 60), (int) $value % 60);
    }

    private function date(?string $value): ?\DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!d/m/Y', $value);

        return $date === false ? null : $date;
    }

    // ── lo que ya existe ────────────────────────────────────────────────────

    private function slotSignature(string $name, int $day, string $start, string $end): string
    {
        return mb_strtolower($name) . '|' . $day . '|' . $start . '|' . $end;
    }

    /** @return array<string, true> */
    private function existingSlotSignatures(AcademicYear $year): array
    {
        $existing = [];
        foreach ($this->timeSlots->findByAcademicYearOrdered($year) as $slot) {
            $existing[$this->slotSignature($slot->getName(), $slot->getDayOfWeek(), $slot->getStartTime()->format('H:i'), $slot->getEndTime()->format('H:i'))] = true;
        }

        return $existing;
    }

    /** @return array<string, Course> */
    private function existingCourses(AcademicYear $year): array
    {
        $existing = [];
        foreach ($this->courses->findByAcademicYearOrdered($year) as $course) {
            $existing[mb_strtolower($course->getName())] = $course;
        }

        return $existing;
    }

    /** @return array<string, Group> */
    private function existingGroups(Course $course): array
    {
        $existing = [];
        foreach ($this->groups->findByCourseOrderedByName($course) as $group) {
            $existing[mb_strtolower($group->getName())] = $group;
        }

        return $existing;
    }

    /** @return array<string, true> */
    private function existingLocationNames(EducationalCentre $centre): array
    {
        $existing = [];
        foreach ($this->locations->findByCentreOrdered($centre) as $location) {
            $existing[mb_strtolower($location->getName())] = true;
        }

        return $existing;
    }
}
