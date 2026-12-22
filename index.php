<?php
session_start();
require_once 'config/databases.php';

// Fetch active stations from database dynamically
$stations_query = $conn->query("SELECT stations_id, stations_name, stations_state FROM stations WHERE stations_status = 'active' ORDER BY stations_name ASC");
$stations_list = [];
if ($stations_query) {
    while ($row = $stations_query->fetch_assoc()) {
        $stations_list[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KTM GO | Smart Railway Ticketing System</title>
    <!-- Link to CSS file in assets folder -->
    <link rel="stylesheet" href="assets/css/style.css">
    <!-- Modern Google Font (Plus Jakarta Sans) -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
        <?php include 'includes/navbar.php'; ?> 
    <!-- 2. HERO BANNER & SEARCH TICKET WIDGET -->
    <section class="hero">
        <div class="container">
            <div class="hero-content">
                <span class="badge">Fast & Comfortable Travel Across the Peninsula</span>
                <h1>Your Railway Journey Starts Here</h1>
                <p>Book ETS, KTM Intercity, and Komuter tickets seamlessly, and earn reward points on every trip.</p>
            </div>

            <!-- Ticket Search Widget -->
            <div class="search-card">
                <form action="pages/booking.php" method="GET" class="search-form">
                    <div class="form-group">
                        <label for="origin">Departure Station (From)</label>
                        <select name="origin" id="origin" required>
                            <option value="">Select origin station...</option>
                            <?php foreach ($stations_list as $st): ?>
                                <option value="<?php echo $st['stations_id']; ?>">
                                    <?php echo htmlspecialchars($st['stations_name'] . ' (' . $st['stations_state'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="destination">Arrival Station (To)</label>
                        <select name="destination" id="destination" required>
                            <option value="">Select destination...</option>
                            <?php foreach ($stations_list as $st): ?>
                                <option value="<?php echo $st['stations_id']; ?>">
                                    <?php echo htmlspecialchars($st['stations_name'] . ' (' . $st['stations_state'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="travel_date">Travel Date</label>
                        <input type="date" name="travel_date" id="travel_date" min="<?php echo date('Y-m-d'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="passengers">Passengers</label>
                        <select name="passengers" id="passengers">
                            <option value="1">1 Adult</option>
                            <option value="2">2 Adults</option>
                            <option value="3">3 Adults</option>
                            <option value="4">4 Adults</option>
                        </select>
                    </div>

                    <div class="form-action">
                        <button type="submit" class="btn-search">Search Trains 🔍</button>
                    </div>
                </form>
            </div>
        </div>
    </section>

    <!-- 3. CORE SERVICES -->
    <section id="services" class="services">
        <div class="container">
            <div class="section-header">
                <h2>Our Railway Services</h2>
                <p>Choose the train network that best fits your destination and schedule.</p>
            </div>

            <div class="service-grid">
                <div class="service-card">
                    <div class="service-icon">🚄</div>
                    <h3>ETS (Electric Train Service)</h3>
                    <p>High-speed electric train service connecting major cities from Gemas all the way to Padang Besar.</p>
                    <a href="pages/booking.php?type=ets" class="service-link">Book ETS →</a>
                </div>

                <div class="service-card">
                    <div class="service-icon">🚆</div>
                    <h3>KTM Intercity</h3>
                    <p>Comfortable long-distance travel across the East Coast and Southern regions, including Ekspres Rakyat Timuran.</p>
                    <a href="pages/booking.php?type=intercity" class="service-link">Book Intercity →</a>
                </div>

                <div class="service-card">
                    <div class="service-icon">🎁</div>
                    <h3>KTM GO Rewards</h3>
                    <p>Collect loyalty points every time you purchase a ticket and redeem exclusive discounts or seat upgrades.</p>
                    <a href="pages/rewards.php" class="service-link">View Rewards →</a>
                </div>
            </div>
        </div>
    </section>

    <!-- 4. FOOTER -->
    <footer class="footer">
        <div class="container footer-content">
            <div class="footer-brand">
                <h3>🚆 KTM <strong>GO</strong></h3>
                <p>Next-generation digital railway ticketing platform designed for your travel convenience.</p>
            </div>
            <div class="footer-links">
                <h4>Quick Links</h4>
                <ul>
                    <li><a href="index.php">Home</a></li>
                    <li><a href="pages/booking.php">Schedules & Tickets</a></li>
                    <?php if (isset($_SESSION['users_id'])): ?>
                        <li><a href="pages/my_bookings.php">My Bookings</a></li>
                        <li><a href="pages/profile.php">Account Profile</a></li>
                    <?php else: ?>
                        <li><a href="pages/login.php">User Login</a></li>
                    <?php endif; ?>
                    <li><a href="pages/rewards.php">Rewards Program</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; <?php echo date('Y'); ?> KTM GO System. All Rights Reserved.</p>
        </div>
    </footer>

    <script src="assets/js/script.js"></script>
     <?php include 'includes/footer.php'; ?>    
     <?php if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1'): ?>
    <div id="logoutToast" style="
        position: fixed;
        top: 24px;
        right: 24px;
        z-index: 9999;
        background: #0f172a;
        color: #ffffff;
        border-left: 4px solid #22c55e;
        padding: 14px 20px;
        border-radius: 10px;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.25);
        display: flex;
        align-items: center;
        gap: 12px;
        font-family: 'Plus Jakarta Sans', sans-serif;
        font-size: 0.9rem;
        transition: opacity 0.4s ease, transform 0.4s ease;
    ">
        <span style="font-size: 1.2rem;">✅</span>
        <div>
            <strong style="display: block; font-size: 0.92rem;">Log Keluar Berjaya</strong>
            <span style="color: #cbd5e1; font-size: 0.8rem;">Terima kasih kerana menggunakan KTM GO.</span>
        </div>
        <button type="button" onclick="closeLogoutToast()" style="
            background: none; border: none; color: #94a3b8;
            font-size: 1.1rem; cursor: pointer; margin-left: 8px;
        ">✕</button>
    </div>

    <script>
        function closeLogoutToast() {
            const toast = document.getElementById('logoutToast');
            if (!toast) return;
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(-12px)';
            setTimeout(() => toast.remove(), 400);
        }

        // Hilang secara automatik selepas 4 saat & bersihkan URL supaya tidak muncul semula bila refresh
        setTimeout(closeLogoutToast, 4000);
        if (window.history.replaceState) {
            const cleanUrl = window.location.pathname;
            window.history.replaceState({}, document.title, cleanUrl);
        }
    </script>
<?php endif; ?>
</body>
</html>