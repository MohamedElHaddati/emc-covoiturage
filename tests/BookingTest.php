<?php

declare(strict_types=1);

use App\Service\BookingService;
use App\Service\ReviewService;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/mysql.php';

final class BookingTest extends TestCase
{
    private Connection $db;
    private BookingService $service;

    public static function setUpBeforeClass(): void
    {
        $db = mysqlTestConnection();
        foreach (['review', 'booking', 'trip_stop', 'trip', 'city', 'vehicle', 'app_user'] as $table) {
            $db->executeStatement('DROP TABLE IF EXISTS '.$table);
        }
        foreach (explode(';', file_get_contents(dirname(__DIR__).'/migrations/schema.sql')) as $statement) {
            if (trim($statement) !== '') {
                $db->executeStatement($statement);
            }
        }
    }

    protected function setUp(): void
    {
        $this->db = mysqlTestConnection();
        $this->service = new BookingService($this->db);
        foreach (['review', 'booking', 'trip_stop', 'trip', 'city', 'vehicle', 'app_user'] as $table) {
            $this->db->executeStatement('DELETE FROM '.$table);
        }
        foreach (range(1, 4) as $id) {
            $this->db->insert('app_user', ['id' => $id, 'email' => "test$id@example.test", 'password_hash' => 'unused', 'display_name' => "Test $id"]);
        }
        $this->db->insert('vehicle', ['id' => 1, 'owner_id' => 1, 'description' => 'Test', 'passenger_seats' => 2]);
        foreach (['Agadir', 'Marrakech', 'Casablanca'] as $position => $city) {
            $this->db->insert('city', ['id' => $position + 1, 'name' => $city]);
        }
        $this->trip(1, 1, '+1 day');
    }

    public function testAdjacentBookingsReuseTheSeat(): void
    {
        $this->service->reserve(1, 2, 10, 11, 1);
        $this->rejected(fn () => $this->service->reserve(1, 3, 10, 12, 1));
        $this->service->reserve(1, 3, 11, 12, 1);
        $this->rejected(fn () => $this->service->reserve(1, 4, 10, 12, 1));
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM booking'));
    }

    public function testCapacityIsTheMinimumOverLegsAndPriceIsFrozen(): void
    {
        $this->trip(2, 2, '+1 day');
        $this->service->reserve(2, 2, 20, 21, 1);
        $this->service->reserve(2, 3, 21, 22, 1);
        $this->rejected(fn () => $this->service->reserve(2, 4, 20, 22, 2));
        $booking = $this->service->reserve(2, 4, 20, 22, 1);
        self::assertSame(2100, (int) $this->db->fetchOne('SELECT total_fare FROM booking WHERE id = ?', [$booking]));
    }

    public function testInvalidRequests(): void
    {
        $this->trip(2, 2, '-1 day');
        $this->rejected(fn () => $this->service->reserve(1, 2, 11, 10, 1));
        $this->rejected(fn () => $this->service->reserve(1, 2, 10, 22, 1));
        $this->rejected(fn () => $this->service->reserve(1, 2, 10, 12, 0));
        $this->rejected(fn () => $this->service->reserve(2, 2, 20, 22, 1));
        $this->rejected(fn () => $this->service->reserve(1, 1, 10, 12, 1));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM booking'));
    }

    public function testCancellationsAreAuthorizedAndIdempotent(): void
    {
        $booking = $this->service->reserve(1, 2, 10, 11, 1);
        $this->rejected(fn () => $this->service->cancelBooking(1, $booking, 3));
        $this->rejected(fn () => $this->service->cancelTrip(1, 2));
        $this->service->cancelBooking(1, $booking, 2);
        $refund = $this->db->fetchOne('SELECT refunded_at FROM booking WHERE id = ?', [$booking]);
        self::assertNotNull($refund);
        $this->db->update('booking', ['refunded_at' => '2000-01-01 00:00:00'], ['id' => $booking]);
        $this->service->cancelBooking(1, $booking, 2);
        $replacement = $this->service->reserve(1, 3, 10, 12, 1);
        $this->service->cancelTrip(1, 1);
        self::assertNotNull($this->db->fetchOne('SELECT refunded_at FROM booking WHERE id = ?', [$replacement]));
        $this->db->update('booking', ['refunded_at' => '2000-01-02 00:00:00'], ['id' => $replacement]);
        $this->service->cancelTrip(1, 1);
        self::assertSame('2000-01-01 00:00:00', $this->db->fetchOne('SELECT refunded_at FROM booking WHERE id = ?', [$booking]));
        self::assertSame('2000-01-02 00:00:00', $this->db->fetchOne('SELECT refunded_at FROM booking WHERE id = ?', [$replacement]));
        self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM booking WHERE status = 'confirmed'"));
        $this->rejected(fn () => $this->service->reserve(1, 3, 10, 12, 1));
    }

    public function testReviewEligibility(): void
    {
        $reviews = new ReviewService($this->db, $this->service);
        $booking = $this->service->reserve(1, 2, 10, 11, 1);
        $cancelled = $this->service->reserve(1, 3, 11, 12, 1);
        $this->rejected(fn () => $reviews->publish(1, $booking, 2, 5, ''));
        $this->service->cancelBooking(1, $cancelled, 3);
        $this->db->executeStatement('UPDATE trip_stop SET scheduled_at = DATE_SUB(scheduled_at, INTERVAL 2 DAY) WHERE trip_id = 1');
        $this->rejected(fn () => $reviews->publish(1, $cancelled, 3, 5, ''));
        $this->rejected(fn () => $reviews->publish(1, $booking, 3, 5, ''));
        $reviews->publish(1, $booking, 2, 5, 'Merci !');
        $reviews->publish(1, $booking, 1, 4, '');
        $this->rejected(fn () => $reviews->publish(1, $booking, 2, 3, ''));
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM review'));
    }

    public function testTwoIndependentProcessesContestTheLastSeat(): void
    {
        $workers = [];
        $this->db->beginTransaction();
        try {
            $this->db->fetchOne('SELECT id FROM trip WHERE id = 1 FOR UPDATE');
            foreach ([2, 3] as $passenger) {
                $command = [PHP_BINARY, __DIR__.'/reservation-worker.php', '1', (string) $passenger, '10', '12', '1'];
                $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
                self::assertIsResource($process);
                $workers[] = [$process, $pipes];
                stream_set_timeout($pipes[1], 10);
                self::assertSame("prêt\n", fgets($pipes[1]));
            }
            foreach ($workers as [, $pipes]) {
                fwrite($pipes[0], "go\n");
                self::assertSame("tentative\n", fgets($pipes[1]));
            }
            // Les connexions du même utilisateur sont visibles sans privilège PROCESS.
            $deadline = microtime(true) + 5;
            do {
                $lockRequests = array_filter(
                    $this->db->fetchAllAssociative('SHOW PROCESSLIST'),
                    static fn (array $row): bool => $row['db'] === 'covoiturage_test' && preg_match('/SELECT \* FROM trip WHERE id = (?:1|\?) FOR UPDATE/', (string) $row['Info']) === 1,
                );
                if (count($lockRequests) === 2) {
                    break;
                }
                usleep(20000);
            } while (microtime(true) < $deadline);
            self::assertCount(2, $lockRequests);
            $this->db->commit();

            $results = [];
            foreach ($workers as [, $pipes]) {
                $results[] = trim((string) fgets($pipes[1]));
            }
            sort($results);
            self::assertSame(['complet', 'confirmé'], $results);
            self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM booking WHERE status = 'confirmed'"));
            self::assertSame(1, (int) $this->db->fetchOne("SELECT SUM(quantity) FROM booking WHERE status = 'confirmed'"));
        } finally {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            foreach ($workers as [$process, $pipes]) {
                fclose($pipes[0]);
                fclose($pipes[1]);
                proc_terminate($process);
                proc_close($process);
            }
        }
    }

    private function trip(int $id, int $capacity, string $day): void
    {
        $this->db->insert('trip', ['id' => $id, 'driver_id' => 1, 'vehicle_id' => 1, 'offered_seats' => $capacity, 'status' => 'published']);
        $start = new DateTimeImmutable($day, new DateTimeZone('UTC'));
        foreach ([1000, 1100, 0] as $position => $fare) {
            $this->db->insert('trip_stop', [
                'id' => $id * 10 + $position,
                'trip_id' => $id,
                'city_id' => $position + 1,
                'position' => $position,
                'scheduled_at' => $start->modify("+$position hours")->format('Y-m-d H:i:s'),
                'fare_to_next' => $fare,
            ]);
        }
    }

    private function rejected(callable $action): void
    {
        try {
            $action();
        } catch (DomainException $exception) {
            self::assertNotSame('', $exception->getMessage());

            return;
        }
        self::fail('Cette action aurait dû être refusée.');
    }
}
