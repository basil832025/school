<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/bootstrap.php';
foreach (explode(';', file_get_contents(dirname(__DIR__) . '/database/works.sql')) as $statement) {
    if (trim($statement) !== '') {
        db()->exec($statement);
    }
}
echo "Work tables are ready.\n";
