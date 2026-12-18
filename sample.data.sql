-- Run after 01_create_database_and_tables.sql.
USE car_rental_system;

INSERT INTO Office VALUES
(1, 'Alexandria Main', 'Egypt', 'Alexandria', 'Smouha', '034001001'),
(2, 'Cairo Airport', 'Egypt', 'Cairo', 'Cairo Airport', '022001002'),
(3, 'Giza Branch', 'Egypt', 'Giza', 'Dokki', '023001003');

INSERT INTO Employee VALUES
(1, 'Admin User', 'admin@example.com', 'demo', 'admin', 1),
(2, 'Alex Staff', 'alex@example.com', 'demo', 'staff', 1),
(3, 'Cairo Staff', 'cairo@example.com', 'demo', 'staff', 2);

INSERT INTO Customer VALUES
(1, 'Mariam', 'Hassan', 'mariam@example.com', 'demo', '01000000001', 'N1001', 'L1001', 'Alexandria', 'Egypt', '2026-12-01'),
(2, 'Omar', 'Ali', 'omar@example.com', 'demo', '01000000002', 'N1002', 'L1002', 'Cairo', 'Egypt', '2026-12-02'),
(3, 'Lina', 'Samir', 'lina@example.com', 'demo', '01000000003', 'N1003', 'L1003', 'Giza', 'Egypt', '2026-12-03');

INSERT INTO Car VALUES
('ALX-1001', 'Toyota', 'Corolla', 2023, 'White', 'Sedan', 'Automatic', 'Gasoline', 5, 1200, 'active', 1),
('ALX-1002', 'Hyundai', 'Elantra', 2022, 'Silver', 'Sedan', 'Automatic', 'Gasoline', 5, 1050, 'active', 1),
('CAI-2001', 'Nissan', 'Sunny', 2021, 'Blue', 'Sedan', 'Manual', 'Gasoline', 5, 800, 'active', 2),
('GIZ-3001', 'Chevrolet', 'Captiva', 2022, 'Red', 'SUV', 'Automatic', 'Gasoline', 7, 1700, 'active', 3),
('GIZ-3002', 'Tesla', 'Model 3', 2024, 'White', 'Electric', 'Automatic', 'Electric', 5, 2500, 'out of service', 3);

INSERT INTO Reservation VALUES
(1, 1, 'ALX-1001', 1, 2, '2026-12-01', '2026-12-20', '2026-12-22', NULL, NULL, 'reserved', 3600),
(2, 2, 'CAI-2001', 2, 2, '2026-12-02', '2026-12-05', '2026-12-07', '2026-12-05 09:00:00', '2026-12-07 17:00:00', 'returned', 2400),
(3, 3, 'GIZ-3001', 3, 1, '2026-12-03', '2026-12-10', '2026-12-12', '2026-12-10 08:30:00', NULL, 'picked up', 5100);

INSERT INTO Payment VALUES
(1, 1, 1800, '2026-12-01', 'card', 'paid'),
(2, 2, 2400, '2026-12-05', 'cash', 'paid'),
(3, 3, 2500, '2026-12-10', 'online', 'paid');
