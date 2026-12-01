<?php

namespace App\Ui;

use App\Exception\ActiveReservationExistsException;
use App\Exception\CirculationException;
use App\Exception\CopyUnavailableException;
use App\Exception\EntityNotFoundException;
use App\Exception\InactiveMemberException;
use App\Exception\InvalidClosureDateException;
use App\Exception\InvalidCopyStateException;
use App\Exception\LoanLimitExceededException;
use App\Exception\LoanNotActiveException;
use App\Exception\PenaltyAlreadyAssessedException;
use App\Exception\PenaltyAmountOutOfRangeException;
use App\Exception\ReservationNotActiveException;
use App\Exception\ReservationNotExpiredException;
use App\Exception\ReservationQueueNotEmptyException;
use App\Exception\TransferNotAllowedException;

final class CirculationMessage
{
    public static function forException(CirculationException $exception): string
    {
        return match (true) {
            $exception instanceof ActiveReservationExistsException => 'Vous avez déjà une réservation active pour cette édition.',
            $exception instanceof CopyUnavailableException => 'Cet exemplaire n’est pas disponible pour cette opération.',
            $exception instanceof EntityNotFoundException => 'L’élément demandé n’existe plus.',
            $exception instanceof InactiveMemberException => 'Votre compte est désactivé et ne peut pas effectuer cette opération.',
            $exception instanceof InvalidClosureDateException => 'La date de clôture ne peut pas être antérieure au début du prêt.',
            $exception instanceof InvalidCopyStateException => 'L’état actuel de l’exemplaire ne permet pas cette opération.',
            $exception instanceof LoanLimitExceededException => 'Le nombre maximal de prêts simultanés de votre formule est atteint.',
            $exception instanceof LoanNotActiveException => 'Ce prêt n’est plus en cours.',
            $exception instanceof PenaltyAlreadyAssessedException => 'La pénalité de ce prêt a déjà été calculée.',
            $exception instanceof PenaltyAmountOutOfRangeException => 'Le montant calculé dépasse la limite autorisée.',
            $exception instanceof ReservationNotActiveException => 'Cette réservation n’est plus active.',
            $exception instanceof ReservationNotExpiredException => 'Le délai de retrait de cette réservation n’est pas encore écoulé.',
            $exception instanceof ReservationQueueNotEmptyException => 'Cette opération est impossible : une réservation est en attente pour cette édition.',
            $exception instanceof TransferNotAllowedException => 'L’état actuel de l’exemplaire ne permet pas ce transfert.',
            default => 'Cette opération ne peut pas être effectuée dans l’état actuel.',
        };
    }
}
