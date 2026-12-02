<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/quiz.php';

$code = quizCode($argv[1] ?? null);
$apply = ($argv[2] ?? '') === '--apply';
if (!$code || ($argc !== 2 && !($argc === 3 && $apply))) {
    fwrite(STDERR, "Usage: php app/recount_quiz.php ROOM_CODE [--apply]\n");
    exit(1);
}

try {
    $changes = quizTransaction(function () use ($code, $apply) {
        $game = quizGame($code, false, 0, true);
        if ($game['status'] !== 'playing') {
            throw new DomainException('Only a quiz game in progress can be recalculated.');
        }
        $rounds = query("SELECT id,points FROM quiz_rounds WHERE game_id=? AND status='published' ORDER BY id",
            [$game['id']])->fetchAll();
        $lines = [];
        foreach ($rounds as $index => $round) {
            $before = quizJson($round['points']);
            $after = quizPoints($game, quizRoundPlayers((int) $round['id']));
            if ($before === $after) {
                continue;
            }
            $lines[] = sprintf('Round %d: %s -> %s', $index + 1, implode(':', $before), implode(':', $after));
            if ($apply) {
                query('UPDATE quiz_rounds SET points=? WHERE id=?', [json_encode($after, JSON_THROW_ON_ERROR), $round['id']]);
            }
        }
        return $lines;
    });
    echo $changes ? implode(PHP_EOL, $changes) . PHP_EOL : "No points need to change.\n";
    echo $apply ? "Changes saved.\n" : "Preview only. Add --apply to save the changes.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
