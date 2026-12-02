<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/quiz.php';

$code = quizCode($argv[1] ?? null);
$options = array_slice($argv, 2);
$apply = in_array('--apply', $options, true);
$leaders = in_array('--tie-rule=leaders', $options, true);
$single = in_array('--tie-rule=single', $options, true);
if (!$code || ($leaders && $single) || array_diff($options, ['--apply', '--tie-rule=leaders', '--tie-rule=single'])) {
    fwrite(STDERR, "Usage: php app/recount_quiz.php ROOM_CODE [--apply] [--tie-rule=leaders|single]\n");
    exit(1);
}
$tieRule = $leaders ? 'leaders' : ($single ? 'single' : null);

try {
    [$game, $changes] = quizTransaction(function () use ($code, $apply, $tieRule) {
        $game = quizGame($code, false, 0, true);
        if ($game['status'] === 'lobby') {
            throw new DomainException('This room is still in the lobby and has no published rounds.');
        }
        $game['tie_rule'] = $tieRule ?? $game['tie_rule'];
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
        return [$game, $lines];
    });
    printf("Room %s — %s (%s). Tie rule: %s%s.%s", $code, $game['title'], $game['status'],
        $game['tie_rule'], $tieRule === null ? ' (current quiz setting)' : ' (specified)', PHP_EOL);
    echo $changes ? implode(PHP_EOL, $changes) . PHP_EOL : "No points need to change.\n";
    echo $apply ? "Changes saved.\n" : "Preview only. Add --apply to save the changes.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
