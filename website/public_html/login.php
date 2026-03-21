<?php
session_start();
require_once __DIR__ . '/../config.php';

if (!empty($_SESSION['admin'])) {
    header('Location: /admin/');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    if (password_verify($password, ADMIN_PASSWORD_HASH)) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        header('Location: /admin/');
        exit;
    }
    $error = 'Incorrect password.';
}

require_once __DIR__ . '/includes/layout.php';
render_header('Login');
?>
<div class="container">
    <div class="login-box">
        <h1>Admin Login</h1>
        <?php if ($error): ?>
        <p class="alert alert-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>
        <form method="post" action="/login.php">
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary">Login</button>
        </form>
    </div>
</div>
<?php render_footer(); ?>
