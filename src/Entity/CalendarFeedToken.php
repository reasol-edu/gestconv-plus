<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CalendarFeedTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * El secreto en la dirección del calendario personal (iCal) de un docente en un centro. La aplicación de calendario se
 * suscribe a esa dirección sin sesión, así que el token es la única credencial: quien lo tenga puede leer la agenda del
 * docente, y generar uno nuevo revoca la dirección anterior.
 */
#[ORM\Entity(repositoryClass: CalendarFeedTokenRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_calendar_feed_token', columns: ['token'])]
#[ORM\UniqueConstraint(name: 'uniq_calendar_feed_teacher_centre', columns: ['teacher_id', 'educational_centre_id'])]
class CalendarFeedToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Teacher $teacher;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private EducationalCentre $educationalCentre;

    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $token;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(Teacher $teacher, EducationalCentre $educationalCentre, \DateTimeImmutable $createdAt)
    {
        $this->teacher           = $teacher;
        $this->educationalCentre = $educationalCentre;
        $this->createdAt         = $createdAt;
        $this->token             = self::generate();
    }

    /** 48 caracteres hexadecimales (192 bits de azar). */
    public static function generate(): string
    {
        return bin2hex(random_bytes(24));
    }

    /** Sustituye el secreto: la dirección anterior deja de funcionar. */
    public function regenerate(\DateTimeImmutable $now): void
    {
        $this->token     = self::generate();
        $this->createdAt = $now;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTeacher(): Teacher
    {
        return $this->teacher;
    }

    public function getEducationalCentre(): EducationalCentre
    {
        return $this->educationalCentre;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
