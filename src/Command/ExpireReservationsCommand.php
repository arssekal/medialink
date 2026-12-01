<?php

namespace App\Command;

use App\Service\ReservationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:reservations:expire',
    description: 'Expire les réservations dont le délai de retrait est dépassé.',
)]
final class ExpireReservationsCommand extends Command
{
    public function __construct(private readonly ReservationService $reservationService)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = $this->reservationService->expireDue();
        $io = new SymfonyStyle($input, $output);
        $io->success(sprintf('%d réservation(s) expirée(s).', $count));

        return Command::SUCCESS;
    }
}
