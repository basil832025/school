<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/bootstrap.php';

$path = dirname(__DIR__) . '/database/quizzes.sql';
foreach (explode(';', file_get_contents($path)) as $statement) {
    if (trim($statement) !== '') {
        db()->exec($statement);
    }
}

// Existing installations used a unique quiz_id, allowing only one room per quiz.
$legacyIndex = query("SELECT INDEX_NAME FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='quiz_games' AND COLUMN_NAME='quiz_id' AND NON_UNIQUE=0")->fetchColumn();
if ($legacyIndex !== false) {
    if (!query("SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='quiz_games' AND INDEX_NAME='quiz_games_quiz_id'")->fetchColumn()) {
        db()->exec('ALTER TABLE quiz_games ADD INDEX quiz_games_quiz_id (quiz_id)');
    }
    db()->exec('ALTER TABLE quiz_games DROP INDEX `' . str_replace('`', '``', $legacyIndex) . '`');
}
db()->exec('INSERT IGNORE INTO quiz_classes (quiz_id,class_id) SELECT id,class_id FROM quizzes');

fwrite(STDOUT, "Quiz tables are ready.\n");
