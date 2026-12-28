<?php
declare(strict_types=1);

function quizState(string $code, bool $staff, int $account): array
{
    $state = quizReadState($code, $staff, $account, true);
    if ($state !== null) {
        return $state;
    }
    // Only a due transition needs a write lock. Recheck the latest round under that lock
    // because another device or the teacher may have advanced it since the first read.
    quizTransaction(function () use ($code, $staff, $account) {
        $game = quizGame($code, $staff, $account, true);
        if (!$staff && !query('SELECT 1 FROM quiz_players WHERE game_id=? AND student_id=?',
            [$game['id'], $account])->fetchColumn()) {
            throw new DomainException('Спочатку приєднайтесь до вікторини.');
        }
        quizAdvanceDueRound($game);
    });
    return quizReadState($code, $staff, $account, false);
}

function quizReadState(string $code, bool $staff, int $account, bool $checkAdvance): ?array
{
    return quizTransaction(function () use ($code, $staff, $account, $checkAdvance) {
        $game = quizGame($code, $staff, $account);
        $id = (int) $game['id'];
        $member = $staff ? null : query('SELECT student_id,team,ready FROM quiz_players WHERE game_id=? AND student_id=?',
            [$id, $account])->fetch();
        if (!$staff && !$member) {
            throw new DomainException('Спочатку приєднайтесь до вікторини.');
        }
        $rounds = query('SELECT * FROM quiz_rounds WHERE game_id=? ORDER BY id', [$id])->fetchAll();
        $round = $rounds ? $rounds[array_key_last($rounds)] : null;
        if ($member) {
            $member['assigned'] = $member['team'] !== null;
            if ($game['status'] === 'finished' && $round) {
                $member['team'] = query('SELECT team FROM quiz_round_players WHERE round_id=? AND student_id=?',
                    [$round['id'], $account])->fetchColumn() ?: $member['team'];
            } elseif (!$game['show_player_team'] && $game['status'] !== 'finished') {
                unset($member['team']);
            }
        }
        $now = quizClock();
        if ($checkAdvance && $round && $game['status'] === 'playing' && $game['auto_advance']
            && ($round['status'] === 'closed' || ($round['status'] === 'open' && $now >= $round['deadline'])
                || ($round['status'] === 'published' && $round['next_at'] !== null && $now >= $round['next_at']))) {
            return null;
        }
        $scores = array_fill(1, (int) $game['team_count'], 0);
        $published = 0;
        foreach ($rounds as $played) {
            if ($played['status'] === 'published') {
                $published++;
                foreach (quizJson($played['points']) as $team => $points) {
                    $scores[$team] += $points;
                }
            }
        }
        $state = ['title' => $game['title'], 'status' => $game['status'], 'scores' => $scores,
            'published' => $published, 'member' => $member, 'round' => null];
        if ($round) {
            $status = $round['status'] === 'open' && $now >= $round['deadline'] ? 'closed' : $round['status'];
            $state['round'] = ['id' => (int) $round['id'], 'number' => count($rounds), 'status' => $status];
            if ($game['status'] === 'playing' && $status === 'published' && $round['next_at'] !== null) {
                $state['round']['nextRemaining'] = max(0, (int) $round['next_at'] - $now);
            }
            if ($status !== 'interrupted' || $staff) {
                $state['round'] += quizRoundState($game, $round, $staff, $account, $now);
            }
        }
        if ($staff) {
            $state['randomQuestions'] = (bool) $game['random_questions'];
            if ($game['status'] === 'lobby') {
                $state['showPlayerTeam'] = (bool) $game['show_player_team'];
            }
            $state['distribution'] = $game['distribution'];
            $state['players'] = quizPlayers($id);
            $state['questions'] = $game['status'] === 'finished' || $state['randomQuestions'] ? [] : quizUnusedQuestions($game);
            if ($state['randomQuestions'] && $game['status'] !== 'finished') {
                $state['remainingQuestions'] = (int) query('SELECT COUNT(*) FROM quiz_questions WHERE quiz_id=?',
                    [$game['quiz_id']])->fetchColumn() - count($rounds);
            }
            $state['stats'] = query("SELECT p.student_id,p.name,
                COUNT(CASE WHEN rp.correct=1 THEN 1 END) AS correct,
                COUNT(CASE WHEN rp.correct=0 THEN 1 END) AS incorrect,
                COUNT(CASE WHEN r.id IS NOT NULL AND rp.correct IS NULL THEN 1 END) AS missing
                FROM quiz_players p
                LEFT JOIN (quiz_round_players rp JOIN quiz_rounds r ON r.id=rp.round_id AND r.status='published')
                    ON rp.student_id=p.student_id AND r.game_id=p.game_id
                WHERE p.game_id=? GROUP BY p.student_id,p.name ORDER BY p.name,p.student_id", [$id])->fetchAll();
            if ($game['status'] === 'finished') {
                $state['history'] = array_map(static function ($played) use ($game, $account, $now) {
                    return ['id' => (int) $played['id'], 'status' => $played['status']]
                        + quizRoundState($game, $played, true, $account, $now);
                }, $rounds);
                foreach ($state['history'] as $index => &$played) {
                    $played['number'] = $index + 1;
                }
                unset($played);
            }
        }
        return $state;
    });
}

function quizRoundState(array $game, array $round, bool $staff, int $account, int $now): array
{
    $players = $staff || $round['status'] === 'published' ? quizRoundPlayers((int) $round['id']) : [];
    $own = $staff ? null : query('SELECT team,answer,correct,question_id FROM quiz_round_players
        WHERE round_id=? AND student_id=?', [$round['id'], $account])->fetch();
    $individual = $staff && $game['random_questions'];
    $result = ['remaining' => max(0, (int) $round['deadline'] - $now), 'answered' => isset($own['answer'])];
    if (!$individual) {
        $question = query('SELECT * FROM quiz_questions WHERE id=?', [$own['question_id'] ?? $round['question_id']])->fetch();
        $correct = quizJson($question['correct']);
        $result += ['kind' => $question['kind'], 'prompt' => $question['prompt'], 'image' => $question['image_url'],
            'options' => quizJson($question['options']), 'multiple' => count($correct) > 1];
    }
    if ($game['show_player_team'] || $game['status'] === 'finished') {
        $result['team'] = $own['team'] ?? null;
    }
    if ($staff || $round['status'] === 'published') {
        if (!$individual) {
            $result += ['correct' => $correct, 'explanation' => $question['explanation'],
                'explanationImage' => $question['explanation_image_url']];
            if (!$staff) {
                $result['ownAnswer'] = isset($own['answer']) ? quizJson($own['answer']) : [];
                $result['ownCorrect'] = isset($own['answer']) ? (bool) $own['correct'] : null;
            }
        }
        $result += ['counts' => quizCounts((int) $game['team_count'], $players),
            'points' => $round['points'] ? quizJson($round['points']) : null];
    }
    if ($staff) {
        if ($individual) {
            $questions = query('SELECT id,prompt,options,correct,kind FROM quiz_questions WHERE id IN
                (SELECT question_id FROM quiz_round_players WHERE round_id=?)', [$round['id']])->fetchAll();
            $result['questions'] = array_column($questions, null, 'id');
            foreach ($result['questions'] as &$item) {
                $item['options'] = quizJson($item['options']);
                $item['correct'] = quizJson($item['correct']);
            }
            unset($item);
        }
        foreach ($players as &$player) {
            $player['answer'] = $player['answer'] === null ? null : quizJson($player['answer']);
        }
        $result['players'] = $players;
    }
    return $result;
}
