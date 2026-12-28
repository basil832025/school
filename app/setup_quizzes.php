<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/bootstrap.php';

$checkOnly = ($argv[1] ?? '') === '--check';
if (!$checkOnly) {
    $path = dirname(__DIR__) . '/database/quizzes.sql';
    foreach (explode(';', file_get_contents($path)) as $statement) {
        if (trim($statement) !== '') {
            db()->exec($statement);
        }
    }
    if (!query("SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='quizzes' AND COLUMN_NAME='show_player_team'")->fetchColumn()) {
        db()->exec('ALTER TABLE quizzes ADD COLUMN show_player_team BOOLEAN NOT NULL DEFAULT TRUE');
    }
    if (!query("SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='quiz_games' AND COLUMN_NAME='show_player_team_override'")->fetchColumn()) {
        db()->exec('ALTER TABLE quiz_games ADD COLUMN show_player_team_override BOOLEAN DEFAULT NULL');
    }
    foreach ([
        ['quizzes', 'random_questions', 'BOOLEAN NOT NULL DEFAULT FALSE'],
        ['quizzes', 'auto_advance', 'BOOLEAN NOT NULL DEFAULT FALSE'],
        ['quizzes', 'reading_seconds', 'SMALLINT UNSIGNED NOT NULL DEFAULT 15'],
        ['quiz_games', 'question_order', 'JSON DEFAULT NULL'],
        ['quiz_questions', 'kind', "ENUM('choice','truth','order') NOT NULL DEFAULT 'choice'"],
        ['quiz_rounds', 'next_at', 'BIGINT UNSIGNED DEFAULT NULL'],
        ['quiz_round_players', 'question_id', 'INT UNSIGNED DEFAULT NULL, ADD FOREIGN KEY (question_id) REFERENCES quiz_questions(id)'],
    ] as [$table, $column, $definition]) {
        if (!query('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',
            [$table, $column])->fetchColumn()) {
            db()->exec("ALTER TABLE $table ADD COLUMN $column $definition");
        }
    }
}

// The original schema used a unique quiz_id, allowing only one room per quiz.
$legacyIndexes = query("SELECT INDEX_NAME FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='quiz_games' AND NON_UNIQUE=0
    GROUP BY INDEX_NAME HAVING COUNT(*)=1 AND MAX(COLUMN_NAME)='quiz_id'")->fetchAll(PDO::FETCH_COLUMN);
if (!$checkOnly) {
    if ($legacyIndexes) {
        if (!query("SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='quiz_games' AND NON_UNIQUE=1
            AND SEQ_IN_INDEX=1 AND COLUMN_NAME='quiz_id'")->fetchColumn()) {
            $lookupIndex = in_array('quiz_games_quiz_id', $legacyIndexes, true)
                ? 'quiz_games_quiz_lookup' : 'quiz_games_quiz_id';
            db()->exec('ALTER TABLE quiz_games ADD INDEX ' . $lookupIndex . ' (quiz_id)');
        }
        foreach ($legacyIndexes as $index) {
            db()->exec('ALTER TABLE quiz_games DROP INDEX `' . str_replace('`', '``', $index) . '`');
        }
        $legacyIndexes = [];
    }
    db()->exec('INSERT IGNORE INTO quiz_classes (quiz_id,class_id) SELECT id,class_id FROM quizzes');
}

$required = [
    'quizzes' => 'id teacher_id class_id subject_id title team_count distribution seconds tie_rule show_player_team random_questions auto_advance reading_seconds',
    'quiz_classes' => 'quiz_id class_id',
    'quiz_questions' => 'id quiz_id prompt kind options correct image_url explanation explanation_image_url',
    'quiz_games' => 'id quiz_id code status show_player_team_override question_order',
    'quiz_teams' => 'game_id number',
    'quiz_players' => 'game_id student_id name team ready',
    'quiz_rounds' => 'id game_id question_id deadline next_at status points',
    'quiz_round_players' => 'round_id student_id question_id name team answer correct',
    'classes' => 'id',
    'subjects' => 'id',
];
$columns = query('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()')->fetchAll();
$actual = [];
foreach ($columns as $column) {
    $actual[$column['TABLE_NAME']][] = $column['COLUMN_NAME'];
}

fwrite(STDOUT, 'Database: ' . query('SELECT DATABASE()')->fetchColumn() . PHP_EOL);
$problems = [];
foreach ($legacyIndexes as $index) {
    $problems[] = 'Legacy unique index on quiz_games.quiz_id (' . $index . '). Run php app/setup_quizzes.php without --check.';
}
foreach ($required as $table => $fields) {
    if (!isset($actual[$table])) {
        $problems[] = 'Missing table: ' . $table;
        continue;
    }
    foreach (array_diff(explode(' ', $fields), $actual[$table]) as $field) {
        $problems[] = 'Missing column: ' . $table . '.' . $field;
    }
}
if ($problems) {
    fwrite(STDERR, implode(PHP_EOL, $problems) . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "Quiz tables are ready.\n");
