-- Run after creating tables and adding sample data.
USE car_rental_system;

-- Search cars by type and maximum daily price.
SELECT * FROM Car
WHERE status = 'active' AND car_type = 'Sedan' AND price_per_day <= 1200;

-- Reservations with customer and car details.
SELECT Reservation.reservation_id, Customer.first_name, Customer.last_name,
       Car.brand, Car.model, Car.plate_id,
       Reservation.start_date, Reservation.end_date,
       Reservation.status, Reservation.total_cost
FROM Reservation
JOIN Customer ON Reservation.customer_id = Customer.customer_id
JOIN Car ON Reservation.plate_id = Car.plate_id;

-- Reservations overlapping a selected date range; edit the dates as needed.
SELECT * FROM Reservation
WHERE start_date <= '2026-12-31' AND end_date >= '2026-12-01';

-- Car status on a selected day; change the date as needed.
SELECT Car.plate_id, Car.brand, Car.model,
       CASE
         WHEN Car.status = 'out of service' THEN 'out of service'
         WHEN EXISTS (
           SELECT * FROM Reservation
           WHERE Reservation.plate_id = Car.plate_id
             AND Reservation.status IN ('reserved', 'picked up')
             AND '2026-12-15' BETWEEN Reservation.start_date AND Reservation.end_date
         ) THEN 'reserved'
         ELSE 'active'
       END AS status_on_day
FROM Car;

-- Reservations for customer number 1; change the customer_id as needed.
SELECT * FROM Reservation WHERE customer_id = 1;

-- Total paid per day during a selected period.
SELECT payment_date, SUM(amount) AS daily_total
FROM Payment
WHERE payment_status = 'paid'
  AND payment_date BETWEEN '2026-12-01' AND '2026-12-31'
GROUP BY payment_date;

-- Example: update a car's status.
-- UPDATE Car SET status = 'out of service' WHERE plate_id = 'ALX-1001';

-- Example: add a reservation (total cost = daily price x rental days).
-- INSERT INTO Reservation VALUES
-- (4, 1, 'ALX-1002', 1, 1, CURDATE(), '2026-12-25', '2026-12-26', NULL, NULL, 'reserved', 2100);
