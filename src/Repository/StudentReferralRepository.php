<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AcademicYear;
use App\Entity\GuardPost;
use App\Entity\IncidentReport;
use App\Entity\ReferralStatus;
use App\Entity\Sanction;
use App\Entity\Student;
use App\Entity\StudentReferral;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<StudentReferral>
 */
class StudentReferralRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StudentReferral::class);
    }

    public function findById(string $id): ?StudentReferral
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $result = $this->createQueryBuilder('r')
            ->addSelect('st', 'g', 'p')
            ->join('r.student', 'st')
            ->join('r.group', 'g')
            ->join('r.referralPost', 'p')
            ->where('r.id = :id')
            ->setParameter('id', $id, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof StudentReferral ? $result : null;
    }

    /**
     * Las visitas a un destino ese día.
     *
     * @return list<StudentReferral>
     */
    public function findByPostAndDate(GuardPost $post, \DateTimeImmutable $date): array
    {
        /** @var list<StudentReferral> $result */
        $result = $this->createQueryBuilder('r')
            ->addSelect('st', 'g')
            ->join('r.student', 'st')
            ->join('r.group', 'g')
            ->where('r.referralPost = :post')
            ->andWhere('r.date = :date')
            ->setParameter('post', $post->getId(), 'uuid')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->orderBy('r.createdAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Las visitas ya anotadas de esos partes, en el destino que sea, por identificador del parte.
     *
     * @param list<IncidentReport> $reports
     * @return array<string, StudentReferral>
     */
    public function findByReports(array $reports): array
    {
        if ($reports === []) {
            return [];
        }

        $qb           = $this->createQueryBuilder('r');
        $placeholders = [];
        foreach ($reports as $i => $report) {
            $placeholders[] = ":report{$i}";
            $qb->setParameter("report{$i}", $report->getId(), 'uuid');
        }

        /** @var list<StudentReferral> $found */
        $found = $qb->where('r.incidentReport IN (' . implode(', ', $placeholders) . ')')
            ->getQuery()
            ->getResult();

        $byReport = [];
        foreach ($found as $visit) {
            $report = $visit->getIncidentReport();
            if ($report !== null) {
                $byReport[$report->getId()->toRfc4122()] = $visit;
            }
        }

        return $byReport;
    }

    /**
     * Las visitas ya anotadas de esas sanciones ese día, en el destino que sea, por identificador de la sanción.
     *
     * @param list<Sanction> $sanctions
     * @return array<string, StudentReferral>
     */
    public function findBySanctionsOn(array $sanctions, \DateTimeImmutable $date): array
    {
        if ($sanctions === []) {
            return [];
        }

        $qb           = $this->createQueryBuilder('r');
        $placeholders = [];
        foreach ($sanctions as $i => $sanction) {
            $placeholders[] = ":sanction{$i}";
            $qb->setParameter("sanction{$i}", $sanction->getId(), 'uuid');
        }

        /** @var list<StudentReferral> $found */
        $found = $qb->where('r.sanction IN (' . implode(', ', $placeholders) . ')')
            ->andWhere('r.date = :date')
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        $bySanction = [];
        foreach ($found as $visit) {
            $sanction = $visit->getSanction();
            if ($sanction !== null) {
                $bySanction[$sanction->getId()->toRfc4122()] = $visit;
            }
        }

        return $bySanction;
    }

    /**
     * Las visitas que siguen «presentes» en un día anterior al dado y que nadie marcó como terminadas: la tarea nocturna las cierra.
     *
     * @return list<StudentReferral>
     */
    public function findOpenBefore(\DateTimeImmutable $day): array
    {
        /** @var list<StudentReferral> $result */
        $result = $this->createQueryBuilder('r')
            ->where('r.status = :present')
            ->andWhere('r.leftAt IS NULL')
            ->andWhere('r.autoClosedAt IS NULL')
            ->andWhere('r.date < :day')
            ->setParameter('present', ReferralStatus::Present)
            ->setParameter('day', $day, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * El historial de visitas de un alumno a los destinos, de la más reciente a la más antigua (con el destino ya cargado).
     *
     * @return list<StudentReferral>
     */
    public function findByStudent(Student $student, AcademicYear $year, int $limit = 50): array
    {
        /** @var list<StudentReferral> $result */
        $result = $this->createQueryBuilder('r')
            ->addSelect('p')
            ->join('r.referralPost', 'p')
            ->where('r.student = :student')
            ->andWhere('r.academicYear = :year')
            ->setParameter('student', $student->getId(), 'uuid')
            ->setParameter('year', $year->getId(), 'uuid')
            ->orderBy('r.date', \SortDirection::Descending)
            ->addOrderBy('r.createdAt', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Todas las visitas de un alumno, de cualquier curso (para el derecho de acceso del RGPD), con el destino y quién la atendió ya cargados.
     *
     * @return list<StudentReferral>
     */
    public function findAllForStudent(Student $student): array
    {
        /** @var list<StudentReferral> $result */
        $result = $this->createQueryBuilder('r')
            ->addSelect('p', 'at')
            ->join('r.referralPost', 'p')
            ->leftJoin('r.attendedBy', 'at')
            ->where('r.student = :student')
            ->setParameter('student', $student->getId(), 'uuid')
            ->orderBy('r.date', \SortDirection::Ascending)
            ->addOrderBy('r.createdAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Las visitas de un curso entre dos fechas (ambas incluidas), con alumno y destino ya cargados: la base del informe de ocupación.
     *
     * @return list<StudentReferral>
     */
    public function findInRange(AcademicYear $year, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        /** @var list<StudentReferral> $result */
        $result = $this->createQueryBuilder('r')
            ->addSelect('st', 'p')
            ->join('r.student', 'st')
            ->join('r.referralPost', 'p')
            ->where('r.academicYear = :year')
            ->andWhere('r.date >= :from')
            ->andWhere('r.date <= :to')
            ->setParameter('year', $year->getId(), 'uuid')
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->orderBy('r.date', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /** Cuántas visitas tiene un destino: si es más de 0, no se puede borrar. */
    public function countByPost(GuardPost $post): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.referralPost = :post')
            ->setParameter('post', $post->getId(), 'uuid')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
