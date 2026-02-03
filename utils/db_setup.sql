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