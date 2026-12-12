<?php
session_start();
ini_set("session.gc_maxlifetime", 86400);
session_set_cookie_params(86400);
require_once 'db.php';
$error = '';

$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';

function login($username, $password, $conn)
{
    $stmt = $conn->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    $userinfo = $result->fetch_assoc();

    if ($userinfo['password'] && password_verify($password, $userinfo['password'])) {
        return true;
    } else {
        return false;
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (empty($username) || empty($password)) {
        $error = "Please enter both username and password.";
    } else {
        $result = login($username, $password, $db);
        if ($result !== true) {
            $error = "Invalid username or password.";
        } else {
            $_SESSION['user'] = $username;
            header("Location: index.php");
            exit();
        }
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
    <title>Login | claimedresell</title>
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

    <main class="auth-page">
        <div class="auth-card">
            <span class="eyebrow">Member login</span>
            <h1>Access exclusive Japanese handbag drops.</h1>
            <?php if ($error): ?>
                <div class="alert error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form action="login.php" method="POST" class="auth-form">
                <label>Username</label>
                <input type="text" name="username" value="<?php echo htmlspecialchars($username); ?>" placeholder="Username">

                <label>Password</label>
                <input type="password" name="password" placeholder="Password">

                <button type="submit" class="btn btn-primary">Login</button>
            </form>

            <p class="page-note">New here? <a href="register.php">Create an account</a>.</p>
        </div>
    </main>

    <footer class="site-footer">
        <p>claimedresell © 2026</p>
    </footer>
</body>

</html>