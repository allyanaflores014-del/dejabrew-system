<?php
require_once __DIR__ . '/includes/functions.php';
requireRole('customer');

global $pdo;

$userId = (int) ($_SESSION['user']['user_id'] ?? 0);
if ($userId <= 0) {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['profile_csrf'])) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}

$successMessage = '';
$errorMessage = '';
$activeTab = 'profile';
$fieldErrors = ['username' => '', 'email' => '', 'current_password' => '', 'new_password' => '', 'confirm_password' => ''];

$stmt = $pdo->prepare("SELECT user_id, username, email, role, created_at, password FROM users WHERE user_id = ? AND role = 'customer' LIMIT 1");
$stmt->execute([$userId]);
$account = $stmt->fetch();

if (!$account) {
    logoutUser();
    header('Location: login.php');
    exit;
}

if (isset($_SESSION['customer_profile_flash'])) {
    $successMessage = $_SESSION['customer_profile_flash'];
    unset($_SESSION['customer_profile_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['profile_csrf'], $token)) {
        $errorMessage = 'Your session expired. Please refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'update_profile') {
            $activeTab = 'profile';
            $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
            $email = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
            $fieldErrors['username'] = validateUsername($username);
            $fieldErrors['email'] = validateEmail($email);
            if ($fieldErrors['email'] === '' && strlen($email) > 100) {
                $fieldErrors['email'] = 'Email must not exceed 100 characters.';
            }

            if ($fieldErrors['username'] === '' && $fieldErrors['email'] === '') {
                $check = $pdo->prepare("SELECT user_id FROM users WHERE (username = ? OR email = ?) AND user_id <> ? LIMIT 1");
                $check->execute([$username, $email, $userId]);
                if ($check->fetch()) {
                    $fieldErrors['username'] = 'That username or email address is already being used.';
                    $fieldErrors['email'] = 'That username or email address is already being used.';
                }
            }

            if ($fieldErrors['username'] === '' && $fieldErrors['email'] === '') {
                if ($username === $account['username'] && $email === $account['email']) {
                    $errorMessage = 'No changes to save.';
                } else {
                    try {
                        $update = $pdo->prepare("UPDATE users SET username = ?, email = ? WHERE user_id = ? AND role = 'customer'");
                        $update->execute([$username, $email, $userId]);
                        $_SESSION['user']['username'] = $username;
                        $_SESSION['user']['email'] = $email;
                        $_SESSION['customer_profile_flash'] = 'Your profile information was updated.';
                        header('Location: profile.php#profile-info-title');
                        exit;
                    } catch (PDOException $e) {
                        $errorMessage = 'Unable to update your profile. Please try again.';
                    }
                }
            }
        } elseif ($action === 'change_password') {
            $activeTab = 'password';
            $currentPassword = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
            $newPassword = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
            $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

            if ($currentPassword === '') {
                $fieldErrors['current_password'] = 'Please enter your current password.';
            } elseif (!password_verify($currentPassword, $account['password'])) {
                $fieldErrors['current_password'] = 'Current password is incorrect.';
            }
            $fieldErrors['new_password'] = validatePassword($newPassword);
            if ($fieldErrors['new_password'] === '' && $fieldErrors['current_password'] === '' && $newPassword === $currentPassword) {
                $fieldErrors['new_password'] = 'New password must be different from your current password.';
            }
            $fieldErrors['confirm_password'] = validateConfirm($newPassword, $confirmPassword);

            if (count(array_filter($fieldErrors)) > 0) {
                // Password errors are displayed below the matching fields.
            } else {
                try {
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $update = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ? AND role = 'customer'");
                    $update->execute([$newHash, $userId]);
                    session_regenerate_id(true);
                    $_SESSION['customer_profile_flash'] = 'Your password was changed successfully.';
                    header('Location: profile.php#profile-password-title');
                    exit;
                } catch (PDOException $e) {
                    $errorMessage = 'Unable to change your password. Please try again.';
                }
            }
        } else {
            $errorMessage = 'Invalid form request.';
        }
    }
}

$initials = strtoupper(substr($account['username'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Profile | DejaBrew</title>
    <link rel="icon" type="image/png" href="assets/db-logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/profile.css">
</head>

<body class="profile-body">
    <?php include __DIR__ . '/includes/header.php'; ?>

    <main class="profile-page">
        <a class="profile-back" href="index.php">← Back to Home</a>
        <header class="profile-heading">
            <p class="profile-eyebrow">YOUR DEJABREW ACCOUNT</p>
            <h1>My Profile</h1>
            <p>Manage your personal information and account security.</p>
        </header>


        <div class="profile-layout">
            <aside class="profile-summary">
                <div class="profile-avatar"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
                <h2><?= htmlspecialchars($account['username'], ENT_QUOTES, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars($account['email'], ENT_QUOTES, 'UTF-8') ?></p>
                <span class="profile-role">Customer</span>
                <div class="profile-summary__meta">
                    <span>Member since</span>
                    <strong><?= !empty($account['created_at']) ? date('F Y', strtotime($account['created_at'])) : 'DejaBrew member' ?></strong>
                </div>
                <a href="receipt.php" class="profile-orders-link">View My Orders →</a>
            </aside>

            <section class="profile-panels">
                <section class="profile-panel" aria-labelledby="profile-info-title">
                    <div class="profile-panel__heading">
                        <div>
                            <h2 id="profile-info-title">Personal Information</h2>
                            <p>Update the details associated with your account.</p>
                        </div>
                    </div>
                    <form method="post" action="profile.php" class="profile-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['profile_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="update_profile">
                        <label for="username">Username</label>
                        <input id="username" name="username" type="text" minlength="3" maxlength="20" required value="<?= htmlspecialchars(isset($_POST['username']) && is_string($_POST['username']) ? $_POST['username'] : $account['username'], ENT_QUOTES, 'UTF-8') ?>" <?= $fieldErrors['username'] !== '' ? 'aria-invalid="true" aria-describedby="username-error"' : '' ?>>
                        <?php if ($fieldErrors['username'] !== ''): ?><p class="field-error" id="username-error"><?= htmlspecialchars($fieldErrors['username'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                        <label for="email">Email Address</label>
                        <input id="email" name="email" type="email" maxlength="100" required value="<?= htmlspecialchars(isset($_POST['email']) && is_string($_POST['email']) ? $_POST['email'] : $account['email'], ENT_QUOTES, 'UTF-8') ?>" <?= $fieldErrors['email'] !== '' ? 'aria-invalid="true" aria-describedby="email-error"' : '' ?>>
                        <?php if ($fieldErrors['email'] !== ''): ?><p class="field-error" id="email-error"><?= htmlspecialchars($fieldErrors['email'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                        <button type="submit" class="profile-button">Save Changes</button>
                    </form>
                </section>

                <section class="profile-panel" aria-labelledby="profile-password-title">
                    <div class="profile-panel__heading">
                        <div>
                            <h2 id="profile-password-title">Change Password</h2>
                            <p>Choose a password you don't use elsewhere.</p>
                        </div>
                    </div>
                    <form method="post" action="profile.php" class="profile-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['profile_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="change_password">
                        <label for="current_password">Current Password</label>
                        <input id="current_password" name="current_password" type="password" autocomplete="current-password" required <?= $fieldErrors['current_password'] !== '' ? 'aria-invalid="true" aria-describedby="current-password-error"' : '' ?>>
                        <?php if ($fieldErrors['current_password'] !== ''): ?><p class="field-error" id="current-password-error"><?= htmlspecialchars($fieldErrors['current_password'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                        <label for="new_password">New Password</label>
                        <input id="new_password" name="new_password" type="password" minlength="8" autocomplete="new-password" required <?= $fieldErrors['new_password'] !== '' ? 'aria-invalid="true" aria-describedby="new-password-error"' : '' ?>>
                        <?php if ($fieldErrors['new_password'] !== ''): ?><p class="field-error" id="new-password-error"><?= htmlspecialchars($fieldErrors['new_password'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                        <label for="confirm_password">Confirm New Password</label>
                        <input id="confirm_password" name="confirm_password" type="password" minlength="8" autocomplete="new-password" required <?= $fieldErrors['confirm_password'] !== '' ? 'aria-invalid="true" aria-describedby="confirm-password-error"' : '' ?>>
                        <?php if ($fieldErrors['confirm_password'] !== ''): ?><p class="field-error" id="confirm-password-error"><?= htmlspecialchars($fieldErrors['confirm_password'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                        <button type="submit" class="profile-button profile-button--secondary">Update Password</button>
                    </form>
                </section>
            </section>
        </div>
    </main>
    <?php if ($successMessage !== '' || $errorMessage !== ''): ?>
        <div class="profile-toast <?= $errorMessage !== '' ? 'is-error' : 'is-success' ?>" role="<?= $errorMessage !== '' ? 'alert' : 'status' ?>" aria-live="polite"><?= htmlspecialchars($errorMessage !== '' ? $errorMessage : $successMessage, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <script src="js/profile-notifications.js"></script>
</body>

</html>
