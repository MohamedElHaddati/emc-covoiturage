<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use DomainException;

final class TripService
{
    public function __construct(private Connection $db)
    {
    }

    /** @param list<array{city: int, time: string, fare: int}> $stops */
    public function publish(int $driver, int $vehicleId, int $seats, array $stops): int
    {
        if (count($stops) < 2 || count($stops) > 12) {
            throw new DomainException('Indiquez entre 2 et 12 arrêts.');
        }

        return $this->db->transactional(function () use ($driver, $vehicleId, $seats, $stops): int {
            $vehicle = $this->db->fetchAssociative('SELECT * FROM vehicle WHERE id = ? AND owner_id = ? FOR UPDATE', [$vehicleId, $driver]);
            if (!$vehicle || $seats < 1 || $seats > (int) $vehicle['passenger_seats']) {
                throw new DomainException('Choisissez votre véhicule et respectez sa capacité.');
            }

            $this->db->insert('trip', ['driver_id' => $driver, 'vehicle_id' => $vehicleId, 'offered_seats' => $seats, 'status' => 'published']);
            $tripId = (int) $this->db->lastInsertId();
            $previous = BookingService::utcNow();
            foreach ($stops as $position => $stop) {
                $scheduled = self::localTimeToUtc($stop['time']);
                if ($scheduled <= $previous || $stop['fare'] < 0 || $stop['fare'] > 1000000 ||
                    !$this->db->fetchOne('SELECT id FROM city WHERE id = ?', [$stop['city']])) {
                    throw new DomainException('Sélectionnez des villes et des horaires futurs croissants, avec des tarifs valides.');
                }

                $this->db->insert('trip_stop', [
                    'trip_id' => $tripId,
                    'city_id' => $stop['city'],
                    'position' => $position,
                    'scheduled_at' => $scheduled,
                    'fare_to_next' => $position === count($stops) - 1 ? 0 : $stop['fare'],
                ]);
                $previous = $scheduled;
            }

            return $tripId;
        });
    }

    public static function localTimeToUtc(string $value): string
    {
        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('Africa/Casablanca'));
        if (!$time || $time->format('Y-m-d\TH:i') !== $value) {
            throw new DomainException('Date ou heure invalide.');
        }

        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
