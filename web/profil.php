<?php
session_start();
require_once 'db.php';
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

if (isset($_POST['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit();
}

$username = $_SESSION['user'] ?? 'Unknown';
$error = '';
$success = '';

function changepassword($username, $db, $new_password, $old_password)
{
    $stms = $db->prepare("SELECT * FROM users WHERE username = ?");
    $stms->bind_param('s', $username);
    $stms->execute();
    $result = $stms->get_result();

    $userinfo = $result->fetch_assoc();

    if (!$userinfo || !password_verify($old_password, $userinfo['password'])) {
        return 'Old password does not match.';
    }

    if (strlen($new_password) < 7) {
        return 'New password must be at least 7 characters.';
    }

    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
    $stms = $db->prepare("UPDATE users SET password = ? WHERE username = ?");
    $stms->bind_param('ss', $hashed, $username);
    if ($stms->execute()) {
        return true;
    }

    return 'Unable to update password. Please try again later.';
}

$old_password = $_POST['old_password'] ?? '';
$new_password = $_POST['new_password'] ?? '';

if (!empty($old_password) && !empty($new_password)) {
    $result = changepassword($username, $db, $new_password, $old_password);
    if ($result === true) {
        $success = 'Password updated successfully.';
    } else {
        $error = $result;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=4">
    <title>Profil | claimedresell</title>
</head>

<body>
    <header class="site-header">
        <nav class="primary-navbar">
            <a class="logo" href="index.html">claimedresell</a>
            <ul class="navbar-wrapper">
                <?php require_once __DIR__ . '/nav.php'; nav_links(); ?>
            </ul>
        </nav>
    </header>

    <main class="profile-shell">
        <section class="profile-card">
            <div class="profile-head">
                <span class="eyebrow">Your account</span>
                <h1><?php echo htmlspecialchars($username); ?></h1>
                <p>Manage your claimedresell account and update your password securely.</p>
            </div>

            <?php if ($error): ?>
                <div class="alert error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <div class="profile-actions">
                <form method="POST" class="logout-form">
                    <button type="submit" name="logout" class="btn btn-secondary">Logout</button>
                </form>
            </div>

            <div class="popup is-visible">
                <h2>Reset password</h2>
                <form action="" method="POST" class="auth-form">
                    <label>Old Password</label>
                    <input type="password" name="old_password" placeholder="Current password">

                    <label>New Password</label>
                    <input type="password" name="new_password" placeholder="New password">

                    <button type="submit" class="btn btn-primary">Reset Password</button>
                </form>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <p>claimedresell © 2026</p>
    </footer>
</body>

</html>