<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\Teacher;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use Psr\Clock\ClockInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Activar y desactivar la verificación en dos pasos de un usuario. El secreto se genera aquí, se muestra como código QR dibujado aquí
 * (un SVG: ningún servicio externo de QR lo ve nunca) y como texto, y solo se guarda cuando el usuario demuestra con un primer código
 * que la aplicación lo tiene. Con él llegan diez códigos de recuperación de un solo uso, que se muestran una vez y se guardan solo como
 * resúmenes.
 */
final class TwoFactorEnrolment
{
    private const int BACKUP_CODES = 10;

    /** Lo mismo que el TOTP del bundle (config/packages/scheb_2fa.yaml): 6 cifras cada 30 s, SHA-1, 20 s de desfase de reloj. */
    private const int LEEWAY = 20;

    public function __construct(
        private readonly TotpAuthenticatorInterface $totp,
        private readonly ClockInterface $clock,
        #[Autowire('%app.name%')]
        private readonly string $issuer,
    ) {}

    /** 160 bits, lo que recomienda el RFC 4226: 32 caracteres que teclear si no se puede escanear el QR (el del bundle hace 52). */
    public function newSecret(): string
    {
        return Base32::encodeUpperUnpadded(random_bytes(20));
    }

    /** El código QR del secreto para la aplicación, como SVG en línea. */
    public function qrCode(Teacher $teacher, string $secret): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd()));

        return $writer->writeString($this->provisioningUri($teacher, $secret));
    }

    /** Si $code es el que muestra ahora la aplicación para $secret (uno aún sin guardar: el que se está configurando). */
    public function verifyNew(string $secret, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        $now  = max(0, $this->clock->now()->getTimestamp());

        return $code !== '' && $secret !== '' && TOTP::createFromSecret($secret)->verify($code, $now, self::LEEWAY);
    }

    /** Si el usuario demuestra tenerla ahora: un código actual de la aplicación o uno de sus códigos de recuperación (que se gasta). */
    public function verifyCurrent(Teacher $teacher, string $code): bool
    {
        if ($teacher->isTotpAuthenticationEnabled() && $this->totp->checkCode($teacher, $code)) {
            return true;
        }
        if ($teacher->isBackupCode($code)) {
            $teacher->invalidateBackupCode($code);

            return true;
        }

        return false;
    }

    /**
     * La activa con el secreto confirmado.
     *
     * @return list<string> los códigos de recuperación, para mostrarlos esta vez
     */
    public function enable(Teacher $teacher, string $secret): array
    {
        $codes = self::backupCodes();
        $teacher->enableTotp($secret, array_map(Teacher::backupCodeHash(...), $codes), $this->clock->now());

        return $codes;
    }

    /** @return list<string> un juego nuevo de códigos de recuperación (los anteriores dejan de valer), para mostrarlo esta vez */
    public function regenerateBackupCodes(Teacher $teacher): array
    {
        $codes = self::backupCodes();
        $teacher->replaceBackupCodes(array_map(Teacher::backupCodeHash(...), $codes));

        return $codes;
    }

    private function provisioningUri(Teacher $teacher, string $secret): string
    {
        if ($secret === '' || $teacher->getUsername() === '' || $this->issuer === '') {
            throw new \LogicException('Hacen falta un secreto, un nombre de usuario y el nombre de la aplicación para configurar la verificación en dos pasos.');
        }
        $totp = TOTP::createFromSecret($secret);
        $totp->setLabel($teacher->getUsername());
        $totp->setIssuer($this->issuer);

        return $totp->getProvisioningUri();
    }

    /** @return list<string> «XXXX-XXXX», de un alfabeto sin 0/O ni 1/I/L */
    private static function backupCodes(): array
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $codes    = [];
        for ($i = 0; $i < self::BACKUP_CODES; ++$i) {
            $code = '';
            for ($c = 0; $c < 8; ++$c) {
                $code .= $alphabet[random_int(0, \strlen($alphabet) - 1)];
            }
            $codes[] = substr($code, 0, 4) . '-' . substr($code, 4);
        }

        return $codes;
    }
}
