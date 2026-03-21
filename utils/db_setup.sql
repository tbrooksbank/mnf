-- Players table
CREATE TABLE players (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE
);

-- Matches table
CREATE TABLE matches (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    date TEXT NOT NULL,
    bibs_goals INTEGER NOT NULL CHECK (bibs_goals >= 0),
    bibs_railway BOOLEAN NOT NULL,
    colours_goals INTEGER NOT NULL CHECK (colours_goals >= 0),
    colours_railway BOOLEAN NOT NULL,

    CHECK (bibs_railway != colours_railway)
);

-- Match players (links players to matches with their team)
CREATE TABLE match_players (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    match_id INTEGER NOT NULL,
    player_id INTEGER NOT NULL,
    team TEXT NOT NULL CHECK (team IN ('bibs', 'colours')),
    FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE CASCADE,
    FOREIGN KEY (player_id) REFERENCES players(id)
);

-- Index for faster player queries
CREATE INDEX idx_match_players_player ON match_players(player_id);

-- Next game (single-row: game metadata)
CREATE TABLE IF NOT EXISTS next_game (
    id              INTEGER PRIMARY KEY CHECK(id = 1),
    railway         TEXT    CHECK(railway IN ('bibs', 'colours')),
    teams_announced INTEGER NOT NULL DEFAULT 0 CHECK(teams_announced IN (0, 1)),
    expected_date   TEXT
);

-- Next game players (per-player team assignments)
CREATE TABLE IF NOT EXISTS next_game_players (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    player_id INTEGER NOT NULL,
    team      TEXT    NOT NULL CHECK(team IN ('bibs', 'colours')),
    FOREIGN KEY (player_id) REFERENCES players(id)
);

-- Fee rates (amount in pence to avoid float arithmetic)
CREATE TABLE IF NOT EXISTS fee_rates (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    effective_from TEXT    NOT NULL UNIQUE,
    amount_pence   INTEGER NOT NULL CHECK (amount_pence > 0)
);

-- Payments received from individual players
CREATE TABLE IF NOT EXISTS payments (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    player_id    INTEGER NOT NULL,
    amount_pence INTEGER NOT NULL CHECK (amount_pence > 0),
    paid_date    TEXT    NOT NULL,
    note         TEXT,
    FOREIGN KEY (player_id) REFERENCES players(id)
);

CREATE INDEX IF NOT EXISTS idx_payments_player ON payments(player_id);

-- Seed initial fee rate: £7.00 from 01/01/2026
INSERT OR IGNORE INTO fee_rates (effective_from, amount_pence) VALUES ('2026-01-01', 700);