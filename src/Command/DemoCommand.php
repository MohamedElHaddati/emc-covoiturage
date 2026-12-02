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
            });
        } finally {
            $this->db->fetchOne("SELECT RELEASE_LOCK(CONCAT(DATABASE(), ':emc-demo'))");
        }

        $output->writeln('Données de démonstration disponibles.');

        return self::SUCCESS;
    }
}
