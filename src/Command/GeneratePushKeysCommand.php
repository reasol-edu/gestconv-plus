<?php

declare(strict_types=1);

namespace App\Command;

use Minishlink\WebPush\VAPID;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'app:push:generate-keys')]
final class GeneratePushKeysCommand extends Command
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription($this->translator->trans('push_keys.description', domain: 'command'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io   = new SymfonyStyle($input, $output);
        /** @var array{publicKey: string, privateKey: string} $keys */
        $keys = VAPID::createVapidKeys();

        $io->writeln([
            $this->translator->trans('push_keys.instructions', domain: 'command'),
            $this->translator->trans('push_keys.secret', domain: 'command'),
            '',
            'VAPID_PUBLIC_KEY=' . $keys['publicKey'],
            'VAPID_PRIVATE_KEY=' . $keys['privateKey'],
            'VAPID_SUBJECT=mailto:' . $this->translator->trans('push_keys.subject_example', domain: 'command'),
        ]);

        return Command::SUCCESS;
    }
}
