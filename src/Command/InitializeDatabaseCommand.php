<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

#[AsCommand(
    name: 'app:database:initialize',
    description: 'Applique les migrations et charge les données de démonstration uniquement sur une base vide.',
)]
final class InitializeDatabaseCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $tableCount = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = :table_type',
            ['table_type' => 'BASE TABLE'],
        );
        $freshDatabase = $tableCount === 0;

        if (!$this->runConsoleCommand(['doctrine:migrations:migrate', '--no-interaction'], $io)) {
            return Command::FAILURE;
        }

        if (!$freshDatabase) {
            $io->success('Migrations vérifiées. Base existante détectée : les données de démonstration sont conservées.');

            return Command::SUCCESS;
        }

        $io->note('Base vide détectée avant migration : chargement initial des fixtures sans purge.');
        if (!$this->runConsoleCommand(['doctrine:fixtures:load', '--append', '--no-interaction'], $io)) {
            return Command::FAILURE;
        }

        $io->success('Base initialisée avec les migrations et les données de démonstration.');

        return Command::SUCCESS;
    }

    /** @param list<string> $arguments */
    private function runConsoleCommand(array $arguments, SymfonyStyle $io): bool
    {
        $process = new Process(
            [PHP_BINARY, $this->projectDir.'/bin/console', ...$arguments],
            $this->projectDir,
            ['APP_ENV' => $this->environment, 'APP_DEBUG' => '0'],
        );
        $process->setTimeout(null);
        $process->run(static function (string $type, string $buffer) use ($io): void {
            $io->write($buffer);
        });

        if (!$process->isSuccessful()) {
            $io->error(sprintf('La commande "%s" a échoué.', implode(' ', $arguments)));

            return false;
        }

        return true;
    }
}
