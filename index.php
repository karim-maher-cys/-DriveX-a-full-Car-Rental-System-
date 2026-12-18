<?php
session_start();
require "db.php";

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function rows($sql, $params = []) {
    global $conn;
    return $conn->execute_query($sql, $params)->fetch_all(MYSQLI_ASSOC);
}

function save($sql, $params = []) {
    global $conn;
    $conn->execute_query($sql, $params);
}

function car_image($car) {
    $key = strtolower(($car["brand"] ?? "") . " " . ($car["model"] ?? ""));
    if (str_contains($key, "corolla")) return "assets/corolla.jpg";
    if (str_contains($key, "elantra")) return "assets/elantra.jpg";
    if (str_contains($key, "sunny")) return "assets/sunny.jpg";
    if (str_contains($key, "captiva")) return "assets/captiva.jpg";
    if (str_contains($key, "tesla") || str_contains($key, "model 3")) return "assets/tesla.jpg";
    return "assets/hero-car.jpg";
}

function format_money($amount) {
    return number_format((float)$amount, 0) . " EGP";
}

function initials($first, $last = "") {
    $a = mb_substr(trim((string)$first), 0, 1);
    $b = mb_substr(trim((string)$last), 0, 1);
    return strtoupper($a . $b) ?: "C";
}

function status_class($status) {
    return match (strtolower(trim((string)$status))) {
        "active", "returned", "paid" => "status-success",
        "reserved" => "status-info",
        "picked up" => "status-warning",
        "out of service", "cancelled", "failed" => "status-danger",
        default => "status-neutral",
    };
}

if (empty($_SESSION["token"])) {
    $_SESSION["token"] = bin2hex(random_bytes(32));
}

$pages = [
    "home" => "Home",
    "cars" => "Cars",
    "reservations" => "Reservations",
    "customers" => "Customers",
    "reports" => "Reports",
];

$pageIcons = [
    "home" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5L12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9 21v-6h6v6"/></svg>',
    "cars" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 17h14l1-5-3-6H7L4 12l1 5z"/><circle cx="7.5" cy="17.5" r="1.5"/><circle cx="16.5" cy="17.5" r="1.5"/><path d="M4 12h16"/></svg>',
    "reservations" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M9 15l2 2 4-4"/></svg>',
    "customers" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
    "reports" => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/></svg>',
];

$page = $_GET["page"] ?? "home";
if (!isset($pages[$page])) {
    $page = "home";
}

$message = $_SESSION["message"] ?? "";
$messageType = $_SESSION["message_type"] ?? "success";
unset($_SESSION["message"], $_SESSION["message_type"]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $inTransaction = false;
    try {
        if (!hash_equals($_SESSION["token"], $_POST["token"] ?? "")) {
            throw new Exception("Please refresh the page and try again.");
        }

        if (($_POST["action"] ?? "") === "customer") {
            $first = trim($_POST["first_name"] ?? "");
            $last = trim($_POST["last_name"] ?? "");
            $email = trim($_POST["email"] ?? "");
            $phone = trim($_POST["phone"] ?? "");
            $country = trim($_POST["country"] ?? "");

            if (!$first || !$last || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$phone || !$country) {
                throw new Exception("Please enter valid customer details.");
            }

            $id = rows("SELECT COALESCE(MAX(customer_id), 0) + 1 AS id FROM Customer")[0]["id"];
            save(
                "INSERT INTO Customer (customer_id, first_name, last_name, email, phone, country, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, CURDATE())",
                [$id, $first, $last, $email, $phone, $country]
            );
            $_SESSION["message"] = "Customer added successfully!";
            $_SESSION["message_type"] = "success";
            header("Location: index.php?page=customers");
            exit;
        }

        if (($_POST["action"] ?? "") === "reservation") {
            $customer = (int)($_POST["customer_id"] ?? 0);
            $plate = $_POST["plate_id"] ?? "";
            $pickup = (int)($_POST["pickup_office_id"] ?? 0);
            $return = (int)($_POST["return_office_id"] ?? 0);
            $start = $_POST["start_date"] ?? "";
            $end = $_POST["end_date"] ?? "";

            $startDate = DateTime::createFromFormat("!Y-m-d", $start);
            $endDate = DateTime::createFromFormat("!Y-m-d", $end);

            if (
                !$startDate || !$endDate ||
                $startDate->format("Y-m-d") !== $start ||
                $endDate->format("Y-m-d") !== $end ||
                $endDate < $startDate
            ) {
                throw new Exception("Please choose valid start and end dates.");
            }

            $conn->begin_transaction();
            $inTransaction = true;

            $car = rows("SELECT * FROM Car WHERE plate_id = ? FOR UPDATE", [$plate]);
            $validCustomer = rows("SELECT customer_id FROM Customer WHERE customer_id = ?", [$customer]);
            $offices = rows("SELECT office_id FROM Office WHERE office_id IN (?, ?)", [$pickup, $return]);

            if (
                !$car || $car[0]["status"] !== "active" || !$validCustomer ||
                count($offices) !== ($pickup === $return ? 1 : 2)
            ) {
                throw new Exception("Please select a valid car, customer, and offices.");
            }

            $overlap = rows(
                "SELECT reservation_id FROM Reservation
                 WHERE plate_id = ?
                   AND status IN ('reserved', 'picked up')
                   AND start_date <= ?
                   AND end_date >= ?",
                [$plate, $end, $start]
            );
            if ($overlap) {
                throw new Exception("This car is already reserved for the selected dates.");
            }

            $days = $startDate->diff($endDate)->days + 1;
            $cost = $days * $car[0]["price_per_day"];
            $id = rows("SELECT COALESCE(MAX(reservation_id), 0) + 1 AS id FROM Reservation")[0]["id"];

            save(
                "INSERT INTO Reservation (
                    reservation_id, customer_id, plate_id, pickup_office_id,
                    return_office_id, reservation_date, start_date, end_date, status, total_cost
                 ) VALUES (?, ?, ?, ?, ?, CURDATE(), ?, ?, 'reserved', ?)",
                [$id, $customer, $plate, $pickup, $return, $start, $end, $cost]
            );

            $conn->commit();
            $inTransaction = false;

            $_SESSION["message"] = "Reservation #" . $id . " confirmed (" . format_money($cost) . ")!";
            $_SESSION["message_type"] = "success";
            header("Location: index.php?page=reservations");
            exit;
        }
    } catch (Throwable $e) {
        if ($inTransaction) {
            $conn->rollback();
        }
        $message = $e instanceof mysqli_sql_exception
            ? "Could not save the record. Please try again."
            : $e->getMessage();
        $messageType = "error";
    }
}

$search = trim($_GET["search"] ?? "");
$preselectedPlate = trim($_GET["plate"] ?? "");

$allCars = rows(
    "SELECT a.*, o.office_name, o.city
     FROM Car a
     LEFT JOIN Office o ON a.office_id = o.office_id
     ORDER BY a.plate_id"
);
foreach ($allCars as &$c) {
    $c["image"] = car_image($c);
}
unset($c);

$cars = rows(
    "SELECT a.*, o.office_name, o.city
     FROM Car a
     LEFT JOIN Office o ON a.office_id = o.office_id
     WHERE a.brand LIKE ? OR a.model LIKE ? OR a.car_type LIKE ? OR a.plate_id LIKE ?
     ORDER BY a.plate_id",
    ["%" . $search . "%", "%" . $search . "%", "%" . $search . "%", "%" . $search . "%"]
);
foreach ($cars as &$c) {
    $c["image"] = car_image($c);
}
unset($c);

$activeCars = array_values(array_filter($allCars, fn($c) => strtolower($c["status"]) === "active"));

$carTypes = array_values(array_unique(array_filter(array_map(fn($c) => $c["car_type"], $allCars))));
sort($carTypes);

$customers = rows(
    "SELECT customer_id, first_name, last_name, email, phone, country, created_at
     FROM Customer
     ORDER BY customer_id DESC"
);

$offices = rows("SELECT office_id, office_name, city FROM Office ORDER BY office_id");

$reservations = rows(
    "SELECT r.*, c.first_name, c.last_name, a.brand, a.model, a.year,
            po.office_name AS pickup_office, ro.office_name AS return_office
     FROM Reservation r
     JOIN Customer c ON r.customer_id = c.customer_id
     JOIN Car a ON r.plate_id = a.plate_id
     LEFT JOIN Office po ON r.pickup_office_id = po.office_id
     LEFT JOIN Office ro ON r.return_office_id = ro.office_id
     ORDER BY r.reservation_id DESC"
);

$report = rows(
    "SELECT payment_date, SUM(amount) AS total, COUNT(*) AS tx_count
     FROM Payment
     WHERE payment_status = 'paid'
     GROUP BY payment_date
     ORDER BY payment_date"
);

$paymentMethods = rows(
    "SELECT payment_method, SUM(amount) AS total, COUNT(*) AS tx_count
     FROM Payment
     WHERE payment_status = 'paid'
     GROUP BY payment_method
     ORDER BY total DESC"
);

$totalRevenue = array_sum(array_map(fn($r) => (float)$r["total"], $report));
$totalPayments = array_sum(array_map(fn($r) => (int)$r["tx_count"], $report));
$avgDailyRevenue = count($report) > 0 ? $totalRevenue / count($report) : 0;
$bestDay = null;
foreach ($report as $r) {
    if ($bestDay === null || (float)$r["total"] > (float)$bestDay["total"]) {
        $bestDay = $r;
    }
}

$carJsonData = json_encode($allCars, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$reportJsonData = json_encode($report, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$methodsJsonData = json_encode($paymentMethods, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$featuredHeroCar = $activeCars[0] ?? ($allCars[0] ?? null);
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DriveX — <?= h($pages[$page]) ?> | Car Rental System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="kareem.css">
</head>
<body data-page="<?= h($page) ?>"
      data-cars="<?= h($carJsonData ?: '[]') ?>"
      data-report="<?= h($reportJsonData ?: '[]') ?>"
      data-methods="<?= h($methodsJsonData ?: '[]') ?>">
    <canvas id="bgParticles" aria-hidden="true"></canvas>
    <div class="bg-orb bg-orb-1" aria-hidden="true"></div>
    <div class="bg-orb bg-orb-2" aria-hidden="true"></div>
    <div class="bg-grid" aria-hidden="true"></div>

    <!-- Header / Navbar -->
    <header class="navbar" id="navbar">
        <div class="container nav-inner">
            <a href="index.php?page=home" class="brand">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 36 36" fill="none">
                        <defs>
                            <linearGradient id="brandGrad" x1="0" y1="0" x2="36" y2="36" gradientUnits="userSpaceOnUse">
                                <stop stop-color="#00E5FF"/>
                                <stop offset="1" stop-color="#3B82F6"/>
                            </linearGradient>
                        </defs>
                        <rect width="36" height="36" rx="10" fill="url(#brandGrad)" fill-opacity="0.16" stroke="url(#brandGrad)" stroke-width="1.5"/>
                        <path d="M7 21.5l3-6.5a2 2 0 0 1 1.8-1.2h12.4a2 2 0 0 1 1.8 1.2l3 6.5" stroke="url(#brandGrad)" stroke-width="2" stroke-linecap="round"/>
                        <path d="M6 21.5h24v2.5a1.5 1.5 0 0 1-1.5 1.5h-2a1.5 1.5 0 0 1-1.5-1.5V23H11v1a1.5 1.5 0 0 1-1.5 1.5h-2A1.5 1.5 0 0 1 6 24v-2.5z" fill="url(#brandGrad)"/>
                        <circle cx="11" cy="20" r="1.3" fill="#fff"/>
                        <circle cx="25" cy="20" r="1.3" fill="#fff"/>
                    </svg>
                </span>
                <span class="brand-text">
                    <strong>Drive<span>X</span></strong>
                    <small>Car Rental System</small>
                </span>
            </a>

            <nav class="nav-links" id="navLinks" aria-label="Primary navigation">
                <?php foreach ($pages as $key => $name): ?>
                    <a href="index.php?page=<?= h($key) ?>"
                       class="nav-link <?= $page === $key ? "active" : "" ?>">
                        <span class="nav-icon" aria-hidden="true"><?= $pageIcons[$key] ?></span>
                        <span><?= h($name) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="nav-actions">
                <button type="button" class="icon-btn" id="themeToggle" title="Toggle light / dark theme" aria-label="Toggle theme">
                    <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                    <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>
                <a href="index.php?page=reservations" class="btn btn-primary btn-sm nav-cta">Book Now</a>
                <button type="button" class="icon-btn mobile-toggle" id="mobileMenuBtn" aria-label="Open menu" aria-expanded="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
            </div>
        </div>
    </header>

    <!-- Toast Notifications -->
    <div id="toastContainer" class="toast-container" aria-live="polite">
        <?php if ($message): ?>
            <div class="toast toast-<?= h($messageType) ?>" data-autohide="5500">
                <span class="toast-dot"></span>
                <div class="toast-body">
                    <strong><?= $messageType === "error" ? "Action Required" : "Success" ?></strong>
                    <p><?= h($message) ?></p>
                </div>
                <button type="button" class="toast-close" aria-label="Dismiss">&times;</button>
                <span class="toast-progress"></span>
            </div>
        <?php endif; ?>
    </div>

    <main class="container main-content">
        <?php if ($page === "home"): ?>
            <!-- HERO SECTION -->
            <section class="hero">
                <div class="hero-copy reveal">
                    <div class="eyebrow">
                        <span class="pulse-dot"></span>
                        Next-Gen 3D Car Rental Showroom
                    </div>
                    <h1 class="hero-title">
                        Drive Beyond<br>
                        <span class="gradient-text">Ordinary.</span>
                    </h1>
                    <p class="hero-subtitle">
                        Explore our studio-rendered 3D fleet across Alexandria, Cairo, and Giza.
                        Real-time availability, instant reservation pricing, and smart analytics — all in one command center.
                    </p>
                    <div class="hero-buttons">
                        <a href="index.php?page=cars" class="btn btn-primary btn-lg">
                            <span>Explore 3D Fleet</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>
                        <a href="index.php?page=reservations" class="btn btn-glass btn-lg">
                            <span>Book a Vehicle</span>
                        </a>
                    </div>
                    <div class="hero-trust">
                        <div class="trust-item">
                            <strong><?= count($offices) ?></strong>
                            <span>Branches in Egypt</span>
                        </div>
                        <div class="trust-sep"></div>
                        <div class="trust-item">
                            <strong><?= count($activeCars) ?>/<?= count($allCars) ?></strong>
                            <span>Ready to Drive</span>
                        </div>
                        <div class="trust-sep"></div>
                        <div class="trust-item">
                            <strong>24/7</strong>
                            <span>Smart Support</span>
                        </div>
                    </div>
                </div>

                <div class="hero-stage-wrap reveal">
                    <div class="hero-stage tilt-card" id="heroStage" data-max-tilt="10">
                        <div class="stage-glow" id="heroStageGlow"></div>
                        <div class="stage-top-bar">
                            <span class="stage-badge" id="heroCarType"><?= h($featuredHeroCar["car_type"] ?? "Flagship") ?></span>
                            <span class="stage-live"><span class="pulse-dot"></span> 3D Interactive</span>
                        </div>
                        <div class="hero-car-frame">
                            <img
                                id="heroCarImg"
                                src="assets/hero-car.jpg"
                                alt="3D luxury showroom car"
                                class="hero-car-img"
                            >
                            <div class="stage-floor-ring" aria-hidden="true"></div>
                        </div>
                        <div class="hero-hud">
                            <div class="hud-info">
                                <small id="heroCarBrand">Flagship Showroom</small>
                                <strong id="heroCarModel">Interactive 3D Fleet</strong>
                            </div>
                            <div class="hud-price">
                                <small>From</small>
                                <strong id="heroCarPrice"><?= h(format_money($featuredHeroCar["price_per_day"] ?? 800)) ?></strong>
                            </div>
                            <button
                                type="button"
                                class="btn btn-primary btn-sm"
                                id="heroInspectBtn"
                                data-plate="<?= h($featuredHeroCar["plate_id"] ?? "") ?>"
                            >Inspect 3D</button>
                        </div>
                        <div class="tilt-glare" aria-hidden="true"></div>
                    </div>

                    <!-- Switchable 3D Hero Thumbnails -->
                    <div class="hero-switcher" role="tablist" aria-label="Featured vehicles">
                        <button
                            type="button"
                            class="switch-chip active"
                            data-hero-src="assets/hero-car.jpg"
                            data-hero-brand="Flagship Showroom"
                            data-hero-model="DriveX Concept"
                            data-hero-type="Showroom"
                            data-hero-price="<?= h(format_money($featuredHeroCar["price_per_day"] ?? 800)) ?>"
                            data-hero-plate="<?= h($featuredHeroCar["plate_id"] ?? "") ?>"
                        >
                            <img src="assets/hero-car.jpg" alt="Showroom concept">
                            <span>Concept</span>
                        </button>
                        <?php foreach (array_slice($allCars, 0, 4) as $car): ?>
                            <button
                                type="button"
                                class="switch-chip"
                                data-hero-src="<?= h($car["image"]) ?>"
                                data-hero-brand="<?= h($car["brand"]) ?>"
                                data-hero-model="<?= h($car["model"] . " " . $car["year"]) ?>"
                                data-hero-type="<?= h($car["car_type"]) ?>"
                                data-hero-price="<?= h(format_money($car["price_per_day"])) ?>"
                                data-hero-plate="<?= h($car["plate_id"]) ?>"
                            >
                                <img src="<?= h($car["image"]) ?>" alt="<?= h($car["brand"] . " " . $car["model"]) ?>">
                                <span><?= h($car["model"]) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>

            <!-- KPI STATS -->
            <section class="stats-grid reveal">
                <article class="stat-card tilt-card" data-max-tilt="8">
                    <div class="stat-icon icon-cyan">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 17h14l1-5-3-6H7L4 12l1 5z"/><circle cx="7.5" cy="17.5" r="1.5"/><circle cx="16.5" cy="17.5" r="1.5"/></svg>
                    </div>
                    <div class="stat-meta">
                        <span class="stat-label">Total Fleet</span>
                        <strong class="stat-value" data-count="<?= count($allCars) ?>">0</strong>
                        <small class="stat-hint"><?= count($activeCars) ?> active vehicles</small>
                    </div>
                    <div class="tilt-glare" aria-hidden="true"></div>
                </article>

                <article class="stat-card tilt-card" data-max-tilt="8">
                    <div class="stat-icon icon-blue">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    </div>
                    <div class="stat-meta">
                        <span class="stat-label">Customers</span>
                        <strong class="stat-value" data-count="<?= count($customers) ?>">0</strong>
                        <small class="stat-hint">Verified profiles</small>
                    </div>
                    <div class="tilt-glare" aria-hidden="true"></div>
                </article>

                <article class="stat-card tilt-card" data-max-tilt="8">
                    <div class="stat-icon icon-violet">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M9 15l2 2 4-4"/></svg>
                    </div>
                    <div class="stat-meta">
                        <span class="stat-label">Reservations</span>
                        <strong class="stat-value" data-count="<?= count($reservations) ?>">0</strong>
                        <small class="stat-hint">Across <?= count($offices) ?> branches</small>
                    </div>
                    <div class="tilt-glare" aria-hidden="true"></div>
                </article>

                <article class="stat-card tilt-card" data-max-tilt="8">
                    <div class="stat-icon icon-emerald">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    </div>
                    <div class="stat-meta">
                        <span class="stat-label">Paid Revenue</span>
                        <strong class="stat-value" data-count="<?= (int)round($totalRevenue) ?>" data-suffix=" EGP">0</strong>
                        <small class="stat-hint"><?= $totalPayments ?> completed payments</small>
                    </div>
                    <div class="tilt-glare" aria-hidden="true"></div>
                </article>
            </section>

            <!-- FEATURED 3D FLEET -->
            <section class="section reveal">
                <div class="section-head">
                    <div>
                        <span class="section-kicker">3D Studio Showcase</span>
                        <h2 class="section-title">Featured Vehicles</h2>
                    </div>
                    <a href="index.php?page=cars" class="btn btn-glass btn-sm">
                        View All <?= count($allCars) ?> Cars →
                    </a>
                </div>

                <div class="car-grid">
                    <?php foreach ($allCars as $car):
                        $isActive = strtolower($car["status"]) === "active";
                    ?>
                        <article class="car-card tilt-card" data-max-tilt="9" data-plate="<?= h($car["plate_id"]) ?>">
                            <div class="car-media">
                                <span class="plate-chip"><?= h($car["plate_id"]) ?></span>
                                <span class="status-pill <?= h(status_class($car["status"])) ?>"><?= h($car["status"]) ?></span>
                                <img src="<?= h($car["image"]) ?>" alt="<?= h($car["brand"] . " " . $car["model"]) ?>" loading="lazy">
                                <div class="car-media-overlay">
                                    <button type="button" class="btn btn-glass btn-sm js-inspect-car" data-plate="<?= h($car["plate_id"]) ?>">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l9 5v10l-9 5-9-5V7l9-5z"/><path d="M12 22V12M21 7l-9 5-9-5"/></svg>
                                        3D Inspect
                                    </button>
                                </div>
                            </div>
                            <div class="car-body">
                                <div class="car-title-row">
                                    <div>
                                        <span class="car-brand"><?= h($car["brand"]) ?> • <?= h($car["year"]) ?></span>
                                        <h3 class="car-model"><?= h($car["model"]) ?></h3>
                                    </div>
                                    <div class="car-price">
                                        <strong><?= number_format((float)$car["price_per_day"], 0) ?></strong>
                                        <span>EGP/day</span>
                                    </div>
                                </div>
                                <div class="car-specs">
                                    <span class="spec-tag"><?= h($car["car_type"]) ?></span>
                                    <span class="spec-tag"><?= h($car["transmission"]) ?></span>
                                    <span class="spec-tag"><?= h($car["fuel_type"]) ?></span>
                                    <span class="spec-tag"><?= h($car["seats"]) ?> Seats</span>
                                </div>
                                <div class="car-footer">
                                    <span class="car-office">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                        <?= h($car["office_name"] ?? "Main Branch") ?>
                                    </span>
                                    <?php if ($isActive): ?>
                                        <a href="index.php?page=reservations&amp;plate=<?= urlencode($car["plate_id"]) ?>" class="btn btn-primary btn-sm">Reserve</a>
                                    <?php else: ?>
                                        <span class="btn btn-disabled btn-sm">Unavailable</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="tilt-glare" aria-hidden="true"></div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- WORKFLOW STRIP -->
            <section class="section reveal">
                <div class="steps-grid">
                    <div class="step-card">
                        <span class="step-num">01</span>
                        <h3>Inspect in 3D</h3>
                        <p>Browse every sedan, SUV, and electric car with interactive studio lighting and complete specifications.</p>
                    </div>
                    <div class="step-card">
                        <span class="step-num">02</span>
                        <h3>Instant Booking</h3>
                        <p>Overlap protection runs safely inside MySQL transactions with real-time total cost calculation.</p>
                    </div>
                    <div class="step-card">
                        <span class="step-num">03</span>
                        <h3>Smart Analytics</h3>
                        <p>Monitor daily paid totals, payment methods, and fleet readiness with interactive charts.</p>
                    </div>
                </div>
            </section>

        <?php elseif ($page === "cars"): ?>
            <!-- CARS PAGE -->
            <section class="page-head reveal">
                <div>
                    <span class="section-kicker">Interactive 3D Garage</span>
                    <h1 class="page-title">Our <span class="gradient-text">Fleet</span></h1>
                    <p class="page-subtitle">Search, filter by body type, inspect vehicles in 3D, or switch between Showroom Grid and Data Table views.</p>
                </div>
                <div class="view-toggle" role="group" aria-label="View mode">
                    <button type="button" class="toggle-btn active" data-view="grid" id="viewGridBtn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                        3D Grid
                    </button>
                    <button type="button" class="toggle-btn" data-view="table" id="viewTableBtn">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
                        Table
                    </button>
                </div>
            </section>

            <!-- Filter Toolbar -->
            <section class="toolbar glass-card reveal">
                <form method="get" class="search-form" id="carsSearchForm">
                    <input type="hidden" name="page" value="cars">
                    <div class="input-with-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.35-4.35"/></svg>
                        <input
                            type="text"
                            name="search"
                            id="carSearchInput"
                            value="<?= h($search) ?>"
                            placeholder="Search brand, model, type, or plate..."
                            autocomplete="off"
                        >
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Search</button>
                    <?php if ($search !== ""): ?>
                        <a href="index.php?page=cars" class="btn btn-glass btn-sm">Clear</a>
                    <?php endif; ?>
                </form>

                <div class="filter-row">
                    <div class="chip-group" id="typeFilters" aria-label="Filter by car type">
                        <button type="button" class="filter-chip active" data-type="all">All Types</button>
                        <?php foreach ($carTypes as $type): ?>
                            <button type="button" class="filter-chip" data-type="<?= h(strtolower($type)) ?>"><?= h($type) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="filter-controls">
                        <select id="statusFilter" class="select-compact" aria-label="Filter by status">
                            <option value="all">All Status</option>
                            <option value="active">Active Only</option>
                            <option value="out of service">Out of Service</option>
                        </select>
                        <select id="sortCars" class="select-compact" aria-label="Sort cars">
                            <option value="default">Sort: Default</option>
                            <option value="price-asc">Price: Low → High</option>
                            <option value="price-desc">Price: High → Low</option>
                            <option value="year-desc">Newest Year</option>
                        </select>
                    </div>
                </div>
            </section>

            <p class="result-meta" id="carsResultMeta">Showing <strong><?= count($cars) ?></strong> vehicle<?= count($cars) === 1 ? "" : "s" ?></p>

            <!-- 3D Grid View -->
            <div class="car-grid" id="carsGridView">
                <?php foreach ($cars as $car):
                    $isActive = strtolower($car["status"]) === "active";
                    $searchBlob = strtolower($car["plate_id"] . " " . $car["brand"] . " " . $car["model"] . " " . $car["car_type"] . " " . ($car["office_name"] ?? "") . " " . $car["color"]);
                ?>
                    <article
                        class="car-card tilt-card js-car-item"
                        data-max-tilt="9"
                        data-plate="<?= h($car["plate_id"]) ?>"
                        data-search="<?= h($searchBlob) ?>"
                        data-type="<?= h(strtolower($car["car_type"])) ?>"
                        data-status="<?= h(strtolower($car["status"])) ?>"
                        data-price="<?= h($car["price_per_day"]) ?>"
                        data-year="<?= h($car["year"]) ?>"
                    >
                        <div class="car-media">
                            <span class="plate-chip"><?= h($car["plate_id"]) ?></span>
                            <span class="status-pill <?= h(status_class($car["status"])) ?>"><?= h($car["status"]) ?></span>
                            <img src="<?= h($car["image"]) ?>" alt="<?= h($car["brand"] . " " . $car["model"]) ?>" loading="lazy">
                            <div class="car-media-overlay">
                                <button type="button" class="btn btn-glass btn-sm js-inspect-car" data-plate="<?= h($car["plate_id"]) ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l9 5v10l-9 5-9-5V7l9-5z"/><path d="M12 22V12M21 7l-9 5-9-5"/></svg>
                                    3D Inspect
                                </button>
                            </div>
                        </div>
                        <div class="car-body">
                            <div class="car-title-row">
                                <div>
                                    <span class="car-brand"><?= h($car["brand"]) ?> • <?= h($car["year"]) ?> • <?= h($car["color"]) ?></span>
                                    <h3 class="car-model"><?= h($car["model"]) ?></h3>
                                </div>
                                <div class="car-price">
                                    <strong><?= number_format((float)$car["price_per_day"], 0) ?></strong>
                                    <span>EGP/day</span>
                                </div>
                            </div>
                            <div class="car-specs">
                                <span class="spec-tag"><?= h($car["car_type"]) ?></span>
                                <span class="spec-tag"><?= h($car["transmission"]) ?></span>
                                <span class="spec-tag"><?= h($car["fuel_type"]) ?></span>
                                <span class="spec-tag"><?= h($car["seats"]) ?> Seats</span>
                            </div>
                            <div class="car-footer">
                                <span class="car-office">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <?= h($car["office_name"] ?? "Main Branch") ?>
                                </span>
                                <?php if ($isActive): ?>
                                    <a href="index.php?page=reservations&amp;plate=<?= urlencode($car["plate_id"]) ?>" class="btn btn-primary btn-sm">Reserve</a>
                                <?php else: ?>
                                    <span class="btn btn-disabled btn-sm">Unavailable</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="tilt-glare" aria-hidden="true"></div>
                    </article>
                <?php endforeach; ?>
            </div>

            <!-- Table View -->
            <div class="glass-card table-card hidden" id="carsTableView">
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Vehicle</th>
                                <th>Plate ID</th>
                                <th>Type</th>
                                <th>Specs</th>
                                <th>Branch</th>
                                <th>Price / Day</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="carsTableBody">
                            <?php foreach ($cars as $car):
                                $isActive = strtolower($car["status"]) === "active";
                                $searchBlob = strtolower($car["plate_id"] . " " . $car["brand"] . " " . $car["model"] . " " . $car["car_type"] . " " . ($car["office_name"] ?? "") . " " . $car["color"]);
                            ?>
                                <tr class="js-car-row"
                                    data-search="<?= h($searchBlob) ?>"
                                    data-type="<?= h(strtolower($car["car_type"])) ?>"
                                    data-status="<?= h(strtolower($car["status"])) ?>"
                                    data-price="<?= h($car["price_per_day"]) ?>"
                                    data-year="<?= h($car["year"]) ?>">
                                    <td>
                                        <div class="table-car">
                                            <img src="<?= h($car["image"]) ?>" alt="<?= h($car["model"]) ?>">
                                            <div>
                                                <strong><?= h($car["brand"] . " " . $car["model"]) ?></strong>
                                                <small><?= h($car["year"] . " • " . $car["color"]) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td><span class="mono-badge"><?= h($car["plate_id"]) ?></span></td>
                                    <td><?= h($car["car_type"]) ?></td>
                                    <td><small><?= h($car["transmission"] . " • " . $car["fuel_type"] . " • " . $car["seats"] . " seats") ?></small></td>
                                    <td><?= h($car["office_name"] ?? "—") ?></td>
                                    <td><strong><?= h(format_money($car["price_per_day"])) ?></strong></td>
                                    <td><span class="status-pill <?= h(status_class($car["status"])) ?>"><?= h($car["status"]) ?></span></td>
                                    <td>
                                        <div class="table-actions">
                                            <button type="button" class="btn btn-glass btn-xs js-inspect-car" data-plate="<?= h($car["plate_id"]) ?>">3D</button>
                                            <?php if ($isActive): ?>
                                                <a href="index.php?page=reservations&amp;plate=<?= urlencode($car["plate_id"]) ?>" class="btn btn-primary btn-xs">Book</a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="empty-state hidden" id="carsEmptyState">
                <h3>No matching vehicles found</h3>
                <p>Try adjusting your search keywords or resetting the filters.</p>
                <button type="button" class="btn btn-glass btn-sm" id="resetCarFilters">Reset Filters</button>
            </div>

        <?php elseif ($page === "reservations"): ?>
            <!-- RESERVATIONS PAGE -->
            <section class="page-head reveal">
                <div>
                    <span class="section-kicker">Booking Command Center</span>
                    <h1 class="page-title"><span class="gradient-text">Reservations</span></h1>
                    <p class="page-subtitle">Create a collision-checked reservation with live 3D car preview and automatic total pricing.</p>
                </div>
            </section>

            <section class="split-layout reveal">
                <div class="glass-card form-card">
                    <h2 class="card-title">New Reservation</h2>
                    <p class="card-subtitle">Select a customer, available vehicle, and rental dates.</p>

                    <form method="post" id="reservationForm" class="styled-form">
                        <input type="hidden" name="token" value="<?= h($_SESSION["token"]) ?>">
                        <input type="hidden" name="action" value="reservation">

                        <div class="field">
                            <label for="resCustomer">Customer</label>
                            <select id="resCustomer" name="customer_id" required>
                                <?php foreach ($customers as $c): ?>
                                    <option value="<?= h($c["customer_id"]) ?>">
                                        <?= h($c["first_name"] . " " . $c["last_name"]) ?> (#<?= h($c["customer_id"]) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label for="resCar">Vehicle (Active Only)</label>
                            <select id="resCar" name="plate_id" required>
                                <?php foreach ($activeCars as $c):
                                    $selected = ($preselectedPlate !== "" && $preselectedPlate === $c["plate_id"]) ? "selected" : "";
                                ?>
                                    <option value="<?= h($c["plate_id"]) ?>" data-price="<?= h($c["price_per_day"]) ?>" <?= $selected ?>>
                                        <?= h($c["brand"] . " " . $c["model"] . " (" . $c["plate_id"] . ") — " . format_money($c["price_per_day"]) . "/day") ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field-row">
                            <div class="field">
                                <label for="resStart">Start Date</label>
                                <input id="resStart" type="date" name="start_date" required value="<?= h(date("Y-m-d")) ?>">
                            </div>
                            <div class="field">
                                <label for="resEnd">End Date</label>
                                <input id="resEnd" type="date" name="end_date" required value="<?= h(date("Y-m-d", strtotime("+2 days"))) ?>">
                            </div>
                        </div>

                        <div class="field-row">
                            <div class="field">
                                <label for="resPickup">Pickup Office</label>
                                <select id="resPickup" name="pickup_office_id" required>
                                    <?php foreach ($offices as $o): ?>
                                        <option value="<?= h($o["office_id"]) ?>"><?= h($o["office_name"]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="resReturn">Return Office</label>
                                <select id="resReturn" name="return_office_id" required>
                                    <?php foreach ($offices as $o): ?>
                                        <option value="<?= h($o["office_id"]) ?>"><?= h($o["office_name"]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="price-summary" id="priceSummary">
                            <div class="summary-line">
                                <span>Daily Rate</span>
                                <strong id="calcRate">—</strong>
                            </div>
                            <div class="summary-line">
                                <span>Duration</span>
                                <strong id="calcDays">—</strong>
                            </div>
                            <div class="summary-divider"></div>
                            <div class="summary-total">
                                <span>Estimated Total</span>
                                <strong id="calcTotal">—</strong>
                            </div>
                            <p class="calc-warning hidden" id="calcWarning">End date must be on or after the start date.</p>
                        </div>

                        <button type="submit" class="btn btn-primary btn-lg btn-block" id="submitReservationBtn">
                            Confirm Reservation
                        </button>
                    </form>
                </div>

                <!-- Live 3D Car Preview -->
                <aside class="glass-card preview-card tilt-card" id="resPreviewCard" data-max-tilt="7">
                    <div class="preview-head">
                        <span class="stage-badge" id="previewType">Selected Vehicle</span>
                        <span class="status-pill status-success" id="previewStatus">active</span>
                    </div>
                    <div class="preview-media">
                        <img id="previewImg" src="assets/hero-car.jpg" alt="Selected vehicle 3D preview">
                    </div>
                    <div class="preview-body">
                        <span class="car-brand" id="previewBrand">—</span>
                        <h3 class="preview-model" id="previewModel">Choose a Vehicle</h3>
                        <p class="preview-plate mono-badge" id="previewPlate">—</p>
                        <div class="preview-specs">
                            <div><small>Transmission</small><strong id="previewTrans">—</strong></div>
                            <div><small>Fuel</small><strong id="previewFuel">—</strong></div>
                            <div><small>Seats</small><strong id="previewSeats">—</strong></div>
                            <div><small>Office</small><strong id="previewOffice">—</strong></div>
                        </div>
                    </div>
                    <div class="tilt-glare" aria-hidden="true"></div>
                </aside>
            </section>

            <!-- Reservations Table -->
            <section class="section reveal">
                <div class="section-head">
                    <div>
                        <span class="section-kicker">History & Active</span>
                        <h2 class="section-title">All Reservations</h2>
                    </div>
                    <div class="chip-group" id="resStatusFilters">
                        <button type="button" class="filter-chip active" data-res-status="all">All</button>
                        <button type="button" class="filter-chip" data-res-status="reserved">Reserved</button>
                        <button type="button" class="filter-chip" data-res-status="picked up">Picked Up</button>
                        <button type="button" class="filter-chip" data-res-status="returned">Returned</button>
                    </div>
                </div>

                <div class="glass-card table-card">
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Customer</th>
                                    <th>Vehicle</th>
                                    <th>Route</th>
                                    <th>Dates</th>
                                    <th>Status</th>
                                    <th>Total Cost</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reservations as $r): ?>
                                    <tr class="js-res-row" data-status="<?= h(strtolower($r["status"])) ?>">
                                        <td><span class="mono-badge">#<?= h($r["reservation_id"]) ?></span></td>
                                        <td>
                                            <div class="user-cell">
                                                <span class="avatar"><?= h(initials($r["first_name"], $r["last_name"])) ?></span>
                                                <strong><?= h($r["first_name"] . " " . $r["last_name"]) ?></strong>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="table-car">
                                                <img src="<?= h(car_image($r)) ?>" alt="<?= h($r["model"]) ?>">
                                                <div>
                                                    <strong><?= h($r["brand"] . " " . $r["model"]) ?></strong>
                                                    <small><?= h($r["plate_id"]) ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td><small><?= h($r["pickup_office"] ?? "Office " . $r["pickup_office_id"]) ?> → <?= h($r["return_office"] ?? "Office " . $r["return_office_id"]) ?></small></td>
                                        <td><small><?= h($r["start_date"]) ?><br><?= h($r["end_date"]) ?></small></td>
                                        <td><span class="status-pill <?= h(status_class($r["status"])) ?>"><?= h($r["status"]) ?></span></td>
                                        <td><strong><?= h(format_money($r["total_cost"])) ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

        <?php elseif ($page === "customers"): ?>
            <!-- CUSTOMERS PAGE -->
            <section class="page-head reveal">
                <div>
                    <span class="section-kicker">CRM Directory</span>
                    <h1 class="page-title"><span class="gradient-text">Customers</span></h1>
                    <p class="page-subtitle">Register new clients and quickly search your customer database.</p>
                </div>
            </section>

            <section class="split-layout customers-split reveal">
                <div class="glass-card form-card sticky-panel">
                    <h2 class="card-title">Add Customer</h2>
                    <p class="card-subtitle">All fields are required and saved directly to MySQL.</p>

                    <form method="post" class="styled-form">
                        <input type="hidden" name="token" value="<?= h($_SESSION["token"]) ?>">
                        <input type="hidden" name="action" value="customer">

                        <div class="field-row">
                            <div class="field">
                                <label for="custFirst">First Name</label>
                                <input id="custFirst" name="first_name" maxlength="50" placeholder="e.g. Kareem" required>
                            </div>
                            <div class="field">
                                <label for="custLast">Last Name</label>
                                <input id="custLast" name="last_name" maxlength="50" placeholder="e.g. Ahmed" required>
                            </div>
                        </div>

                        <div class="field">
                            <label for="custEmail">Email Address</label>
                            <input id="custEmail" name="email" type="email" maxlength="100" placeholder="name@example.com" required>
                        </div>

                        <div class="field-row">
                            <div class="field">
                                <label for="custPhone">Phone</label>
                                <input id="custPhone" name="phone" maxlength="20" placeholder="01000000000" required>
                            </div>
                            <div class="field">
                                <label for="custCountry">Country</label>
                                <input id="custCountry" name="country" maxlength="50" placeholder="Egypt" required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary btn-lg btn-block">Save Customer</button>
                    </form>
                </div>

                <div class="glass-card table-card">
                    <div class="table-toolbar">
                        <div>
                            <h2 class="card-title">All Customers</h2>
                            <p class="card-subtitle" id="customerCountMeta"><?= count($customers) ?> registered profiles</p>
                        </div>
                        <div class="input-with-icon compact">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.35-4.35"/></svg>
                            <input type="text" id="customerSearch" placeholder="Filter customers...">
                        </div>
                    </div>

                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Customer</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Country</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($customers as $c):
                                    $blob = strtolower($c["customer_id"] . " " . $c["first_name"] . " " . $c["last_name"] . " " . $c["email"] . " " . $c["phone"] . " " . ($c["country"] ?? ""));
                                ?>
                                    <tr class="js-customer-row" data-search="<?= h($blob) ?>">
                                        <td><span class="mono-badge">#<?= h($c["customer_id"]) ?></span></td>
                                        <td>
                                            <div class="user-cell">
                                                <span class="avatar"><?= h(initials($c["first_name"], $c["last_name"])) ?></span>
                                                <strong><?= h($c["first_name"] . " " . $c["last_name"]) ?></strong>
                                            </div>
                                        </td>
                                        <td><small><?= h($c["email"]) ?></small></td>
                                        <td><span class="mono-text"><?= h($c["phone"]) ?></span></td>
                                        <td><span class="spec-tag"><?= h($c["country"] ?: "—") ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

        <?php elseif ($page === "reports"): ?>
            <!-- REPORTS PAGE -->
            <section class="page-head reveal">
                <div>
                    <span class="section-kicker">Revenue Intelligence</span>
                    <h1 class="page-title">Financial <span class="gradient-text">Reports</span></h1>
                    <p class="page-subtitle">Interactive revenue visualization computed live from paid transactions.</p>
                </div>
                <div class="view-toggle" role="group" aria-label="Chart mode">
                    <button type="button" class="toggle-btn active" data-chart-mode="bar">Bar Chart</button>
                    <button type="button" class="toggle-btn" data-chart-mode="line">Area Line</button>
                </div>
            </section>

            <section class="stats-grid reveal">
                <article class="stat-card">
                    <div class="stat-icon icon-emerald">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    </div>
                    <div class="stat-meta">
                        <span class="stat-label">Total Paid Revenue</span>
                        <strong class="stat-value" data-count="<?= (int)round($totalRevenue) ?>" data-suffix=" EGP">0</strong>
                    </div>
                </article>
                <article class="stat-card">
                    <div class="stat-icon icon-cyan">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 10h20"/></svg>
                    </div>
                    <div class="stat-meta">
                        <span class="stat-label">Paid Transactions</span>
                        <strong class="stat-value" data-count="<?= $totalPayments ?>">0</strong>
                    </div>
                </article>
                <article class="stat-card">
                    <div class="stat-icon icon-blue">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M7 14l4-4 3 3 5-6"/></svg>
                    </div>
                    <div class="stat-meta">
                        <span class="stat-label">Avg Daily Total</span>
                        <strong class="stat-value" data-count="<?= (int)round($avgDailyRevenue) ?>" data-suffix=" EGP">0</strong>
                    </div>
                </article>
                <article class="stat-card">
                    <div class="stat-icon icon-violet">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15 9 22 9.5 16.5 14 18.2 21 12 17.3 5.8 21 7.5 14 2 9.5 9 9 12 2"/></svg>
                    </div>
                    <div class="stat-meta">
                        <span class="stat-label">Best Payment Day</span>
                        <strong class="stat-value stat-value-sm"><?= $bestDay ? h($bestDay["payment_date"]) : "—" ?></strong>
                        <small class="stat-hint"><?= $bestDay ? h(format_money($bestDay["total"])) : "No payments yet" ?></small>
                    </div>
                </article>
            </section>

            <!-- Interactive Canvas Chart -->
            <section class="glass-card chart-card reveal">
                <div class="chart-head">
                    <div>
                        <h2 class="card-title">Daily Paid Revenue</h2>
                        <p class="card-subtitle">Hover over points or bars to inspect exact totals.</p>
                    </div>
                    <span class="stage-badge"><?= count($report) ?> Active Days</span>
                </div>
                <div class="chart-wrap">
                    <canvas id="revenueChart"></canvas>
                    <div id="chartTooltip" class="chart-tooltip hidden"></div>
                </div>
            </section>

            <section class="split-layout reports-split reveal">
                <div class="glass-card table-card">
                    <h2 class="card-title">Daily Paid Breakdown</h2>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Transactions</th>
                                    <th>Share</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($report as $r):
                                    $pct = $totalRevenue > 0 ? round(((float)$r["total"] / $totalRevenue) * 100) : 0;
                                ?>
                                    <tr>
                                        <td><span class="mono-badge"><?= h($r["payment_date"]) ?></span></td>
                                        <td><?= h($r["tx_count"]) ?></td>
                                        <td>
                                            <div class="progress-bar">
                                                <span style="width: <?= $pct ?>%"></span>
                                            </div>
                                            <small><?= $pct ?>%</small>
                                        </td>
                                        <td><strong><?= h(format_money($r["total"])) ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="glass-card method-card">
                    <h2 class="card-title">Payment Methods</h2>
                    <p class="card-subtitle">Distribution of paid revenue by method.</p>
                    <div class="method-list">
                        <?php foreach ($paymentMethods as $m):
                            $pct = $totalRevenue > 0 ? round(((float)$m["total"] / $totalRevenue) * 100) : 0;
                        ?>
                            <div class="method-item">
                                <div class="method-row">
                                    <strong class="capitalize"><?= h($m["payment_method"]) ?></strong>
                                    <span><?= h(format_money($m["total"])) ?> (<?= $pct ?>%)</span>
                                </div>
                                <div class="progress-bar lg">
                                    <span style="width: <?= $pct ?>%"></span>
                                </div>
                                <small><?= h($m["tx_count"]) ?> payment<?= (int)$m["tx_count"] === 1 ? "" : "s" ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <!-- 3D Car Inspect Modal -->
    <div class="modal-backdrop hidden" id="carModal" role="dialog" aria-modal="true" aria-labelledby="modalCarTitle">
        <div class="modal-dialog glass-card">
            <button type="button" class="modal-close" id="closeCarModal" aria-label="Close modal">&times;</button>

            <div class="modal-grid">
                <div class="modal-stage" id="modal3dStage">
                    <div class="modal-glow" id="modalGlow"></div>
                    <div class="modal-stage-top">
                        <span class="plate-chip" id="modalPlate">PLATE</span>
                        <span class="status-pill" id="modalStatus">active</span>
                    </div>
                    <div class="modal-img-wrap" id="modalImgWrap">
                        <img id="modalCarImg" src="assets/hero-car.jpg" alt="3D vehicle inspection">
                    </div>
                    <p class="drag-hint">Move cursor or drag horizontally to rotate in 3D</p>
                    <div class="modal-controls">
                        <div class="angle-btns">
                            <button type="button" class="ctrl-btn" data-angle="-12">Left</button>
                            <button type="button" class="ctrl-btn active" data-angle="0">Center</button>
                            <button type="button" class="ctrl-btn" data-angle="12">Right</button>
                            <button type="button" class="ctrl-btn" id="autoSpinBtn">Auto Sway</button>
                        </div>
                        <div class="light-swatches" aria-label="Studio lighting color">
                            <button type="button" class="swatch active" data-glow="rgba(0,229,255,0.45)" style="--sw:#00e5ff" title="Cyan Studio"></button>
                            <button type="button" class="swatch" data-glow="rgba(59,130,246,0.5)" style="--sw:#3b82f6" title="Sapphire Blue"></button>
                            <button type="button" class="swatch" data-glow="rgba(244,63,94,0.45)" style="--sw:#f43f5e" title="Crimson Glow"></button>
                            <button type="button" class="swatch" data-glow="rgba(245,158,11,0.45)" style="--sw:#f59e0b" title="Sunset Amber"></button>
                            <button type="button" class="swatch" data-glow="rgba(255,255,255,0.32)" style="--sw:#f8fafc" title="Pure White"></button>
                        </div>
                    </div>
                </div>

                <div class="modal-details">
                    <span class="section-kicker" id="modalBrand">Brand</span>
                    <h2 id="modalCarTitle" class="modal-title">Car Model</h2>
                    <div class="modal-price-box">
                        <strong id="modalPrice">0 EGP</strong>
                        <span>per day</span>
                    </div>

                    <div class="modal-spec-grid">
                        <div class="spec-box"><small>Year</small><strong id="modalYear">—</strong></div>
                        <div class="spec-box"><small>Color</small><strong id="modalColor">—</strong></div>
                        <div class="spec-box"><small>Type</small><strong id="modalType">—</strong></div>
                        <div class="spec-box"><small>Transmission</small><strong id="modalTrans">—</strong></div>
                        <div class="spec-box"><small>Fuel Type</small><strong id="modalFuel">—</strong></div>
                        <div class="spec-box"><small>Seats</small><strong id="modalSeats">—</strong></div>
                        <div class="spec-box span-2"><small>Pickup Branch</small><strong id="modalOffice">—</strong></div>
                    </div>

                    <div class="modal-actions">
                        <a href="index.php?page=reservations" id="modalBookBtn" class="btn btn-primary btn-lg btn-block">
                            Book This Vehicle
                        </a>
                        <button type="button" class="btn btn-glass btn-block" id="modalCloseBtn2">Close Showroom</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <div class="container footer-inner">
            <div class="footer-brand">
                <strong>Drive<span>X</span></strong> — Car Rental Management System
            </div>
            <p class="footer-meta">Powered by PHP &amp; MySQL • 3D Interactive Showroom Experience</p>
        </div>
    </footer>

    <script src="kareem.js" defer></script>
</body>
</html>
