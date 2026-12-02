CREATE TABLE app_user (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(180) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    display_name VARCHAR(120) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE vehicle (
    id INT AUTO_INCREMENT PRIMARY KEY,
    owner_id INT NOT NULL,
    description VARCHAR(150) NOT NULL,
    passenger_seats INT NOT NULL,
    UNIQUE (id, owner_id),
    FOREIGN KEY (owner_id) REFERENCES app_user (id),
    CHECK (passenger_seats BETWEEN 1 AND 20)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE city (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    latitude DOUBLE PRECISION DEFAULT NULL,
    longitude DOUBLE PRECISION DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE trip (
    id INT AUTO_INCREMENT PRIMARY KEY,
    driver_id INT NOT NULL,
    vehicle_id INT NOT NULL,
    offered_seats INT NOT NULL,
    status VARCHAR(16) NOT NULL,
    INDEX trip_driver (driver_id),
    FOREIGN KEY (driver_id) REFERENCES app_user (id),
    FOREIGN KEY (vehicle_id, driver_id) REFERENCES vehicle (id, owner_id),
    CHECK (offered_seats BETWEEN 1 AND 20),
    CHECK (status IN ('published', 'cancelled'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE trip_stop (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL,
    city_id INT NOT NULL,
    position INT NOT NULL,
    scheduled_at DATETIME NOT NULL,
    fare_to_next INT NOT NULL,
    UNIQUE (trip_id, position),
    UNIQUE (trip_id, id),
    INDEX stop_search (city_id, scheduled_at),
    FOREIGN KEY (trip_id) REFERENCES trip (id),
    FOREIGN KEY (city_id) REFERENCES city (id),
    CHECK (position >= 0),
    CHECK (fare_to_next BETWEEN 0 AND 1000000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE booking (
    id INT AUTO_INCREMENT PRIMARY KEY,
    passenger_id INT NOT NULL,
    trip_id INT NOT NULL,
    board_id INT NOT NULL,
    exit_id INT NOT NULL,
    quantity INT NOT NULL,
    total_fare INT NOT NULL,
    status VARCHAR(16) NOT NULL,
    created_at DATETIME NOT NULL,
    refunded_at DATETIME DEFAULT NULL,
    INDEX booking_capacity (trip_id, status),
    FOREIGN KEY (trip_id, board_id) REFERENCES trip_stop (trip_id, id),
    FOREIGN KEY (trip_id, exit_id) REFERENCES trip_stop (trip_id, id),
    FOREIGN KEY (passenger_id) REFERENCES app_user (id),
    CHECK (quantity BETWEEN 1 AND 20),
    CHECK (total_fare >= 0),
    CHECK ((status = 'confirmed' AND refunded_at IS NULL) OR (status = 'cancelled' AND refunded_at IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE review (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    author_id INT NOT NULL,
    recipient_id INT NOT NULL,
    score INT NOT NULL,
    comment VARCHAR(500) DEFAULT NULL,
    UNIQUE (booking_id, author_id),
    FOREIGN KEY (booking_id) REFERENCES booking (id),
    FOREIGN KEY (author_id) REFERENCES app_user (id),
    FOREIGN KEY (recipient_id) REFERENCES app_user (id),
    CHECK (score BETWEEN 1 AND 5),
    CHECK (author_id <> recipient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
