<?php
// functions.php
// Functions used by login.php and signup.php.
// The validate functions return "" if the input is okay, or an error message if not.

// Import: loads the database connection, settings, and starts the session.
// I used require_once because the system can't work without db.php.
require_once __DIR__ . '/db.php';

// Replaces the special characters in the text so user input can't break the HTML.
function escape($text)
{
    $text = str_replace("&", "&amp;", $text);
    $text = str_replace("<", "&lt;", $text);
    $text = str_replace(">", "&gt;", $text);
    $text = str_replace('"', "&quot;", $text);
    return $text;
}

// Username must not be empty, must be 3 to 20 characters, and has no spaces.
function validateUsername($username)
{
    if (strlen($username) === 0) {
        return "Please enter a username.";
    } elseif (strlen($username) < 3 || strlen($username) > 20) {
        return "Username must be 3 to 20 characters long.";
    } elseif (strpos($username, " ") !== false) {
        return "Username cannot contain spaces.";
    } else {
        return "";
    }
}

// Checks the email format by hand: one "@", something before it, and a domain with a dot.
function validateEmail($email)
{
    if (strlen($email) === 0) {
        return "Please enter your email.";
    }
    $parts = explode("@", $email);   // example: "juan@mail.com" becomes ["juan", "mail.com"]
    if (count($parts) !== 2 || strlen($parts[0]) === 0) {
        return "Email must look like name@example.com.";
    } elseif (strpos($email, " ") !== false) {
        return "Email cannot contain spaces.";
    } elseif (
        strpos($parts[1], ".") === false
        || substr($parts[1], 0, 1) === "."
        || substr($parts[1], -1) === "."
    ) {
        return "Email needs a valid domain, like example.com.";
    } else {
        return "";
    }
}

// Password must not be empty and must have at least 8 characters.
function validatePassword($password)
{
    if (strlen($password) === 0) {
        return "Please enter a password.";
    } elseif (strlen($password) < 8) {
        return "Password must be at least 8 characters.";
    } else {
        return "";
    }
}

// Checks that the confirm password is not empty and is the same as the password.
function validateConfirm($password, $confirm)
{
    if (strlen($confirm) === 0) {
        return "Please confirm your password.";
    } elseif ($password !== $confirm) {
        return "Passwords do not match.";
    } else {
        return "";
    }
}

// ---------------------------------------------------------
// Account functions
// The accounts are saved in the "users" table of the MySQL database (connection: $pdo from db.php).
// This way they are still there after the session ends or the browser is closed.
// ---------------------------------------------------------

// Finds an account using the email. The staff and the customers are both in the users table.
// Returns the account array, or null if there is no match.
function findAccount($email)
{
    /** @var PDO $pdo */
    global $pdo;
    $email = strtolower($email);

    // Prepared statement: the ? is filled in by execute(), so the email can't break the SQL query.
    $stmt = $pdo->prepare("SELECT user_id, username, email, password, role FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $account = $stmt->fetch();

    return $account ? $account : null;
}

// Saves a new customer account. The password is hashed so it is not saved as plain text.
// Returns true if the account was saved, false if it could not be saved.
function registerAccount($username, $email, $password)
{
    /** @var PDO $pdo */
    global $pdo;
    try {
        // The role is always 'customer' here. It is set by the system and never taken from the form.
        $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'customer')");
        return $stmt->execute([
            $username,
            strtolower($email),
            password_hash($password, PASSWORD_DEFAULT)
        ]);
    } catch (PDOException $e) {
        // Example: the same email was saved at the same time (the email column is UNIQUE).
        return false;
    }
}

// Logs the user in by saving their user id, username, email, and role in the session.
// session_regenerate_id() gives a new session id after login for safety.
function loginUser($account)
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'user_id' => $account['user_id'],
        'username' => $account['username'],
        'email' => $account['email'],
        'role' => $account['role'] ?? 'customer'
    ];
}

// Gives the password a score, then returns Weak, Medium, or Strong.
// One point each for: 8+ characters, 12+ characters, has a number,
// has lowercase and uppercase, and has a special character.
function getPasswordStrength($password)
{
    $score = 0;
    if (strlen($password) >= 8) {
        $score++;
    }
    if (strlen($password) >= 12) {
        $score++;
    }
    if (preg_match('/[0-9]/', $password)) {
        $score++;
    }
    if (preg_match('/[a-z]/', $password) && preg_match('/[A-Z]/', $password)) {
        $score++;
    }
    if (preg_match('/[^A-Za-z0-9]/', $password)) {
        $score++;
    }

    switch ($score) {
        case 5:
        case 4:
            return "Strong";
        case 3:
        case 2:
            return "Medium";
        default:
            return "Weak";
    }
}

// ---------------------------------------------------------
// Login functions
// ---------------------------------------------------------

// Returns a greeting based on the current hour (morning, afternoon, or evening).
function getGreeting()
{
    $hour = (int) date("G");   // hour in 24-hour format, 0 to 23
    if ($hour < 12) {
        return "Good morning";
    } elseif ($hour < 18) {
        return "Good afternoon";
    } else {
        return "Good evening";
    }
}

// Saves every login try in the login_attempts table, even if the email does not exist.
// $success is true for a correct login and false for a wrong one.
function recordAttempt($email, $success)
{
    /** @var PDO $pdo */
    global $pdo;
    $stmt = $pdo->prepare(
        "INSERT INTO login_attempts (email, ip_address, is_successful, attempted_at) VALUES (?, ?, ?, ?)"
    );
    $stmt->execute([
        strtolower($email),
        $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        $success ? 1 : 0,
        date('Y-m-d H:i:s')   // uses the PHP time (Manila) so it matches time() in the checks below
    ]);
}

// Counts the wrong attempts after the last successful login of this email.
// Also gives the time of the last wrong attempt. Returns an array with "total" and "last_try".
function getFailures($email)
{
    /** @var PDO $pdo */
    global $pdo;
    $email = strtolower($email);
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total, MAX(attempted_at) AS last_try
         FROM login_attempts
         WHERE email = ? AND is_successful = 0
           AND attempted_at > COALESCE(
               (SELECT MAX(attempted_at) FROM login_attempts WHERE email = ? AND is_successful = 1),
               '1970-01-01 00:00:00')"
    );
    $stmt->execute([$email, $email]);
    return $stmt->fetch();
}

// Returns true if the user is still locked out because of too many wrong attempts.
// Every 3rd wrong attempt starts a lockout. After the waiting time, the user gets 3 new tries.
function isLockedOut($email)
{
    $failures = getFailures($email);

    // total % MAX_ATTEMPTS is 0 on the 3rd, 6th, 9th... wrong attempt (the ones that start a lockout).
    if ($failures['total'] == 0 || $failures['total'] % MAX_ATTEMPTS !== 0) {
        return false;
    }
    // Locked only while the last wrong attempt is still within the lockout time.
    return (time() - strtotime($failures['last_try'])) < LOCKOUT_SECONDS;
}

// Returns how many seconds are left before the user can try again.
function secondsLeft($email)
{
    $failures = getFailures($email);
    if ($failures['last_try'] === null) {
        return 0;
    }
    return max(0, LOCKOUT_SECONDS - (time() - strtotime($failures['last_try'])));
}

// Returns how many wrong attempts are left before the lockout.
function attemptsLeft($email)
{
    $failures = getFailures($email);
    return MAX_ATTEMPTS - ($failures['total'] % MAX_ATTEMPTS);
}



// ---------------------------------------------------------
// CSRF protection
// One random token per session. Pages print it (<meta name="csrf">) and the JavaScript sends it back with
// every request that changes data. The PHP file that receives the request compares it with the session copy.
// The staff pages use the same $_SESSION['csrf'] key.
// ---------------------------------------------------------

// Returns the CSRF token of this session. It is created the first time it is needed.
function csrfToken()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

// Returns true if the token sent by the browser matches the token of this session.
function csrfTokenIsValid($token)
{
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

// Logs the user out by clearing the session data, deleting the session cookie, and destroying the session.
function logoutUser()
{
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

// Returns true if there is a user logged in.
function isLoggedIn()
{
    return isset($_SESSION['user']);
}


// Returns the role of the logged-in user: "staff" or "customer". If nobody is logged in, it returns "guest".
function getRole()
{
    return $_SESSION['user']['role'] ?? "guest";
}

// For protected pages: put this at the top of the page.
// If the visitor's role is not the one needed, they are sent back to login.php.
function requireRole($role)
{
    if (getRole() !== $role) {
        header("Location: login.php");
        exit;
    }
}

// Returns which page the user goes to after logging in, depending on the role.
function getHomePage($role)
{
    switch ($role) {
        case "staff":
            return "staff-orders.php";   // staff goes to the staff page
        default:
            return "index.php";             // customers go to the home page
    }
}