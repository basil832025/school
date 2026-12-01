<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/bootstrap.php';

$path = dirname(__DIR__) . '/database/quizzes.sql';
foreach (explode(';', file_get_contents($path)) as $statement) {
    if (trim($statement) !== '') {
        db()->exec($statement);
    }
}

fwrite(STDOUT, "Quiz tables are ready.\n");
