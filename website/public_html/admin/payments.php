<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

$db = get_db();
$errors  = [];
$success = '';

function pence_to_pounds(int $pence): string {
    return '&pound;' . number_format($pence / 100, 2);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_payments') {
        $rows        = $_POST['payments'] ?? [];
        $row_errors  = [];
        $valid_rows  = [];
        $blank_count = 0;

        // Load player IDs for validation
        $valid_ids = array_column($db->query("SELECT id FROM players")->fetchAll(), 'id');

        foreach ($rows as $i => $row) {
            $player_id     = (int)($row['player_id'] ?? 0);
            $paid_date     = trim($row['paid_date'] ?? '');
            $amount_pounds = trim($row['amount_pounds'] ?? '');
            $note          = trim($row['note'] ?? '') ?: null;

            // Blank row: skip silently
            if ($player_id <= 0 && $amount_pounds === '') {
                $blank_count++;
                continue;
            }

            $errs = [];
            if ($player_id <= 0 || !in_array($player_id, $valid_ids)) {
                $errs[] = 'Select a valid player.';
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paid_date)) {
                $errs[] = 'Invalid date.';
            }
            if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount_pounds) || (float)$amount_pounds <= 0) {
                $errs[] = 'Amount must be a positive number (e.g. 7.00).';
            }

            if (empty($errs)) {
                $valid_rows[$i] = [
                    'player_id'    => $player_id,
                    'paid_date'    => $paid_date,
                    'amount_pence' => (int)round((float)$amount_pounds * 100),
                    'note'         => $note,
                ];
            } else {
                $row_errors[$i] = $errs;
            }
        }

        if (!empty($row_errors)) {
            foreach ($row_errors as $i => $errs) {
                foreach ($errs as $e) {
                    $errors[] = 'Row ' . ($i + 1) . ': ' . $e;
                }
            }
        } elseif (empty($valid_rows)) {
            $errors[] = 'Enter at least one payment.';
        } else {
            $db->beginTransaction();
            try {
                $stmt = $db->prepare(
                    "INSERT INTO payments (player_id, amount_pence, paid_date, note) VALUES (?, ?, ?, ?)"
                );
                foreach ($valid_rows as $vr) {
                    $stmt->execute([$vr['player_id'], $vr['amount_pence'], $vr['paid_date'], $vr['note']]);
                }
                $db->commit();
                $success = count($valid_rows) . ' payment(s) recorded.';
                $_POST   = [];
            } catch (Exception $e) {
                $db->rollBack();
                $errors[] = 'Database error: ' . $e->getMessage();
            }
        }

    } elseif ($action === 'delete_payment') {
        $id = (int)($_POST['payment_id'] ?? 0);
        $db->prepare("DELETE FROM payments WHERE id = ?")->execute([$id]);
        $success = 'Payment deleted.';
    }
}

// Balance summary
$balances = $db->query("
    SELECT
        p.id, p.name,
        COUNT(mp.id) AS matches_played,
        COALESCE(SUM(
            (SELECT fr.amount_pence FROM fee_rates fr
             WHERE fr.effective_from <= m.date
             ORDER BY fr.effective_from DESC LIMIT 1)
        ), 0) AS total_owed_pence,
        COALESCE(
            (SELECT SUM(py.amount_pence) FROM payments py WHERE py.player_id = p.id)
        , 0) AS total_paid_pence
    FROM players p
    LEFT JOIN match_players mp ON mp.player_id = p.id
    LEFT JOIN matches m ON m.id = mp.match_id AND m.date >= '2026-01-01'
    GROUP BY p.id, p.name
    ORDER BY p.name
")->fetchAll();

$players = $db->query("SELECT id, name FROM players ORDER BY name")->fetchAll();
$players_by_id = array_column($players, 'name', 'id');

$recent_payments = $db->query("
    SELECT py.id, py.paid_date, py.amount_pence, py.note, p.name
    FROM payments py
    JOIN players p ON p.id = py.player_id
    ORDER BY py.paid_date DESC, py.id DESC
    LIMIT 20
")->fetchAll();

render_header('Payments', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Payments</h1>
    <a href="/admin/" class="back-link">&larr; Back to dashboard</a>

    <?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <?php foreach ($errors as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Balance Summary -->
    <div class="admin-section">
        <div class="collapsible-header">
            <h2>Player Balances <span class="rate-info">(matches from 01/01/2026)</span></h2>
            <div class="collapsible-controls">
                <label class="toggle-label">
                    <input type="checkbox" id="hide-paid-up"> Hide settled
                </label>
                <button type="button" class="collapsible-toggle" id="balances-toggle" aria-expanded="false" aria-controls="balances-body">
                    <span class="toggle-arrow">&#9654;</span>
                </button>
            </div>
        </div>
        <div id="balances-body" class="is-collapsed">
            <?php if (empty($balances)): ?>
            <p class="empty-state">No players yet.</p>
            <?php else: ?>
            <div class="table-wrapper">
                <table class="league-table">
                    <thead>
                        <tr>
                            <th class="col-name">Player</th>
                            <th>Matches</th>
                            <th>Owed</th>
                            <th>Paid</th>
                            <th>Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($balances as $row):
                            $balance = (int)$row['total_owed_pence'] - (int)$row['total_paid_pence'];
                            $row_class = $balance > 0 ? 'balance-owed' : ($balance < 0 ? 'balance-credit' : '');
                        ?>
                        <tr class="<?= $row_class ?>" data-balance="<?= $balance ?>">
                            <td class="col-name"><?= htmlspecialchars($row['name']) ?></td>
                            <td><?= (int)$row['matches_played'] ?></td>
                            <td><?= pence_to_pounds((int)$row['total_owed_pence']) ?></td>
                            <td><?= pence_to_pounds((int)$row['total_paid_pence']) ?></td>
                            <td>
                                <?php if ($balance === 0): ?>
                                    <span class="balance-settled">Settled</span>
                                <?php elseif ($balance > 0): ?>
                                    <span class="balance-owed-text"><?= pence_to_pounds($balance) ?> owes</span>
                                <?php else: ?>
                                    <span class="balance-credit-text"><?= pence_to_pounds(abs($balance)) ?> credit</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Record Payments -->
    <div class="admin-section">
        <h2>Record Payments</h2>
        <?php if (empty($players)): ?>
        <p class="empty-state">No players yet — <a href="/admin/players.php">add some first</a>.</p>
        <?php else: ?>
        <form method="post" class="admin-form" id="payments-form">
            <input type="hidden" name="action" value="add_payments">
            <div id="payment-rows">
                <?php
                $post_rows = $_POST['payments'] ?? null;
                $today     = date('Y-m-d');
                $init_rows = $post_rows ?? [
                    ['player_id' => '', 'paid_date' => $today, 'amount_pounds' => '', 'note' => ''],
                    ['player_id' => '', 'paid_date' => $today, 'amount_pounds' => '', 'note' => ''],
                ];
                foreach ($init_rows as $i => $r):
                    $preselected_id   = (int)($r['player_id'] ?? 0);
                    $preselected_name = ($preselected_id && isset($players_by_id[$preselected_id]))
                        ? $players_by_id[$preselected_id] : '';
                ?>
                <div class="payment-row" data-index="<?= $i ?>">
                    <div class="payment-row-fields">
                        <div class="form-group">
                            <?php if ($i === 0): ?><label>Player</label><?php endif; ?>
                            <div class="combobox-wrapper">
                                <input type="text" class="combobox-input payment-combobox-input"
                                       placeholder="Search players…" autocomplete="off"
                                       value="<?= htmlspecialchars($preselected_name) ?>">
                                <ul class="combobox-dropdown" role="listbox"></ul>
                            </div>
                            <input type="hidden" name="payments[<?= $i ?>][player_id]"
                                   value="<?= htmlspecialchars((string)$preselected_id) ?>">
                        </div>
                        <div class="form-group">
                            <?php if ($i === 0): ?><label>Date</label><?php endif; ?>
                            <input type="date" name="payments[<?= $i ?>][paid_date]"
                                   value="<?= htmlspecialchars($r['paid_date'] ?? $today) ?>">
                        </div>
                        <div class="form-group">
                            <?php if ($i === 0): ?><label>Amount (£)</label><?php endif; ?>
                            <input type="number" name="payments[<?= $i ?>][amount_pounds]"
                                   min="0.01" step="0.01" placeholder="7.00"
                                   value="<?= htmlspecialchars($r['amount_pounds'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <?php if ($i === 0): ?><label>Note</label><?php endif; ?>
                            <input type="text" name="payments[<?= $i ?>][note]"
                                   maxlength="200" placeholder="e.g. Cash"
                                   value="<?= htmlspecialchars($r['note'] ?? '') ?>">
                        </div>
                    </div>
                    <button type="button" class="btn btn-danger btn-sm payment-remove-btn" aria-label="Remove row">Remove</button>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="payment-form-actions">
                <button type="button" class="btn btn-secondary" id="add-row-btn">+ Add row</button>
                <button type="submit" class="btn btn-primary">Save all payments</button>
            </div>
        </form>
        <?php endif; ?>
    </div>

    <!-- Recent Payments -->
    <div class="admin-section">
        <h2>Recent Payments</h2>
        <?php if (empty($recent_payments)): ?>
        <p class="empty-state">No payments recorded yet.</p>
        <?php else: ?>
        <ul class="player-admin-list">
            <?php foreach ($recent_payments as $py): ?>
            <li class="player-admin-item">
                <span>
                    <strong><?= htmlspecialchars($py['name']) ?></strong>
                    &mdash; <?= pence_to_pounds((int)$py['amount_pence']) ?>
                    on <?= date('d/m/Y', strtotime($py['paid_date'])) ?>
                    <?php if ($py['note']): ?>
                    <span class="payment-note">(<?= htmlspecialchars($py['note']) ?>)</span>
                    <?php endif; ?>
                </span>
                <form method="post" style="display:inline"
                      onsubmit="return confirm('Delete this payment?')">
                    <input type="hidden" name="action" value="delete_payment">
                    <input type="hidden" name="payment_id" value="<?= $py['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                </form>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>

<script>
const TODAY = <?= json_encode(date('Y-m-d')) ?>;
const ALL_PLAYERS = <?= json_encode(array_values(
    array_map(fn($p) => ['id' => (int)$p['id'], 'name' => $p['name']], $players)
)) ?>;

function escHtml(str) {
    return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function playerById(id) {
    return ALL_PLAYERS.find(p => p.id === id) || null;
}

// ---------------------------------------------------------------------------
// Per-row combobox
// ---------------------------------------------------------------------------
const rowStateMap = new WeakMap();

function getPlayersFiltered(query) {
    const q = query.trim().toLowerCase();
    return q === '' ? ALL_PLAYERS : ALL_PLAYERS.filter(p => p.name.toLowerCase().includes(q));
}

function renderRowDropdown(rowEl) {
    const state    = rowStateMap.get(rowEl);
    const input    = rowEl.querySelector('.payment-combobox-input');
    const dropdown = rowEl.querySelector('.combobox-dropdown');

    if (!state.open) {
        dropdown.classList.remove('is-open');
        dropdown.innerHTML = '';
        return;
    }

    const items = getPlayersFiltered(input.value);
    dropdown.innerHTML = '';

    if (items.length === 0) {
        const li = document.createElement('li');
        li.className = 'combobox-item combobox-empty';
        li.textContent = 'No matches';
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
            selectPlayer(rowEl, p.id);
        });
        li.addEventListener('mouseover', () => {
            state.activeIndex = i;
            renderRowDropdown(rowEl);
        });
        dropdown.appendChild(li);
    });

    dropdown.classList.add('is-open');
}

function selectPlayer(rowEl, id) {
    const state  = rowStateMap.get(rowEl);
    const input  = rowEl.querySelector('.payment-combobox-input');
    const hidden = rowEl.querySelector('input[type="hidden"][name$="[player_id]"]');
    const player = playerById(id);

    state.selectedId  = id;
    state.open        = false;
    state.activeIndex = -1;
    input.value  = player ? player.name : '';
    hidden.value = id || '';
    renderRowDropdown(rowEl);
    input.focus();
}

function initRowCombobox(rowEl, preSelectedId) {
    const state = { open: false, activeIndex: -1, selectedId: preSelectedId || 0 };
    rowStateMap.set(rowEl, state);

    const input = rowEl.querySelector('.payment-combobox-input');

    input.addEventListener('focus', () => {
        state.open = true;
        state.activeIndex = -1;
        renderRowDropdown(rowEl);
    });

    input.addEventListener('blur', () => {
        setTimeout(() => {
            if (!rowEl.isConnected) return;
            state.open = false;
            // Revert text to selected player name, or clear if none selected
            if (state.selectedId) {
                const p = playerById(state.selectedId);
                input.value = p ? p.name : '';
            } else {
                input.value = '';
            }
            renderRowDropdown(rowEl);
        }, 150);
    });

    input.addEventListener('input', () => {
        // Clear selection when user types
        state.open = true;
        state.activeIndex = -1;
        state.selectedId = 0;
        const hidden = rowEl.querySelector('input[type="hidden"][name$="[player_id]"]');
        hidden.value = '';
        renderRowDropdown(rowEl);
    });

    input.addEventListener('keydown', e => {
        const items = getPlayersFiltered(input.value);

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            state.open = true;
            state.activeIndex = Math.min(state.activeIndex + 1, items.length - 1);
            renderRowDropdown(rowEl);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            state.activeIndex = Math.max(state.activeIndex - 1, -1);
            renderRowDropdown(rowEl);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (state.open && state.activeIndex >= 0 && items[state.activeIndex]) {
                selectPlayer(rowEl, items[state.activeIndex].id);
            }
        } else if (e.key === 'Escape') {
            state.open = false;
            state.activeIndex = -1;
            renderRowDropdown(rowEl);
            input.blur();
        }
    });
}

// ---------------------------------------------------------------------------
// Multi-row form: add / remove / reindex
// ---------------------------------------------------------------------------
const rowsContainer = document.getElementById('payment-rows');

function reindex() {
    rowsContainer.querySelectorAll('.payment-row').forEach((row, i) => {
        row.dataset.index = i;
        row.querySelectorAll('[name]').forEach(el => {
            el.name = el.name.replace(/payments\[\d+\]/, `payments[${i}]`);
        });
    });
    updateRemoveButtons();
}

function updateRemoveButtons() {
    const rows = rowsContainer.querySelectorAll('.payment-row');
    rows.forEach(row => {
        const btn = row.querySelector('.payment-remove-btn');
        btn.disabled = rows.length <= 1;
    });
}

function buildRowHtml(index) {
    return `
        <div class="payment-row-fields">
            <div class="form-group">
                <div class="combobox-wrapper">
                    <input type="text" class="combobox-input payment-combobox-input"
                           placeholder="Search players…" autocomplete="off">
                    <ul class="combobox-dropdown" role="listbox"></ul>
                </div>
                <input type="hidden" name="payments[${index}][player_id]" value="">
            </div>
            <div class="form-group">
                <input type="date" name="payments[${index}][paid_date]" value="${TODAY}">
            </div>
            <div class="form-group">
                <input type="number" name="payments[${index}][amount_pounds]"
                       min="0.01" step="0.01" placeholder="7.00">
            </div>
            <div class="form-group">
                <input type="text" name="payments[${index}][note]"
                       maxlength="200" placeholder="e.g. Cash">
            </div>
        </div>
        <button type="button" class="btn btn-danger btn-sm payment-remove-btn" aria-label="Remove row">Remove</button>
    `;
}

function addRow() {
    const newIndex = rowsContainer.querySelectorAll('.payment-row').length;
    const div = document.createElement('div');
    div.className = 'payment-row';
    div.dataset.index = newIndex;
    div.innerHTML = buildRowHtml(newIndex);
    div.querySelector('.payment-remove-btn').addEventListener('click', () => removeRow(div));
    rowsContainer.appendChild(div);
    initRowCombobox(div, 0);
    updateRemoveButtons();
    div.querySelector('.payment-combobox-input').focus();
}

function removeRow(rowEl) {
    rowEl.remove();
    reindex();
}

// Wire remove buttons and init comboboxes for PHP-rendered rows
rowsContainer.querySelectorAll('.payment-row').forEach(rowEl => {
    rowEl.querySelector('.payment-remove-btn').addEventListener('click', () => removeRow(rowEl));
    const hidden = rowEl.querySelector('input[type="hidden"][name$="[player_id]"]');
    initRowCombobox(rowEl, parseInt(hidden.value) || 0);
});

document.getElementById('add-row-btn').addEventListener('click', addRow);
updateRemoveButtons();

// ---------------------------------------------------------------------------
// Collapsible balances
// ---------------------------------------------------------------------------
const balancesToggle = document.getElementById('balances-toggle');
const balancesBody   = document.getElementById('balances-body');

balancesToggle.addEventListener('click', () => {
    const isOpen = balancesToggle.getAttribute('aria-expanded') === 'true';
    balancesToggle.setAttribute('aria-expanded', String(!isOpen));
    balancesBody.classList.toggle('is-collapsed', isOpen);
    balancesToggle.querySelector('.toggle-arrow').textContent = isOpen ? '\u25B6' : '\u25BC';
});

// ---------------------------------------------------------------------------
// Hide settled toggle
// ---------------------------------------------------------------------------
const hidePaidUpCheckbox = document.getElementById('hide-paid-up');

function applyHidePaidUp() {
    const hide = hidePaidUpCheckbox.checked;
    document.querySelectorAll('#balances-body tbody tr').forEach(row => {
        const balance = parseInt(row.dataset.balance, 10);
        row.style.display = (hide && balance === 0) ? 'none' : '';
    });
}

hidePaidUpCheckbox.addEventListener('change', applyHidePaidUp);
</script>
<?php render_footer(); ?>
