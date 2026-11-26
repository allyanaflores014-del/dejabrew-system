<?php
// staff-profile.php
// My Profile page. Only staff accounts can open this page.
// The staff can see their account info, edit their own username and email, and change their own password.

// Import: functions.php starts the session, connects to the database ($pdo),
// and has escape(), the validate functions, requireRole(), and logoutUser().
require_once __DIR__ . '/includes/functions.php';

// If the visitor is not a staff account, they are sent back to login.php.
requireRole('staff');

// The account being edited ALWAYS comes from the session.
// The user id is never taken from the form, so a staff member can't edit another user's account.
$userId = (int) ($_SESSION['user']['user_id'] ?? 0);

// Load the current account from the database.
$stmt = $pdo->prepare("SELECT user_id, username, email, password, role, created_at FROM users WHERE user_id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

// The account was deleted or is not staff anymore: sign out for safety.
if (!$user || $user['role'] !== 'staff') {
    logoutUser();
    header("Location: login.php");
    exit;
}

// Token that both forms must send back (blocks fake requests from other websites).
// It is the same session token that staff-menu.php uses.
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// Returns a posted value as text. If it is missing or is not text (like an array), it returns "".
function postText($key)
{
    return (isset($_POST[$key]) && is_string($_POST[$key])) ? $_POST[$key] : '';
}

// Shows a success / error / info box. $message is null or an array with "type" and "text".
function renderAlert($message)
{
    if ($message === null) {
        return;
    }

    $role = ($message['type'] === 'error') ? 'alert' : 'status';
    echo '<div class="profile-alert is-' . escape($message['type']) . '" role="' . $role . '">'
        . escape($message['text']) . '</div>';
}

// One message box for each form, and one error text for each field.
$messages = ['profile' => null, 'password' => null];
$errors = [
    'username' => '',
    'email' => '',
    'current_password' => '',
    'new_password' => '',
    'confirm_password' => ''
];

// What the edit form shows. It starts with the saved values.
$username = $user['username'];
$email = $user['email'];

// A success message saved before the redirect (see "Post/Redirect/Get" below).
if (isset($_SESSION['profile_flash'])) {
    $flash = $_SESSION['profile_flash'];
    unset($_SESSION['profile_flash']);

    if (isset($messages[$flash['form']])) {
        $messages[$flash['form']] = ['type' => 'success', 'text' => $flash['text']];
    }
}

// ---------------------------------------------------------
// Form handling
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = postText('form');   // "profile" or "password"

    if ($form !== 'profile' && $form !== 'password') {
        // Unknown form: do nothing.

    } elseif (!hash_equals($_SESSION['csrf'], postText('csrf'))) {
        $messages[$form] = ['type' => 'error', 'text' => 'Your session expired. Please try again.'];

    } elseif ($form === 'profile') {
        // ----- Edit Profile -----
        $username = trim(postText('username'));
        $email = strtolower(trim(postText('email')));   // emails are saved in lowercase, like in signup

        // Same rules as signup (functions.php), plus the column length of the email.
        $errors['username'] = validateUsername($username);
        $errors['email'] = validateEmail($email);

        if ($errors['email'] === '' && strlen($email) > 100) {
            $errors['email'] = 'Email must be 100 characters or less.';
        }

        // Duplicate check: another account (user_id different from mine) must not have the same value.
        if ($errors['username'] === '' && $errors['email'] === '') {
            $stmt = $pdo->prepare("SELECT user_id FROM users WHERE username = ? AND user_id <> ?");
            $stmt->execute([$username, $userId]);

            if ($stmt->fetch()) {
                $errors['username'] = 'That username is already taken.';
            }

            $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ? AND user_id <> ?");
            $stmt->execute([$email, $userId]);

            if ($stmt->fetch()) {
                $errors['email'] = 'That email is already registered.';
            }
        }

        if ($errors['username'] !== '' || $errors['email'] !== '') {
            // Field-specific errors are shown below their inputs.

        } elseif ($username === $user['username'] && $email === $user['email']) {
            $messages['profile'] = ['type' => 'info', 'text' => 'No changes to save.'];

        } else {
            try {
                $stmt = $pdo->prepare("UPDATE users SET username = ?, email = ? WHERE user_id = ?");
                $stmt->execute([$username, $email, $userId]);

                // Update the session so the sidebar and the greeting show the new values.
                $_SESSION['user']['username'] = $username;
                $_SESSION['user']['email'] = $email;

                // Post/Redirect/Get: redirect so that refreshing the page doesn't send the form again.
                $_SESSION['profile_flash'] = ['form' => 'profile', 'text' => 'Your profile was updated.'];
                header("Location: staff-profile.php#edit-profile");
                exit;
            } catch (PDOException $e) {
                // Example: someone else took the same username or email a moment ago (the columns are UNIQUE).
                $messages['profile'] = ['type' => 'error', 'text' => 'Could not save your changes. The username or email may already be in use.'];
            }
        }

    } else {
        // ----- Change Password -----
        $currentPassword = postText('current_password');
        $newPassword = postText('new_password');
        $confirmPassword = postText('confirm_password');

        // The current password is checked against the hash saved in the database.
        if ($currentPassword === '') {
            $errors['current_password'] = 'Please enter your current password.';
        } elseif (!password_verify($currentPassword, $user['password'])) {
            $errors['current_password'] = 'Current password is incorrect.';
        }

        $errors['new_password'] = validatePassword($newPassword);

        if ($errors['new_password'] === '' && $errors['current_password'] === '' && $newPassword === $currentPassword) {
            $errors['new_password'] = 'New password must be different from your current password.';
        }

        $errors['confirm_password'] = validateConfirm($newPassword, $confirmPassword);

        if ($errors['current_password'] !== '' || $errors['new_password'] !== '' || $errors['confirm_password'] !== '') {
            // Field-specific errors are shown below their inputs.
        } else {
            try {
                // The new password is hashed. It is never saved as plain text.
                $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);

                // New session id after a password change, for safety.
                session_regenerate_id(true);

                $_SESSION['profile_flash'] = ['form' => 'password', 'text' => 'Your password was changed.'];
                header("Location: staff-profile.php#change-password");
                exit;
            } catch (PDOException $e) {
                $messages['password'] = ['type' => 'error', 'text' => 'Could not change your password. Please try again.'];
            }
        }
    }
}

// ---------------------------------------------------------
// Values for the page
// ---------------------------------------------------------
// First letter of the username, shown in the avatar circle (preg_match with /u also works for non-English letters).
$initial = preg_match('/./u', $user['username'], $firstLetter) ? strtoupper($firstLetter[0]) : 'S';

$createdAt = !empty($user['created_at']) ? date('F j, Y', strtotime($user['created_at'])) : 'Not available';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>DejaBrew | My Profile</title>
    <link rel="icon" type="image/png" href="assets/db-logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

    <!-- Shared staff layout (sidebar, colors) is from staff-orders.css -->
    <link rel="stylesheet" href="css/staff-orders.css">
    <link rel="stylesheet" href="css/staff-profile.css">
</head>

<body class="staff-body">
    <div class="staff-shell">
        <?php include __DIR__ . '/includes/staff-sidebar.php'; ?>

        <main class="staff-main">
            <section class="profile-section">
                <div class="profile-heading">
                    <h1>My Profile</h1>
                    <p class="profile-subtitle">View your account details and keep them up to date.</p>
                </div>

                <!-- Account summary -->
                <div class="profile-card profile-summary">
                    <div class="profile-summary-top">
                        <div class="profile-avatar" aria-hidden="true"><?= escape($initial) ?></div>
                        <div class="profile-identity">
                            <h2><?= escape($user['username']) ?></h2>
                            <p class="profile-email"><?= escape($user['email']) ?></p>
                            <span class="role-badge"><?= escape(ucfirst($user['role'])) ?></span>
                        </div>
                    </div>

                    <dl class="profile-details">
                        <div>
                            <dt>Username</dt>
                            <dd><?= escape($user['username']) ?></dd>
                        </div>
                        <div>
                            <dt>Email</dt>
                            <dd><?= escape($user['email']) ?></dd>
                        </div>
                        <div>
                            <dt>Role</dt>
                            <dd><?= escape(ucfirst($user['role'])) ?></dd>
                        </div>
                        <div>
                            <dt>Member since</dt>
                            <dd><?= escape($createdAt) ?></dd>
                        </div>
                    </dl>
                </div>

                <div class="profile-grid">
                    <!-- Edit Profile -->
                    <section class="profile-card" id="edit-profile" aria-labelledby="edit-profile-title">
                        <h2 id="edit-profile-title">Edit Profile</h2>
                        <p class="card-note">Update your username and email address.</p>

                        <form method="post" action="staff-profile.php#edit-profile" novalidate>
                            <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
                            <input type="hidden" name="form" value="profile">

                            <div class="field">
                                <label for="username">Username</label>
                                <input type="text" id="username" name="username" value="<?= escape($username) ?>"
                                    maxlength="20" autocomplete="username" required
                                    <?= $errors['username'] !== '' ? 'aria-invalid="true" aria-describedby="username-error"' : '' ?>>
                                <?php if ($errors['username'] !== ''): ?>
                                    <p class="field-error" id="username-error"><?= escape($errors['username']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="field">
                                <label for="email">Email address</label>
                                <input type="email" id="email" name="email" value="<?= escape($email) ?>"
                                    maxlength="100" autocomplete="email" required
                                    <?= $errors['email'] !== '' ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>>
                                <?php if ($errors['email'] !== ''): ?>
                                    <p class="field-error" id="email-error"><?= escape($errors['email']) ?></p>
                                <?php endif; ?>
                            </div>

                            <button type="submit" class="profile-btn">Save changes</button>
                        </form>
                    </section>

                    <!-- Change Password -->
                    <section class="profile-card" id="change-password" aria-labelledby="change-password-title">
                        <h2 id="change-password-title">Change Password</h2>
                        <p class="card-note">Use at least 8 characters.</p>

                        <form method="post" action="staff-profile.php#change-password" novalidate>
                            <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
                            <input type="hidden" name="form" value="password">

                            <div class="field">
                                <label for="current-password">Current password</label>
                                <input type="password" id="current-password" name="current_password"
                                    autocomplete="current-password" required
                                    <?= $errors['current_password'] !== '' ? 'aria-invalid="true" aria-describedby="current-password-error"' : '' ?>>
                                <?php if ($errors['current_password'] !== ''): ?>
                                    <p class="field-error" id="current-password-error"><?= escape($errors['current_password']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="field">
                                <label for="new-password">New password</label>
                                <input type="password" id="new-password" name="new_password"
                                    autocomplete="new-password" required
                                    <?= $errors['new_password'] !== '' ? 'aria-invalid="true" aria-describedby="new-password-error"' : '' ?>>
                                <?php if ($errors['new_password'] !== ''): ?>
                                    <p class="field-error" id="new-password-error"><?= escape($errors['new_password']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="field">
                                <label for="confirm-password">Confirm new password</label>
                                <input type="password" id="confirm-password" name="confirm_password"
                                    autocomplete="new-password" required
                                    <?= $errors['confirm_password'] !== '' ? 'aria-invalid="true" aria-describedby="confirm-password-error"' : '' ?>>
                                <?php if ($errors['confirm_password'] !== ''): ?>
                                    <p class="field-error" id="confirm-password-error"><?= escape($errors['confirm_password']) ?></p>
                                <?php endif; ?>
                            </div>

                            <button type="submit" class="profile-btn">Update password</button>
                        </form>
                    </section>
                </div>
            </section>
        </main>
    </div>

    <?php if ($messages['profile'] !== null || $messages['password'] !== null): ?>
        <div class="profile-toast is-<?= escape($messages['profile']['type'] ?? $messages['password']['type']) ?>"
            role="status" aria-live="polite">
            <?= escape($messages['profile']['text'] ?? $messages['password']['text']) ?>
        </div>
    <?php endif; ?>

    <script src="js/profile-notifications.js"></script>
    <script src="js/staff-profile.js"></script>
</body>

</html>
