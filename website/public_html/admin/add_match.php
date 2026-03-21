<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();

$players = $db->query("SELECT id, name FROM players ORDER BY name")->fetchAll();

// Team sheet data for the "load from team sheet" button
$next_game_rows = $db->query("SELECT player_id, team FROM next_game_players")->fetchAll();
$teamsheet = ['bibs' => [], 'colours' => [], 'railway' => null];
foreach ($next_game_rows as $r) {
    $teamsheet[$r['team']][] = (int)$r['player_id'];
}
$teamsheet['railway'] = $db->query("SELECT railway FROM next_game WHERE id = 1")->fetchColumn() ?: null;

$errors  = [];
$success = false;
$pre_bibs    = [];
$pre_colours = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

            $stmt = $db->prepare("INSERT INTO matches (date, bibs_goals, bibs_railway, colours_goals, colours_railway) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$date, $bibs_goals, $bibs_railway, $colours_goals, $colours_railway]);
            $match_id = $db->lastInsertId();

            $stmt = $db->prepare("INSERT INTO match_players (match_id, player_id, team) VALUES (?, ?, ?)");
            foreach ($bibs_players as $pid) {
                $stmt->execute([$match_id, (int)$pid, 'bibs']);
            }
            foreach ($colours_players as $pid) {
                $stmt->execute([$match_id, (int)$pid, 'colours']);
            }

            $db->commit();
            $success = true;
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

render_header('Add Match Result', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Add Match Result</h1>
    <a href="/admin/" class="back-link">&larr; Back to dashboard</a>

    <?php if ($success): ?>
    <div class="alert alert-success">Match result saved successfully.</div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>

    <form method="post" action="/admin/add_match.php" class="admin-form">

        <?php if (!empty($teamsheet['bibs']) || !empty($teamsheet['colours'])): ?>
        <div class="teamsheet-shortcut">
            <span class="teamsheet-shortcut-label">
                Team sheet set &mdash;
                <?= count($teamsheet['bibs']) ?> bibs, <?= count($teamsheet['colours']) ?> colours
            </span>
            <button type="button" class="btn btn-secondary" id="loadTeamsheet">
                Load from team sheet
            </button>
        </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="date">Date</label>
            <input type="date" id="date" name="date" value="<?= htmlspecialchars($_POST['date'] ?? date('Y-m-d')) ?>" required>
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
                            <?= (($_POST['railway'] ?? '') === 'bibs') ? 'checked' : '' ?>>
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
                            <?= (($_POST['railway'] ?? '') === 'colours') ? 'checked' : '' ?>>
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
                <input type="number" id="bibs_goals" name="bibs_goals" value="<?= (int)($_POST['bibs_goals'] ?? 0) ?>" min="0" required>
            </div>
            <div class="form-group">
                <label for="colours_goals">Colours Goals</label>
                <input type="number" id="colours_goals" name="colours_goals" value="<?= (int)($_POST['colours_goals'] ?? 0) ?>" min="0" required>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Save Match Result</button>
    </form>
</div>

<script>
// ---------------------------------------------------------------------------
// Data from PHP
// ---------------------------------------------------------------------------
const ALL_PLAYERS = <?= json_encode(array_values(array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name']], $players))) ?>;
const TEAMSHEET   = <?= json_encode($teamsheet) ?>;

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
// Load from team sheet
// ---------------------------------------------------------------------------
document.getElementById('loadTeamsheet')?.addEventListener('click', () => {
    teams.bibs    = new Set(TEAMSHEET.bibs);
    teams.colours = new Set(TEAMSHEET.colours);
    if (TEAMSHEET.railway) {
        document.querySelector(`input[name="railway"][value="${TEAMSHEET.railway}"]`).checked = true;
    }
    renderChips('bibs');
    renderChips('colours');
    renderDropdown('bibs');
    renderDropdown('colours');
});

// ---------------------------------------------------------------------------
// Form submit — populate hidden inputs
// ---------------------------------------------------------------------------
document.querySelector('.admin-form').addEventListener('submit', () => {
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
