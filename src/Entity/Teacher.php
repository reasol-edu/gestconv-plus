<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TeacherRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Scheb\TwoFactorBundle\Model\BackupCodeInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: TeacherRepository::class)]
class Teacher implements UserInterface, PasswordAuthenticatedUserInterface, TwoFactorInterface, BackupCodeInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Embedded(class: PersonName::class)]
    private PersonName $name;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 180)]
    private string $username;

    #[ORM\Column]
    private bool $admin = false;

    #[ORM\Column(nullable: true)]
    private ?string $password = null;

    #[ORM\Column]
    private bool $external = false;

    /**
     * Personal no docente: no autentica en Séneca (usa contraseña propia), no sale en los listados de docentes y solo
     * accede a Incidencias. Se asocia a los centros sin curso académico (ver EducationalCentre::getNonTeachingStaff()).
     * No confundir con `external`, que significa «autentica en Séneca».
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $nonTeaching = false;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(options: ['default' => false])]
    private bool $forcePasswordChange = false;

    /**
     * Verificación en dos pasos (opcional, ajuste «security.two_factor»): el secreto TOTP de la aplicación del móvil (base32), que se
     * guarda cuando el usuario lo confirma con un primer código (TwoFactorEnrolment); null si no la tiene activada.
     */
    #[ORM\Column(length: 128, nullable: true)]
    private ?string $totpSecret = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $totpEnabledAt = null;

    /**
     * Los códigos de recuperación de un solo uso, como SHA-256 de cada uno (solo se muestran una vez, al generarlos): uno usado se tacha.
     *
     * JSONB en PostgreSQL: con JSON a secas, cualquier SELECT DISTINCT de docentes falla («could not identify an equality operator
     * for type json»).
     *
     * @var list<string>|null
     */
    #[ORM\Column(type: 'json', nullable: true, options: ['jsonb' => true])]
    private ?array $backupCodes = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email]
    private ?string $email = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $pendingEmail = null;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $emailVerificationToken = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerificationTokenExpiresAt = null;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $passwordResetToken = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $passwordResetTokenExpiresAt = null;

    /** @var Collection<int, AcademicYear> */
    #[ORM\ManyToMany(targetEntity: AcademicYear::class, mappedBy: 'teachers', fetch: 'EXTRA_LAZY')]
    private Collection $academicYears;

    public function __construct(PersonName $name)
    {
        $this->name   = $name;
        $this->academicYears = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): PersonName
    {
        return $this->name;
    }

    public function setName(PersonName $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        if ($this->username === '') {
            throw new \LogicException('Username cannot be empty');
        }

        return $this->username;
    }

    public function getRoles(): array
    {
        $roles = ['ROLE_TEACHER'];
        if ($this->admin) {
            $roles[] = 'ROLE_ADMIN';
        }

        return $roles;
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function setAdmin(bool $admin): static
    {
        $this->admin = $admin;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(?string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function eraseCredentials(): void {}

    public function isNonTeaching(): bool
    {
        return $this->nonTeaching;
    }

    public function setNonTeaching(bool $nonTeaching): static
    {
        $this->nonTeaching = $nonTeaching;

        return $this;
    }

    public function isExternal(): bool
    {
        return $this->external;
    }

    public function setExternal(bool $external): static
    {
        $this->external = $external;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function isForcePasswordChange(): bool
    {
        return $this->forcePasswordChange;
    }

    public function setForcePasswordChange(bool $forcePasswordChange): static
    {
        $this->forcePasswordChange = $forcePasswordChange;

        return $this;
    }

    // ── Verificación en dos pasos ─────────────────────────────────────────────

    public function isTotpAuthenticationEnabled(): bool
    {
        return $this->totpSecret !== null && $this->totpEnabledAt !== null;
    }

    public function getTotpAuthenticationUsername(): string
    {
        return $this->username;
    }

    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        return $this->totpSecret === null ? null : new TotpConfiguration($this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, 30, 6);
    }

    public function getTotpEnabledAt(): ?\DateTimeImmutable
    {
        return $this->totpEnabledAt;
    }

    /**
     * La activa con un secreto ya confirmado con un código y los resúmenes de un juego nuevo de códigos de recuperación.
     *
     * @param list<string> $backupCodeHashes
     */
    public function enableTotp(string $secret, array $backupCodeHashes, \DateTimeImmutable $at): static
    {
        $this->totpSecret    = $secret;
        $this->totpEnabledAt = $at;
        $this->backupCodes   = $backupCodeHashes;

        return $this;
    }

    /** Desactivada: la ha quitado el propio usuario o la ha restablecido un administrador (móvil perdido). */
    public function disableTotp(): static
    {
        $this->totpSecret    = null;
        $this->totpEnabledAt = null;
        $this->backupCodes   = null;

        return $this;
    }

    /** @param list<string> $backupCodeHashes */
    public function replaceBackupCodes(array $backupCodeHashes): static
    {
        $this->backupCodes = $backupCodeHashes;

        return $this;
    }

    public function countBackupCodes(): int
    {
        return \count($this->backupCodes ?? []);
    }

    public function isBackupCode(string $code): bool
    {
        return \in_array(self::backupCodeHash($code), $this->backupCodes ?? [], true);
    }

    public function invalidateBackupCode(string $code): void
    {
        $this->backupCodes = array_values(array_filter($this->backupCodes ?? [], static fn (string $hash): bool => $hash !== self::backupCodeHash($code)));
    }

    /** Cómo se guarda un código de recuperación: su SHA-256, escrito con o sin guion y en mayúsculas o minúsculas. */
    public static function backupCodeHash(string $code): string
    {
        return hash('sha256', strtoupper(str_replace(['-', ' '], '', $code)));
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPendingEmail(): ?string
    {
        return $this->pendingEmail;
    }

    public function setPendingEmail(?string $pendingEmail): static
    {
        $this->pendingEmail = $pendingEmail;

        return $this;
    }

    /**
     * Hash determinista (no de contraseñas) para poder localizar por igualdad
     * en BD el registro cuyo token en claro llega por URL, sin guardar nunca
     * el token utilizable en claro.
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function getEmailVerificationToken(): ?string
    {
        return $this->emailVerificationToken;
    }

    public function setEmailVerificationToken(?string $token): static
    {
        $this->emailVerificationToken = $token !== null ? self::hashToken($token) : null;

        return $this;
    }

    public function getEmailVerificationTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->emailVerificationTokenExpiresAt;
    }

    public function setEmailVerificationTokenExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->emailVerificationTokenExpiresAt = $expiresAt;

        return $this;
    }

    public function isEmailVerificationTokenExpired(): bool
    {
        return $this->emailVerificationTokenExpiresAt === null
            || $this->emailVerificationTokenExpiresAt < now();
    }

    public function getPasswordResetToken(): ?string
    {
        return $this->passwordResetToken;
    }

    public function setPasswordResetToken(?string $token): static
    {
        $this->passwordResetToken = $token !== null ? self::hashToken($token) : null;

        return $this;
    }

    public function getPasswordResetTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->passwordResetTokenExpiresAt;
    }

    public function setPasswordResetTokenExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->passwordResetTokenExpiresAt = $expiresAt;

        return $this;
    }

    public function isPasswordResetTokenExpired(): bool
    {
        return $this->passwordResetTokenExpiresAt === null
            || $this->passwordResetTokenExpiresAt < now();
    }

    /** @return Collection<int, AcademicYear> */
    public function getAcademicYears(): Collection
    {
        return $this->academicYears;
    }

    public function addAcademicYear(AcademicYear $year): static
    {
        if (!$this->academicYears->contains($year)) {
            $this->academicYears->add($year);
            $year->addTeacher($this);
        }

        return $this;
    }

    public function removeAcademicYear(AcademicYear $year): static
    {
        if ($this->academicYears->removeElement($year)) {
            $year->removeTeacher($this);
        }

        return $this;
    }
}
