<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

final class TripReadModel
{
    public function __construct(private Connection $db, private BookingService $bookings)
    {
    }

    public function search(int $from, int $to, string $start, string $end): array
    {
        $matches = $this->db->fetchAllAssociative(
            "SELECT t.*, m.display_name, boarding.id AS board_id, exiting.id AS exit_id,
                    boarding.position AS board_position, exiting.position AS exit_position,
                    origin.name AS board_name, destination.name AS exit_name,
                    boarding.scheduled_at AS departure, exiting.scheduled_at AS arrival
             FROM trip t JOIN app_user m ON m.id = t.driver_id
             JOIN trip_stop boarding ON boarding.trip_id = t.id AND boarding.city_id = ?
             JOIN trip_stop exiting ON exiting.trip_id = t.id AND exiting.city_id = ? AND exiting.position > boarding.position
             JOIN city origin ON origin.id = boarding.city_id
             JOIN city destination ON destination.id = exiting.city_id
             WHERE t.status = 'published' AND boarding.scheduled_at >= ? AND boarding.scheduled_at < ?
               AND boarding.scheduled_at > ?
             ORDER BY boarding.scheduled_at LIMIT 100",
            [$from, $to, $start, $end, BookingService::utcNow()],
        );

        $itineraries = [];
        foreach ($matches as &$trip) {
            $tripId = (int) $trip['id'];
            $trip['stops'] = $itineraries[$tripId] ??= $this->stops($tripId);
            $trip += $this->bookings->portion($trip, (int) $trip['board_id'], (int) $trip['exit_id']);
        }

        return $matches;
    }

    public function nextDemoSegment(): array|false
    {
        return $this->db->fetchAssociative(
            "SELECT boarding.city_id AS departure_city, exiting.city_id AS arrival_city, boarding.scheduled_at
             FROM trip t
             JOIN app_user driver ON driver.id = t.driver_id
             JOIN trip_stop first_stop ON first_stop.trip_id = t.id AND first_stop.position = 0
             JOIN city origin ON origin.id = first_stop.city_id
             JOIN trip_stop boarding ON boarding.trip_id = t.id AND boarding.position = 1
             JOIN city departure ON departure.id = boarding.city_id
             JOIN trip_stop exiting ON exiting.trip_id = t.id AND exiting.position = 2
             JOIN city destination ON destination.id = exiting.city_id
             WHERE driver.email = ? AND t.status = 'published' AND boarding.scheduled_at > ?
               AND origin.name = 'Agadir' AND departure.name = 'Marrakech' AND destination.name = 'Casablanca'
             ORDER BY boarding.scheduled_at, t.id LIMIT 1",
            ['amina@example.test', BookingService::utcNow()],
        );
    }

    public function trip(int $id): array|false
    {
        return $this->db->fetchAssociative(
            'SELECT t.*, m.display_name, v.description FROM trip t JOIN app_user m ON m.id = t.driver_id JOIN vehicle v ON v.id = t.vehicle_id WHERE t.id = ?',
            [$id],
        );
    }

    public function stops(int $trip): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT s.*, c.name FROM trip_stop s JOIN city c ON c.id = s.city_id WHERE trip_id = ? ORDER BY position',
            [$trip],
        );
    }

    public function driverTrips(int $driver): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT t.*, first_city.name AS origin, last_city.name AS destination, first_stop.scheduled_at AS departure, last_stop.scheduled_at AS arrival
             FROM trip t
             JOIN trip_stop first_stop ON first_stop.trip_id = t.id AND first_stop.position = 0
             JOIN trip_stop last_stop ON last_stop.trip_id = t.id AND last_stop.position =
                 (SELECT MAX(s.position) FROM trip_stop s WHERE s.trip_id = t.id)
             JOIN city first_city ON first_city.id = first_stop.city_id
             JOIN city last_city ON last_city.id = last_stop.city_id
             WHERE t.driver_id = ? ORDER BY first_stop.scheduled_at DESC',
            [$driver],
        );
    }

    public function passengerBookings(int $passenger): array
    {
        return $this->bookingRows('b.passenger_id', $passenger);
    }

    public function driverBookings(int $driver): array
    {
        return $this->bookingRows('t.driver_id', $driver);
    }

    private function bookingRows(string $column, int $id): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT b.*, t.driver_id, t.status AS trip_status, driver.display_name AS driver_name, passenger.display_name AS passenger_name,
                    a.name AS origin, z.name AS destination, boarding.scheduled_at AS departure,
                    (SELECT MAX(s.scheduled_at) FROM trip_stop s WHERE s.trip_id = t.id) AS arrival
             FROM booking b JOIN trip t ON t.id = b.trip_id
             JOIN app_user driver ON driver.id = t.driver_id JOIN app_user passenger ON passenger.id = b.passenger_id
             JOIN trip_stop boarding ON boarding.id = b.board_id JOIN city a ON a.id = boarding.city_id
             JOIN trip_stop exiting ON exiting.id = b.exit_id JOIN city z ON z.id = exiting.city_id
             WHERE '.$column.' = ? ORDER BY boarding.scheduled_at DESC, b.id DESC',
            [$id],
        );
    }
}
