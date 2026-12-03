<?php
/**
 * Tiny database layer.
 *   DB_DRIVER=sqlite (default) → SQLite file in web/data/ (uses pdo_sqlite, or the sqlite3 extension as fallback)
 *   DB_DRIVER=mysql            → MySQL / MariaDB via PDO
 *
 * Use q_all / q_one / q_val / q_exec with "?" placeholders.
 */
declare(strict_types=1);

final class Database
{
    public string $driver;
    private ?PDO $pdo = null;
    private ?SQLite3 $lite = null;
    private int $changes = 0;

    public function __construct()
    {
        $driver = strtolower((string) config('DB_DRIVER', 'sqlite'));

        if ($driver === 'mysql') {
            $this->driver = 'mysql';
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                config('DB_HOST', '127.0.0.1'),
                config('DB_PORT', '3306'),
                config('DB_NAME', 'connex')
            );
            $this->pdo = new PDO($dsn, (string) config('DB_USER', 'connex'), (string) config('DB_PASS', ''), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                // count matched rows like SQLite does (not only rows whose values really changed)
                (defined('Pdo\Mysql::ATTR_FOUND_ROWS') ? constant('Pdo\Mysql::ATTR_FOUND_ROWS') : constant('PDO::MYSQL_ATTR_FOUND_ROWS')) => true,
            ]);
            // Like SQLite: text a little longer than its column is cut off instead of failing the whole request.
            $this->pdo->exec("SET SESSION sql_mode = REPLACE(REPLACE(@@SESSION.sql_mode, 'STRICT_TRANS_TABLES', ''), 'STRICT_ALL_TABLES', '')");
            return;
        }

        $this->driver = 'sqlite';
        $path = (string) config('DB_PATH', DATA_DIR . '/connex.sqlite');
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0770, true);
        }

        if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $this->pdo->exec('PRAGMA busy_timeout = 5000');
        } elseif (class_exists('SQLite3')) {
            $this->lite = new SQLite3($path);
            $this->lite->enableExceptions(true);
            $this->lite->busyTimeout(5000);
        } else {
            throw new RuntimeException('Weder pdo_sqlite noch sqlite3 ist installiert. Aktiviere eine der Erweiterungen oder nutze DB_DRIVER=mysql.');
        }
        $this->raw('PRAGMA foreign_keys = ON');
        $this->raw('PRAGMA journal_mode = WAL');
    }

    public function raw(string $sql): void
    {
        $this->pdo ? $this->pdo->exec($sql) : $this->lite->exec($sql);
    }

    /** Returns rows for statements that produce rows, [] otherwise. */
    public function run(string $sql, array $params = []): array
    {
        $params = array_values($params);

        if ($this->pdo) {
            $stmt = $this->pdo->prepare($sql);
            foreach ($params as $i => $value) {
                $type = is_int($value) ? PDO::PARAM_INT : (is_null($value) ? PDO::PARAM_NULL : PDO::PARAM_STR);
                $stmt->bindValue($i + 1, is_bool($value) ? (int) $value : $value, $type);
            }
            $stmt->execute();
            $this->changes = $stmt->rowCount();
            return $stmt->columnCount() > 0 ? $stmt->fetchAll() : [];
        }

        $stmt = $this->lite->prepare($sql);
        foreach ($params as $i => $value) {
            $type = is_int($value) || is_bool($value) ? SQLITE3_INTEGER : (is_null($value) ? SQLITE3_NULL : SQLITE3_TEXT);
            $stmt->bindValue($i + 1, is_bool($value) ? (int) $value : $value, $type);
        }
        $result = $stmt->execute();
        $this->changes = $this->lite->changes();
        $rows = [];
        if ($result instanceof SQLite3Result && $result->numColumns() > 0) {
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $rows[] = $row;
            }
            $result->finalize();
        }
        $stmt->close();
        return $rows;
    }

    public function changes(): int
    {
        return $this->changes;
    }

    public function lastId(): int
    {
        return (int) ($this->pdo ? $this->pdo->lastInsertId() : $this->lite->lastInsertRowID());
    }

    public function begin(): void
    {
        $this->pdo ? $this->pdo->beginTransaction() : $this->lite->exec('BEGIN');
    }

    public function commit(): void
    {
        $this->pdo ? $this->pdo->commit() : $this->lite->exec('COMMIT');
    }

    public function rollBack(): void
    {
        $this->pdo ? $this->pdo->rollBack() : $this->lite->exec('ROLLBACK');
    }
}

function db(): Database
{
    static $db = null;
    if ($db === null) {
        try {
            $db = new Database();
            migrate($db);
        } catch (Throwable $e) {
            error_log('[CONNEX] DB error: ' . $e->getMessage());
            http_response_code(500);
            $msg = config('APP_DEBUG', '0') === '1' ? $e->getMessage() : 'Die Datenbank ist gerade nicht erreichbar.';
            exit('<!doctype html><meta charset="utf-8"><title>CONNEX</title><p style="font-family:sans-serif;padding:2rem">' . e($msg) . '</p>');
        }
    }
    return $db;
}

function q_all(string $sql, array $params = []): array
{
    return db()->run($sql, $params);
}

function q_one(string $sql, array $params = []): ?array
{
    return db()->run($sql, $params)[0] ?? null;
}

function q_val(string $sql, array $params = []): mixed
{
    $row = q_one($sql, $params);
    return $row === null ? null : array_values($row)[0];
}

/** Run INSERT/UPDATE/DELETE, returns affected row count. */
function q_exec(string $sql, array $params = []): int
{
    db()->run($sql, $params);
    return db()->changes();
}

function db_last_id(): int
{
    return db()->lastId();
}

function db_tx(callable $fn): mixed
{
    db()->begin();
    try {
        $result = $fn();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

/* ---------- Site settings (key/value) ---------- */

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (q_all('SELECT name, value FROM settings') as $row) {
            $cache[$row['name']] = (string) $row['value'];
        }
    }
    return $cache[$key] ?? $default;
}

function set_setting(string $key, string $value): void
{
    q_exec('DELETE FROM settings WHERE name = ?', [$key]);
    q_exec('INSERT INTO settings (name, value) VALUES (?, ?)', [$key, $value]);
}

/* ---------- Schema ---------- */

function migrate(Database $db): void
{
    $mysql = $db->driver === 'mysql';
    $pk    = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $int   = $mysql ? 'INT' : 'INTEGER';
    $ts    = $mysql ? 'BIGINT' : 'INTEGER';
    $tail  = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $db->run("CREATE TABLE IF NOT EXISTS settings (name VARCHAR(64) PRIMARY KEY, value TEXT)$tail");
    $version = (int) ($db->run("SELECT value FROM settings WHERE name = 'schema_version'")[0]['value'] ?? 0);
    if ($version < 1) {
        migrate_v1($db, $pk, $int, $ts, $tail);
    }
    if ($version < 2) {
        // v2: profile pictures + photos for learning materials
        try {
            $db->run('ALTER TABLE users ADD COLUMN avatar VARCHAR(80) NULL');
        } catch (Throwable) {
            // column exists already
        }
        $db->run("CREATE TABLE IF NOT EXISTS material_images (
            id $pk,
            material_id $int NOT NULL,
            stored_name VARCHAR(80) NOT NULL,
            width $int NOT NULL DEFAULT 0,
            height $int NOT NULL DEFAULT 0,
            size $int NOT NULL DEFAULT 0,
            sort $int NOT NULL DEFAULT 0,
            created_at $ts NOT NULL,
            FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE
        )$tail");
        try {
            $db->run('CREATE INDEX idx_material_images ON material_images (material_id, sort)');
        } catch (Throwable) {
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '2')");
    }
    if ($version < 3) {
        // v3: photos in feed posts
        $db->run("CREATE TABLE IF NOT EXISTS post_images (
            id $pk,
            post_id $int NOT NULL,
            stored_name VARCHAR(80) NOT NULL,
            width $int NOT NULL DEFAULT 0,
            height $int NOT NULL DEFAULT 0,
            sort $int NOT NULL DEFAULT 0,
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
        )$tail");
        try {
            $db->run('CREATE INDEX idx_post_images ON post_images (post_id, sort)');
        } catch (Throwable) {
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '3')");
    }
    if ($version < 4) {
        // v4: digi4school schoolbooks (links only — no credentials, no book content)
        $db->run("CREATE TABLE IF NOT EXISTS books (
            id $pk,
            owner_id $int NOT NULL,
            class_name VARCHAR(32) NOT NULL DEFAULT '',
            title VARCHAR(160) NOT NULL,
            subject VARCHAR(64) NOT NULL DEFAULT '',
            publisher VARCHAR(80) NOT NULL DEFAULT '',
            d4s_url VARCHAR(500) NOT NULL DEFAULT '',
            created_at $ts NOT NULL,
            FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS class_links (
            class_name VARCHAR(32) PRIMARY KEY,
            d4s_url VARCHAR(500) NOT NULL,
            updated_by $int NULL,
            updated_at $ts NOT NULL
        )$tail");
        foreach ([
            'ALTER TABLE materials ADD COLUMN book_id INTEGER NULL',
            "ALTER TABLE materials ADD COLUMN book_page VARCHAR(16) NOT NULL DEFAULT ''",
            'ALTER TABLE lessons ADD COLUMN book_id INTEGER NULL',
            'CREATE INDEX idx_books_class ON books (class_name)',
            'CREATE INDEX idx_books_owner ON books (owner_id)',
        ] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
                // already applied
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '4')");
    }
    if ($version < 5) {
        // v5: timetable from WebUntis (personal iCal link — no WebUntis password stored)
        foreach ([
            'ALTER TABLE users ADD COLUMN untis_ical VARCHAR(600) NULL',
            "ALTER TABLE users ADD COLUMN untis_synced_at $ts NULL",
            'ALTER TABLE users ADD COLUMN untis_error VARCHAR(255) NULL',
        ] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
                // already applied
            }
        }
        $db->run("CREATE TABLE IF NOT EXISTS untis_events (
            id $pk,
            user_id $int NOT NULL,
            start_at $ts NOT NULL,
            end_at $ts NOT NULL,
            subject VARCHAR(160) NOT NULL DEFAULT '',
            room VARCHAR(120) NOT NULL DEFAULT '',
            info VARCHAR(255) NOT NULL DEFAULT '',
            cancelled $int NOT NULL DEFAULT 0,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        try {
            $db->run('CREATE INDEX idx_untis_user_start ON untis_events (user_id, start_at)');
        } catch (Throwable) {
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '5')");
    }
    if ($version < 6) {
        // v6: WebUntis public class timetable (guest access — no login at all)
        foreach ([
            'ALTER TABLE users ADD COLUMN untis_server VARCHAR(120) NULL',
            'ALTER TABLE users ADD COLUMN untis_school VARCHAR(120) NULL',
            'ALTER TABLE users ADD COLUMN untis_school_name VARCHAR(160) NULL',
            "ALTER TABLE users ADD COLUMN untis_class_id $int NULL",
            'ALTER TABLE users ADD COLUMN untis_class VARCHAR(60) NULL',
        ] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
                // already applied
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '6')");
    }
    if ($version < 7) {
        // v7: live updates — one change marker for everyone ("all") and one per user ("u:<id>")
        $db->run("CREATE TABLE IF NOT EXISTS live_revs (scope VARCHAR(40) PRIMARY KEY, rev VARCHAR(40) NOT NULL)$tail");
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '7')");
    }
    if ($version < 8) {
        // v8: push notifications — one row per device, plus the types a user switched off
        $db->run("CREATE TABLE IF NOT EXISTS push_subs (
            id $pk,
            user_id $int NOT NULL,
            endpoint_hash CHAR(40) NOT NULL UNIQUE,
            endpoint VARCHAR(600) NOT NULL,
            p256dh VARCHAR(200) NOT NULL,
            auth VARCHAR(100) NOT NULL,
            ua VARCHAR(120) NOT NULL DEFAULT '',
            created_at $ts NOT NULL,
            last_used $ts NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        try {
            $db->run('CREATE INDEX idx_push_user ON push_subs (user_id)');
        } catch (Throwable) {
        }
        try {
            $db->run("ALTER TABLE users ADD COLUMN push_off VARCHAR(100) NOT NULL DEFAULT ''");
        } catch (Throwable) {
            // already applied
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '8')");
    }
    if ($version < 9) {
        // v9: own video calls — how many people are in a Lernhilfe call right now, and since when
        foreach (["ALTER TABLE help_rooms ADD COLUMN live_count $int NOT NULL DEFAULT 0", "ALTER TABLE help_rooms ADD COLUMN live_since $ts NULL"] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
                // already applied
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '9')");
    }
    if ($version < 10) {
        // v10: server-side rate limits (login, registration, password reset, feedback)
        $db->run("CREATE TABLE IF NOT EXISTS rate_hits (id $pk, k VARCHAR(80) NOT NULL, t $ts NOT NULL)$tail");
        try {
            $db->run('CREATE INDEX idx_rate_k_t ON rate_hits (k, t)');
        } catch (Throwable) {
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '10')");
    }
    if ($version < 11) {
        // v11: look of the phone navigation — 'glass' (Liquid Glass) or 'normal'
        try {
            $db->run("ALTER TABLE users ADD COLUMN nav_style VARCHAR(10) NOT NULL DEFAULT 'glass'");
        } catch (Throwable) {
            // already applied
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '11')");
    }
    if ($version < 12) {
        // v12: Termine (school + class dates, homework done-marks) and timetable change alerts
        $db->run("CREATE TABLE IF NOT EXISTS events (
            id $pk,
            class_name VARCHAR(32) NOT NULL DEFAULT '',
            kind VARCHAR(16) NOT NULL DEFAULT 'other',
            title VARCHAR(160) NOT NULL,
            description TEXT NULL,
            starts_at $ts NOT NULL,
            all_day $int NOT NULL DEFAULT 1,
            created_by $int NULL,
            created_at $ts NOT NULL,
            reminded $int NOT NULL DEFAULT 0,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS event_done (
            event_id $int NOT NULL,
            user_id $int NOT NULL,
            PRIMARY KEY (event_id, user_id),
            FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS untis_alerts (
            id $pk,
            class_key VARCHAR(120) NOT NULL,
            sig VARCHAR(64) NOT NULL,
            starts_at $ts NOT NULL,
            created_at $ts NOT NULL
        )$tail");
        foreach (['CREATE INDEX idx_events_start ON events (starts_at, class_name)', 'CREATE INDEX idx_untis_alerts ON untis_alerts (class_key, sig)'] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '12')");
    }
    if ($version < 13) {
        // v13: group chats (class groups + own groups), photos/voice messages, reactions
        $db->run("CREATE TABLE IF NOT EXISTS chat_groups (
            id $pk,
            name VARCHAR(64) NOT NULL,
            class_name VARCHAR(32) NOT NULL DEFAULT '',
            created_by $int NULL,
            created_at $ts NOT NULL,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS chat_members (
            group_id $int NOT NULL,
            user_id $int NOT NULL,
            role VARCHAR(8) NOT NULL DEFAULT 'member',
            last_read $int NOT NULL DEFAULT 0,
            muted $int NOT NULL DEFAULT 0,
            joined_at $ts NOT NULL,
            PRIMARY KEY (group_id, user_id),
            FOREIGN KEY (group_id) REFERENCES chat_groups(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS group_messages (
            id $pk,
            group_id $int NOT NULL,
            sender_id $int NOT NULL,
            body TEXT NOT NULL,
            kind VARCHAR(8) NOT NULL DEFAULT 'text',
            file VARCHAR(80) NULL,
            meta VARCHAR(120) NULL,
            created_at $ts NOT NULL,
            FOREIGN KEY (group_id) REFERENCES chat_groups(id) ON DELETE CASCADE,
            FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS msg_reactions (
            scope CHAR(1) NOT NULL,
            message_id $int NOT NULL,
            user_id $int NOT NULL,
            emoji VARCHAR(16) NOT NULL,
            created_at $ts NOT NULL,
            PRIMARY KEY (scope, message_id, user_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        foreach ([
            "ALTER TABLE messages ADD COLUMN kind VARCHAR(8) NOT NULL DEFAULT 'text'",
            'ALTER TABLE messages ADD COLUMN file VARCHAR(80) NULL',
            'ALTER TABLE messages ADD COLUMN meta VARCHAR(120) NULL',
            'CREATE INDEX idx_chat_groups_class ON chat_groups (class_name)',
            'CREATE INDEX idx_group_messages ON group_messages (group_id, id)',
            'CREATE INDEX idx_chat_members_user ON chat_members (user_id)',
        ] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '13')");
    }
    if ($version < 14) {
        // v14: polls in posts, Schwarzes Brett (board), Speiseplan (menus)
        $db->run("CREATE TABLE IF NOT EXISTS polls (
            post_id $int PRIMARY KEY,
            multi $int NOT NULL DEFAULT 0,
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS poll_options (
            id $pk,
            post_id $int NOT NULL,
            label VARCHAR(100) NOT NULL,
            sort $int NOT NULL DEFAULT 0,
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS poll_votes (
            option_id $int NOT NULL,
            post_id $int NOT NULL,
            user_id $int NOT NULL,
            created_at $ts NOT NULL,
            PRIMARY KEY (option_id, user_id),
            FOREIGN KEY (option_id) REFERENCES poll_options(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS board_items (
            id $pk,
            user_id $int NOT NULL,
            kind VARCHAR(8) NOT NULL,
            title VARCHAR(120) NOT NULL,
            body TEXT NULL,
            price VARCHAR(30) NOT NULL DEFAULT '',
            place VARCHAR(120) NOT NULL DEFAULT '',
            ride_at $ts NULL,
            stored_name VARCHAR(80) NULL,
            width $int NOT NULL DEFAULT 0,
            height $int NOT NULL DEFAULT 0,
            done $int NOT NULL DEFAULT 0,
            created_at $ts NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS board_replies (
            id $pk,
            item_id $int NOT NULL,
            user_id $int NOT NULL,
            body TEXT NOT NULL,
            created_at $ts NOT NULL,
            FOREIGN KEY (item_id) REFERENCES board_items(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS menus (
            place VARCHAR(16) NOT NULL,
            day VARCHAR(10) NOT NULL,
            meal VARCHAR(16) NOT NULL,
            text VARCHAR(400) NOT NULL,
            price VARCHAR(30) NOT NULL DEFAULT '',
            updated_by $int NULL,
            updated_at $ts NOT NULL,
            PRIMARY KEY (place, day, meal)
        )$tail");
        foreach ([
            'CREATE INDEX idx_poll_options ON poll_options (post_id, sort)',
            'CREATE INDEX idx_poll_votes_post ON poll_votes (post_id, user_id)',
            'CREATE INDEX idx_board_kind ON board_items (done, kind, id)',
            'CREATE INDEX idx_board_replies ON board_replies (item_id, id)',
        ] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '14')");
    }
    if ($version < 15) {
        // v15: flash cards (decks can be shared with the class; progress per person)
        $db->run("CREATE TABLE IF NOT EXISTS decks (
            id $pk,
            user_id $int NOT NULL,
            title VARCHAR(100) NOT NULL,
            subject VARCHAR(64) NOT NULL DEFAULT '',
            class_name VARCHAR(32) NOT NULL DEFAULT '',
            created_at $ts NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS cards (
            id $pk,
            deck_id $int NOT NULL,
            front TEXT NOT NULL,
            back TEXT NOT NULL,
            sort $int NOT NULL DEFAULT 0,
            FOREIGN KEY (deck_id) REFERENCES decks(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS card_progress (
            user_id $int NOT NULL,
            card_id $int NOT NULL,
            box $int NOT NULL DEFAULT 0,
            due_at $ts NOT NULL DEFAULT 0,
            PRIMARY KEY (user_id, card_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (card_id) REFERENCES cards(id) ON DELETE CASCADE
        )$tail");
        foreach (['CREATE INDEX idx_decks_user ON decks (user_id)', 'CREATE INDEX idx_decks_class ON decks (class_name)', 'CREATE INDEX idx_cards_deck ON cards (deck_id, sort)'] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '15')");
    }
    if ($version < 16) {
        // v16: Arbeitsblätter (worksheets with answer fields, answers per student)
        $db->run("CREATE TABLE IF NOT EXISTS worksheets (
            id $pk,
            owner_id $int NOT NULL,
            title VARCHAR(120) NOT NULL,
            subject VARCHAR(64) NOT NULL DEFAULT '',
            class_name VARCHAR(32) NOT NULL DEFAULT '',
            instructions TEXT NULL,
            fields TEXT NULL,
            due_at $ts NULL,
            published $int NOT NULL DEFAULT 0,
            show_solutions $int NOT NULL DEFAULT 1,
            event_id $int NULL,
            created_at $ts NOT NULL,
            FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS worksheet_pages (
            id $pk,
            worksheet_id $int NOT NULL,
            stored_name VARCHAR(80) NOT NULL,
            width $int NOT NULL DEFAULT 0,
            height $int NOT NULL DEFAULT 0,
            sort $int NOT NULL DEFAULT 0,
            FOREIGN KEY (worksheet_id) REFERENCES worksheets(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS worksheet_answers (
            worksheet_id $int NOT NULL,
            user_id $int NOT NULL,
            answers TEXT NOT NULL,
            submitted_at $ts NULL,
            updated_at $ts NOT NULL,
            score VARCHAR(20) NULL,
            feedback TEXT NULL,
            returned $int NOT NULL DEFAULT 0,
            PRIMARY KEY (worksheet_id, user_id),
            FOREIGN KEY (worksheet_id) REFERENCES worksheets(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        foreach (['CREATE INDEX idx_worksheets_class ON worksheets (class_name, published)', 'CREATE INDEX idx_worksheet_pages ON worksheet_pages (worksheet_id, sort)'] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '16')");
    }
    if ($version < 17) {
        // v17: replies — to a chat message (quoted above the answer) and to a comment (shown below it)
        foreach ([
            'ALTER TABLE messages ADD COLUMN reply_to INTEGER NULL',
            'ALTER TABLE group_messages ADD COLUMN reply_to INTEGER NULL',
            'ALTER TABLE comments ADD COLUMN parent_id INTEGER NULL',
        ] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {   // column exists already
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '17')");
    }
    if ($version < 18) {
        // v18: one pinned message per group chat
        foreach (['ALTER TABLE chat_groups ADD COLUMN pinned_id INTEGER NULL', 'ALTER TABLE chat_groups ADD COLUMN pinned_by INTEGER NULL'] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {   // column exists already
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '18')");
    }
    if ($version < 19) {
        // v19: two-factor login (TOTP secret encrypted, recovery codes hashed, last used time step)
        foreach ([
            'ALTER TABLE users ADD COLUMN totp_secret VARCHAR(255) NULL',
            'ALTER TABLE users ADD COLUMN totp_recovery TEXT NULL',
            'ALTER TABLE users ADD COLUMN totp_last INTEGER NULL',
        ] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {   // column exists already
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '19')");
    }
    if ($version < 20) {
        // v20: sign in with Microsoft — "<tenant id>:<object id>" of the linked Microsoft account
        foreach (['ALTER TABLE users ADD COLUMN ms_id VARCHAR(80) NULL', 'CREATE UNIQUE INDEX idx_users_ms_id ON users (ms_id)'] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {   // already applied
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '20')");
    }
    if ($version < 21) {
        // v21: Lehrgänge (each class belongs to one; content is kept apart per Lehrgang), reports, admin log
        $db->run("CREATE TABLE IF NOT EXISTS courses (
            id $pk,
            name VARCHAR(60) NOT NULL,
            starts_on VARCHAR(10) NOT NULL DEFAULT '',
            ends_on VARCHAR(10) NOT NULL DEFAULT '',
            sort $int NOT NULL DEFAULT 0
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS class_courses (
            class_name VARCHAR(32) PRIMARY KEY,
            course_id $int NOT NULL
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS reports (
            id $pk,
            kind VARCHAR(12) NOT NULL,
            item_id $int NOT NULL,
            reporter_id $int NULL,
            reason VARCHAR(300) NOT NULL DEFAULT '',
            status VARCHAR(8) NOT NULL DEFAULT 'open',
            handled_by $int NULL,
            handled_at $ts NULL,
            created_at $ts NOT NULL,
            FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE SET NULL
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS admin_log (
            id $pk,
            admin_id $int NULL,
            action VARCHAR(32) NOT NULL,
            target_id $int NULL,
            detail VARCHAR(300) NOT NULL DEFAULT '',
            created_at $ts NOT NULL
        )$tail");
        // course_id on content: 0 = everybody (teachers, admins, older content), -1 = students without Lehrgang
        foreach (['posts', 'board_items', 'help_rooms', 'materials', 'events'] as $t) {
            try {
                $db->run("ALTER TABLE $t ADD COLUMN course_id $int NOT NULL DEFAULT 0");
            } catch (Throwable) {   // already applied
            }
        }
        foreach ([
            'CREATE INDEX idx_posts_course ON posts (course_id, id)',
            "CREATE INDEX idx_reports_status ON reports (status, id)",
            'CREATE INDEX idx_admin_log ON admin_log (created_at)',
        ] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
            }
        }
        if (!(int) ($db->run('SELECT COUNT(*) AS n FROM courses')[0]['n'] ?? 0)) {
            foreach ([1, 2, 3, 4] as $n) {
                $db->run('INSERT INTO courses (name, sort) VALUES (?, ?)', [$n . '. Lehrgang', $n]);
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '21')");
    }
    if ($version < 22) {
        // v22: warnings and bans with a reason (shown to the person), temporary bans
        $db->run("CREATE TABLE IF NOT EXISTS sanctions (
            id $pk,
            user_id $int NOT NULL,
            kind VARCHAR(8) NOT NULL,
            reason VARCHAR(16) NOT NULL DEFAULT 'other',
            message VARCHAR(500) NOT NULL DEFAULT '',
            ref_kind VARCHAR(12) NULL,
            ref_id $int NULL,
            ref_label VARCHAR(200) NOT NULL DEFAULT '',
            ref_excerpt VARCHAR(400) NOT NULL DEFAULT '',
            until_at $ts NULL,
            admin_id $int NULL,
            created_at $ts NOT NULL,
            seen_at $ts NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        foreach (["ALTER TABLE users ADD COLUMN banned_until $ts NULL", 'CREATE INDEX idx_sanctions_user ON sanctions (user_id, id)'] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {   // already applied
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '22')");
    }
    if ($version < 23) {
        // v23: Notenverwaltung (gradebook per class + subject, items = Leistungen, entries per student)
        $db->run("CREATE TABLE IF NOT EXISTS gradebooks (
            id $pk,
            owner_id $int NULL,
            class_name VARCHAR(32) NOT NULL,
            subject VARCHAR(64) NOT NULL,
            title VARCHAR(120) NOT NULL DEFAULT '',
            mode VARCHAR(8) NOT NULL DEFAULT 'grades',
            categories TEXT NOT NULL,
            scheme VARCHAR(200) NOT NULL DEFAULT '',
            published $int NOT NULL DEFAULT 1,
            calculator $int NOT NULL DEFAULT 1,
            archived $int NOT NULL DEFAULT 0,
            created_at $ts NOT NULL,
            FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS grade_items (
            id $pk,
            gradebook_id $int NOT NULL,
            category VARCHAR(16) NOT NULL,
            title VARCHAR(120) NOT NULL,
            day VARCHAR(10) NOT NULL DEFAULT '',
            max_points $int NULL,
            factor VARCHAR(8) NOT NULL DEFAULT '1',
            created_at $ts NOT NULL,
            FOREIGN KEY (gradebook_id) REFERENCES gradebooks(id) ON DELETE CASCADE
        )$tail");
        $db->run("CREATE TABLE IF NOT EXISTS grade_entries (
            item_id $int NOT NULL,
            user_id $int NOT NULL,
            value VARCHAR(12) NOT NULL,
            comment VARCHAR(300) NOT NULL DEFAULT '',
            updated_at $ts NOT NULL,
            PRIMARY KEY (item_id, user_id),
            FOREIGN KEY (item_id) REFERENCES grade_items(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail");
        foreach (['CREATE INDEX idx_gradebooks_class ON gradebooks (class_name, archived)', 'CREATE INDEX idx_grade_items_gb ON grade_items (gradebook_id, day)', 'CREATE INDEX idx_grade_entries_user ON grade_entries (user_id)'] as $sql) {
            try {
                $db->run($sql);
            } catch (Throwable) {
            }
        }
        $db->run("DELETE FROM settings WHERE name = 'schema_version'");
        $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '23')");
    }
}

function migrate_v1(Database $db, string $pk, string $int, string $ts, string $tail): void
{
    $tables = [
        "CREATE TABLE IF NOT EXISTS users (
            id $pk,
            username VARCHAR(32) NOT NULL UNIQUE,
            email VARCHAR(191) NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            display_name VARCHAR(64) NOT NULL,
            class_name VARCHAR(32) NOT NULL DEFAULT '',
            bio TEXT NULL,
            role VARCHAR(16) NOT NULL DEFAULT 'user',
            avatar_color VARCHAR(16) NOT NULL DEFAULT '#8f0c2e',
            theme VARCHAR(8) NOT NULL DEFAULT 'system',
            banned $int NOT NULL DEFAULT 0,
            created_at $ts NOT NULL,
            last_seen $ts NOT NULL DEFAULT 0
        )$tail",
        "CREATE TABLE IF NOT EXISTS posts (
            id $pk,
            user_id $int NOT NULL,
            body TEXT NOT NULL,
            created_at $ts NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail",
        "CREATE TABLE IF NOT EXISTS post_likes (
            post_id $int NOT NULL,
            user_id $int NOT NULL,
            created_at $ts NOT NULL,
            PRIMARY KEY (post_id, user_id),
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail",
        "CREATE TABLE IF NOT EXISTS comments (
            id $pk,
            post_id $int NOT NULL,
            user_id $int NOT NULL,
            body TEXT NOT NULL,
            created_at $ts NOT NULL,
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail",
        "CREATE TABLE IF NOT EXISTS friendships (
            id $pk,
            requester_id $int NOT NULL,
            addressee_id $int NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            created_at $ts NOT NULL,
            UNIQUE (requester_id, addressee_id),
            FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (addressee_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail",
        "CREATE TABLE IF NOT EXISTS messages (
            id $pk,
            sender_id $int NOT NULL,
            recipient_id $int NOT NULL,
            body TEXT NOT NULL,
            created_at $ts NOT NULL,
            read_at $ts NULL,
            FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail",
        "CREATE TABLE IF NOT EXISTS materials (
            id $pk,
            user_id $int NOT NULL,
            title VARCHAR(160) NOT NULL,
            description TEXT NULL,
            subject VARCHAR(64) NOT NULL DEFAULT '',
            class_name VARCHAR(32) NOT NULL DEFAULT '',
            stored_name VARCHAR(80) NOT NULL,
            original_name VARCHAR(191) NOT NULL,
            mime VARCHAR(100) NOT NULL,
            size $int NOT NULL,
            downloads $int NOT NULL DEFAULT 0,
            created_at $ts NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail",
        "CREATE TABLE IF NOT EXISTS lessons (
            id $pk,
            user_id $int NOT NULL,
            weekday $int NOT NULL,
            start_time VARCHAR(5) NOT NULL,
            end_time VARCHAR(5) NOT NULL,
            subject VARCHAR(64) NOT NULL,
            room VARCHAR(32) NOT NULL DEFAULT '',
            teacher VARCHAR(64) NOT NULL DEFAULT '',
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail",
        "CREATE TABLE IF NOT EXISTS help_rooms (
            id $pk,
            user_id $int NOT NULL,
            kind VARCHAR(8) NOT NULL DEFAULT 'offer',
            subject VARCHAR(64) NOT NULL,
            title VARCHAR(160) NOT NULL,
            description TEXT NULL,
            room_slug VARCHAR(64) NOT NULL,
            starts_at $ts NULL,
            created_at $ts NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail",
        "CREATE TABLE IF NOT EXISTS feedback (
            id $pk,
            user_id $int NULL,
            category VARCHAR(32) NOT NULL,
            message TEXT NOT NULL,
            contact VARCHAR(191) NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'open',
            created_at $ts NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS password_resets (
            id $pk,
            user_id $int NOT NULL,
            token_hash VARCHAR(64) NOT NULL UNIQUE,
            expires_at $ts NOT NULL,
            used $int NOT NULL DEFAULT 0,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$tail",
    ];
    foreach ($tables as $sql) {
        $db->run($sql);
    }

    $indexes = [
        'CREATE INDEX idx_posts_created ON posts (created_at)',
        'CREATE INDEX idx_comments_post ON comments (post_id)',
        'CREATE INDEX idx_messages_pair ON messages (sender_id, recipient_id, id)',
        'CREATE INDEX idx_messages_unread ON messages (recipient_id, read_at)',
        'CREATE INDEX idx_materials_class ON materials (class_name)',
        'CREATE INDEX idx_lessons_user ON lessons (user_id, weekday)',
    ];
    foreach ($indexes as $sql) {
        try {
            $db->run($sql);
        } catch (Throwable) {
            // index already exists
        }
    }

    $db->run("DELETE FROM settings WHERE name IN ('schema_version', 'registration_open', 'announcement', 'registration_code')");
    $db->run("INSERT INTO settings (name, value) VALUES ('schema_version', '1')");
    $db->run("INSERT INTO settings (name, value) VALUES ('registration_open', '1')");
    $db->run("INSERT INTO settings (name, value) VALUES ('registration_code', '')");
    $db->run("INSERT INTO settings (name, value) VALUES ('announcement', '')");
}
