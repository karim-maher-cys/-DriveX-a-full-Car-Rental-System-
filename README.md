 I just finished my Database Final Project: DriveX, a full Car Rental System!
What started as a set of tables and queries turned into a working web application where you can browse cars, book them, manage customers, and track revenue.
What's under the hood:
🔹 A relational MySQL database with 6 linked tables (Office, Employee, Customer, Car, Reservation, Payment)
🔹 Double-booking prevention using MySQL transactions with row locking (SELECT ... FOR UPDATE)
🔹 Live price calculation based on rental days
🔹 Advanced SQL: JOINs, aggregations, and subqueries to check car availability on any given date
🔹 A Reports dashboard with a revenue chart computed live from payment data
🔹 Security basics: prepared statements, CSRF tokens, and output escaping
On the front end: dark/light mode, live filtering and sorting, and an interactive 3D car viewer to inspect each vehicle.
Built with: PHP, MySQL, JavaScript, HTML/CSS
The biggest lesson? Good database design is what makes everything else on top of it simple and reliable. Handling concurrent bookings correctly taught me more than any lecture did.
