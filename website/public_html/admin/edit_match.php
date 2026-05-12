<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: /admin/edit_matches.php');
    exit;
}

$stmt = $db->prepare("SELECT * FROM matches WHERE id = ?");
$stmt->execute([$id]);
$match = $stmt->fetch();

if (!$match) {
    render_header('Edit Match', 'Admin');
    ?>
    <div class="container">
        <h1 class="page-title">Match not found</h1>
        <a href="/admin/edit_matches.php" class="back-link">&larr; Back to matches</a>
    </div>
    <?php
    render_footer();
    exit;
}

$players = $db->query("SELECT id, name FROM players ORDER BY name")->fetchAll();

$stmt = $db->prepare("SELECT player_id, team FROM match_players WHERE match_id = ?");
$stmt->execute([$id]);
$existing_bibs    = [];
$existing_colours = [];
foreach ($stmt->fetchAll() as $r) {
    if ($r['team'] === 'bibs') $existing_bibs[]    = (int)$r['player_id'];
    else                       $existing_colours[] = (int)$r['player_id'];
}

$errors = [];
$pre_bibs    = $existing_bibs;
$pre_colours = $existing_colours;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete') {
        $db->prepare("DELETE FROM matches WHERE id = ?")->execute([$id]);
        header('Location: /admin/edit_matches.php?deleted=1');
        exit;
    }

    $date            = trim($_POST['date'] ?? '');
    $bibs_goals      = (int)($_POST['bibs_goals'] ?? 0);
    $colours_goals   = (int)($_POST['colours_goals'] ?? 0);
    $railway_team    = $_POST['railway'] ?? '';
    $bibs_players    = $_POST['bibs_players'] ?? [];
    $colours_players = $_POST['colours_players'] ?? [];
    $pre_bibs        = array_map('intval', $bibs_players);
    $pre_colours     = array_map('intval', $colours_players);

    if (empty($date))                                    $errors[] = 'Date is required.';
    if ($bibs_goals < 0)                                 $errors[] = 'Bibs goals must be 0 or more.';
    if ($colours_goals < 0)                              $errors[] = 'Colours goals must be 0 or more.';
    if (!in_array($railway_team, ['bibs', 'colours']))   $errors[] = 'Select a railway end.';
    if (empty($bibs_players))                            $errors[] = 'Select at least one bibs player.';
    if (empty($colours_players))                         $errors[] = 'Select at least one colours player.';
    if (!empty(array_intersect($bibs_players, $colours_players))) $errors[] = 'A player cannot be on both teams.';

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $bibs_railway    = ($railway_team === 'bibs') ? 1 : 0;
            $colours_railway = ($railway_team === 'colours') ? 1 : 0;

            $stmt = $db->prepare("UPDATE matches SET date = ?, bibs_goals = ?, bibs_railway = ?, colours_goals = ?, colours_railway = ? WHERE id = ?");
            $stmt->execute([$date, $bibs_goals, $bibs_railway, $colours_goals, $colours_railway, $id]);

            $db->prepare("DELETE FROM match_players WHERE match_id = ?")->execute([$id]);

            $stmt = $db->prepare("INSERT INTO match_players (match_id, player_id, team) VALUES (?, ?, ?)");
            foreach ($bibs_players as $pid) {
                $stmt->execute([$id, (int)$pid, 'bibs']);
            }
            foreach ($colours_players as $pid) {
                $stmt->execute([$id, (int)$pid, 'colours']);
            }

            $db->commit();
            header('Location: /admin/edit_match.php?id=' . $id . '&saved=1');
            exit;
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

$form_date          = $_POST['date']          ?? $match['date'];
$form_bibs_goals    = $_POST['bibs_goals']    ?? $match['bibs_goals'];
$form_colours_goals = $_POST['colours_goals'] ?? $match['colours_goals'];
$form_railway       = $_POST['railway']       ?? ($match['bibs_railway'] ? 'bibs' : 'colours');

render_header('Edit Match', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Edit Match</h1>
    <a href="/admin/edit_matches.php" class="back-link">&larr; Back to matches</a>

    <?php if (isset($_GET['saved'])): ?>
    <div class="alert alert-success">Match updated.</div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>

    <form method="post" action="/admin/edit_match.php?id=<?= $id ?>" class="admin-form">
        <input type="hidden" name="action" value="save">

        <div class="form-group">
            <label for="date">Date</label>
            <input type="date" id="date" name="date" value="<?= htmlspecialchars($form_date) ?>" required>
        </div>

        <!-- Hidden inputs populated by JS on submit -->
        <div id="hidden-inputs"></div>

        <div class="picker-layout picker-layout--two-col">
            <!-- Bibs column -->
            <div class="picker-column" id="col-bibs">
                <div class="picker-header picker-header--bibs">
                    <span class="col-title">Bibs</span>
                    <label class="railway-label">
                        <input type="radio" name="railway" value="bibs"
                            <?= ($form_railway === 'bibs') ? 'checked' : '' ?>>
                        Railway end
                    </label>
                </div>
                <div class="player-chips" id="chips-bibs"></div>
                <div class="combobox-wrapper">
                    <input type="text" class="combobox-input" id="input-bibs"
                           placeholder="Search players…" autocomplete="off"
                           aria-label="Add player to Bibs" aria-autocomplete="list"
                           aria-controls="dropdown-bibs">
                    <ul class="combobox-dropdown" id="dropdown-bibs" role="listbox"></ul>
                </div>
            </div>

            <!-- Colours column -->
            <div class="picker-column" id="col-colours">
                <div class="picker-header picker-header--colours">
                    <span class="col-title">Colours</span>
                    <label class="railway-label">
                        <input type="radio" name="railway" value="colours"
                            <?= ($form_railway === 'colours') ? 'checked' : '' ?>>
                        Railway end
                    </label>
                </div>
                <div class="player-chips" id="chips-colours"></div>
                <div class="combobox-wrapper">
                    <input type="text" class="combobox-input" id="input-colours"
                           placeholder="Search players…" autocomplete="off"
                           aria-label="Add player to Colours" aria-autocomplete="list"
                           aria-controls="dropdown-colours">
                    <ul class="combobox-dropdown" id="dropdown-colours" role="listbox"></ul>
                </div>
            </div>
        </div>

        <div class="form-row form-row--two-col">
            <div class="form-group">
                <label for="bibs_goals">Bibs Goals</label>
                <input type="number" id="bibs_goals" name="bibs_goals" value="<?= (int)$form_bibs_goals ?>" min="0" required>
            </div>
            <div class="form-group">
                <label for="colours_goals">Colours Goals</label>
                <input type="number" id="colours_goals" name="colours_goals" value="<?= (int)$form_colours_goals ?>" min="0" required>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Save changes</button>
    </form>

    <form method="post" action="/admin/edit_match.php?id=<?= $id ?>" class="admin-form"
          onsubmit="return confirm('Delete this match? This cannot be undone.')"
          style="margin-top: var(--spacing-md);">
        <input type="hidden" name="action" value="delete">
        <button type="submit" class="btn btn-danger">Delete match</button>
    </form>
</div>

<script>
// ---------------------------------------------------------------------------
// Data from PHP
// ---------------------------------------------------------------------------
const ALL_PLAYERS = <?= json_encode(array_values(array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name']], $players))) ?>;

// ---------------------------------------------------------------------------
// State
// ---------------------------------------------------------------------------
const teams = {
    bibs:    new Set(<?= json_encode($pre_bibs) ?>),
    colours: new Set(<?= json_encode($pre_colours) ?>),
};

const comboState = {
    bibs:    { open: false, activeIndex: -1 },
    colours: { open: false, activeIndex: -1 },
};

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------
function getAvailablePlayers(query) {
    const q = query.trim().toLowerCase();
    return ALL_PLAYERS.filter(p => {
        if (teams.bibs.has(p.id) || teams.colours.has(p.id)) return false;
        return q === '' || p.name.toLowerCase().includes(q);
    });
}

function playerById(id) {
    return ALL_PLAYERS.find(p => p.id === id);
}

function escHtml(str) {
    return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// ---------------------------------------------------------------------------
// Render chips
// ---------------------------------------------------------------------------
function renderChips(col) {
    const container = document.getElementById('chips-' + col);
    container.innerHTML = '';
    for (const id of teams[col]) {
        const p = playerById(id);
        if (!p) continue;
        const chip = document.createElement('span');
        chip.className = 'player-chip player-chip--' + col;
        chip.dataset.id = id;
        chip.innerHTML = `${escHtml(p.name)}<button type="button" class="chip-remove" aria-label="Remove ${escHtml(p.name)}">×</button>`;
        chip.querySelector('.chip-remove').addEventListener('click', () => removePlayer(col, id));
        container.appendChild(chip);
    }
}

// ---------------------------------------------------------------------------
// Render dropdown
// ---------------------------------------------------------------------------
function renderDropdown(col) {
    const input    = document.getElementById('input-' + col);
    const dropdown = document.getElementById('dropdown-' + col);
    const state    = comboState[col];

    if (!state.open) {
        dropdown.classList.remove('is-open');
        dropdown.innerHTML = '';
        return;
    }

    const items = getAvailablePlayers(input.value);
    dropdown.innerHTML = '';

    if (items.length === 0) {
        const li = document.createElement('li');
        li.className = 'combobox-item combobox-empty';
        li.textContent = input.value.trim() ? 'No matches' : 'All players assigned';
        dropdown.appendChild(li);
        dropdown.classList.add('is-open');
        return;
    }

    if (state.activeIndex >= items.length) state.activeIndex = items.length - 1;

    items.forEach((p, i) => {
        const li = document.createElement('li');
        li.className = 'combobox-item' + (i === state.activeIndex ? ' active' : '');
        li.setAttribute('role', 'option');
        li.dataset.id = p.id;
        li.textContent = p.name;
        li.addEventListener('mousedown', e => {
            e.preventDefault();
            addPlayer(col, p.id);
        });
        li.addEventListener('mouseover', () => {
            state.activeIndex = i;
            renderDropdown(col);
        });
        dropdown.appendChild(li);
    });

    dropdown.classList.add('is-open');
}

// ---------------------------------------------------------------------------
// Add / remove players
// ---------------------------------------------------------------------------
function addPlayer(col, id) {
    teams[col].add(id);
    const input = document.getElementById('input-' + col);
    input.value = '';
    comboState[col].activeIndex = -1;
    renderChips('bibs');
    renderChips('colours');
    renderDropdown('bibs');
    renderDropdown('colours');
    input.focus();
}

function removePlayer(col, id) {
    teams[col].delete(id);
    renderChips('bibs');
    renderChips('colours');
    renderDropdown('bibs');
    renderDropdown('colours');
}

// ---------------------------------------------------------------------------
// Combobox keyboard / focus handling
// ---------------------------------------------------------------------------
function setupCombobox(col) {
    const input = document.getElementById('input-' + col);
    const state = comboState[col];

    input.addEventListener('focus', () => {
        state.open = true;
        state.activeIndex = -1;
        renderDropdown(col);
    });

    input.addEventListener('blur', () => {
        setTimeout(() => {
            state.open = false;
            renderDropdown(col);
        }, 150);
    });

    input.addEventListener('input', () => {
        state.open = true;
        state.activeIndex = -1;
        renderDropdown(col);
    });

    input.addEventListener('keydown', e => {
        const items = getAvailablePlayers(input.value);

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            state.open = true;
            state.activeIndex = Math.min(state.activeIndex + 1, items.length - 1);
            renderDropdown(col);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            state.activeIndex = Math.max(state.activeIndex - 1, -1);
            renderDropdown(col);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (state.open && state.activeIndex >= 0 && items[state.activeIndex]) {
                addPlayer(col, items[state.activeIndex].id);
            }
        } else if (e.key === 'Escape') {
            state.open = false;
            state.activeIndex = -1;
            renderDropdown(col);
            input.blur();
        }
    });
}

// ---------------------------------------------------------------------------
// Form submit — populate hidden inputs (save form only)
// ---------------------------------------------------------------------------
document.querySelector('form.admin-form input[name="action"][value="save"]').form.addEventListener('submit', () => {
    const container = document.getElementById('hidden-inputs');
    container.innerHTML = '';

    teams.bibs.forEach(id => {
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'bibs_players[]';
        inp.value = id;
        container.appendChild(inp);
    });

    teams.colours.forEach(id => {
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'colours_players[]';
        inp.value = id;
        container.appendChild(inp);
    });
});

// ---------------------------------------------------------------------------
// Init
// ---------------------------------------------------------------------------
setupCombobox('bibs');
setupCombobox('colours');
renderChips('bibs');
renderChips('colours');
</script>
<?php render_footer(); ?>
