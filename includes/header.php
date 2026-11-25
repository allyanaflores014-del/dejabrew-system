<!-- Menu button for phones (css/navbar-mobile.css and js/navbar-mobile.js).
     The link and script are in this file so every page that includes the header gets them. -->
<link rel="stylesheet" href="css/navbar-mobile.css">
<link rel="stylesheet" href="css/customer-account.css">
<script src="js/navbar-mobile.js" defer></script>
<script src="js/customer-account.js" defer></script>

<header class="navbar">
    <div class="navbar-inner">
        <a href="index.php" class="logo">DejaBrew</a>

        <!-- Hamburger button: it is hidden on desktop and only shows on phones -->
        <button type="button" class="nav-toggle" id="nav-toggle" aria-label="Open menu" aria-expanded="false"
            aria-controls="main-nav">
            <span class="nav-toggle__bar"></span>
            <span class="nav-toggle__bar"></span>
            <span class="nav-toggle__bar"></span>
        </button>

        <nav id="main-nav" aria-label="Main navigation">
            <ul class="nav-links">
                <li><a href="index.php#menu">Menu</a></li>
                <li><a href="receipt.php" class="activity-link">
                        My Activity
                        <span class="activity-count" id="activity-count" hidden>0</span>
                    </a>
                </li>
                <li>
                    <a href="cart.php" class="icon-link cart-link" aria-label="Cart">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="9" cy="20" r="1.4" />
                            <circle cx="18" cy="20" r="1.4" />
                            <path d="M2 3h3l2.7 12.4a1 1 0 0 0 1 .8h8.8a1 1 0 0 0 1-.8L20.5 7H6" />
                        </svg>
                        <!-- Number of items; JavaScript shows it once something is added -->
                        <span class="cart-count" id="cart-count" hidden>0</span>
                    </a>
                </li>
                <li class="account-menu">
                    <?php if (isLoggedIn() && getRole() === 'customer'): ?>
                        <button type="button" class="account-trigger" id="account-trigger"
                            aria-expanded="false" aria-controls="account-dropdown">
                            <span class="account-trigger__icon" aria-hidden="true">
                                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="8" r="3.5" />
                                    <path d="M5 20a7 7 0 0 1 14 0" />
                                </svg>
                            </span>
                            <span class="account-trigger__text">
                                <strong><?= escape($_SESSION['user']['username'] ?? 'Account') ?></strong>
                                <small><?= escape($_SESSION['user']['email'] ?? '') ?></small>
                            </span>
                            <span class="account-trigger__chevron" aria-hidden="true">⌄</span>
                        </button>
                        <div class="account-dropdown" id="account-dropdown" hidden>
                            <a href="profile.php">
                                <span aria-hidden="true">♙</span> My Profile
                            </a>
                            <a href="receipt.php">
                                <span aria-hidden="true">▤</span> My Orders
                            </a>
                            <a href="logout.php" class="account-dropdown__logout">
                                <span aria-hidden="true">↪</span> Logout
                            </a>
                        </div>
                    <?php elseif (!isLoggedIn()): ?>
                        <a href="login.php">Sign In</a>
                    <?php endif; ?>
                </li>
            </ul>
        </nav>
    </div>
</header>