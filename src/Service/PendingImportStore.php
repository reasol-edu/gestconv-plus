<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Uid\Uuid;

/**
 * El fichero de una importación entre la vista previa y la confirmación (alumnado, docentes, oferta formativa, ajustes de
 * incidencias). Se guarda tal cual en el servidor y se vuelve a leer al confirmar, de modo que lo que se aplica nunca depende
 * de datos reenviados por el formulario, solo de qué filas se marcan.
 *
 * Son datos personales (los CSV de Séneca llevan nombres de menores y los correos y teléfonos de sus familias), así que:
 *  - la carpeta y los ficheros solo los lee el usuario del servidor (0700 / 0600);
 *  - el identificador es un UUID y tiene que coincidir con el que se guardó en la sesión de quien subió el fichero;
 *  - un fichero que no se confirma caduca a la hora: se borra en la siguiente importación de cualquier tipo.
 */
final class PendingImportStore
{
    /** Tiempo que se conserva un fichero sin confirmar. */
    public const TTL_SECONDS = 3600;

    /** Carpetas de versiones anteriores (una por tipo y sin caducidad): se vacían igual que la actual. */
    private const LEGACY_DIRS = ['student-imports', 'teacher-imports', 'offer-imports', 'issue-settings-imports'];

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/tmp')]
        private readonly string $tmpDir,
    ) {}

    /** Guarda el contenido de una vista previa de `$kind` y devuelve su identificador (queda ligado a esta sesión). */
    public function save(SessionInterface $session, string $kind, string $content): string
    {
        $this->purgeStale();

        $dir = $this->directory();
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $id   = Uuid::v4()->toRfc4122();
        $path = $this->path($kind, $id);
        file_put_contents($path, $content);
        chmod($path, 0600);
        $session->set($this->sessionKey($kind), $id);

        return $id;
    }

    /** El contenido guardado, o null si el identificador no es el de esta sesión, el fichero ya no existe o ha caducado. */
    public function read(SessionInterface $session, string $kind, string $id): ?string
    {
        if (!Uuid::isValid($id) || $id !== $session->get($this->sessionKey($kind))) {
            return null;
        }

        $path = $this->path($kind, $id);
        if (!is_file($path) || $this->isStale($path)) {
            return null;
        }

        $content = file_get_contents($path);

        return $content === false ? null : $content;
    }

    /** Lee el contenido y lo borra: para una confirmación que ya no se puede repetir. */
    public function take(SessionInterface $session, string $kind, string $id): ?string
    {
        $content = $this->read($session, $kind, $id);
        $this->discard($session, $kind, $id);

        return $content;
    }

    /** Borra el fichero (si es de esta sesión) y olvida el identificador. */
    public function discard(SessionInterface $session, string $kind, string $id): void
    {
        if (Uuid::isValid($id) && $id === $session->get($this->sessionKey($kind))) {
            @unlink($this->path($kind, $id));
        }
        $session->remove($this->sessionKey($kind));
    }

    public function directory(): string
    {
        return $this->tmpDir . '/imports';
    }

    /** Borra los ficheros sin confirmar de más de una hora, también los de las carpetas de versiones anteriores. */
    public function purgeStale(): void
    {
        $dirs = [$this->directory(), ...array_map(fn (string $d): string => $this->tmpDir . '/' . $d, self::LEGACY_DIRS)];
        foreach ($dirs as $dir) {
            foreach (glob($dir . '/*') ?: [] as $file) {
                if (is_file($file) && $this->isStale($file)) {
                    @unlink($file);
                }
            }
        }
    }

    /** Con `time()` y no con el reloj de la aplicación a propósito: se compara con la fecha real del fichero (filemtime). */
    private function isStale(string $path): bool
    {
        return (int) filemtime($path) < time() - self::TTL_SECONDS;
    }

    private function path(string $kind, string $id): string
    {
        return $this->directory() . '/' . $this->safeKind($kind) . '-' . $id;
    }

    private function sessionKey(string $kind): string
    {
        return 'pending_import.' . $this->safeKind($kind);
    }

    /** El tipo forma parte del nombre del fichero: solo letras minúsculas y guion bajo. */
    private function safeKind(string $kind): string
    {
        if (preg_match('/^[a-z_]+$/', $kind) !== 1) {
            throw new \InvalidArgumentException('Tipo de importación no válido: ' . $kind);
        }

        return $kind;
    }
}
