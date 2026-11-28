
<?php
// config.php
// Settings for the login and sign-up system. This is loaded by includes/functions.php,
// so any page that imports functions.php also gets these settings.

// Start the session only if there is none yet. session_status() checks this so
// we don't call session_start() twice and get a warning.
// The session keeps the logged-in user and other temporary session data.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
} // this checks if a session has already been started


// Timezone is set to Manila so the date and time of the orders is correct.
date_default_timezone_set('Asia/Manila');

// Constants for the login attempt limiter. They never change while the program runs.
define('MAX_ATTEMPTS', 3);       // wrong passwords allowed before the lockout
define('LOCKOUT_SECONDS', 30);   // seconds the user has to wait when locked out

// Staff accounts are added directly to the users table by the database administrator.

// Database (XAMPP defaults: user "root", no password)
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PORT', 3306);
define('DB_PASS', '');
define('DB_NAME', 'dejabrew');
