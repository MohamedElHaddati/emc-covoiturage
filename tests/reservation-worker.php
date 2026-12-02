<?php

declare(strict_types=1);

require __DIR__.'/mysql.php';

$connection = mysqlTestConnection();
$service = new \App\Service\BookingService($connection);
echo "prêt\n";
if (trim((string) fgets(STDIN)) !== 'go') {
    exit(1);
}

echo "tentative\n";
try {
    $service->reserve(...array_map('intval', array_slice($argv, 1)));
    echo "confirmé\n";
} catch (DomainException $exception) {
    if ($exception->getMessage() !== 'Il ne reste pas assez de places sur ce parcours.') {
        throw $exception;
    }
    echo "complet\n";
}
