<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Backup\BackupException;
use App\Service\Backup\BackupLibrary;
use App\Service\Backup\BackupManifest;
use App\Service\Backup\DatabaseRestore;
use App\Service\Backup\DatabaseTables;
use App\Service\Backup\RestoreState;
use App\Service\Backup\BackupProblems;
use App\Service\Backup\SchemaTouchedException;
use App\Service\Backup\StoredBackup;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Restaura una copia de seguridad, sustituyendo todos los datos. Mientras dura, la aplicación responde 503 (bloqueo en ficheros)
 * y al terminar bien se cierran todas las sesiones. La web (Administración › Copia de seguridad y versión) la lanza como
 * proceso aparte con `--lock-held`, `--previous-backup` y `--by`; a mano, `--unlock` quita un bloqueo atascado.
 */
#[AsCommand(name: 'app:backup:restore')]
class BackupRestoreCommand extends Command
{
    public function __construct(
        private readonly DatabaseRestore $restore,
        private readonly BackupLibrary $library,
        private readonly RestoreState $state,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription($this->translator->trans('backup_restore.description', domain: 'command'))
            ->addArgument('file', InputArgument::OPTIONAL, $this->translator->trans('backup_restore.argument.file', domain: 'command'))
            ->addOption('force', null, InputOption::VALUE_NONE, $this->translator->trans('backup_restore.option.force', domain: 'command'))
            ->addOption('previous-backup', null, InputOption::VALUE_NONE, $this->translator->trans('backup_restore.option.previous_backup', domain: 'command'))
            ->addOption('with-messages', null, InputOption::VALUE_NONE, $this->translator->trans('backup_restore.option.with_messages', domain: 'command'))
            ->addOption('unlock', null, InputOption::VALUE_NONE, $this->translator->trans('backup_restore.option.unlock', domain: 'command'))
            ->addOption('by', null, InputOption::VALUE_REQUIRED, $this->translator->trans('backup_restore.option.by', domain: 'command'))
            // Interna: la web ya tomó el bloqueo (para que el sitio se ponga en mantenimiento antes de que arranque este proceso).
            ->addOption('lock-held', null, InputOption::VALUE_NONE, $this->translator->trans('backup_restore.option.lock_held', domain: 'command'))
            ->setHelp($this->translator->trans('backup_restore.help', domain: 'command'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $t  = fn (string $key, array $params = []): string => $this->translator->trans($key, $params, 'command');

        if ($input->getOption('unlock')) {
            $io->success($t($this->state->forceUnlock() ? 'backup_restore.unlocked' : 'backup_restore.not_locked'));

            return Command::SUCCESS;
        }

        $file = $input->getArgument('file');
        if (!is_string($file) || $file === '') {
            $io->error($t('backup_restore.error.no_file'));

            return Command::FAILURE;
        }

        $lockHeld = (bool) $input->getOption('lock-held');
        $by       = $input->getOption('by');
        $by       = is_string($by) && $by !== '' ? $by : 'consola';

        try {
            $manifest = $this->restore->readManifest($file);
            $problems = $this->restore->problems($manifest);
        } catch (BackupException $e) {
            return $this->fail($io, $e->trans($this->translator), $by, $file, $lockHeld);
        }

        $io->definitionList(
            [$t('backup_restore.info.app_version') => $manifest->appVersion],
            [$t('backup_restore.info.schema') => $manifest->schemaVersion ?? '—'],
            [$t('backup_restore.info.platform') => $manifest->platform],
            [$t('backup_restore.info.created') => $manifest->createdAt],
            [$t('backup_restore.info.rows') => (string) $manifest->totalRows()],
            [$t('backup_restore.info.messages') => (string) $manifest->messageCount()],
        );

        if ($problems !== []) {
            return $this->fail($io, (new BackupProblems($problems))->trans($this->translator), $by, $file, $lockHeld);
        }

        $withMessages = (bool) $input->getOption('with-messages');
        if ($withMessages && $manifest->messageCount() === 0) {
            $io->note($t('backup_restore.no_messages'));
            $withMessages = false;
        }

        if (!$lockHeld && !$input->getOption('force')) {
            if (!$input->isInteractive()) {
                $io->error($t('backup_restore.error.force_required'));

                return Command::FAILURE;
            }
            if (!$io->confirm($t('backup_restore.confirm'), false)) {
                $io->warning($t('backup_restore.cancelled'));

                return Command::FAILURE;
            }
            // Por defecto no: restaurar dos veces la misma copia reenviaría dos veces los mismos correos y avisos.
            if (!$withMessages && $manifest->messageCount() > 0) {
                $withMessages = $io->confirm($t('backup_restore.ask_messages', ['%count%' => $manifest->messageCount()]), false);
            }
        }

        // El bloqueo lo toma quien lanza la restauración; la consola, aquí. Se libera siempre, pase lo que pase.
        if (!$lockHeld && !$this->state->acquire($by, basename($file))) {
            $io->error($t('backup_restore.error.running'));

            return Command::FAILURE;
        }

        try {
            $this->state->attachPid((int) getmypid());

            return $this->perform($io, $manifest, $file, $by, (bool) $input->getOption('previous-backup'), $withMessages);
        } finally {
            $this->state->release();
        }
    }

    private function perform(SymfonyStyle $io, BackupManifest $manifest, string $file, string $by, bool $previousBackup, bool $withMessages): int
    {
        $t = fn (string $key, array $params = []): string => $this->translator->trans($key, $params, 'command');

        // Si hay que reconstruir el esquema (copia de otra migración), la copia previa es obligatoria: ese camino no se deshace
        // solo, y es lo único con lo que volver atrás si falla.
        $rebuild  = $this->restore->needsRebuild($manifest);
        $previous = null;

        try {
            if ($previousBackup || $rebuild) {
                $previous = $this->library->save('gestconv-antes-de-restaurar');
                $io->note($t('backup_restore.previous_saved', ['%name%' => $previous->name]));
            }

            if ($rebuild) {
                $io->note($t('backup_restore.upgrading', ['%from%' => $manifest->schemaVersion ?? '—']));
            }

            $this->logger->warning('Restauración de copia de seguridad iniciada.', ['by' => $by, 'file' => basename($file), 'copy_version' => $manifest->appVersion, 'rebuild_schema' => $rebuild, 'with_messages' => $withMessages]);

            $restored = $this->restore->restore($file, static function (string $table, int $rows) use ($io): void {
                if ($io->isVerbose()) {
                    $io->writeln(sprintf('  %s: %d', $table, $rows));
                }
            }, false, $withMessages);
        } catch (SchemaTouchedException $e) {
            return $this->recover($io, $e, $previous, $by, $file);
        } catch (BackupException $e) {
            return $this->fail($io, $e->trans($this->translator), $by, $file, true);
        }

        // Los mensajes pendientes se cuentan aparte: no son una tabla de datos de la copia.
        $messages = $restored[DatabaseTables::QUEUE] ?? null;
        unset($restored[DatabaseTables::QUEUE]);

        $rows = array_sum($restored);
        $this->state->markRestored();
        $this->state->writeResult(['ok' => true, 'by' => $by, 'file' => basename($file), 'tables' => count($restored), 'rows' => $rows]);
        $this->logger->warning('Restauración de copia de seguridad terminada.', ['by' => $by, 'file' => basename($file), 'rows' => $rows, 'messages' => $messages]);

        $io->success($t('backup_restore.success', ['%tables%' => count($restored), '%rows%' => $rows]));
        if ($messages !== null) {
            $io->writeln($t('backup_restore.messages_restored', ['%count%' => $messages]));
        }

        return Command::SUCCESS;
    }

    /**
     * La restauración falló con el esquema ya reconstruido: se vuelve a los datos de antes con la copia previa (reconstruyendo
     * el esquema otra vez, porque puede haber quedado a medias). Si tampoco eso funciona, se dice qué copia hay que restaurar.
     */
    private function recover(SymfonyStyle $io, SchemaTouchedException $e, ?StoredBackup $previous, string $by, string $file): int
    {
        $t = fn (string $key, array $params = []): string => $this->translator->trans($key, $params, 'command');

        if ($previous === null) {
            return $this->fail($io, $e->trans($this->translator), $by, $file, true);
        }

        $io->warning($t('backup_restore.recovering', ['%name%' => $previous->name]));
        try {
            // Con los mensajes pendientes que había antes de empezar (la reconstrucción del esquema borra la cola).
            $this->restore->restore($this->library->path($previous), null, true, true);
        } catch (BackupException $again) {
            return $this->fail($io, $e->trans($this->translator) . "\n" . $t('backup_restore.recover_failed', ['%name%' => $previous->name, '%reason%' => $again->trans($this->translator)]), $by, $file, true);
        }

        return $this->fail($io, $e->trans($this->translator) . "\n" . $t('backup_restore.recovered', ['%name%' => $previous->name]), $by, $file, true);
    }

    /** Falla dejando constancia: en el registro del servidor y, para la pantalla de administración, en el resultado de la última restauración. */
    private function fail(SymfonyStyle $io, string $message, string $by, string $file, bool $recordResult): int
    {
        $io->error($message);
        $this->logger->error('Restauración de copia de seguridad fallida.', ['by' => $by, 'file' => basename($file), 'reason' => $message]);
        if ($recordResult) {
            $this->state->writeResult(['ok' => false, 'by' => $by, 'file' => basename($file), 'message' => $message]);
        }
        if ($recordResult) {
            // Con el bloqueo de la web, el hijo lo libera siempre aunque la validación inicial falle.
            $this->state->release();
        }

        return Command::FAILURE;
    }
}
