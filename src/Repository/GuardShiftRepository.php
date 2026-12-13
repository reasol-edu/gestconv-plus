<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\GuardPost;
use App\Entity\GuardShift;
use App\Entity\Teacher;
use App\Entity\TimeSlot;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<GuardShift>
 */
class GuardShiftRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GuardShift::class);
    }

    public function findById(string $id): ?GuardShift
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $result = $this->createQueryBuilder('s')
            ->where('s.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof GuardShift ? $result : null;
    }

    /**
     * Los minutos que cada docente suma un día en un tramo, entre todos los puestos.
     *
     * @return array<string, int> minutos por id (RFC 4122) del docente
     */
    public function minutesByTeacher(TimeSlot $slot, \DateTimeImmutable $date): array
    {
        /** @var list<array{id: mixed, minutes: numeric-string|int|float}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('t.id AS id', 'SUM(s.minutes) AS minutes')
            ->join('s.coverage', 'c')
            ->join('s.teacher', 't')
            ->where('c.timeSlot = :slot')
            ->andWhere('c.date = :date')
            ->groupBy('t.id')
            ->setParameter('slot', $slot->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($rows as $row) {
            if ($row['id'] instanceof Uuid) {
                $result[$row['id']->toRfc4122()] = (int) $row['minutes'];
            }
        }

        return $result;
    }

    /**
     * Lo acumulado por cada docente en un tramo (el mismo día de la semana y hora, a lo largo del curso) hasta una fecha, de las
     * aulas a cubrir (`$post` = null) o de un puesto rotatorio: los minutos y el último día en que tuvo asignación. Con esto se
     * ordena al profesorado de menos a más tiempo y se desempata por quién lleva más sin turno.
     *
     * @return array<string, array{minutes: int, last: ?\DateTimeImmutable}>
     */
    public function accumulated(TimeSlot $slot, ?GuardPost $post, \DateTimeImmutable $upTo): array
    {
        $qb = $this->createQueryBuilder('s')
            ->select('t.id AS id', 'SUM(s.minutes) AS minutes', 'MAX(c.date) AS last')
            ->join('s.coverage', 'c')
            ->join('s.teacher', 't')
            ->where('c.timeSlot = :slot')
            ->andWhere('c.date <= :upTo')
            ->groupBy('t.id')
            ->setParameter('slot', $slot->getId(), 'uuid')
            ->setParameter('upTo', $upTo, Types::DATE_IMMUTABLE);

        if ($post === null) {
            $qb->andWhere('c.guardPost IS NULL');
        } else {
            $qb->andWhere('c.guardPost = :post')->setParameter('post', $post->getId(), 'uuid');
        }

        /** @var list<array{id: mixed, minutes: numeric-string|int|float, last: mixed}> $rows */
        $rows = $qb->getQuery()->getResult();

        $result = [];
        foreach ($rows as $row) {
            if (!$row['id'] instanceof Uuid) {
                continue;
            }
            $last = is_string($row['last']) ? \DateTimeImmutable::createFromFormat('!Y-m-d', substr($row['last'], 0, 10)) : null;

            $result[$row['id']->toRfc4122()] = ['minutes' => (int) $row['minutes'], 'last' => $last === false ? null : $last];
        }

        return $result;
    }

    /**
     * Los minutos que suma cada docente en todo el curso hasta una fecha, en cualquier tramo y puesto (dato secundario).
     *
     * @return array<string, int>
     */
    public function courseMinutes(AcademicYear $year, \DateTimeImmutable $upTo): array
    {
        /** @var list<array{id: mixed, minutes: numeric-string|int|float}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('t.id AS id', 'SUM(s.minutes) AS minutes')
            ->join('s.coverage', 'c')
            ->join('c.timeSlot', 'ts')
            ->join('s.teacher', 't')
            ->where('ts.academicYear = :year')
            ->andWhere('c.date <= :upTo')
            ->groupBy('t.id')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('upTo', $upTo, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($rows as $row) {
            if ($row['id'] instanceof Uuid) {
                $result[$row['id']->toRfc4122()] = (int) $row['minutes'];
            }
        }

        return $result;
    }

    /**
     * Los minutos de guardia de un centro en un rango de fechas, por docente, día y puesto (`postId` null: las aulas a cubrir). Es el
     * material del informe de guardias, que agrupa después por mes.
     *
     * @return list<array{teacherId: string, lastName: string, firstName: string, date: string, postId: ?string, postName: ?string, minutes: int}>
     */
    public function minutesByTeacherDayAndPost(AcademicYear $year, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        /** @var list<array{id: mixed, last: string, first: string, day: mixed, pid: mixed, pname: ?string, minutes: numeric-string|int|float}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('t.id AS id', 't.name.lastName AS last', 't.name.firstName AS first', 'c.date AS day', 'p.id AS pid', 'p.name AS pname', 'SUM(s.minutes) AS minutes')
            ->join('s.coverage', 'c')
            ->join('c.timeSlot', 'ts')
            ->join('s.teacher', 't')
            ->leftJoin('c.guardPost', 'p')
            ->where('ts.academicYear = :year')
            ->andWhere('c.date >= :from')
            ->andWhere('c.date <= :to')
            ->groupBy('t.id', 't.name.lastName', 't.name.firstName', 'c.date', 'p.id', 'p.name')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($rows as $row) {
            if (!$row['id'] instanceof Uuid) {
                continue;
            }
            $day = $row['day'] instanceof \DateTimeInterface ? $row['day']->format('Y-m-d') : (is_string($row['day']) ? substr($row['day'], 0, 10) : '');
            $result[] = [
                'teacherId' => $row['id']->toRfc4122(),
                'lastName'  => $row['last'],
                'firstName' => $row['first'],
                'date'      => $day,
                'postId'    => $row['pid'] instanceof Uuid ? $row['pid']->toRfc4122() : null,
                'postName'  => $row['pname'],
                'minutes'   => (int) $row['minutes'],
            ];
        }

        return $result;
    }

    /**
     * Quién tiene alguna asignación un día en un tramo y no figura de guardia en él (los refuerzos).
     *
     * @return list<Teacher>
     */
    public function reinforcements(TimeSlot $slot, \DateTimeImmutable $date): array
    {
        /** @var list<Teacher> $result */
        $result = $this->getEntityManager()->createQueryBuilder()
            ->select('t')
            ->from(Teacher::class, 't')
            ->where('EXISTS (SELECT 1 FROM ' . GuardShift::class . ' s JOIN s.coverage c WHERE s.teacher = t AND c.timeSlot = :slot AND c.date = :date AND s.reinforcement = true)')
            ->setParameter('slot', $slot->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /** Si el docente tiene asignado ese puesto, en cualquier tramo, ese día (quien atiende un destino de expulsión). */
    public function teacherAttendsPostOn(Teacher $teacher, GuardPost $post, \DateTimeImmutable $date): bool
    {
        return (int) $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->join('s.coverage', 'c')
            ->where('s.teacher = :teacher')
            ->andWhere('c.guardPost = :post')
            ->andWhere('c.date = :date')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->setParameter('post', $post->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * Quién tiene asignado ese puesto ese día, por tramo (para mostrar «atiende X» en el destino).
     *
     * @return list<Teacher>
     */
    public function teachersAtPostOn(GuardPost $post, \DateTimeImmutable $date): array
    {
        /** @var list<GuardShift> $shifts */
        $shifts = $this->createQueryBuilder('s')
            ->addSelect('t', 'c', 'ts')
            ->join('s.teacher', 't')
            ->join('s.coverage', 'c')
            ->join('c.timeSlot', 'ts')
            ->where('c.guardPost = :post')
            ->andWhere('c.date = :date')
            ->setParameter('post', $post->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->orderBy('ts.startTime', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        $teachers = [];
        foreach ($shifts as $shift) {
            $teachers[$shift->getTeacher()->getId()->toRfc4122()] ??= $shift->getTeacher();
        }

        return array_values($teachers);
    }

    /**
     * Las guardias del docente entre dos fechas (ambas incluidas) del curso, por orden cronológico: es lo que alimenta su
     * calendario suscribible. Trae de una vez la cobertura, el tramo, el puesto y el docente ausente.
     *
     * @return list<GuardShift>
     */
    public function findForTeacherBetween(Teacher $teacher, AcademicYear $year, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        /** @var list<GuardShift> $shifts */
        $shifts = $this->createQueryBuilder('s')
            ->addSelect('c', 'ts', 'gp', 'at')
            ->join('s.coverage', 'c')
            ->join('c.timeSlot', 'ts')
            ->leftJoin('c.guardPost', 'gp')
            ->leftJoin('c.absentTeacher', 'at')
            ->where('s.teacher = :teacher')
            ->andWhere('ts.academicYear = :year')
            ->andWhere('c.date >= :from')
            ->andWhere('c.date <= :to')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->orderBy('c.date', \SortDirection::Ascending)
            ->addOrderBy('ts.startTime', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $shifts;
    }

    public function teacherHasShiftOn(Teacher $teacher, TimeSlot $slot, \DateTimeImmutable $date): bool
    {
        return (int) $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->join('s.coverage', 'c')
            ->where('s.teacher = :teacher')
            ->andWhere('c.timeSlot = :slot')
            ->andWhere('c.date = :date')
            ->setParameter('teacher', $teacher->getId(), 'uuid')
            ->setParameter('slot', $slot->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }
}
