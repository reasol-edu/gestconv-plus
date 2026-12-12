<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StudentReferralRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\Clock\now;

/**
 * La visita de un alumno a un destino de expulsión (aula de convivencia…) un día. Lo que se espera de cada alumno se calcula a partir
 * de los partes con ese destino y de las sanciones cuya medida apunta a él, así que la fila solo nace cuando quien atiende el destino
 * actúa: marca la llegada o que no se ha presentado, o añade a un alumno que nadie había anotado.
 */
#[ORM\Entity(repositoryClass: StudentReferralRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_student_referral_report', columns: ['incident_report_id'])]
#[ORM\UniqueConstraint(name: 'uniq_student_referral_sanction_date', columns: ['sanction_id', 'date'])]
#[ORM\Index(name: 'idx_student_referral_post_date', columns: ['referral_post_id', 'date'])]
#[ORM\Index(name: 'idx_student_referral_student', columns: ['student_id'])]
class StudentReferral
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private AcademicYear $academicYear;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Student $student;

    /** El grupo del alumno ese día (si luego cambia de grupo, la visita conserva el de entonces). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Group $group;

    /** No se puede borrar un destino que tenga visitas registradas. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private GuardPost $referralPost;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $date;

    /** El parte que lo envió, si vino de uno; una visita por parte. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?IncidentReport $incidentReport = null;

    /** La sanción que lo envió, si vino de una (una visita por sanción y día). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Sanction $sanction = null;

    #[ORM\Column(type: 'string', length: 10, enumType: ReferralStatus::class)]
    private ReferralStatus $status;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $arrivedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $leftAt = null;

    /**
     * Instante en que se cerró sola una visita que al acabar el día seguía «presente». No es una salida anotada (`leftAt` sigue
     * vacío): solo evita que el alumno figure allí para siempre.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $autoClosedAt = null;

    /** Si hizo las tareas que llevó; lo anotado aquí se refleja en el parte de origen. */
    #[ORM\Column(type: 'string', length: 10, nullable: true, enumType: TasksCompletionStatus::class)]
    private ?TasksCompletionStatus $tasksDone = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $observations = null;

    /** Quién atendía el destino cuando se anotó la visita. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Teacher $attendedBy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Teacher $createdBy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        AcademicYear $academicYear,
        Student $student,
        Group $group,
        GuardPost $referralPost,
        \DateTimeImmutable $date,
        ReferralStatus $status,
    ) {
        $this->academicYear = $academicYear;
        $this->student      = $student;
        $this->group        = $group;
        $this->referralPost = $referralPost;
        $this->date         = $date;
        $this->status       = $status;
        $this->createdAt    = now();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getAcademicYear(): AcademicYear
    {
        return $this->academicYear;
    }

    public function getStudent(): Student
    {
        return $this->student;
    }

    public function getGroup(): Group
    {
        return $this->group;
    }

    public function getReferralPost(): GuardPost
    {
        return $this->referralPost;
    }

    public function setReferralPost(GuardPost $referralPost): static
    {
        $this->referralPost = $referralPost;

        return $this;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getIncidentReport(): ?IncidentReport
    {
        return $this->incidentReport;
    }

    public function setIncidentReport(?IncidentReport $incidentReport): static
    {
        $this->incidentReport = $incidentReport;

        return $this;
    }

    public function getSanction(): ?Sanction
    {
        return $this->sanction;
    }

    public function setSanction(?Sanction $sanction): static
    {
        $this->sanction = $sanction;

        return $this;
    }

    public function getStatus(): ReferralStatus
    {
        return $this->status;
    }

    public function setStatus(ReferralStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getArrivedAt(): ?\DateTimeImmutable
    {
        return $this->arrivedAt;
    }

    public function setArrivedAt(?\DateTimeImmutable $arrivedAt): static
    {
        $this->arrivedAt = $arrivedAt;

        return $this;
    }

    public function getLeftAt(): ?\DateTimeImmutable
    {
        return $this->leftAt;
    }

    public function setLeftAt(?\DateTimeImmutable $leftAt): static
    {
        $this->leftAt = $leftAt;

        return $this;
    }

    public function getAutoClosedAt(): ?\DateTimeImmutable
    {
        return $this->autoClosedAt;
    }

    public function setAutoClosedAt(?\DateTimeImmutable $autoClosedAt): static
    {
        $this->autoClosedAt = $autoClosedAt;

        return $this;
    }

    public function getTasksDone(): ?TasksCompletionStatus
    {
        return $this->tasksDone;
    }

    public function setTasksDone(?TasksCompletionStatus $tasksDone): static
    {
        $this->tasksDone = $tasksDone;

        return $this;
    }

    public function getObservations(): ?string
    {
        return $this->observations;
    }

    public function setObservations(?string $observations): static
    {
        $this->observations = $observations;

        return $this;
    }

    public function getAttendedBy(): ?Teacher
    {
        return $this->attendedBy;
    }

    public function setAttendedBy(?Teacher $attendedBy): static
    {
        $this->attendedBy = $attendedBy;

        return $this;
    }

    public function getCreatedBy(): ?Teacher
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?Teacher $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
