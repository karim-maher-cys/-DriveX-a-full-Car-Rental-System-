-- Run this file first in MySQL.
CREATE DATABASE car_rental_system;
USE car_rental_system;

CREATE TABLE Office (
    office_id INT PRIMARY KEY,
    office_name VARCHAR(100),
    country VARCHAR(50),
    city VARCHAR(50),
    address VARCHAR(150),
    phone VARCHAR(20)
);

CREATE TABLE Employee (
    employee_id INT PRIMARY KEY,
    full_name VARCHAR(100),
    email VARCHAR(100),
    password_hash VARCHAR(255),
    role VARCHAR(20),
    office_id INT,
    FOREIGN KEY (office_id) REFERENCES Office(office_id)
);

CREATE TABLE Customer (
    customer_id INT PRIMARY KEY,
    first_name VARCHAR(50),
    last_name VARCHAR(50),
    email VARCHAR(100),
    password_hash VARCHAR(255),
    phone VARCHAR(20),
    national_id VARCHAR(30),
    driver_license_no VARCHAR(30),
    address VARCHAR(150),
    country VARCHAR(50),
    created_at DATE
);

CREATE TABLE Car (
    plate_id VARCHAR(20) PRIMARY KEY,
    brand VARCHAR(50),
    model VARCHAR(50),
    year INT,
    color VARCHAR(30),
    car_type VARCHAR(30),
    transmission VARCHAR(20),
    fuel_type VARCHAR(20),
    seats INT,
    price_per_day DECIMAL(10,2),
    status VARCHAR(30),
    office_id INT,
    FOREIGN KEY (office_id) REFERENCES Office(office_id)
);

CREATE TABLE Reservation (
    reservation_id INT PRIMARY KEY,
    customer_id INT,
    plate_id VARCHAR(20),
    pickup_office_id INT,
    return_office_id INT,
    reservation_date DATE,
    start_date DATE,
    end_date DATE,
    pickup_datetime DATETIME,
    return_datetime DATETIME,
    status VARCHAR(20),
    total_cost DECIMAL(10,2),
    FOREIGN KEY (customer_id) REFERENCES Customer(customer_id),
    FOREIGN KEY (plate_id) REFERENCES Car(plate_id),
    FOREIGN KEY (pickup_office_id) REFERENCES Office(office_id),
    FOREIGN KEY (return_office_id) REFERENCES Office(office_id)
);

CREATE TABLE Payment (
    payment_id INT PRIMARY KEY,
    reservation_id INT,
    amount DECIMAL(10,2),
    payment_date DATE,
    payment_method VARCHAR(30),
    payment_status VARCHAR(20),
    FOREIGN KEY (reservation_id) REFERENCES Reservation(reservation_id)
);
