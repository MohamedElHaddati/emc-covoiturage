<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\TripService;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:demo', description: 'Installe les données de démonstration sans effacer les données existantes.')]
final class DemoCommand extends Command
{
    public function __construct(private Connection $db, private TripService $trips)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Le verrou nommé couvre aussi la première installation, quand aucune ligne n'existe.
        if ((int) $this->db->fetchOne("SELECT GET_LOCK(CONCAT(DATABASE(), ':emc-demo'), 10)") !== 1) {
            $output->writeln('<error>Installation de démonstration déjà en cours.</error>');

            return self::FAILURE;
        }

        try {
            $this->db->transactional(function (): void {
                if ($this->db->fetchOne('SELECT id FROM app_user WHERE email = ?', ['amina@example.test'])) {
                    $this->seedExtraTrips();

                    return;
                }

                $members = [];
                foreach (['amina' => 'Amina', 'youssef' => 'Youssef', 'salma' => 'Salma'] as $key => $name) {
                    $this->db->insert('app_user', ['email' => "$key@example.test", 'display_name' => $name, 'password_hash' => password_hash('Demo-EMC-2026', PASSWORD_DEFAULT)]);
                    $members[$key] = (int) $this->db->lastInsertId();
                }
                $vehicles = [];
                foreach (['amina' => 'Dacia Sandero', 'youssef' => 'Renault Clio', 'salma' => 'Peugeot 208'] as $owner => $description) {
                    $this->db->insert('vehicle', ['owner_id' => $members[$owner], 'description' => $description, 'passenger_seats' => 3]);
                    $vehicles[$owner] = (int) $this->db->lastInsertId();
                }
                $cities = [];
                foreach (['Agadir', 'Marrakech', 'Casablanca', 'Essaouira', 'Taroudant'] as $city) {
                    $this->db->executeStatement('INSERT INTO city (name) VALUES (?) ON DUPLICATE KEY UPDATE name = name', [$city]);
                    $cities[$city] = (int) $this->db->fetchOne('SELECT id FROM city WHERE name = ?', [$city]);
                }

                $tomorrow = new DateTimeImmutable('tomorrow 08:00', new DateTimeZone('Africa/Casablanca'));
                $this->trips->publish($members['amina'], $vehicles['amina'], 1, [
                    ['city' => $cities['Agadir'], 'time' => $tomorrow->format('Y-m-d\TH:i'), 'fare' => 6500],
                    ['city' => $cities['Marrakech'], 'time' => $tomorrow->modify('+3 hours')->format('Y-m-d\TH:i'), 'fare' => 5500],
                    ['city' => $cities['Casablanca'], 'time' => $tomorrow->modify('+6 hours')->format('Y-m-d\TH:i'), 'fare' => 0],
                ]);
                $this->trips->publish($members['youssef'], $vehicles['youssef'], 2, [
                    ['city' => $cities['Agadir'], 'time' => $tomorrow->modify('+1 hour')->format('Y-m-d\TH:i'), 'fare' => 5000],
                    ['city' => $cities['Essaouira'], 'time' => $tomorrow->modify('+4 hours')->format('Y-m-d\TH:i'), 'fare' => 0],
                ]);

                $this->db->insert('trip', ['driver_id' => $members['amina'], 'vehicle_id' => $vehicles['amina'], 'offered_seats' => 2, 'status' => 'published']);
                $completed = (int) $this->db->lastInsertId();
                $past = new DateTimeImmutable('yesterday 08:00', new DateTimeZone('UTC'));
                $stops = [];
                foreach (['Agadir', 'Taroudant'] as $position => $city) {
                    $this->db->insert('trip_stop', [
                        'trip_id' => $completed,
                        'city_id' => $cities[$city],
                        'position' => $position,
                        'scheduled_at' => $past->modify("+$position hours")->format('Y-m-d H:i:s'),
                        'fare_to_next' => $position === 0 ? 2500 : 0,
                    ]);
                    $stops[] = (int) $this->db->lastInsertId();
                }
                $this->db->insert('booking', [
                    'trip_id' => $completed,
                    'passenger_id' => $members['salma'],
                    'board_id' => $stops[0],
                    'exit_id' => $stops[1],
                    'quantity' => 1,
                    'total_fare' => 2500,
                    'status' => 'confirmed',
                    'created_at' => $past->modify('-1 day')->format('Y-m-d H:i:s'),
                ]);

                $this->seedExtraTrips();
            });
        } finally {
            $this->db->fetchOne("SELECT RELEASE_LOCK(CONCAT(DATABASE(), ':emc-demo'))");
        }

        $output->writeln('Données de démonstration disponibles.');

        return self::SUCCESS;
    }

    private function seedExtraTrips(): void
    {
        $tomorrow = new DateTimeImmutable('tomorrow 08:00', new DateTimeZone('Africa/Casablanca'));
        $seedKey = 'regional-routes-v1-'.$tomorrow->format('Y-m-d');
        if ($this->db->fetchOne('SELECT seed_key FROM demo_seed WHERE seed_key = ?', [$seedKey])) {
            return;
        }

        $vehicles = $this->db->fetchAllAssociative(
            'SELECT v.id, v.owner_id, u.email FROM vehicle v JOIN app_user u ON u.id = v.owner_id
             WHERE v.passenger_seats >= 3 AND ((u.email = ? AND v.description = ?)
                 OR (u.email = ? AND v.description = ?) OR (u.email = ? AND v.description = ?))
             ORDER BY v.id DESC',
            ['amina@example.test', 'Dacia Sandero', 'youssef@example.test', 'Renault Clio', 'salma@example.test', 'Peugeot 208'],
        );
        $vehicles = array_column($vehicles, null, 'email');
        if (count($vehicles) !== 3) {
            return;
        }

        $cities = [];
        foreach (['Agadir', 'Marrakech', 'Casablanca', 'Essaouira', 'Taroudant', 'Safi', 'El Jadida', 'Rabat'] as $city) {
            $this->db->executeStatement('INSERT INTO city (name) VALUES (?) ON DUPLICATE KEY UPDATE name = name', [$city]);
            $cities[$city] = (int) $this->db->fetchOne('SELECT id FROM city WHERE name = ?', [$city]);
        }

        $examples = [
            ['amina', 1, [['Agadir', '+7 hours', 6500], ['Marrakech', '+10 hours', 5500], ['Casablanca', '+13 hours', 0]]],
            ['youssef', 3, [['Agadir', '+1 hour', 7000], ['Marrakech', '+4 hours', 6000], ['Casablanca', '+7 hours', 4500], ['Rabat', '+9 hours', 0]]],
            ['salma', 2, [['Essaouira', '+2 hours', 4500], ['Safi', '+4 hours', 5000], ['El Jadida', '+6 hours', 3500], ['Casablanca', '+8 hours', 0]]],
            ['amina', 2, [['Taroudant', '+1 day +1 hour', 2500], ['Agadir', '+1 day +3 hours', 5000], ['Essaouira', '+1 day +6 hours', 0]]],
            ['salma', 2, [['Casablanca', '+1 day +2 hours', 5500], ['Marrakech', '+1 day +5 hours', 6500], ['Agadir', '+1 day +8 hours', 0]]],
        ];
        foreach ($examples as [$driver, $seats, $route]) {
            $vehicle = $vehicles[$driver.'@example.test'];
            $stops = [];
            foreach ($route as [$city, $offset, $fare]) {
                $stops[] = [
                    'city' => $cities[$city],
                    'time' => $tomorrow->modify($offset)->format('Y-m-d\TH:i'),
                    'fare' => $fare,
                ];
            }
            $this->trips->publish((int) $vehicle['owner_id'], (int) $vehicle['id'], $seats, $stops);
        }

        $this->db->insert('demo_seed', ['seed_key' => $seedKey]);
    }
}
