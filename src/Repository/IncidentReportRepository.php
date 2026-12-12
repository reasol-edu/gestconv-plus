<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\GuardPost;
use App\Entity\Group;
use App\Entity\IncidentReport;
use App\Entity\Student;
use App\Entity\Teacher;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<IncidentReport>
 */
class IncidentReportRepository extends ServiceEntityRepository
{
    use ConductVisibilityTrait;

    public function __construct(
        ManagerRegistry $registry,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct($registry, IncidentReport::class);
    }

    /**
     * Todos los partes de un estudiante, de todos los cursos, del más antiguo al más reciente (la exportación de sus datos).
     *
     * @return list<IncidentReport>
     */
    public function findAllForStudent(Student $student): array
    {
        /** @var list<IncidentReport> $reports */
        $reports = $this->createQueryBuilder('r')
            ->addSelect('rb', 'g', 'loc', 'nc')
            ->join('r.registeredBy', 'rb')
            ->join('r.group', 'g')
            ->leftJoin('r.location', 'loc')
            ->leftJoin('r.notifiedCommunication', 'nc')
            ->where('r.student = :student')
            ->setParameter('student', $student->getId(), 'uuid')
            ->orderBy('r.occurredAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        $this->preloadExportDetails($reports);

        return $reports;
    }

    /**
     * Rellena con tres consultas lo que la exportación de los datos de un alumno lee de cada parte (conductas, observaciones con su autor
     * y comunicaciones con su medio y autor), en lugar de varias consultas por parte. Hidrata las entidades que ya están cargadas.
     *
     * @param list<IncidentReport> $reports
     */
    private function preloadExportDetails(array $reports): void
    {
        if ($reports === []) {
            return;
        }

        $joins = [
            [['b'], 'r.behaviors', 'b', []],
            [['o', 'ob'], 'r.observations', 'o', [['o.registeredBy', 'ob']]],
            [['c', 'cm', 'cb'], 'r.communications', 'c', [['c.method', 'cm'], ['c.performedBy', 'cb']]],
        ];
        foreach ($joins as [$selects, $collection, $alias, $nested]) {
            $qb = $this->createQueryBuilder('r')->select('r', ...$selects)->leftJoin($collection, $alias);
            foreach ($nested as [$path, $nestedAlias]) {
                $qb->leftJoin($path, $nestedAlias);
            }
            $placeholders = [];
            foreach ($reports as $i => $report) {
                $placeholders[] = ":r{$i}";
                $qb->setParameter("r{$i}", $report->getId(), 'uuid');
            }
            $qb->where('r.id IN (' . implode(', ', $placeholders) . ')')->getQuery()->getResult();
        }
    }

    /**
     * Builds a pageable/filterable query for incident reports visible to the viewer.
     *
     * Visibility rules:
     *  - Global admin              → all reports of the centre
     *  - Centre admin              → all reports of the centre
     *  - Committee member / counselor → all reports of the centre
     *  - Other teacher             → only reports they registered OR reports for groups they tutor
     *
     * Accepted filter keys (all optional):
     *   search   string   — fulltext search
     *   ownOnly  bool     — only viewer's own reports
     *   groupId  string   — UUID of a group
     *   studentId string  — UUID of a student
     *   dateFrom string   — Y-m-d lower bound
     *   dateTo   string   — Y-m-d upper bound
     *   serious  bool     — filter by behavior severity
     *   expelled bool     — filter by expelled flag
     *   sort     string   — column key
     *   sortDir  string   — 'asc'|'desc'
     *
     * Each academic year is sealed off from the others: results are always restricted to $year.
     *
     * @param array<string, mixed> $filters
     * @return Query<null, IncidentReport>
     */
    public function createFilteredQuery(
        EducationalCentre $centre,
        Teacher $viewer,
        AcademicYear $year,
        array $filters = [],
    ): Query {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('g', 'c', 's', 't', 'beh', 'bc')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->join('r.student', 's')
            ->join('r.registeredBy', 't')
            ->leftJoin('r.behaviors', 'beh')
            ->leftJoin('beh.category', 'bc')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid');

        // Visibility restriction for non-admins
        $this->restrictToViewer($qb, $centre, $viewer);

        // ownOnly
        $ownOnly = $filters['ownOnly'] ?? false;
        if ($ownOnly === true) {
            $qb->andWhere('r.registeredBy = :viewerOwn')
               ->setParameter('viewerOwn', $viewer->getId(), 'uuid');
        }

        // groupId
        $groupId = $filters['groupId'] ?? '';
        if (is_string($groupId) && $groupId !== '') {
            $qb->andWhere('g.id = :groupId')
               ->setParameter('groupId', $groupId, 'uuid');
        }

        // studentId
        $studentId = $filters['studentId'] ?? '';
        if (is_string($studentId) && $studentId !== '') {
            $qb->andWhere('r.student = :studentId')
               ->setParameter('studentId', $studentId, 'uuid');
        }

        // dateFrom
        $dateFrom = $filters['dateFrom'] ?? '';
        if (is_string($dateFrom) && $dateFrom !== '') {
            try {
                $from = new \DateTimeImmutable($dateFrom);
                $qb->andWhere('r.occurredAt >= :dateFrom')
                   ->setParameter('dateFrom', $from->setTime(0, 0, 0));
            } catch (\Exception) {
                // ignore invalid date
            }
        }

        // dateTo
        $dateTo = $filters['dateTo'] ?? '';
        if (is_string($dateTo) && $dateTo !== '') {
            try {
                $to = new \DateTimeImmutable($dateTo);
                $qb->andWhere('r.occurredAt <= :dateTo')
                   ->setParameter('dateTo', $to->setTime(23, 59, 59));
            } catch (\Exception) {
                // ignore invalid date
            }
        }

        // serious
        $serious = $filters['serious'] ?? null;
        if (is_bool($serious)) {
            $qb->andWhere('bc.serious = :serious')
               ->setParameter('serious', $serious);
        }

        // expelled
        $expelled = $filters['expelled'] ?? null;
        if (is_bool($expelled)) {
            $qb->andWhere('r.expelledFromClass = :expelled')
               ->setParameter('expelled', $expelled);
        }

        // search
        $search = $filters['search'] ?? '';
        if (is_string($search) && $search !== '') {
            $qb->andWhere(
                $qb->expr()->orX(
                    'UNACCENT(LOWER(s.name.firstName)) LIKE UNACCENT(LOWER(:search))',
                    'UNACCENT(LOWER(s.name.lastName)) LIKE UNACCENT(LOWER(:search))',
                    'UNACCENT(LOWER(t.name.firstName)) LIKE UNACCENT(LOWER(:search))',
                    'UNACCENT(LOWER(t.name.lastName)) LIKE UNACCENT(LOWER(:search))',
                    'UNACCENT(LOWER(g.name)) LIKE UNACCENT(LOWER(:search))',
                    'UNACCENT(LOWER(beh.name)) LIKE UNACCENT(LOWER(:search))',
                    'UNACCENT(LOWER(r.description)) LIKE UNACCENT(LOWER(:search))',
                )
            )->setParameter('search', '%' . $search . '%');
        }

        // sorting
        $sortDirRaw = $filters['sortDir'] ?? 'desc';
        $sortDir    = is_string($sortDirRaw) && strtolower($sortDirRaw) === 'asc' ? \SortDirection::Ascending : \SortDirection::Descending;

        $sortRaw = $filters['sort'] ?? '';
        $sort    = is_string($sortRaw) ? $sortRaw : '';

        match ($sort) {
            'student' => $qb->orderBy('s.name.lastName', $sortDir)->addOrderBy('s.name.firstName', $sortDir),
            'teacher' => $qb->orderBy('t.name.lastName', $sortDir)->addOrderBy('t.name.firstName', $sortDir),
            'group'   => $qb->orderBy('g.name', $sortDir),
            default   => $qb->orderBy('r.occurredAt', \SortDirection::Descending),
        };

        return $qb->distinct()->getQuery();
    }

    /**
     * Count reports in the last $days days that the viewer can see, restricted to $year.
     */
    public function countRecentByCentre(EducationalCentre $centre, Teacher $viewer, AcademicYear $year, int $days = 30): int
    {
        $since = $this->clock->now()->modify('-' . $days . ' days');

        $qb = $this->createQueryBuilder('r')
            ->select('COUNT(DISTINCT r.id)')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('r.occurredAt >= :since')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('since', $since);

        $this->restrictToViewer($qb, $centre, $viewer);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Los partes de ese día cuyo alumno se envió a un destino de expulsión (se le espera allí), por hora del suceso.
     *
     * @return list<IncidentReport>
     */
    public function findReferredTo(GuardPost $post, \DateTimeImmutable $day): array
    {
        $start = $day->setTime(0, 0);

        /** @var list<IncidentReport> $result */
        $result = $this->createQueryBuilder('r')
            ->addSelect('st', 'g', 'rb')
            ->join('r.student', 'st')
            ->join('r.group', 'g')
            ->join('r.registeredBy', 'rb')
            ->where('r.referralPost = :post')
            ->andWhere('r.expelledFromClass = true')
            ->andWhere('r.prescribedAt IS NULL')
            ->andWhere('r.occurredAt >= :start')
            ->andWhere('r.occurredAt < :end')
            ->setParameter('post', $post->getId(), 'uuid')
            ->setParameter('start', $start)
            ->setParameter('end', $start->modify('+1 day'))
            ->orderBy('r.occurredAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Los partes no prescritos de un estudiante en un curso académico ocurridos desde la fecha dada (los que cuentan para
     * la alerta de reincidencia), del más reciente al más antiguo.
     *
     * @return list<IncidentReport>
     */
    public function findActiveForStudentSince(Student $student, AcademicYear $year, \DateTimeImmutable $since): array
    {
        /** @var list<IncidentReport> $result */
        $result = $this->createQueryBuilder('r')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->where('r.student = :student')
            ->andWhere('c.academicYear = :year')
            ->andWhere('r.prescribedAt IS NULL')
            ->andWhere('r.occurredAt >= :since')
            ->orderBy('r.occurredAt', \SortDirection::Descending)
            ->setParameter('student', $student->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('since', $since)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Count of reports the viewer can see that are still un-notified, not prescribed, and whose
     * occurrence date is at or before the given cutoff — i.e. close enough to the centre's
     * auto-prescription deadline to warrant an "próximos a prescribir" warning. $cutoff is
     * expected to already account for the centre's auto-prescription window minus the warning
     * threshold (see {@see WarnUpcomingReportPrescriptionsHandler} for the equivalent per-teacher
     * email digest logic).
     */
    public function countPendingPrescriptionForViewer(
        EducationalCentre $centre,
        Teacher $viewer,
        AcademicYear $year,
        \DateTimeImmutable $cutoff,
    ): int {
        return (int) $this->buildPendingPrescriptionQueryBuilder($centre, $viewer, $year, $cutoff)
            ->select('COUNT(DISTINCT r.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * The reports counted by {@see countPendingPrescriptionForViewer()}, oldest first, for the
     * "próximos a prescribir" section of the notifications screen.
     *
     * @return list<IncidentReport>
     */
    public function findPendingPrescriptionForViewer(
        EducationalCentre $centre,
        Teacher $viewer,
        AcademicYear $year,
        \DateTimeImmutable $cutoff,
    ): array {
        /** @var list<IncidentReport> $result */
        $result = $this->buildPendingPrescriptionQueryBuilder($centre, $viewer, $year, $cutoff)
            ->addSelect('s', 'g', 'c')
            ->join('r.student', 's')
            ->orderBy('r.occurredAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    private function buildPendingPrescriptionQueryBuilder(
        EducationalCentre $centre,
        Teacher $viewer,
        AcademicYear $year,
        \DateTimeImmutable $cutoff,
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('r')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('r.notifiedCommunication IS NULL')
            ->andWhere('r.prescribedAt IS NULL')
            ->andWhere('r.occurredAt <= :cutoff')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('cutoff', $cutoff);

        $this->restrictToViewer($qb, $centre, $viewer);

        return $qb;
    }

    /**
     * Returns the distinct groups that have at least one incident report visible to the viewer,
     * ordered by group name. Used to populate the group filter dropdown.
     *
     * @return Group[]
     */
    public function findGroupsWithReports(EducationalCentre $centre, Teacher $viewer, AcademicYear $year): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select('g')
            ->distinct()
            ->from(Group::class, 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->join(IncidentReport::class, 'r', 'ON', 'r.group = g')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('g.name', \SortDirection::Ascending);

        $this->restrictToViewer($qb, $centre, $viewer);

        /** @var Group[] $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }

    /**
     * Searches student+group pairs for the incident report form autocomplete.
     *
     * @return list<array{student: Student, group: Group}>
     */
    public function searchStudentGroupPairs(
        EducationalCentre $centre,
        string $q,
        int $limit = 20,
    ): array {
        $year = $centre->getActiveAcademicYear();
        if ($year === null) {
            return [];
        }

        /** @var list<Student> $students */
        $students = $this->getEntityManager()
            ->createQueryBuilder()
            ->select('s', 'g')
            ->from(Student::class, 's')
            ->join('s.groups', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay = :year')
            ->andWhere(
                'UNACCENT(LOWER(s.name.firstName)) LIKE UNACCENT(LOWER(:search))
                 OR UNACCENT(LOWER(s.name.lastName)) LIKE UNACCENT(LOWER(:search))
                 OR UNACCENT(LOWER(s.studentId)) LIKE UNACCENT(LOWER(:search))
                 OR UNACCENT(LOWER(g.name)) LIKE UNACCENT(LOWER(:search))'
            )
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('search', '%' . $q . '%')
            ->orderBy('s.name.lastName', \SortDirection::Ascending)
            ->addOrderBy('s.name.firstName', \SortDirection::Ascending)
            ->addOrderBy('g.name', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        /** @var list<array{student: Student, group: Group}> $pairs */
        $pairs = [];

        $seen = [];
        foreach ($students as $student) {
            foreach ($student->getGroups() as $group) {
                $key = $student->getId()->toRfc4122() . '-' . $group->getId()->toRfc4122();
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $pairs[] = ['student' => $student, 'group' => $group];
                }
            }
        }

        return array_slice($pairs, 0, $limit);
    }

    public function nextNumberForYear(AcademicYear $year): int
    {
        $max = $this->createQueryBuilder('r')
            ->select('MAX(r.number)')
            ->where('r.academicYear = :year')
            ->setParameter('year', $year->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult();

        return (int) ($max ?? 0) + 1;
    }

    /**
     * Returns reports pending notification (no successful communication yet) visible to the viewer,
     * ordered by occurrence date ascending (oldest first).
     *
     * @return list<IncidentReport>
     */
    public function findPendingNotification(EducationalCentre $centre, Teacher $viewer, AcademicYear $year): array
    {
        /** @var list<IncidentReport> $result */
        $result = $this->buildPendingQueryBuilder($centre, $viewer, $year)->getQuery()->getResult();

        return $result;
    }

    /**
     * Pageable version of {@see findPendingNotification()}, for the paginated "Notificaciones
     * pendientes" list.
     *
     * @return Query<null, IncidentReport>
     */
    public function createPendingQuery(EducationalCentre $centre, Teacher $viewer, AcademicYear $year): Query
    {
        return $this->buildPendingQueryBuilder($centre, $viewer, $year)->getQuery();
    }

    private function buildPendingQueryBuilder(EducationalCentre $centre, Teacher $viewer, AcademicYear $year): QueryBuilder
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('s', 'g', 'c', 't')
            ->join('r.student', 's')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->leftJoin('g.tutors', 't')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('r.notifiedCommunication IS NULL')
            ->andWhere('r.prescribedAt IS NULL')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('r.occurredAt', \SortDirection::Ascending);

        $this->restrictToViewer($qb, $centre, $viewer);

        return $qb;
    }

    /**
     * Builds a pageable query for non-notified reports the viewer is actually authorised to
     * notify, mirroring IncidentReportVoter::NOTIFY (stricter than the plain view-based
     * visibility of {@see findPendingNotification()}): committee members and counselors are
     * NOT granted notify rights just by their role, only admins, the report's registrant or
     * the group's tutor(s), depending on the centre's "notifications.report_notifier" setting.
     *
     * @param 'report_teacher'|'group_tutor'|'both'|string $notifierSetting
     * @return Query<null, IncidentReport>
     */
    public function createNotifiableQuery(
        EducationalCentre $centre,
        Teacher $viewer,
        string $notifierSetting,
        AcademicYear $year,
        ?Student $student = null,
    ): Query {
        $qb = $this->buildNotifiableQueryBuilder($centre, $viewer, $notifierSetting, $year)
            ->orderBy('r.occurredAt', \SortDirection::Ascending);

        if ($student !== null) {
            $qb->andWhere('r.student = :student')
               ->setParameter('student', $student->getId(), 'uuid');
        }

        return $qb->getQuery();
    }

    /**
     * Students with at least one pending report the viewer is authorised to notify, with their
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
            ->select('st', 'COUNT(r.id) AS reportCount')
            ->from(Student::class, 'st')
            ->join(IncidentReport::class, 'r', 'ON', 'r.student = st')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('r.notifiedCommunication IS NULL')
            ->andWhere('r.prescribedAt IS NULL')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->groupBy('st.id')
            ->orderBy('COUNT(r.id)', \SortDirection::Descending)
            ->addOrderBy('st.name.lastName', \SortDirection::Ascending)
            ->addOrderBy('st.name.firstName', \SortDirection::Ascending);

        $this->applyNotifiableRestriction($qb, $centre, $viewer, $notifierSetting);

        /** @var list<array{0: Student, reportCount: int|string}> $rows */
        $rows = $qb->getQuery()->getResult();

        return array_map(
            static fn (array $row): array => ['student' => $row[0], 'count' => (int) $row['reportCount']],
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
        $qb = $this->createQueryBuilder('r')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('r.notifiedCommunication IS NULL')
            ->andWhere('r.prescribedAt IS NULL')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid');

        $this->applyNotifiableRestriction($qb, $centre, $viewer, $notifierSetting);

        return $qb;
    }

    /**
     * Applies the IncidentReportVoter::NOTIFY restriction to a query builder that already has
     * 'r' (IncidentReport) and 'g' (Group) aliases joined, regardless of which entity is the
     * DQL root.
     *
     * @param 'report_teacher'|'group_tutor'|'both'|string $notifierSetting
     */
    private function applyNotifiableRestriction(
        QueryBuilder $qb,
        EducationalCentre $centre,
        Teacher $viewer,
        string $notifierSetting,
    ): void {
        if ($viewer->isAdmin() || $centre->getAdmins()->contains($viewer)) {
            return;
        }

        match ($notifierSetting) {
            'report_teacher' => $qb->andWhere('r.registeredBy = :viewer')
                ->setParameter('viewer', $viewer->getId(), 'uuid'),
            'group_tutor' => $qb->andWhere(':viewer MEMBER OF g.tutors')
                ->setParameter('viewer', $viewer->getId(), 'uuid'),
            default => $qb->andWhere(
                $qb->expr()->orX('r.registeredBy = :viewer', ':viewer MEMBER OF g.tutors')
            )->setParameter('viewer', $viewer->getId(), 'uuid'),
        };
    }

    /**
     * The report with the given per-year number, with its student and group.
     * The number is only unique within an academic year; visibility is up to the caller (voter).
     */
    public function findOneByYearAndNumber(AcademicYear $year, int $number): ?IncidentReport
    {
        $result = $this->createQueryBuilder('r')
            ->addSelect('st', 'g')
            ->join('r.student', 'st')
            ->join('r.group', 'g')
            ->where('r.academicYear = :year')
            ->andWhere('r.number = :number')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('number', $number)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof IncidentReport ? $result : null;
    }

    public function findById(string $id): ?IncidentReport
    {
        $result = $this->createQueryBuilder('r')
            ->where('r.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof IncidentReport ? $result : null;
    }

    /**
     * Batch lookup for the "recently created" confirmation screen, which navigates here with up
     * to 50 report ids in the query string. Single query; avoids N+1 per id.
     *
     * @param  list<string> $ids
     * @return array<string, IncidentReport> Keyed by id (RFC4122)
     */
    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $qb           = $this->createQueryBuilder('r')
            ->addSelect('s', 'g', 't');
        $placeholders = [];
        foreach ($ids as $i => $id) {
            $placeholders[] = ":id{$i}";
            $qb->setParameter("id{$i}", $id, 'uuid');
        }

        /** @var list<IncidentReport> $result */
        $result = $qb
            ->join('r.student', 's')
            ->join('r.group', 'g')
            ->leftJoin('g.tutors', 't')
            ->where('r.id IN (' . implode(', ', $placeholders) . ')')
            ->getQuery()
            ->getResult();

        $map = [];
        foreach ($result as $report) {
            $map[$report->getId()->toRfc4122()] = $report;
        }

        return $map;
    }

    /**
     * Reports of the given centre that are still un-notified, not already prescribed, and whose
     * incident occurred at or before the cutoff — candidates for automatic prescription.
     *
     * @return list<IncidentReport>
     */
    public function findEligibleForAutoPrescription(EducationalCentre $centre, \DateTimeImmutable $cutoff): array
    {
        /** @var list<IncidentReport> $result */
        $result = $this->createQueryBuilder('r')
            ->addSelect('s', 'g', 'c', 't', 'rb')
            ->join('r.student', 's')
            ->join('r.registeredBy', 'rb')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->leftJoin('g.tutors', 't')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('r.notifiedCommunication IS NULL')
            ->andWhere('r.prescribedAt IS NULL')
            ->andWhere('r.occurredAt <= :cutoff')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Reports of the centre/year in the given date range, with group, course,
     * student, behaviors (+category) and sanction eager-loaded — the raw dataset consumed by
     * GroupStatisticsService to build the "Estadísticas por grupo" report.
     *
     * @return list<IncidentReport>
     */
    public function findForGroupStats(
        EducationalCentre $centre,
        AcademicYear $year,
        \DateTimeImmutable $from,
        \DateTimeImmutable $to,
    ): array {
        /** @var list<IncidentReport> $result */
        $result = $this->createQueryBuilder('r')
            ->addSelect('g', 'c', 's', 'beh', 'bc', 'sanction')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->join('r.student', 's')
            ->leftJoin('r.behaviors', 'beh')
            ->leftJoin('beh.category', 'bc')
            ->leftJoin('r.sanction', 'sanction')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->andWhere('r.occurredAt >= :from')
            ->andWhere('r.occurredAt <= :to')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('from', $from->setTime(0, 0, 0))
            ->setParameter('to', $to->setTime(23, 59, 59))
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Fecha del primer y del último parte del curso (para el rango por defecto de la analítica), o null si no hay partes.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null
     */
    public function findOccurredAtBounds(EducationalCentre $centre, AcademicYear $year): ?array
    {
        /** @var array{first: string|null, last: string|null} $row */
        $row = $this->createQueryBuilder('r')
            ->select('MIN(r.occurredAt) AS first', 'MAX(r.occurredAt) AS last')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('ay = :year')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->getQuery()
            ->getSingleResult();

        if ($row['first'] === null || $row['last'] === null) {
            return null;
        }

        return [new \DateTimeImmutable($row['first']), new \DateTimeImmutable($row['last'])];
    }

    /**
     * All reports of the centre still un-notified and not prescribed, regardless of how close they
     * are to the centre's auto-prescription cutoff — used to compute upcoming-prescription warnings,
     * where the remaining days depend on each recipient's personal warning threshold.
     *
     * @return list<IncidentReport>
     */
    public function findPendingPrescription(EducationalCentre $centre): array
    {
        /** @var list<IncidentReport> $result */
        $result = $this->createQueryBuilder('r')
            ->addSelect('s', 'g', 'c', 't', 'rb')
            ->join('r.student', 's')
            ->join('r.registeredBy', 'rb')
            ->join('r.group', 'g')
            ->join('g.course', 'c')
            ->join('c.academicYear', 'ay')
            ->leftJoin('g.tutors', 't')
            ->where('ay.educationalCentre = :centre')
            ->andWhere('r.notifiedCommunication IS NULL')
            ->andWhere('r.prescribedAt IS NULL')
            ->setParameter('centre', $centre->getId(), 'uuid')
            ->getQuery()
            ->getResult();

        return $result;
    }
}
