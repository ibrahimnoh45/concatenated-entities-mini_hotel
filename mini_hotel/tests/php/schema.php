<?php
/**
 * Schema used by the test database, inferred from the queries in the app.
 * If your real tables differ (extra NOT NULL columns, ENUM types, etc.) adjust
 * this file so the tests exercise the same structure.
 */
return [
    "CREATE TABLE IF NOT EXISTS users (
        user_id    INT AUTO_INCREMENT PRIMARY KEY,
        full_name  VARCHAR(100) NOT NULL,
        username   VARCHAR(50)  NOT NULL UNIQUE,
        password   VARCHAR(255) NOT NULL,
        role       VARCHAR(20)  NOT NULL DEFAULT 'user',
        phone      VARCHAR(30)  NULL
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS room_types (
        type_id      INT AUTO_INCREMENT PRIMARY KEY,
        type_name    VARCHAR(50)   NOT NULL,
        base_rate    DECIMAL(10,2) NOT NULL,
        max_capacity INT           NOT NULL
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS rooms (
        room_id     INT AUTO_INCREMENT PRIMARY KEY,
        type_id     INT         NOT NULL,
        room_number VARCHAR(10) NOT NULL,
        floor       INT         NOT NULL,
        status      VARCHAR(20) NOT NULL DEFAULT 'available'
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS bookings (
        booking_id  INT AUTO_INCREMENT PRIMARY KEY,
        user_id     INT           NOT NULL,
        room_id     INT           NOT NULL,
        check_in_d  DATE          NOT NULL,
        check_out_d DATE          NOT NULL,
        total_price DECIMAL(10,2) NOT NULL DEFAULT 0,
        status      VARCHAR(20)   NOT NULL DEFAULT 'reserved'
    ) ENGINE=InnoDB",
];
