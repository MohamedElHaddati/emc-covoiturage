<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use DomainException;
use LogicException;

final class BookingService
{
    public function __construct(private Connection $db)
    {
    }

    public function reserve(int $tripId, int $passengerId, int $boardId, int $exitId, int $quantity): int
    {
        return $this->withTripLock($tripId, function (array $trip, string $now) use ($tripId, $passengerId, $boardId, $exitId, $quantity): int {
            if ($trip['status'] !== 'published') {
                throw new DomainException('Ce trajet est annulé.');
            }
            if ($passengerId === (int) $trip['driver_id'] || !$this->db->fetchOne('SELECT id FROM app_user WHERE id = ?', [$passengerId])) {
                throw new DomainException('Ce passager ne peut pas réserver ce trajet.');
            }
            if ($quantity < 1 || $quantity > 20) {
                throw new DomainException('Indiquez un nombre de places entre 1 et 20.');
            }

            $portion = $this->portion($trip, $boardId, $exitId);
            if ($portion['boarding_at'] <= $now) {
                throw new DomainException('Le départ à cet arrêt est passé.');
            }
            if ($quantity > $portion['available']) {
                throw new DomainException('Il ne reste pas assez de places sur ce parcours.');
            }

            $this->db->insert('booking', [
                'trip_id' => $tripId,
                'passenger_id' => $passengerId,
                'board_id' => $boardId,
                'exit_id' => $exitId,
                'quantity' => $quantity,
                'total_fare' => $quantity * $portion['fare'],
                'status' => 'confirmed',
                'created_at' => $now,
            ]);

            return (int) $this->db->lastInsertId();
        });
    }

    /** @return array{available: int, fare: int, boarding_at: string} */
    public function portion(array $trip, int $boardId, int $exitId): array
    {
        $stops = array_column($this->db->fetchAllAssociative(
            'SELECT id, position, scheduled_at, fare_to_next FROM trip_stop WHERE trip_id = ? ORDER BY position',
            [$trip['id']],
        ), null, 'id');

        $board = $stops[$boardId] ?? null;
        $exit = $stops[$exitId] ?? null;
        if (!$board || !$exit || $board['position'] >= $exit['position']) {
            throw new DomainException('Choisissez deux arrêts de ce trajet dans leur ordre de passage.');
        }

        $bookings = $this->db->fetchAllAssociative(
            "SELECT b.quantity, boarding.position AS start_position, exiting.position AS end_position
             FROM booking b
             JOIN trip_stop boarding ON boarding.id = b.board_id
             JOIN trip_stop exiting ON exiting.id = b.exit_id
             WHERE b.trip_id = ? AND b.status = 'confirmed'
               AND boarding.position < ? AND exiting.position > ?",
            [$trip['id'], $exit['position'], $board['position']],
        );

        $available = (int) $trip['offered_seats'];
        $fare = 0;
        foreach ($stops as $stop) {
            $position = (int) $stop['position'];
            if ($position < $board['position'] || $position >= $exit['position']) {
                continue;
            }
            $occupied = 0;
            foreach ($bookings as $booking) {
                if ($booking['start_position'] <= $position && $position < $booking['end_position']) {
                    $occupied += (int) $booking['quantity'];
                }
            }
            $available = min($available, (int) $trip['offered_seats'] - $occupied);
            $fare += (int) $stop['fare_to_next'];
        }

        return ['available' => $trip['status'] === 'published' ? $available : 0, 'fare' => $fare, 'boarding_at' => $board['scheduled_at']];
    }

    public function cancelBooking(int $tripId, int $bookingId, int $passengerId): void
    {
        $this->withTripLock($tripId, function (array $trip, string $now) use ($bookingId, $passengerId): void {
            $booking = $this->db->fetchAssociative(
                'SELECT b.*, s.scheduled_at FROM booking b JOIN trip_stop s ON s.id = b.board_id WHERE b.id = ? AND b.trip_id = ?',
                [$bookingId, $trip['id']],
            );
            if (!$booking || (int) $booking['passenger_id'] !== $passengerId) {
                throw new DomainException('Cette réservation ne vous appartient pas.');
            }
            if ($booking['status'] === 'cancelled') {
                return;
            }
            if ($booking['scheduled_at'] <= $now) {
                throw new DomainException('Vous ne pouvez plus annuler après le départ à votre arrêt.');
            }

            $this->refund($now, 'id = ?', $bookingId);
        });
    }

    public function cancelTrip(int $tripId, int $driverId): void
    {
        $this->withTripLock($tripId, function (array $trip, string $now) use ($tripId, $driverId): void {
            if ((int) $trip['driver_id'] !== $driverId) {
                throw new DomainException('Ce trajet ne vous appartient pas.');
            }
            if ($trip['status'] === 'cancelled') {
                return;
            }
            if ($this->db->fetchOne('SELECT MIN(scheduled_at) FROM trip_stop WHERE trip_id = ?', [$tripId]) <= $now) {
                throw new DomainException('Vous ne pouvez plus annuler un trajet déjà parti.');
            }

            $this->refund($now, 'trip_id = ?', $tripId);
            $this->db->update('trip', ['status' => 'cancelled'], ['id' => $tripId]);
        });
    }

    public function withTripLock(int $tripId, callable $action): mixed
    {
        if ($this->db->isTransactionActive()) {
            throw new LogicException('Le verrou doit précéder toute lecture dans la transaction.');
        }

        return $this->db->transactional(function () use ($tripId, $action): mixed {
            $trip = $this->db->fetchAssociative('SELECT * FROM trip WHERE id = ? FOR UPDATE', [$tripId]);
            if (!$trip) {
                throw new DomainException('Trajet introuvable.');
            }

            return $action($trip, self::utcNow());
        });
    }

    public static function utcNow(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    private function refund(string $now, string $criterion, int $id): void
    {
        $this->db->executeStatement(
            "UPDATE booking SET status = 'cancelled', refunded_at = ? WHERE status = 'confirmed' AND ".$criterion,
            [$now, $id],
        );
    }
}
