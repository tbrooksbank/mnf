<?php

function render_header(string $title = 'MNF', string $active = ''): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $is_admin = !empty($_SESSION['admin']);
    $nav_items = [
        'Results'    => '/results.php',
        'Table'      => '/table.php',
        'Team Sheet' => '/teamsheet.php',
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?> — MNF</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="stylesheet" href="/css/styles.css">
</head>
<body>
<nav class="navbar">
    <span class="nav-brand">MNF</span>
    <button class="hamburger" id="hamburger" aria-label="Toggle menu">
        <span class="hamburger-box">
            <span class="hamburger-inner"></span>
        </span>
    </button>
    <div class="nav-menu" id="nav-menu">
        <div class="nav-left">
            <?php foreach ($nav_items as $label => $href): ?>
            <a href="<?= $href ?>" class="nav-link<?= $active === $label ? ' nav-link--active' : '' ?>"><?= $label ?></a>
            <?php endforeach; ?>
        </div>
        <div class="nav-right">
            <?php if ($is_admin): ?>
            <a href="/admin/" class="nav-link<?= $active === 'Admin' ? ' nav-link--active' : '' ?>">Admin</a>
            <a href="/logout.php" class="nav-link">Logout</a>
            <?php else: ?>
            <a href="/login.php" class="nav-link">Admin</a>
            <?php endif; ?>
        </div>
    </div>
</nav>
<main class="main-content">
    <?php
}

function render_footer(): void {
    ?>
</main>
<footer class="footer">
    <p>MNF &copy; <?= date('Y') ?></p>
</footer>
<script>
    const hamburger = document.getElementById('hamburger');
    const navMenu = document.getElementById('nav-menu');
    hamburger.addEventListener('click', () => {
        navMenu.classList.toggle('is-open');
    });
</script>
</body>
</html>
    <?php
}
