<?php
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

// ---------------------------------------------------------------------------
// EDN Parser — handles the subset used in match history data:
//   vectors [...], maps {...}, sets #{...}, keywords :foo-bar,
//   strings "...", integers, #inst "..." tagged dates, true/false/nil
// ---------------------------------------------------------------------------
class EdnParser {
    private string $src;
    private int    $pos = 0;
    private int    $len;

    public function __construct(string $src) {
        $this->src = $src;
        $this->len = strlen($src);
    }

    public function parse(): mixed {
        $this->skipWs();
        $val = $this->parseValue();
        $this->skipWs();
        return $val;
    }

    private function skipWs(): void {
        while ($this->pos < $this->len && in_array($this->src[$this->pos], [' ', "\t", "\n", "\r", ','])) {
            $this->pos++;
        }
    }

    private function peek(): string {
        return $this->pos < $this->len ? $this->src[$this->pos] : '';
    }

    private function parseValue(): mixed {
        $this->skipWs();
        $c = $this->peek();

        if ($c === '') throw new RuntimeException("Unexpected end of input at pos {$this->pos}");

        if ($c === '[') return $this->parseVector();
        if ($c === '{') return $this->parseMap();
        if ($c === '#') {
            $next = $this->pos + 1 < $this->len ? $this->src[$this->pos + 1] : '';
            if ($next === '{') return $this->parseSet();
            if ($next === 'i') return $this->parseInst();
            throw new RuntimeException("Unknown tagged literal at pos {$this->pos}");
        }
        if ($c === '"') return $this->parseString();
        if ($c === ':') return $this->parseKeyword();
        if ($c === '-' || ctype_digit($c)) return $this->parseNumber();
        if ($c === 't' || $c === 'f' || $c === 'n') return $this->parseSymbol();

        throw new RuntimeException("Unexpected char '$c' at pos {$this->pos}");
    }

    private function parseVector(): array {
        $this->pos++; // consume '['
        $items = [];
        $this->skipWs();
        while ($this->peek() !== ']') {
            if ($this->peek() === '') throw new RuntimeException("Unterminated vector at pos {$this->pos}");
            $items[] = $this->parseValue();
            $this->skipWs();
        }
        $this->pos++; // consume ']'
        return $items;
    }

    private function parseMap(): array {
        $this->pos++; // consume '{'
        $map = [];
        $this->skipWs();
        while ($this->peek() !== '}') {
            if ($this->peek() === '') throw new RuntimeException("Unterminated map at pos {$this->pos}");
            $key = $this->parseValue();
            $val = $this->parseValue();
            $map[(string)$key] = $val;
            $this->skipWs();
        }
        $this->pos++; // consume '}'
        return $map;
    }

    private function parseSet(): array {
        $this->pos += 2; // consume '#{'
        $items = [];
        $this->skipWs();
        while ($this->peek() !== '}') {
            if ($this->peek() === '') throw new RuntimeException("Unterminated set at pos {$this->pos}");
            $items[] = $this->parseValue();
            $this->skipWs();
        }
        $this->pos++; // consume '}'
        return $items;
    }

    private function parseInst(): string {
        $this->pos += 5; // consume '#inst'
        $this->skipWs();
        $str = $this->parseString(); // e.g. "2024-11-24T00:00:00.000-00:00"
        return substr($str, 0, 10);  // → "2024-11-24"
    }

    private function parseKeyword(): string {
        $this->pos++; // consume ':'
        $start = $this->pos;
        while ($this->pos < $this->len) {
            $c = $this->src[$this->pos];
            if (ctype_alnum($c) || $c === '-' || $c === '_' || $c === '.' || $c === '/') {
                $this->pos++;
            } else {
                break;
            }
        }
        if ($this->pos === $start) throw new RuntimeException("Empty keyword at pos {$this->pos}");
        return substr($this->src, $start, $this->pos - $start);
    }

    private function parseString(): string {
        $this->pos++; // consume opening '"'
        $str = '';
        while ($this->pos < $this->len) {
            $c = $this->src[$this->pos];
            if ($c === '"') {
                $this->pos++; // consume closing '"'
                return $str;
            }
            if ($c === '\\') {
                $this->pos++;
                $esc = $this->pos < $this->len ? $this->src[$this->pos] : '';
                $str .= match ($esc) {
                    'n'  => "\n",
                    't'  => "\t",
                    'r'  => "\r",
                    '"'  => '"',
                    '\\' => '\\',
                    default => '\\' . $esc,
                };
            } else {
                $str .= $c;
            }
            $this->pos++;
        }
        throw new RuntimeException("Unterminated string at pos {$this->pos}");
    }

    private function parseNumber(): int {
        $start = $this->pos;
        if ($this->src[$this->pos] === '-') $this->pos++;
        while ($this->pos < $this->len && ctype_digit($this->src[$this->pos])) {
            $this->pos++;
        }
        if ($this->pos === $start || ($this->pos === $start + 1 && $this->src[$start] === '-')) {
            throw new RuntimeException("Expected number at pos $start");
        }
        return (int)substr($this->src, $start, $this->pos - $start);
    }

    private function parseSymbol(): mixed {
        $start = $this->pos;
        while ($this->pos < $this->len) {
            $c = $this->src[$this->pos];
            if (ctype_alnum($c) || $c === '-' || $c === '_') {
                $this->pos++;
            } else {
                break;
            }
        }
        $sym = substr($this->src, $start, $this->pos - $start);
        return match ($sym) {
            'true'  => true,
            'false' => false,
            'nil'   => null,
            default => throw new RuntimeException("Unknown symbol '$sym' at pos $start"),
        };
    }
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------
function extract_match(array $m): array {
    $bibs    = $m['team-bibs-data']    ?? [];
    $colours = $m['team-colours-data'] ?? [];
    return [
        'date'            => $m['date'] ?? '',
        'bibs_goals'      => (int)($bibs['goals']    ?? 0),
        'colours_goals'   => (int)($colours['goals'] ?? 0),
        'bibs_railway'    => (int)($bibs['shooting-at-railway']    ?? 0),
        'colours_railway' => (int)($colours['shooting-at-railway'] ?? 0),
        'bibs_players'    => array_values((array)($bibs['players']    ?? [])),
        'colours_players' => array_values((array)($colours['players'] ?? [])),
    ];
}

function validate_match(array $m): array {
    $errors = [];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $m['date']))
        $errors[] = 'Invalid date.';
    if ($m['bibs_goals'] < 0)
        $errors[] = 'Bibs goals < 0.';
    if ($m['colours_goals'] < 0)
        $errors[] = 'Colours goals < 0.';
    if ($m['bibs_railway'] === $m['colours_railway'])
        $errors[] = 'Exactly one team must have railway end.';
    if (!empty(array_intersect($m['bibs_players'], $m['colours_players'])))
        $errors[] = 'Player appears in both teams.';
    if (empty($m['bibs_players']))
        $errors[] = 'Bibs team has no players.';
    if (empty($m['colours_players']))
        $errors[] = 'Colours team has no players.';
    return $errors;
}

function build_preview_rows(array $matches, array $existing_dates): array {
    $rows = [];
    foreach ($matches as $m) {
        $row = extract_match($m);
        $row['validation_errors'] = validate_match($row);
        $row['duplicate']         = isset($existing_dates[$row['date']]);
        $rows[] = $row;
    }
    return $rows;
}

// ---------------------------------------------------------------------------
// Action handling
// ---------------------------------------------------------------------------
$db      = get_db();
$action  = $_POST['action'] ?? '';
$edn_text = trim($_POST['edn_text'] ?? '');
$errors  = [];
$success = '';
$preview_rows = [];
$show_preview = false;

$existing_dates = array_flip(
    $db->query("SELECT date FROM matches")->fetchAll(PDO::FETCH_COLUMN)
);

if (($action === 'preview' || $action === 'import') && $edn_text !== '') {
    try {
        $parsed = (new EdnParser($edn_text))->parse();
        if (!is_array($parsed) || (count($parsed) > 0 && array_keys($parsed) !== range(0, count($parsed) - 1))) {
            throw new RuntimeException('EDN must be a top-level vector [...].');
        }
        $preview_rows = build_preview_rows($parsed, $existing_dates);
    } catch (RuntimeException $e) {
        $errors[] = 'Parse error: ' . $e->getMessage();
    }
}

if ($action === 'preview' && empty($errors)) {
    $show_preview = true;
}

if ($action === 'import' && empty($errors)) {
    $importable = array_filter($preview_rows, fn($r) => empty($r['validation_errors']) && !$r['duplicate']);

    if (empty($importable)) {
        $errors[] = 'No importable matches found.';
    } else {
        $db->beginTransaction();
        try {
            $ins_player = $db->prepare("INSERT OR IGNORE INTO players (name) VALUES (?)");
            $ins_match  = $db->prepare(
                "INSERT INTO matches (date, bibs_goals, bibs_railway, colours_goals, colours_railway)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $ins_mp  = $db->prepare("INSERT INTO match_players (match_id, player_id, team) VALUES (?, ?, ?)");
            $sel_pid = $db->prepare("SELECT id FROM players WHERE name = ?");

            $imported = 0;
            foreach ($importable as $m) {
                foreach (array_merge($m['bibs_players'], $m['colours_players']) as $name) {
                    $ins_player->execute([$name]);
                }
                $ins_match->execute([
                    $m['date'], $m['bibs_goals'], $m['bibs_railway'],
                    $m['colours_goals'], $m['colours_railway'],
                ]);
                $mid = (int)$db->lastInsertId();
                foreach ($m['bibs_players'] as $name) {
                    $sel_pid->execute([$name]);
                    $ins_mp->execute([$mid, (int)$sel_pid->fetchColumn(), 'bibs']);
                }
                foreach ($m['colours_players'] as $name) {
                    $sel_pid->execute([$name]);
                    $ins_mp->execute([$mid, (int)$sel_pid->fetchColumn(), 'colours']);
                }
                $imported++;
            }
            $db->commit();
            $skipped = count($preview_rows) - $imported;
            $success = "Imported $imported match(es) successfully." .
                       ($skipped > 0 ? " $skipped skipped (duplicate or invalid)." : '');
            $edn_text = '';
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = 'Database error: ' . $e->getMessage();
            $show_preview = true; // re-show preview so user can see what failed
        }
    }
}

render_header('Import EDN', 'Admin');
?>
<div class="container">
    <h1 class="page-title">Import Match History (EDN)</h1>
    <a href="/admin/" class="back-link">&larr; Back to dashboard</a>

    <?php if ($success): ?>
    <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <?php foreach ($errors as $e): ?><p><?= htmlspecialchars($e) ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($show_preview && !empty($preview_rows)): ?>
    <!-- ------------------------------------------------------------------ -->
    <!-- Step 2: Preview & Confirm                                           -->
    <!-- ------------------------------------------------------------------ -->
    <?php
        $importable_count = count(array_filter($preview_rows, fn($r) => empty($r['validation_errors']) && !$r['duplicate']));
        $skip_count = count($preview_rows) - $importable_count;
    ?>
    <div class="admin-section">
        <h2>Preview — <?= count($preview_rows) ?> match(es) found</h2>
        <form method="post" class="admin-form">
            <input type="hidden" name="action" value="import">
            <input type="hidden" name="edn_text" value="<?= htmlspecialchars($edn_text) ?>">

            <div class="table-wrapper">
                <table class="league-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Bibs</th>
                            <th>Colours</th>
                            <th>Railway</th>
                            <th class="col-name">Bibs Players</th>
                            <th class="col-name">Colours Players</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($preview_rows as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['date']) ?></td>
                            <td><?= (int)$row['bibs_goals'] ?></td>
                            <td><?= (int)$row['colours_goals'] ?></td>
                            <td><?= $row['bibs_railway'] ? 'Bibs' : 'Colours' ?></td>
                            <td class="col-name" style="font-size:0.82rem">
                                <?= htmlspecialchars(implode(', ', $row['bibs_players'])) ?>
                            </td>
                            <td class="col-name" style="font-size:0.82rem">
                                <?= htmlspecialchars(implode(', ', $row['colours_players'])) ?>
                            </td>
                            <td style="white-space:nowrap">
                                <?php if (!empty($row['validation_errors'])): ?>
                                    <span style="color:var(--danger-color);font-size:0.8rem">
                                        Invalid: <?= htmlspecialchars(implode('; ', $row['validation_errors'])) ?>
                                    </span>
                                <?php elseif ($row['duplicate']): ?>
                                    <span style="color:var(--bibs-color);font-size:0.8rem">Skip — date exists</span>
                                <?php else: ?>
                                    <span style="color:var(--win-color);font-size:0.8rem">Will import</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p style="margin:1rem 0;color:#555;font-size:0.9rem">
                <strong><?= $importable_count ?></strong> match(es) will be imported.
                <?php if ($skip_count > 0): ?>
                <strong><?= $skip_count ?></strong> will be skipped.
                <?php endif; ?>
            </p>

            <?php if ($importable_count > 0): ?>
            <button type="submit" class="btn btn-primary">Confirm Import</button>
            <?php endif; ?>
            <a href="/admin/import_edn.php" class="btn btn-secondary" style="margin-left:0.5rem">Cancel</a>
        </form>
    </div>

    <?php else: ?>
    <!-- ------------------------------------------------------------------ -->
    <!-- Step 1: Paste EDN                                                   -->
    <!-- ------------------------------------------------------------------ -->
    <div class="admin-section">
        <h2>Paste EDN Data</h2>
        <p style="color:#555;font-size:0.9rem;margin-bottom:1rem">
            Paste the full EDN vector from your history file. New players will be created automatically.
            Matches on dates already in the database will be skipped.
        </p>
        <form method="post" class="admin-form">
            <input type="hidden" name="action" value="preview">
            <div class="form-group">
                <label for="edn_text">EDN match data</label>
                <textarea id="edn_text" name="edn_text" rows="16"
                          style="width:100%;font-family:monospace;font-size:0.85rem;
                                 padding:0.5rem;border:1px solid #ccc;border-radius:4px;
                                 resize:vertical"
                          placeholder="[{:match-id 1 :date #inst &quot;2024-11-24T00:00:00.000-00:00&quot; ...}]"
                          ><?= htmlspecialchars($edn_text) ?></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Parse &amp; Preview</button>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php render_footer(); ?>
