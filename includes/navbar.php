<?php
// Detect whether the current page is inside a subfolder (/pages/ or /admin/) or root
$is_in_pages  = (strpos($_SERVER['PHP_SELF'], '/pages/') !== false);
$is_in_admin  = (strpos($_SERVER['PHP_SELF'], '/admin/') !== false);
$base_path    = ($is_in_pages || $is_in_admin) ? '../' : '';
$pages_path   = $is_in_pages ? '' : $base_path . 'pages/';
$current_page = basename($_SERVER['PHP_SELF']);
?>
<header class="navbar">
    <div class="container nav-container">
        <a href="<?php echo $base_path; ?>index.php" class="logo">
            <img src="<?php echo $base_path; ?>assets/images/ktmb-logo.png" alt="KTMB Logo" class="logo-img" onerror="this.style.display='none'">
            <span class="logo-text">KTM <strong>GO</strong></span>
        </a>

        <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle navigation">☰</button>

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
                        <a href="<?php echo $base_path; ?>admin/admin.php" class="btn-admin-nav">Admin Panel</a>
                    <?php endif; ?>
                    <a href="<?php echo $pages_path; ?>profile.php" class="user-profile-pill <?php echo ($current_page === 'profile.php') ? 'active-pill' : ''; ?>" title="View & Edit Profile">
                        <span>👤</span> <?php echo htmlspecialchars($_SESSION['users_username'], ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                    <a href="javascript:void(0);" onclick="openUserLogoutModal()" class="btn-outline btn-sm">Logout</a>
                <?php else: ?>
                    <a href="<?php echo $pages_path; ?>login.php" class="btn-outline btn-sm">Login</a>
                    <a href="<?php echo $pages_path; ?>register.php" class="btn-primary btn-sm">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>

<?php if (isset($_SESSION['users_id'])): ?>
<!-- User Logout Confirmation Modal (Selari dengan Admin) -->
<div id="userLogoutModal" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.6); z-index:9999; align-items:center; justify-content:center;">
    <div style="background:#fff; width:100%; max-width:360px; border-radius:14px; padding:24px; box-shadow:0 20px 40px rgba(0,0,0,0.2); text-align:center; font-family:'Plus Jakarta Sans',sans-serif;">
        <div style="font-size:2rem; margin-bottom:10px;">⏻</div>
        <h3 style="margin:0 0 6px; font-size:1.1rem; color:#0b132b;">Confirm Sign Out</h3>
        <p style="font-size:0.84rem; color:#64748b; margin:0 0 20px;">Are you sure you want to log out from your KTM GO account?</p>
        <div style="display:flex; gap:10px; justify-content:center;">
            <button type="button" onclick="closeUserLogoutModal()" style="padding:9px 18px; border-radius:8px; border:1px solid #cbd5e1; background:#f8fafc; color:#0f172a; font-weight:700; cursor:pointer;">Cancel</button>
            <a href="<?php echo $pages_path; ?>logout.php" style="padding:9px 18px; border-radius:8px; background:#dc2626; color:#fff; text-decoration:none; font-weight:700;">Yes, Sign Out</a>
        </div>
    </div>
</div>

<script>
function openUserLogoutModal() {
    document.getElementById('userLogoutModal').style.display = 'flex';
}
function closeUserLogoutModal() {
    document.getElementById('userLogoutModal').style.display = 'none';
}
window.addEventListener('click', function (e) {
    const m = document.getElementById('userLogoutModal');
    if (e.target === m) closeUserLogoutModal();
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeUserLogoutModal();
});
</script>
<?php endif; ?>