<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use DomainException;

final class ReviewService
{
    public function __construct(private Connection $db, private BookingService $bookings)
    {
    }

    public function publish(int $tripId, int $bookingId, int $authorId, int $score, string $comment): void
    {
        $comment = trim($comment);
        if ($score < 1 || $score > 5 || mb_strlen($comment) > 500) {
            throw new DomainException('La note doit être comprise entre 1 et 5 et le commentaire limité à 500 caractères.');
        }

        try {
            $this->bookings->withTripLock($tripId, function (array $trip, string $now) use ($bookingId, $authorId, $score, $comment): void {
                $booking = $this->db->fetchAssociative('SELECT passenger_id, status FROM booking WHERE id = ? AND trip_id = ?', [$bookingId, $trip['id']]);
                $arrival = $this->db->fetchOne('SELECT MAX(scheduled_at) FROM trip_stop WHERE trip_id = ?', [$trip['id']]);
                if (!$booking || $booking['status'] !== 'confirmed' || $trip['status'] !== 'published' || !$arrival || $arrival > $now) {
                    throw new DomainException('Un avis est possible après l’arrivée d’un trajet avec réservation confirmée.');
                }

                $driver = (int) $trip['driver_id'];
                $passenger = (int) $booking['passenger_id'];
                $recipient = match ($authorId) {
                    $driver => $passenger,
                    $passenger => $driver,
                    default => throw new DomainException('Seuls les participants peuvent laisser un avis.'),
                };

                $this->db->insert('review', [
                    'booking_id' => $bookingId,
                    'author_id' => $authorId,
                    'recipient_id' => $recipient,
                    'score' => $score,
                    'comment' => $comment === '' ? null : $comment,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('Vous avez déjà laissé un avis pour cette réservation.');
        }
    }
}
