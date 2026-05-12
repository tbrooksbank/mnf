<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: /admin/players.php');
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    if ($name === '') {
        $errors[] = 'Player name is required.';
    } else {
        try {
            $db->prepare("UPDATE players SET name = ? WHERE id = ?")->execute([$name, $id]);
            header('Location: /admin/players.php?renamed=1');
            exit;
        } catch (PDOException $e) {
            $errors[] = "'" . htmlspecialchars($name) . "' is already taken.";
        }
    }
}

$stmt = $db->prepare("SELECT id, name FROM players WHERE id = ?");
$stmt->execute([$id]);
$player = $stmt->fetch();

if (!$player) {
    render_header('Player Not Found', 'Admin');
    ?>
    <div class="container">
        <h1 class="page-title">Player not found</h1>
        <a href="/admin/players.php" class="back-link">&larr; Back to players</a>
    </div>
    <?php
    render_footer();
    exit;
}

$current_name = $_SERVER['REQUEST_METHOD'] === 'POST' ? trim($_POST['name'] ?? '') : $player['name'];

render_header('Edit Player', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Edit Player</h1>
    <a href="/admin/players.php" class="back-link">&larr; Back to players</a>

    <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <?php foreach ($errors as $e): ?><p><?= $e ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <form method="post" class="admin-form">
        <div class="form-group">
            <label for="name">Name</label>
            <input type="text" id="name" name="name"
                   value="<?= htmlspecialchars($current_name) ?>" required autofocus>
        </div>
        <button type="submit" class="btn btn-primary">Save</button>
    </form>
</div>
<?php render_footer(); ?>
