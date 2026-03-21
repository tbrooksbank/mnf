<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();
$errors  = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_player'])) {
        $name = trim($_POST['name'] ?? '');
        if (empty($name)) {
            $errors[] = 'Player name is required.';
        } else {
            try {
                $db->prepare("INSERT INTO players (name) VALUES (?)")->execute([$name]);
                $success = "Player '" . htmlspecialchars($name) . "' added.";
            } catch (PDOException $e) {
                $errors[] = "'" . htmlspecialchars($name) . "' already exists.";
            }
        }
    } elseif (isset($_POST['delete_player'])) {
        $id = (int)($_POST['player_id'] ?? 0);
        if ($id > 0) {
            $db->prepare("DELETE FROM players WHERE id = ?")->execute([$id]);
            $success = 'Player removed.';
        }
    }
}

$players = $db->query("SELECT id, name FROM players ORDER BY name")->fetchAll();

render_header('Manage Players', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Manage Players</h1>
    <a href="/admin/" class="back-link">&larr; Back to dashboard</a>

    <?php if ($success): ?>
    <div class="alert alert-success"><?= $success ?></div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <?php foreach ($errors as $e): ?><p><?= $e ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="admin-section">
        <h2>Add Player</h2>
        <form method="post" class="admin-form admin-form--inline">
            <div class="form-group">
                <label for="name">Player Name</label>
                <input type="text" id="name" name="name" placeholder="Enter player name" required>
            </div>
            <button type="submit" name="add_player" class="btn btn-primary">Add Player</button>
        </form>
    </div>

    <div class="admin-section">
        <h2>Players (<?= count($players) ?>)</h2>
        <?php if (empty($players)): ?>
        <p class="empty-state">No players yet.</p>
        <?php else: ?>
        <ul class="player-admin-list">
            <?php foreach ($players as $p): ?>
            <li class="player-admin-item">
                <span><?= htmlspecialchars($p['name']) ?></span>
                <form method="post" style="display:inline"
                      onsubmit="return confirm('Remove <?= htmlspecialchars(addslashes($p['name'])) ?>?')">
                    <input type="hidden" name="player_id" value="<?= $p['id'] ?>">
                    <button type="submit" name="delete_player" class="btn btn-danger btn-sm">Remove</button>
                </form>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>
<?php render_footer(); ?>
