<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();
$errors  = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bibs_players    = $_POST['bibs_players'] ?? [];
    $colours_players = $_POST['colours_players'] ?? [];
    $railway_post    = $_POST['railway'] ?? '';
    $teams_announced = isset($_POST['teams_announced']) ? 1 : 0;
    $expected_date   = trim($_POST['expected_date'] ?? '') ?: null;

    if (!empty(array_intersect($bibs_players, $colours_players))) {
        $errors[] = 'A player cannot be on both teams.';
    }
    if (!in_array($railway_post, ['bibs', 'colours'])) {
        $errors[] = 'Select a railway end.';
    }

    if (empty($errors)) {
        $db->exec("DELETE FROM next_game");
        $db->prepare("INSERT INTO next_game (id, railway, teams_announced, expected_date) VALUES (1, ?, ?, ?)")
           ->execute([$railway_post, $teams_announced, $expected_date]);
        $db->exec("DELETE FROM next_game_players");
        $stmt = $db->prepare("INSERT INTO next_game_players (player_id, team) VALUES (?, ?)");
        foreach ($bibs_players as $pid) {
            $stmt->execute([(int)$pid, 'bibs']);
        }
        foreach ($colours_players as $pid) {
            $stmt->execute([(int)$pid, 'colours']);
        }
        $success = true;
    }
}

// All players
$players = $db->query("SELECT id, name FROM players ORDER BY name")->fetchAll();

// Per-player stats for auto-assign algorithm
$stats_rows = $db->query("
    SELECT
        mp.player_id,
        COUNT(*) AS total,
        SUM(CASE WHEN mp.team = 'bibs' THEN 1 ELSE 0 END) AS bibs_count,
        SUM(CASE WHEN (mp.team = 'bibs'    AND m.bibs_railway = 1)
                   OR (mp.team = 'colours' AND m.colours_railway = 1)
                 THEN 1 ELSE 0 END) AS railway_count
    FROM match_players mp
    JOIN matches m ON m.id = mp.match_id
    GROUP BY mp.player_id
")->fetchAll();

$player_stats = [];
foreach ($stats_rows as $r) {
    $player_stats[$r['player_id']] = [
        'total'   => (int)$r['total'],
        'bibs'    => (int)$r['bibs_count'],
        'railway' => (int)$r['railway_count'],
    ];
}

// Current team sheet (to pre-populate)
$next_game_players  = $db->query("SELECT player_id, team FROM next_game_players")->fetchAll();
$curr_bibs    = array_map('intval', array_column(array_filter($next_game_players, fn($r) => $r['team'] === 'bibs'), 'player_id'));
$curr_colours = array_map('intval', array_column(array_filter($next_game_players, fn($r) => $r['team'] === 'colours'), 'player_id'));
$ng = $db->query("SELECT railway, teams_announced, expected_date FROM next_game WHERE id = 1")->fetch() ?: [];
$curr_railway         = $ng['railway'] ?? null;
$curr_teams_announced = (int)($ng['teams_announced'] ?? 0);
$curr_expected_date   = $ng['expected_date'] ?? '';

render_header('Set Next Game Teams', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Set Next Game Teams</h1>
    <a href="/admin/" class="back-link">&larr; Back to dashboard</a>

    <?php if ($success): ?>
    <div class="alert alert-success">Next game teams updated.</div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <?php foreach ($errors as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (empty($players)): ?>
    <p class="empty-state">No players yet — <a href="/admin/players.php">add some first</a>.</p>
    <?php else: ?>
    <form method="post" class="admin-form" id="teamForm">
        <!-- Hidden inputs populated by JS on submit -->
        <div id="hidden-inputs"></div>

        <div class="picker-layout">
            <!-- Team A (left / bibs by default) -->
            <div class="picker-column" id="col-A">
                <div class="picker-header picker-header--A">
                    <span class="col-title">Team A</span>
                    <span class="label-badge" id="badge-A"></span>
                </div>
                <div class="player-chips" id="chips-A"></div>
                <div class="combobox-wrapper">
                    <input type="text" class="combobox-input" id="input-A"
                           placeholder="Search players…" autocomplete="off"
                           aria-label="Add player to Team A" aria-autocomplete="list"
                           aria-controls="dropdown-A">
                    <ul class="combobox-dropdown" id="dropdown-A" role="listbox"></ul>
                </div>
            </div>

            <!-- Assignment bar -->
            <div class="assignment-bar">
                <div class="assignment-control">
                    <label for="select-bibs">Bibs</label>
                    <select id="select-bibs">
                        <option value="A">Team A</option>
                        <option value="B">Team B</option>
                    </select>
                </div>
                <div class="assignment-control">
                    <label for="select-railway">Railway end</label>
                    <select id="select-railway">
                        <option value="A">Team A</option>
                        <option value="B">Team B</option>
                    </select>
                </div>
                <button type="button" class="btn btn-secondary" id="btn-auto">Auto-assign</button>
            </div>

            <!-- Team B (right / colours by default) -->
            <div class="picker-column" id="col-B">
                <div class="picker-header picker-header--B">
                    <span class="col-title">Team B</span>
                    <span class="label-badge" id="badge-B"></span>
                </div>
                <div class="player-chips" id="chips-B"></div>
                <div class="combobox-wrapper">
                    <input type="text" class="combobox-input" id="input-B"
                           placeholder="Search players…" autocomplete="off"
                           aria-label="Add player to Team B" aria-autocomplete="list"
                           aria-controls="dropdown-B">
                    <ul class="combobox-dropdown" id="dropdown-B" role="listbox"></ul>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label for="expected_date">Date of next game</label>
            <input type="date" id="expected_date" name="expected_date" value="<?= htmlspecialchars($curr_expected_date) ?>">
        </div>

        <div class="form-group">
            <label class="checkbox-label">
                <input type="checkbox" name="teams_announced" value="1"<?= $curr_teams_announced ? ' checked' : '' ?>>
                Publish team sheet
            </label>
        </div>

        <div class="form-submit-row">
            <button type="submit" class="btn btn-primary">Save Teams</button>
        </div>
    </form>
    <?php endif; ?>
</div>

<script>
// ---------------------------------------------------------------------------
// Data from PHP
// ---------------------------------------------------------------------------
const ALL_PLAYERS  = <?= json_encode(array_values(array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name']], $players))) ?>;
const PLAYER_STATS = <?= json_encode($player_stats) ?>;
const INIT_BIBS    = new Set(<?= json_encode($curr_bibs) ?>);
const INIT_COLOURS = new Set(<?= json_encode($curr_colours) ?>);
const INIT_RAILWAY = <?= json_encode($curr_railway) ?>;

// ---------------------------------------------------------------------------
// State
// ---------------------------------------------------------------------------
const teams = {
    A: new Set(INIT_BIBS),    // Team A starts as the bibs team
    B: new Set(INIT_COLOURS), // Team B starts as the colours team
};

let bibsCol    = 'A'; // which column is "bibs"
let railwayCol = (INIT_RAILWAY === 'colours') ? 'B' : 'A'; // which column has the railway end

// Combobox open/highlight state per column
const comboState = {
    A: { open: false, activeIndex: -1 },
    B: { open: false, activeIndex: -1 },
};

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------
function otherCol(col) { return col === 'A' ? 'B' : 'A'; }

function getAvailablePlayers(query) {
    const q = query.trim().toLowerCase();
    return ALL_PLAYERS.filter(p => {
        if (teams.A.has(p.id) || teams.B.has(p.id)) return false;
        return q === '' || p.name.toLowerCase().includes(q);
    });
}

function playerById(id) {
    return ALL_PLAYERS.find(p => p.id === id);
}

// ---------------------------------------------------------------------------
// Render chips
// ---------------------------------------------------------------------------
function renderChips(col) {
    const container = document.getElementById('chips-' + col);
    const isbibs = col === bibsCol;
    container.innerHTML = '';
    for (const id of teams[col]) {
        const p = playerById(id);
        if (!p) continue;
        const chip = document.createElement('span');
        chip.className = 'player-chip player-chip--' + (isbibs ? 'bibs' : 'colours');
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

    // Clamp activeIndex
    if (state.activeIndex >= items.length) state.activeIndex = items.length - 1;

    items.forEach((p, i) => {
        const li = document.createElement('li');
        li.className = 'combobox-item' + (i === state.activeIndex ? ' active' : '');
        li.setAttribute('role', 'option');
        li.dataset.id = p.id;
        li.textContent = p.name;
        li.addEventListener('mousedown', e => {
            e.preventDefault(); // prevent blur before click registers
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
    // Keep dropdown open for next pick
    renderChips('A');
    renderChips('B');
    renderDropdown('A');
    renderDropdown('B');
    input.focus();
}

function removePlayer(col, id) {
    teams[col].delete(id);
    renderChips('A');
    renderChips('B');
    renderDropdown('A');
    renderDropdown('B');
}

// ---------------------------------------------------------------------------
// Assignment UI
// ---------------------------------------------------------------------------
function updateAssignmentUI() {
    // Update select elements
    document.getElementById('select-bibs').value    = bibsCol;
    document.getElementById('select-railway').value = railwayCol;

    // Update badges
    const colLabels = { A: bibsCol === 'A' ? 'bibs' : 'colours', B: bibsCol === 'B' ? 'bibs' : 'colours' };
    for (const col of ['A', 'B']) {
        const badge = document.getElementById('badge-' + col);
        const label = colLabels[col];
        const railwayNote = col === railwayCol ? ' + railway' : '';
        badge.textContent = label.charAt(0).toUpperCase() + label.slice(1) + railwayNote;
        badge.className = 'label-badge label-badge--' + label;

        // Re-colour chips
        const chipsEl = document.getElementById('chips-' + col);
        chipsEl.querySelectorAll('.player-chip').forEach(chip => {
            chip.className = 'player-chip player-chip--' + label;
        });

        // Update header colour
        const header = document.getElementById('col-' + col).querySelector('.picker-header');
        header.className = 'picker-header picker-header--' + label;
    }
}

// ---------------------------------------------------------------------------
// Auto-assign
// ---------------------------------------------------------------------------
function autoAssign() {
    const aIds = [...teams.A];
    const bIds = [...teams.B];

    function avgBibsRatio(ids) {
        if (ids.length === 0) return null;
        const ratios = ids.map(id => {
            const s = PLAYER_STATS[id];
            if (!s || s.total === 0) return 0.5;
            return s.bibs / s.total;
        });
        return ratios.reduce((a, b) => a + b, 0) / ratios.length;
    }

    function avgRailwayRatio(ids) {
        if (ids.length === 0) return null;
        const ratios = ids.map(id => {
            const s = PLAYER_STATS[id];
            if (!s || s.total === 0) return 0.5;
            return s.railway / s.total;
        });
        return ratios.reduce((a, b) => a + b, 0) / ratios.length;
    }

    const bibsA    = avgBibsRatio(aIds);
    const bibsB    = avgBibsRatio(bIds);
    const railwayA = avgRailwayRatio(aIds);
    const railwayB = avgRailwayRatio(bIds);

    let notice = '';

    if (bibsA === null || bibsB === null) {
        notice += 'Both teams need players before auto-assigning bibs. ';
    } else {
        // Lower ratio → has been bibs less → should get bibs
        bibsCol = bibsA <= bibsB ? 'A' : 'B';
    }

    if (railwayA === null || railwayB === null) {
        notice += 'Both teams need players before auto-assigning railway end.';
    } else {
        railwayCol = railwayA <= railwayB ? 'A' : 'B';
    }

    if (notice) {
        alert(notice.trim());
    }

    updateAssignmentUI();
}

// ---------------------------------------------------------------------------
// Combobox keyboard / focus handling
// ---------------------------------------------------------------------------
function setupCombobox(col) {
    const input    = document.getElementById('input-' + col);
    const dropdown = document.getElementById('dropdown-' + col);
    const state    = comboState[col];

    input.addEventListener('focus', () => {
        state.open = true;
        state.activeIndex = -1;
        renderDropdown(col);
    });

    input.addEventListener('blur', () => {
        // Delay so mousedown on item fires first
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
// Assignment select handlers
// ---------------------------------------------------------------------------
document.getElementById('select-bibs').addEventListener('change', e => {
    bibsCol = e.target.value;
    updateAssignmentUI();
});

document.getElementById('select-railway').addEventListener('change', e => {
    railwayCol = e.target.value;
});

document.getElementById('btn-auto').addEventListener('click', autoAssign);

// ---------------------------------------------------------------------------
// Form submit — populate hidden inputs
// ---------------------------------------------------------------------------
document.getElementById('teamForm').addEventListener('submit', () => {
    const container = document.getElementById('hidden-inputs');
    container.innerHTML = '';

    const bibsIds    = [...teams[bibsCol]];
    const coloursIds = [...teams[otherCol(bibsCol)]];

    bibsIds.forEach(id => {
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'bibs_players[]';
        inp.value = id;
        container.appendChild(inp);
    });

    coloursIds.forEach(id => {
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'colours_players[]';
        inp.value = id;
        container.appendChild(inp);
    });

    const railwayInp = document.createElement('input');
    railwayInp.type  = 'hidden';
    railwayInp.name  = 'railway';
    railwayInp.value = (railwayCol === bibsCol) ? 'bibs' : 'colours';
    container.appendChild(railwayInp);
});

// ---------------------------------------------------------------------------
// Escape HTML helper
// ---------------------------------------------------------------------------
function escHtml(str) {
    return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// ---------------------------------------------------------------------------
// Init
// ---------------------------------------------------------------------------
setupCombobox('A');
setupCombobox('B');
renderChips('A');
renderChips('B');
updateAssignmentUI();
</script>
<?php render_footer(); ?>
