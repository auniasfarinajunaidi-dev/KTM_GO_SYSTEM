<?php
// Detect whether the current page is inside the /pages/ subfolder or root
$is_in_pages  = (strpos($_SERVER['PHP_SELF'], '/pages/') !== false);
$base_path    = $is_in_pages ? '../' : '';
$pages_path   = $is_in_pages ? '' : 'pages/';
$current_page = basename($_SERVER['PHP_SELF']);
?>
<header class="navbar">
    <div class="container nav-container">
        <a href="<?php echo $base_path; ?>index.php" class="logo">
            <img src="<?php echo $base_path; ?>assets/images/ktmb-logo.png" alt="KTMB Logo" class="logo-img" onerror="this.style.display='none'">
            <span class="logo-text">KTM <strong>GO</strong></span>
        </a>

        <button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle navigation">
        </button>

        <div class="nav-collapse" id="navCollapse">
            <nav class="nav-links">
                <a href="<?php echo $base_path; ?>index.php" class="<?php echo ($current_page === 'index.php') ? 'active' : ''; ?>">Home</a>
                <a href="<?php echo $pages_path; ?>booking.php" class="<?php echo ($current_page === 'booking.php') ? 'active' : ''; ?>">Book Ticket</a>
                <?php if (isset($_SESSION['users_id'])): ?>
                    <a href="<?php echo $pages_path; ?>my_bookings.php" class="<?php echo ($current_page === 'my_bookings.php') ? 'active' : ''; ?>">My Bookings</a>
                <?php endif; ?>
                <a href="<?php echo $pages_path; ?>lost_found.php" class="<?php echo ($current_page === 'lost_found.php') ? 'active' : ''; ?>">Lost &amp; Found</a>
                <a href="<?php echo $pages_path; ?>rewards.php" class="<?php echo ($current_page === 'rewards.php') ? 'active' : ''; ?>">Rewards</a>
            </nav>

            <div class="nav-auth">
                <?php if (isset($_SESSION['users_id'])): ?>
                    <?php if (isset($_SESSION['users_role']) && $_SESSION['users_role'] === 'admin'): ?>
                        <a href="<?php echo $pages_path; ?>admin.php" class="btn-admin-nav">Admin Panel</a>
                    <?php endif; ?>
                    <a href="<?php echo $pages_path; ?>profile.php" class="user-profile-pill <?php echo ($current_page === 'profile.php') ? 'active-pill' : ''; ?>" title="View & Edit Profile">
                        <span>👤</span> <?php echo htmlspecialchars($_SESSION['users_username']); ?>
                    </a>
                    <a href="<?php echo $pages_path; ?>logout.php" class="btn-outline btn-sm">Logout</a>
                <?php else: ?>
                    <a href="<?php echo $pages_path; ?>login.php" class="btn-outline btn-sm">Login</a>
                    <a href="<?php echo $pages_path; ?>register.php" class="btn-primary btn-sm">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>
<?php include __DIR__ . '/footer.php'; ?>