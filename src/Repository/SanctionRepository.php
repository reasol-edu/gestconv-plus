<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\GroupTeacher;
use App\Entity\GuardPost;
use App\Entity\IncidentReport;
use App\Entity\Sanction;
use App\Entity\SanctionMeasure;
use App\Entity\SanctionTask;
use App\Entity\Student;
use App\Entity\Teacher;
use Symfony\Component\Uid\Uuid;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<Sanction>
 */
class SanctionRepository extends ServiceEntityRepository
{
    use ConductVisibilityTrait;
    use DateRangeFilterTrait;

    public function __construct(
        ManagerRegistry $registry,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct($registry, Sanction::class);
    }

    /**
     * Todas las sanciones de un estudiante, de todos los cursos, de la más antigua a la más reciente (la exportación de sus datos).
     *
     * @return list<Sanction>
     */
    public function findAllForStudent(Student $student): array
    {
        /** @var list<Sanction> $sanctions */
        $sanctions = $this->createQueryBuilder('s')
            ->addSelect('rb', 'g', 'nc')
            ->join('s.registeredBy', 'rb')
            ->join('s.group', 'g')
            ->leftJoin('s.notifiedCommunication', 'nc')
            ->where('s.student = :student')
            ->setParameter('student', $student->getId(), 'uuid')
            ->orderBy('s.createdAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        $this->preloadExportDetails($sanctions);

        return $sanctions;
    }

    /**
     * Rellena con unas pocas consultas lo que la exportación de los datos de un alumno lee de cada sanción (medidas, partes, tareas con su
     * docente y adjuntos, observaciones y comunicaciones), en lugar de varias consultas por sanción. Hidrata las entidades ya cargadas.
     *
     * @param list<Sanction> $sanctions
     */
    private function preloadExportDetails(array $sanctions): void
    {
        if ($sanctions === []) {
            return;
        }

        $joins = [
            [['m'], [['s.measures', 'm']]],
            [['r'], [['s.reports', 'r']]],
            [['t', 'gt', 'tt', 'ta'], [['s.tasks', 't'], ['t.groupTeacher', 'gt'], ['gt.teacher', 'tt'], ['t.attachments', 'ta']]],
            [['o', 'ob'], [['s.observations', 'o'], ['o.registeredBy', 'ob']]],
            [['c', 'cm', 'cb'], [['s.communications', 'c'], ['c.method', 'cm'], ['c.performedBy', 'cb']]],
        ];
        foreach ($joins as [$selects, $paths]) {
            $qb = $this->createQueryBuilder('s')->select('s', ...$selects);
            foreach ($paths as [$path, $alias]) {
                $qb->leftJoin($path, $alias);
            }
            $placeholders = [];
            foreach ($sanctions as $i => $sanction) {
                $placeholders[] = ":s{$i}";
                $qb->setParameter("s{$i}", $sanction->getId(), 'uuid');
            }
            $qb->where('s.id IN (' . implode(', ', $placeholders) . ')')->getQuery()->getResult();
        }
    }

    public function findById(string $id): ?Sanction
    {
        // Las asociaciones que leen la ficha, el formulario y el PDF vienen en la misma consulta
        // (si no, cada una sería un proxy cargado aparte, y las tareas, una consulta por docente).
        $result = $this->createQueryBuilder('s')
            ->addSelect('st', 'g', 'c', 'rb', 'ay', 'tk', 'gt', 'tt')
            ->join('s.student', 'st')
            ->join('s.group', 'g')
            ->join('g.course', 'c')
            ->join('s.registeredBy', 'rb')
            ->join('s.academicYear', 'ay')
            ->leftJoin('s.tasks', 'tk')
            ->leftJoin('tk.groupTeacher', 'gt')
            ->leftJoin('gt.teacher', 'tt')
            ->where('s.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof Sanction ? $result : null;
    }

    /**
     * Sanción a la que da acceso un código del enlace público (sin guiones y normalizado).
     * Solo carga lo que ve el alumno: estudiante y grupo; las tareas se piden aparte.
     */
    public function findByShareCode(string $code): ?Sanction
    {
        $result = $this->createQueryBuilder('s')
            ->addSelect('st', 'g')
            ->join('s.student', 'st')
            ->join('s.group', 'g')
            ->where('s.shareCode = :code')
            ->setParameter('code', $code)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof Sanction ? $result : null;
    }

    /**
     * Builds the sanction listing query for the given centre, restricted to the viewer's
     * visibility and ordered by creation date DESC.
     *
     * Supported filters:
     *   search         string — student name or group name
     *   studentId      string — UUID of a student
     *   effectiveToday bool   — only sanctions in effect today (notified, within date range)
     *   pendingOnly    bool   — only sanctions without a successful communication
     *   pendingTasksOnly bool — only sanctions with at least one incomplete sanction task
     *   pendingSenecaOnly bool — only sanctions not yet registered in Séneca (flag unset or false)
     *   dateFrom       string — Y-m-d lower bound of the creation date
     *   dateTo         string — Y-m-d upper bound of the creation date (whole day included)
     *
     * Each academic year is sealed off from the others: results are always restricted to $year.
     *
     * @param array<string, mixed> $filters
     * @return Query<null, Sanction>
     */
    public function createFilteredQuery(
        EducationalCentre $centre,
        Teacher $viewer,
        AcademicYear $year,
        array $filters = [],
    ): Query {
        $qb = $this->createQueryBuilder('s')
            ->addSelect('st', 'g', 'c', 'm', 'allReports')
            ->join('s.student', 'st')
            ->join('s.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->leftJoin('s.measures', 'm')
            ->leftJoin('s.reports', 'allReports')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('s.createdAt', \SortDirection::Descending);

        if (!$centre->grantsFullConductAccess($viewer)) {
            $qb->distinct(); // una sanción con varios partes visibles saldría repetida
        }
        $this->restrictToViewer($qb, $centre, $viewer, joinReports: 's.reports');

        $search = $filters['search'] ?? '';
        if (is_string($search) && $search !== '') {
            $qb->andWhere(
                $qb->expr()->orX(
                    'UNACCENT(LOWER(st.name.firstName)) LIKE UNACCENT(LOWER(:search))',
                    'UNACCENT(LOWER(st.name.lastName)) LIKE UNACCENT(LOWER(:search))',
                    'UNACCENT(LOWER(g.name)) LIKE UNACCENT(LOWER(:search))',
                )
            )->setParameter('search', '%' . $search . '%');
        }

        $studentId = $filters['studentId'] ?? '';
        if (is_string($studentId) && $studentId !== '') {
            $qb->andWhere('s.student = :studentId')
               ->setParameter('studentId', $studentId, 'uuid');
        }

        if (($filters['effectiveToday'] ?? false) === true) {
            $qb->andWhere('s.notifiedCommunication IS NOT NULL')
               ->andWhere('s.effectiveFrom <= :today')
               ->andWhere('s.effectiveTo IS NULL OR s.effectiveTo >= :today')
               // Como fecha: sin el tipo, la medianoche se pasaría a UTC y sería el día anterior.
               ->setParameter('today', $this->clock->now(), Types::DATE_IMMUTABLE);
        }

        if (($filters['pendingOnly'] ?? false) === true) {
            $qb->andWhere('s.notifiedCommunication IS NULL')
               ->andWhere('s.prescribedAt IS NULL');
        }

        if (($filters['pendingTasksOnly'] ?? false) === true) {
            $qb->andWhere('EXISTS (SELECT 1 FROM ' . SanctionTask::class . ' xt WHERE xt.sanction = s AND xt.completedAt IS NULL)');
        }

        if (($filters['pendingSenecaOnly'] ?? false) === true) {
            $qb->andWhere('s.registeredInSeneca IS NULL OR s.registeredInSeneca = false');
        }

        $this->restrictToDates($qb, 's.createdAt', $filters);

        return $qb->getQuery();
    }

    /**
     * Counts sanctions currently in effect today (notified and within their effective date range)
     * that are visible to the viewer.
     */
    public function countActiveByCentre(EducationalCentre $centre, Teacher $viewer, \DateTimeImmutable $today, AcademicYear $year): int
    {
        $qb = $this->createQueryBuilder('s')
            ->select('COUNT(DISTINCT s.id)')
            ->join('s.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('s.notifiedCommunication IS NOT NULL')
            ->andWhere('s.effectiveFrom <= :today')
            ->andWhere('s.effectiveTo IS NULL OR s.effectiveTo >= :today')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('today', $today, Types::DATE_IMMUTABLE);

        $this->restrictToViewer($qb, $centre, $viewer, joinReports: 's.reports');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Counts incident reports of the centre's active academic year that are pending sanction:
     * notified to the family, not prescribed, and not yet part of a sanction.
     */
    public function countSanctionableByCentre(EducationalCentre $centre): int
    {
        $activeYear = $centre->getActiveAcademicYear();
        if (!$activeYear instanceof AcademicYear) {
            return 0;
        }

        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(r.id)')
            ->from(IncidentReport::class, 'r')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay = :activeYear')
            ->andWhere('r.prescribedAt IS NULL')
            ->andWhere('r.sanction IS NULL')
            ->andWhere('r.notifiedCommunication IS NOT NULL')
            ->setParameter('activeYear', $activeYear->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Returns (student, group) pairs for the centre's active academic year with their report counts:
     * sanctionable (not prescribed, not yet sanctioned), serious (sanctionable with serious behavior),
     * and prescribed. Results are sorted by sanctionable count DESC, then by student name.
     *
     * @return array{
     *     rows: list<array{studentId: string, firstName: string, lastName: string, groupId: string, groupName: string, sanctionableCount: int, seriousCount: int, prescribedCount: int}>,
     *     total: int
     * }
     */
    public function findStudentStatsForCentre(
        EducationalCentre $centre,
        string $search = '',
        int $page = 1,
        int $perPage = 20,
    ): array {
        $activeYear = $centre->getActiveAcademicYear();
        if (!$activeYear instanceof AcademicYear) {
            return ['rows' => [], 'total' => 0];
        }

        $whereClause = '
            WHERE ay = :activeYear
            AND EXISTS (
                SELECT r0.id FROM App\Entity\IncidentReport r0
                WHERE r0.student = s AND r0.group = g
                AND r0.prescribedAt IS NULL AND r0.sanction IS NULL
                AND r0.notifiedCommunication IS NOT NULL
            )
        ';
        if ($search !== '') {
            $whereClause .= ' AND (UNACCENT(LOWER(s.name.firstName)) LIKE UNACCENT(LOWER(:search))
                           OR UNACCENT(LOWER(s.name.lastName)) LIKE UNACCENT(LOWER(:search))
                           OR UNACCENT(LOWER(g.name)) LIKE UNACCENT(LOWER(:search)))';
        }

        // Two-query approach (count + page) so the SQL server sorts/paginates instead of loading
        // every matching (student, group) row into PHP just to usort()/array_slice() 20 of them.
        $countQuery = $this->getEntityManager()
            ->createQuery('
                SELECT COUNT(s.id)
                FROM App\Entity\Student s
                JOIN s.groups g
                JOIN g.course c
                JOIN c.academicYear ay
                ' . $whereClause)
            ->setParameter('activeYear', $activeYear->getId(), 'uuid');
        if ($search !== '') {
            $countQuery->setParameter('search', '%' . $search . '%');
        }
        $total = (int) $countQuery->getSingleScalarResult();

        $dql = '
            SELECT
                s.id AS studentId,
                s.name.firstName AS firstName,
                s.name.lastName AS lastName,
                g.id AS groupId,
                g.name AS groupName,
                (SELECT COUNT(r1.id) FROM App\Entity\IncidentReport r1
                 WHERE r1.student = s AND r1.group = g
                 AND r1.prescribedAt IS NULL AND r1.sanction IS NULL
                 AND r1.notifiedCommunication IS NOT NULL) AS sanctionableCount,
                (SELECT COUNT(DISTINCT r2.id)
                 FROM App\Entity\IncidentReport r2
                 JOIN r2.behaviors b2
                 JOIN b2.category bc2
                 WHERE r2.student = s AND r2.group = g
                 AND r2.prescribedAt IS NULL AND r2.sanction IS NULL
                 AND r2.notifiedCommunication IS NOT NULL
                 AND bc2.serious = :serious) AS seriousCount,
                (SELECT COUNT(r3.id) FROM App\Entity\IncidentReport r3
                 WHERE r3.student = s AND r3.group = g
                 AND r3.prescribedAt IS NOT NULL) AS prescribedCount
            FROM App\Entity\Student s
            JOIN s.groups g
            JOIN g.course c
            JOIN c.academicYear ay
            ' . $whereClause . '
            ORDER BY seriousCount DESC, sanctionableCount DESC, s.name.lastName ASC, s.name.firstName ASC
        ';

        $query = $this->getEntityManager()
            ->createQuery($dql)
            ->setParameter('activeYear', $activeYear->getId(), 'uuid')
            ->setParameter('serious', true)
            ->setFirstResult(max(0, ($page - 1) * $perPage))
            ->setMaxResults($perPage);

        if ($search !== '') {
            $query->setParameter('search', '%' . $search . '%');
        }

        /** @var list<array<string, mixed>> $raw */
        $raw = $query->getArrayResult();

        /** @var list<array{studentId: string, firstName: string, lastName: string, groupId: string, groupName: string, sanctionableCount: int, seriousCount: int, prescribedCount: int}> $rows */
        $rows = array_map(
            function (array $row): array {
                $studentId = $row['studentId'];
                $groupId   = $row['groupId'];
                $firstName = $row['firstName'];
                $lastName  = $row['lastName'];
                $groupName = $row['groupName'];
                $sanc      = $row['sanctionableCount'];
                $serious   = $row['seriousCount'];
                $prescribed = $row['prescribedCount'];

                return [
                    'studentId'         => $studentId instanceof Uuid ? $studentId->toRfc4122() : '',
                    'firstName'         => is_string($firstName) ? $firstName : '',
                    'lastName'          => is_string($lastName) ? $lastName : '',
                    'groupId'           => $groupId instanceof Uuid ? $groupId->toRfc4122() : '',
                    'groupName'         => is_string($groupName) ? $groupName : '',
                    'sanctionableCount' => is_scalar($sanc) ? intval($sanc) : 0,
                    'seriousCount'      => is_scalar($serious) ? intval($serious) : 0,
                    'prescribedCount'   => is_scalar($prescribed) ? intval($prescribed) : 0,
                ];
            },
            $raw,
        );

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Returns sanctions pending notification (no successful communication yet) visible to the viewer,
     * ordered by creation date ascending (oldest first).
     *
     * @return list<Sanction>
     */
    public function findPendingNotification(EducationalCentre $centre, Teacher $viewer, AcademicYear $year): array
    {
        /** @var list<Sanction> $result */
        $result = $this->buildPendingQueryBuilder($centre, $viewer, $year)->getQuery()->getResult();

        return $result;
    }

    /**
     * Pageable version of {@see findPendingNotification()}, for the paginated "Notificaciones
     * pendientes" list.
     *
     * @return Query<null, Sanction>
     */
    public function createPendingQuery(EducationalCentre $centre, Teacher $viewer, AcademicYear $year): Query
    {
        return $this->buildPendingQueryBuilder($centre, $viewer, $year)->getQuery();
    }

    private function buildPendingQueryBuilder(EducationalCentre $centre, Teacher $viewer, AcademicYear $year): QueryBuilder
    {
        $qb = $this->createQueryBuilder('s')
            ->addSelect('st', 'g', 'c', 't', 'rep', 'rrb')
            ->join('s.student', 'st')
            ->join('s.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->leftJoin('g.tutors', 't')
            ->leftJoin('s.reports', 'rep')
            ->leftJoin('rep.registeredBy', 'rrb')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('s.notifiedCommunication IS NULL')
            ->andWhere('s.prescribedAt IS NULL')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('s.createdAt', \SortDirection::Ascending);

        if (!$centre->grantsFullConductAccess($viewer)) {
            $qb->distinct(); // una sanción con varios partes visibles saldría repetida
        }
        $this->restrictToViewer($qb, $centre, $viewer, reportAlias: 'rep');

        return $qb;
    }

    /**
     * Builds a pageable query for non-notified sanctions the viewer is actually authorised to
     * notify, mirroring SanctionVoter::NOTIFY (stricter than the plain view-based visibility of
     * {@see findPendingNotification()}): counselors are NOT granted notify rights just by their
     * role, only admins, committee members, the sanction's registrant or the group's tutor(s),
     * depending on the centre's "notifications.sanction_notifier" setting.
     *
     * @param 'report_teacher'|'group_tutor'|'both'|string $notifierSetting
     * @return Query<null, Sanction>
     */
    public function createNotifiableQuery(
        EducationalCentre $centre,
        Teacher $viewer,
        string $notifierSetting,
        AcademicYear $year,
        ?Student $student = null,
    ): Query {
        $qb = $this->buildNotifiableQueryBuilder($centre, $viewer, $notifierSetting, $year)
            ->orderBy('s.createdAt', \SortDirection::Ascending);

        if ($student !== null) {
            $qb->andWhere('s.student = :student')
               ->setParameter('student', $student->getId(), 'uuid');
        }

        return $qb->getQuery();
    }

    /**
     * Students with at least one pending sanction the viewer is authorised to notify, with their
     * pending count, ordered by count descending then student name ascending.
     *
     * Rooted at Student (rather than reusing {@see buildNotifiableQueryBuilder()} directly)
     * because Doctrine DQL forbids selecting a joined entity as a full object without also
     * selecting the root entity alias.
     *
     * @param 'report_teacher'|'group_tutor'|'both'|string $notifierSetting
     * @return list<array{student: Student, count: int}>
     */
    public function findNotifiableSummaryByStudent(
        EducationalCentre $centre,
        Teacher $viewer,
        string $notifierSetting,
        AcademicYear $year,
    ): array {
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select('st', 'COUNT(s.id) AS sanctionCount')
            ->from(Student::class, 'st')
            ->join(Sanction::class, 's', 'ON', 's.student = st')
            ->join('s.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('s.notifiedCommunication IS NULL')
            ->andWhere('s.prescribedAt IS NULL')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->groupBy('st.id')
            ->orderBy('COUNT(s.id)', \SortDirection::Descending)
            ->addOrderBy('st.name.lastName', \SortDirection::Ascending)
            ->addOrderBy('st.name.firstName', \SortDirection::Ascending);

        $this->applyNotifiableRestriction($qb, $centre, $viewer, $notifierSetting);

        /** @var list<array{0: Student, sanctionCount: int|string}> $rows */
        $rows = $qb->getQuery()->getResult();

        return array_map(
            static fn (array $row): array => ['student' => $row[0], 'count' => (int) $row['sanctionCount']],
            $rows,
        );
    }

    /**
     * @param 'report_teacher'|'group_tutor'|'both'|string $notifierSetting
     */
    private function buildNotifiableQueryBuilder(
        EducationalCentre $centre,
        Teacher $viewer,
        string $notifierSetting,
        AcademicYear $year,
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('s')
            ->join('s.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('s.notifiedCommunication IS NULL')
            ->andWhere('s.prescribedAt IS NULL')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid');

        $this->applyNotifiableRestriction($qb, $centre, $viewer, $notifierSetting);

        return $qb;
    }

    /**
     * Applies the SanctionVoter::NOTIFY restriction to a query builder that already has 's'
     * (Sanction) and 'g' (Group) aliases joined, regardless of which entity is the DQL root.
     * Mirrors the voter's full-access bypass (admins and committee members — unlike the report
     * voter, counselors are NOT included here).
     *
     * @param 'report_teacher'|'group_tutor'|'both'|string $notifierSetting
     */
    private function applyNotifiableRestriction(
        QueryBuilder $qb,
        EducationalCentre $centre,
        Teacher $viewer,
        string $notifierSetting,
    ): void {
        // NOTIFY no incluye a orientación (a diferencia de ver): ver SanctionVoter.
        if ($viewer->isAdmin() || $centre->getAdmins()->contains($viewer) || $centre->getCommitteeMembers()->contains($viewer)) {
            return;
        }

        match ($notifierSetting) {
            'report_teacher' => $qb->andWhere('s.registeredBy = :viewer')
                ->setParameter('viewer', $viewer->getId(), 'uuid'),
            'group_tutor' => $qb->andWhere(':viewer MEMBER OF g.tutors')
                ->setParameter('viewer', $viewer->getId(), 'uuid'),
            default => $qb->andWhere(
                $qb->expr()->orX('s.registeredBy = :viewer', ':viewer MEMBER OF g.tutors')
            )->setParameter('viewer', $viewer->getId(), 'uuid'),
        };
    }

    /**
     * Returns notified sanctions that overlap with the given date range and belong to groups
     * where the viewer is a teacher or tutor. Used for the dashboard weekly widget.
     *
     * @return list<Sanction>
     */
    public function findActiveForTeacherInDateRange(
        EducationalCentre $centre,
        Teacher $viewer,
        AcademicYear $year,
        \DateTimeImmutable $rangeStart,
        \DateTimeImmutable $rangeEnd,
    ): array {
        $qb = $this->createQueryBuilder('s')
            ->addSelect('st', 'g', 'c', 'm')
            ->join('s.student', 'st')
            ->join('s.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->leftJoin('s.measures', 'm')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('s.notifiedCommunication IS NOT NULL')
            ->andWhere('s.effectiveFrom IS NOT NULL')
            ->andWhere('s.effectiveFrom <= :rangeEnd')
            ->andWhere('s.effectiveTo IS NULL OR s.effectiveTo >= :rangeStart')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('rangeStart', $rangeStart, Types::DATE_IMMUTABLE)
            ->setParameter('rangeEnd', $rangeEnd, Types::DATE_IMMUTABLE)
            ->setParameter('viewer', $viewer->getId(), 'uuid')
            ->orderBy('s.effectiveFrom', \SortDirection::Ascending)
            ->addOrderBy('g.name', \SortDirection::Ascending)
            ->addOrderBy('st.name.lastName', \SortDirection::Ascending);

        $qb->andWhere($qb->expr()->orX(
            'EXISTS (SELECT 1 FROM ' . GroupTeacher::class . ' xgt WHERE xgt.group = g AND xgt.teacher = :viewer)',
            ':viewer MEMBER OF g.tutors',
        ));

        /** @var list<Sanction> */
        return $qb->getQuery()->getResult();
    }

    /**
     * Returns notified sanctions in effect on the given date. Not filtered by viewer: the board
     * shows every active sanction of the day to any teacher.
     *
     * @return list<Sanction>
     */
    public function findActiveOn(AcademicYear $year, \DateTimeImmutable $date): array
    {
        /** @var list<Sanction> $result */
        $result = $this->createQueryBuilder('s')
            ->addSelect('st', 'g', 'm', 'rp')
            ->join('s.student', 'st')
            ->join('s.group', 'g')
            ->leftJoin('s.measures', 'm')
            ->leftJoin('m.referralPost', 'rp')
            ->where('s.academicYear = :year')
            ->andWhere('s.notifiedCommunication IS NOT NULL')
            ->andWhere('s.effectiveFrom <= :date')
            ->andWhere('s.effectiveTo IS NULL OR s.effectiveTo >= :date')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->orderBy('g.name', \SortDirection::Ascending)
            ->addOrderBy('st.name.lastName', \SortDirection::Ascending)
            ->addOrderBy('st.name.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Las sanciones vigentes ese día (notificadas a la familia y no prescritas) con alguna medida que lleve al alumno a ese destino
     * de expulsión: se le espera allí mientras dure el rango de fechas.
     *
     * @return list<Sanction>
     */
    public function findExpectedAtPost(GuardPost $post, \DateTimeImmutable $day): array
    {
        /** @var list<Sanction> $result */
        $result = $this->createQueryBuilder('s')
            ->addSelect('st', 'g', 'rb')
            ->join('s.student', 'st')
            ->join('s.group', 'g')
            ->join('s.registeredBy', 'rb')
            ->where('EXISTS (SELECT 1 FROM ' . SanctionMeasure::class . ' m WHERE m MEMBER OF s.measures AND m.referralPost = :post)')
            ->andWhere('s.notifiedCommunication IS NOT NULL')
            ->andWhere('s.prescribedAt IS NULL')
            ->andWhere('s.effectiveFrom <= :day')
            ->andWhere('s.effectiveTo IS NOT NULL')
            ->andWhere('s.effectiveTo >= :day')
            ->setParameter('post', $post->getId(), 'uuid')
            ->setParameter('day', $day, Types::DATE_IMMUTABLE)
            ->orderBy('g.name', \SortDirection::Ascending)
            ->addOrderBy('st.name.lastName', \SortDirection::Ascending)
            ->addOrderBy('st.name.firstName', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Fechas de alta de las sanciones del curso creadas en el rango (para la evolución mensual de la analítica).
     * Solo las fechas: no hace falta hidratar nada más.
     *
     * @return list<\DateTimeImmutable>
     */
    public function findCreatedAtBetween(AcademicYear $year, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        /** @var list<array{createdAt: \DateTimeImmutable}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('s.createdAt AS createdAt')
            ->where('s.academicYear = :year')
            ->andWhere('s.createdAt >= :from')
            ->andWhere('s.createdAt <= :to')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('from', $from->setTime(0, 0, 0))
            ->setParameter('to', $to->setTime(23, 59, 59))
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): \DateTimeImmutable => $row['createdAt'], $rows);
    }

    /** @return list<Sanction> */
    public function findWithDatesForAcademicYear(AcademicYear $year): array
    {
        /** @var list<Sanction> $result */
        $result = $this->createQueryBuilder('s')
            ->addSelect('st', 'g')
            ->join('s.student', 'st')
            ->join('s.group', 'g')
            ->where('s.academicYear = :year')
            ->andWhere('s.effectiveFrom IS NOT NULL')
            ->andWhere('s.notifiedCommunication IS NOT NULL')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('s.effectiveFrom', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Returns reports for a student/group that are not prescribed and not yet in a sanction.
     *
     * @return list<IncidentReport>
     */
    public function findEligibleReports(Student $student, Group $group): array
    {
        /** @var list<IncidentReport> $result */
        // Con conductas, categoría y autor: el formulario y la ficha los leen en cada parte
        $result = $this->getEntityManager()->createQueryBuilder()
            ->select('r', 'rb', 'b', 'bc')
            ->from(IncidentReport::class, 'r')
            ->join('r.registeredBy', 'rb')
            ->leftJoin('r.behaviors', 'b')
            ->leftJoin('b.category', 'bc')
            ->where('r.student = :student')
            ->andWhere('r.group = :group')
            ->andWhere('r.prescribedAt IS NULL')
            ->andWhere('r.sanction IS NULL')
            ->andWhere('r.notifiedCommunication IS NOT NULL')
            ->setParameter('student', $student->getId(), 'uuid')
            ->setParameter('group', $group->getId(), 'uuid')
            ->orderBy('r.occurredAt', \SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Carga con una sola consulta las conductas (con su categoría) y el autor de los partes de la
     * sanción, para que recorrer `$sanction->getReports()` no lance una consulta por parte.
     */
    public function preloadReportDetails(Sanction $sanction): void
    {
        $this->getEntityManager()->createQueryBuilder()
            ->select('r', 'rb', 'b', 'bc')
            ->from(IncidentReport::class, 'r')
            ->join('r.registeredBy', 'rb')
            ->leftJoin('r.behaviors', 'b')
            ->leftJoin('b.category', 'bc')
            ->where('r.sanction = :sanction')
            ->setParameter('sanction', $sanction->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }

    /**
     * Sanctions of the centre still un-notified and not prescribed that were registered at or
     * before the cutoff — candidates for automatic prescription.
     *
     * @return list<Sanction>
     */
    public function findEligibleForAutoPrescription(EducationalCentre $centre, \DateTimeImmutable $cutoff): array
    {
        /** @var list<Sanction> $result */
        $result = $this->createQueryBuilder('s')
            ->join('s.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('s.notifiedCommunication IS NULL')
            ->andWhere('s.prescribedAt IS NULL')
            ->andWhere('s.createdAt <= :cutoff')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * All sanctions of the centre still un-notified and not prescribed, however far they are from
     * the cutoff — used to compute upcoming-prescription warnings, where the remaining days depend
     * on each recipient's personal warning threshold.
     *
     * @return list<Sanction>
     */
    public function findPendingPrescription(EducationalCentre $centre): array
    {
        /** @var list<Sanction> $result */
        $result = $this->createQueryBuilder('s')
            ->join('s.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('s.notifiedCommunication IS NULL')
            ->andWhere('s.prescribedAt IS NULL')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->orderBy('s.createdAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * The sanctions the viewer can see that are un-notified, not prescribed and registered at or
     * before the cutoff, i.e. close to the centre's auto-prescription deadline. Oldest first.
     *
     * @return list<Sanction>
     */
    public function findPendingPrescriptionForViewer(
        EducationalCentre $centre,
        Teacher $viewer,
        AcademicYear $year,
        \DateTimeImmutable $cutoff,
    ): array {
        /** @var list<Sanction> $result */
        $result = $this->buildPendingQueryBuilder($centre, $viewer, $year)
            ->andWhere('s.createdAt <= :cutoff')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function countPendingPrescriptionForViewer(
        EducationalCentre $centre,
        Teacher $viewer,
        AcademicYear $year,
        \DateTimeImmutable $cutoff,
    ): int {
        return (int) $this->buildPendingQueryBuilder($centre, $viewer, $year)
            ->select('COUNT(DISTINCT s.id)')
            ->resetDQLPart('orderBy')
            ->andWhere('s.createdAt <= :cutoff')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
