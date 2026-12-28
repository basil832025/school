<?php
declare(strict_types=1);

function quizCode(mixed $code): ?string
{
    if (!is_string($code)) {
        return null;
    }
    $code = preg_replace('/^\s+|\s+$/u', '', $code);
    return $code !== null && preg_match('/^(?:[0-9]{4}|[A-Fa-f0-9]{8})$/D', $code)
        ? strtoupper($code) : null;
}

function quizCheckCsrf(): void
{
    if (!is_string($_POST['csrf'] ?? null) || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403);
        throw new DomainException('Оновіть сторінку та повторіть дію.');
    }
}

function quizTeacherError(Throwable $error, string $action): string
{
    if ($error instanceof DomainException) {
        return $error->getMessage();
    }

    $reference = bin2hex(random_bytes(4));
    error_log('[quiz ' . $reference . '] ' . $action . ': ' . $error);
    $operation = match ($action) {
        'create' => 'Не вдалося створити вікторину.',
        'save_settings' => 'Не вдалося зберегти налаштування вікторини.',
        'save_classes' => 'Не вдалося зберегти призначені класи.',
        'save_question' => 'Не вдалося зберегти запитання.',
        'import_questions' => 'Не вдалося імпортувати запитання.',
        'replace_questions' => 'Не вдалося замінити запитання.',
        'delete_question' => 'Не вдалося видалити запитання.',
        'open' => 'Не вдалося відкрити кімнату.',
        'recount' => 'Не вдалося перерахувати бали.',
        'next' => 'Не вдалося почати тур.',
        'publish' => 'Не вдалося показати правильну відповідь.',
        'finish' => 'Не вдалося завершити вікторину.',
        'load' => 'Не вдалося завантажити вікторини.',
        default => 'Не вдалося виконати дію у вікторині.',
    };
    $databaseCode = $error instanceof PDOException ? (int) ($error->errorInfo[1] ?? 0) : 0;
    $databaseMessage = $error instanceof PDOException ? (string) ($error->errorInfo[2] ?? '') : '';
    $reason = match ($databaseCode) {
        1054 => (preg_match("/Unknown column '(?:[a-z0-9_]+\\.)*([a-z0-9_]+)'/i", $databaseMessage, $match)
            ? 'База даних не знаходить поле ' . $match[1] . '.'
            : 'База даних не знаходить потрібне поле.')
            . ' Попросіть адміністратора перевірити структуру командою php app/setup_quizzes.php --check.',
        1146 => (preg_match("/Table '(?:[a-z0-9_]+\\.)*(quiz[a-z0-9_]*)' doesn't exist/i", $databaseMessage, $match)
            ? 'База даних не знаходить таблицю ' . $match[1] . '.'
            : 'База даних не знаходить потрібну таблицю.')
            . ' Попросіть адміністратора перевірити структуру командою php app/setup_quizzes.php --check.',
        1044, 1045, 1142, 1143 => 'База даних відхилила доступ. Попросіть адміністратора перевірити права підключення і запису.',
        1205, 1213 => 'Одночасне оновлення заблокувало цю дію. Повторіть спробу.',
        1040, 2002, 2003, 2006, 2013 => 'Зв’язок із базою даних перервався. Оновіть сторінку й перевірте стан вікторини перед повторною спробою.',
        1451, 1452 => 'Пов’язані дані змінилися. Оновіть сторінку й перевірте вибрані класи, предмет або кімнату.',
        1062 => $action === 'open' && preg_match("/for key '(?:[a-z0-9_]+\\.)*(?:quiz_id|quiz_games_quiz_id)'$/i", $databaseMessage)
            ? 'Стара схема бази дозволяє лише одну кімнату на вікторину. Попросіть адміністратора виконати php app/setup_quizzes.php і повторіть відкриття кімнати.'
            : 'У базі вже є запис із таким ідентифікатором. Оновіть сторінку й перевірте, чи створено запис.',
        default => 'Сервер не зміг завершити дію. Передайте код помилки адміністратору.',
    };
    return $operation . ' ' . $reason . ' Код помилки ' . $reference . '.';
}

function quizJson(string $value): array
{
    return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
}

function quizClock(): int
{
    return (int) floor(microtime(true) * 1000);
}

function quizInt(string $name, int $min, int $max): int
{
    $value = filter_var($_POST[$name] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($value === false) {
        throw new DomainException(match ($name) {
            'subject_id' => 'Оберіть предмет зі списку.',
            'teams' => "Кількість команд має бути цілим числом від $min до $max.",
            'seconds' => "Час на відповідь має бути цілим числом від $min до $max секунд.",
            'reading_seconds' => "Час на читання пояснення має бути цілим числом від $min до $max секунд.",
            default => 'Вибраний запис недоступний. Оновіть сторінку й повторіть дію.',
        });
    }
    return $value;
}

function quizChoice(string $name, array $values): string
{
    $value = $_POST[$name] ?? '';
    if (!in_array($value, $values, true)) {
        throw new DomainException('Оберіть доступний варіант.');
    }
    return $value;
}

function quizTransaction(callable $operation): mixed
{
    db()->beginTransaction();
    try {
        $result = $operation();
        db()->commit();
        return $result;
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $error;
    }
}

function quizSettings(): array
{
    $subject = quizInt('subject_id', 1, PHP_INT_MAX);
    if (!query('SELECT id FROM subjects WHERE id = ?', [$subject])->fetchColumn()) {
        throw new DomainException('Оберіть предмет зі списку.');
    }
    $title = $_POST['title'] ?? '';
    if (!is_string($title) || trim($title) === '' || mb_strlen(trim($title)) > 150) {
        throw new DomainException('Введіть назву вікторини довжиною до 150 символів.');
    }
    return [$subject, trim($title), quizInt('teams', 2, 20), quizChoice('distribution', ['random','balanced','manual']),
        quizInt('seconds', 1, 3600), quizChoice('tie_rule', ['leaders','single']), quizInt('show_player_team', 0, 1),
        isset($_POST['random_questions']) ? quizInt('random_questions', 0, 1) : 0,
        isset($_POST['auto_advance']) ? quizInt('auto_advance', 0, 1) : 0,
        isset($_POST['reading_seconds']) ? quizInt('reading_seconds', 5, 3600) : 15];
}

function quizDraftAction(string $action, int $teacherId, array &$uploadedPaths): int
{
    return quizTransaction(function () use ($action, $teacherId, &$uploadedPaths) {
        if ($action === 'create') {
            $classes = selectedClasses();
            query('INSERT INTO quizzes (teacher_id,class_id,subject_id,title,team_count,distribution,seconds,tie_rule,
                show_player_team,random_questions,auto_advance,reading_seconds)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [$teacherId, $classes[0], ...quizSettings()]);
            $id = (int) db()->lastInsertId();
            quizSaveClasses($id, $classes);
            return $id;
        }
        $id = quizInt('quiz_id', 1, PHP_INT_MAX);
        $quiz = query('SELECT * FROM quizzes WHERE id = ? AND teacher_id = ? FOR UPDATE', [$id, $teacherId])->fetch();
        if (!$quiz) {
            throw new DomainException('Вікторина недоступна.');
        }
        if ($action === 'recount') {
            if (($_POST['confirm_recount'] ?? '') !== '1') {
                throw new DomainException('Підтвердьте перерахунок балів завершеної гри.');
            }
            $gameId = quizInt('game_id', 1, PHP_INT_MAX);
            $code = query("SELECT code FROM quiz_games WHERE id=? AND quiz_id=? AND status='finished'",
                [$gameId, $id])->fetchColumn();
            if (!$code) {
                throw new DomainException('Вибрана завершена кімната недоступна.');
            }
            $game = quizGame($code, true, $teacherId, true);
            $game['tie_rule'] = quizChoice('tie_rule', ['leaders', 'single']);
            $_SESSION['quiz_notice'] = quizRecountPublished($game, true)
                ? 'Бали опублікованих турів перераховано.'
                : 'Бали вже відповідають обраному правилу.';
            return $id;
        }
        if ($action === 'save_classes') {
            quizSaveClasses($id, selectedClasses());
            query("DELETE p FROM quiz_players p JOIN quiz_games g ON g.id=p.game_id
                LEFT JOIN students s ON s.id=p.student_id
                LEFT JOIN quiz_classes c ON c.quiz_id=g.quiz_id AND c.class_id=s.class_id
                WHERE g.quiz_id=? AND g.status='lobby' AND c.class_id IS NULL", [$id]);
            return $id;
        }
        $lastGame = query('SELECT status FROM quiz_games WHERE quiz_id = ? ORDER BY id DESC LIMIT 1', [$id])->fetchColumn();
        if ($action === 'save_settings') {
            if ($lastGame && $lastGame !== 'finished') {
                throw new DomainException('Завершіть поточну гру, щоб змінити налаштування наступної кімнати.');
            }
            query('UPDATE quizzes SET subject_id=?,title=?,team_count=?,distribution=?,seconds=?,tie_rule=?,
                show_player_team=?,random_questions=?,auto_advance=?,reading_seconds=? WHERE id=?',
                [...quizSettings(), $id]);
            return $id;
        }
        if ($action === 'open') {
            if ($lastGame && $lastGame !== 'finished') {
                throw new DomainException('Спочатку завершіть поточну гру.');
            }
            if (!query('SELECT id FROM quiz_questions WHERE quiz_id = ? LIMIT 1', [$id])->fetchColumn()) {
                throw new DomainException('Додайте щонайменше одне запитання.');
            }
            $game = quizCreateRoom($id);
            for ($team = 1; $team <= $quiz['team_count']; $team++) {
                query('INSERT INTO quiz_teams (game_id,number) VALUES (?,?)', [$game, $team]);
            }
            return $id;
        }
        if ($lastGame) {
            throw new DomainException('Запитання зафіксовано після відкриття першої кімнати.');
        }
        if ($action === 'import_questions' || $action === 'replace_questions') {
            if ($action === 'replace_questions' && ($_POST['confirm_replace'] ?? '') !== '1') {
                throw new DomainException('Підтвердьте заміну всіх запитань вікторини.');
            }
            require_once __DIR__ . '/question_import.php';
            require_once __DIR__ . '/quiz_import.php';
            $questions = quizImportQuestions(uploadedQuestionXml('quiz_questions'));
            if ($action === 'replace_questions') {
                query('DELETE FROM quiz_questions WHERE quiz_id=?', [$id]);
            }
            foreach ($questions as $values) {
                quizInsertQuestion($id, array_slice($values, 0, 6), $values[6]);
            }
            return $id;
        }
        if ($action === 'delete_question') {
            query('DELETE FROM quiz_questions WHERE id = ? AND quiz_id = ?', [quizInt('question_id', 1, PHP_INT_MAX), $id]);
            return $id;
        }
        if ($action !== 'save_question') {
            throw new DomainException('Невідома дія.');
        }
        $question = quizInt('question_id', 0, PHP_INT_MAX);
        $kind = isset($_POST['kind']) ? quizChoice('kind', ['choice', 'truth', 'order']) : 'choice';
        if ($kind === 'truth') {
            $options = ['Правда', 'Вигадка'];
            $correct = [(int) quizChoice('truth', ['1', '2'])];
        } elseif ($kind === 'order') {
            [$options, $correct] = quizOrderAnswers($_POST['options'] ?? []);
        } else {
            [$options, $correct] = quizFormAnswers($_POST['options'] ?? [], $_POST['correct'] ?? []);
        }
        $explanation = $_POST['explanation'] ?? '';
        if (!is_string($explanation) || mb_strlen($explanation) > 10000) {
            throw new DomainException('Пояснення має містити до 10 000 символів.');
        }
        $image = imageData($_POST['image_url'] ?? '', 'medium')[0];
        $explanationImage = imageData($_POST['explanation_image_url'] ?? '', 'medium')[0];
        $image = quizUpload('question_image', $uploadedPaths) ?? $image;
        $explanationImage = quizUpload('explanation_image', $uploadedPaths) ?? $explanationImage;
        $values = [textField('prompt', 10000), json_encode($options, JSON_THROW_ON_ERROR),
            json_encode($correct, JSON_THROW_ON_ERROR), $image, trim($explanation), $explanationImage];
        if ($question) {
            query('UPDATE quiz_questions SET prompt=?,options=?,correct=?,image_url=?,explanation=?,explanation_image_url=?,kind=?
                WHERE id=? AND quiz_id=?', [...$values, $kind, $question, $id]);
        } else {
            quizInsertQuestion($id, $values, $kind);
        }
        return $id;
    });
}

function quizCreateRoom(int $quizId): int
{
    $used = query('SELECT code FROM quiz_games WHERE CHAR_LENGTH(code)=4')->fetchAll(PDO::FETCH_COLUMN);
    $available = array_diff(range(1000, 9999), $used);
    if (!$available) {
        throw new DomainException('Усі чотиризначні коди кімнат уже використано.');
    }
    while ($available) {
        $index = array_rand($available);
        try {
            query('INSERT INTO quiz_games (quiz_id,code) VALUES (?,?)', [$quizId, (string) $available[$index]]);
            return (int) db()->lastInsertId();
        } catch (PDOException $error) {
            // Another teacher may have just opened a room with the same code.
            if ((int) ($error->errorInfo[1] ?? 0) !== 1062
                || !preg_match("/for key '(?:[a-z_]+\\.)?code'$/i", $error->errorInfo[2] ?? '')) {
                throw $error;
            }
            unset($available[$index]);
        }
    }
    throw new DomainException('Усі чотиризначні коди кімнат уже використано.');
}

function quizOrderAnswers(mixed $rows): array
{
    if (!is_array($rows)) {
        throw new DomainException('Додайте кроки в правильній послідовності.');
    }
    [$steps] = quizFormAnswers($rows, [], false);
    if (count(array_unique($steps)) !== count($steps)) {
        throw new DomainException('Кожен крок має бути унікальним.');
    }
    $order = range(1, count($steps));
    $shuffled = $order;
    shuffle($shuffled);
    if ($shuffled === $order) {
        $shuffled[] = array_shift($shuffled);
    }
    $options = array_map(static fn($index) => $steps[$index - 1], $shuffled);
    $correct = array_map(static fn($index) => array_search($index, $shuffled, true) + 1, $order);
    return [$options, $correct];
}

function quizFormAnswers(mixed $rows, mixed $marked, bool $requireCorrect = true): array
{
    if (!is_array($rows) || count($rows) > 12 || !is_array($marked) || count($marked) > 12) {
        throw new DomainException('Додайте від 2 до 12 варіантів відповіді.');
    }
    foreach ($marked as $index) {
        if (!is_string($index) || !preg_match('/^(?:[1-9]|1[0-2])$/D', $index)
            || !is_string($rows[$index] ?? null) || trim($rows[$index]) === '') {
            throw new DomainException('Заповніть усі варіанти, позначені як правильні.');
        }
    }
    $options = $correct = [];
    ksort($rows, SORT_NUMERIC);
    foreach ($rows as $index => $value) {
        if (!is_int($index) || $index < 1 || $index > 12 || !is_string($value) || preg_match('/\R/u', trim($value))) {
            throw new DomainException('Кожен варіант має містити один рядок тексту.');
        }
        if (trim($value) !== '') {
            $options[] = trim($value);
            if (in_array((string) $index, $marked, true)) {
                $correct[] = count($options);
            }
        }
    }
    if (count($options) < 2 || mb_strlen(implode("\n", $options)) > 6000) {
        throw new DomainException('Додайте від 2 до 12 варіантів загальною довжиною до 6000 символів.');
    }
    if ($requireCorrect && !$correct) {
        throw new DomainException('Позначте щонайменше один правильний варіант.');
    }
    return [$options, $correct];
}

function quizInsertQuestion(int $quiz, array $values, string $kind = 'choice'): void
{
    query('INSERT INTO quiz_questions (prompt,options,correct,image_url,explanation,explanation_image_url,quiz_id,kind)
        VALUES (?,?,?,?,?,?,?,?)', [...$values, $quiz, $kind]);
}

function quizSaveClasses(int $quiz, array $classes): void
{
    // Keep the legacy class column in sync so rerunning the migration preserves the selection.
    query('UPDATE quizzes SET class_id=? WHERE id=?', [$classes[0], $quiz]);
    query('DELETE FROM quiz_classes WHERE quiz_id=?', [$quiz]);
    foreach ($classes as $class) {
        query('INSERT INTO quiz_classes (quiz_id,class_id) VALUES (?,?)', [$quiz, $class]);
    }
}

function quizCanJoin(array $game, array $student): bool
{
    return $game['status'] === 'lobby' && !empty($student['class_id'])
        && (bool) query('SELECT 1 FROM quiz_classes WHERE quiz_id=? AND class_id=?',
            [$game['quiz_id'], $student['class_id']])->fetchColumn();
}

function quizTeacherList(int $teacherId, int $class, int $subject, string $status, string $sort): array
{
    $conditions = ['q.teacher_id=?'];
    $params = [$teacherId];
    if ($class > 0) {
        $conditions[] = 'EXISTS (SELECT 1 FROM quiz_classes access WHERE access.quiz_id=q.id AND access.class_id=?)';
        $params[] = $class;
    }
    if ($subject > 0) {
        $conditions[] = 'q.subject_id=?';
        $params[] = $subject;
    }
    if ($status === 'draft') {
        $conditions[] = 'g.id IS NULL';
    } elseif ($status !== '') {
        $conditions[] = 'g.status=?';
        $params[] = $status;
    }
    $order = match ($sort) {
        'oldest' => 'q.id ASC',
        'title_asc' => 'q.title ASC',
        'title_desc' => 'q.title DESC',
        'class_asc' => 'class_sort IS NULL, class_sort ASC',
        'class_desc' => 'class_sort IS NULL, class_sort DESC',
        'subject_asc' => 's.name ASC',
        'subject_desc' => 's.name DESC',
        'questions_asc' => 'question_count ASC',
        'questions_desc' => 'question_count DESC',
        'status_asc' => 'status ASC',
        'status_desc' => 'status DESC',
        'games_asc' => 'game_count ASC',
        'games_desc' => 'game_count DESC',
        'last' => 'g.id DESC',
        default => 'q.id DESC',
    };
    return query("SELECT q.id,q.title,s.name AS subject_name,COALESCE(g.status,'draft') AS status,
        (SELECT GROUP_CONCAT(CONCAT(c.grade,IF(c.section='', '', CONCAT('-',c.section)))
            ORDER BY c.grade,c.section SEPARATOR ', ')
            FROM quiz_classes qc JOIN classes c ON c.id=qc.class_id WHERE qc.quiz_id=q.id) AS class_names,
        (SELECT MIN(CONCAT(LPAD(c.grade,3,'0'),c.section))
            FROM quiz_classes qc JOIN classes c ON c.id=qc.class_id WHERE qc.quiz_id=q.id) AS class_sort,
        (SELECT COUNT(*) FROM quiz_questions question WHERE question.quiz_id=q.id) AS question_count,
        (SELECT COUNT(*) FROM quiz_games played WHERE played.quiz_id=q.id) AS game_count,
        (SELECT MAX(finished.id) FROM quiz_games finished WHERE finished.quiz_id=q.id AND finished.status='finished') AS finished_game_id
        FROM quizzes q JOIN subjects s ON s.id=q.subject_id
        LEFT JOIN quiz_games g ON g.id=(SELECT MAX(latest.id) FROM quiz_games latest WHERE latest.quiz_id=q.id)
        WHERE " . implode(' AND ', $conditions) . " ORDER BY $order,q.id DESC", $params)->fetchAll();
}

function quizUpload(string $field, array &$uploadedPaths): ?string
{
    $file = $_FILES[$field] ?? [];
    return uploadQuestionImage($file['error'] ?? UPLOAD_ERR_NO_FILE, $file['tmp_name'] ?? null, $uploadedPaths);
}

function quizGame(string $code, bool $staff, int $account, bool $lock = false): array
{
    $game = query('SELECT g.*, q.title,q.teacher_id,q.subject_id,q.distribution,q.seconds,q.tie_rule,q.auto_advance,q.reading_seconds,
        COALESCE(g.show_player_team_override,q.show_player_team) AS show_player_team,
        IF(g.status=\'lobby\',q.random_questions,g.question_order IS NOT NULL) AS random_questions,
        (SELECT COUNT(*) FROM quiz_teams t WHERE t.game_id=g.id) AS team_count
        FROM quiz_games g JOIN quizzes q ON q.id=g.quiz_id WHERE g.code=?' . ($lock ? ' FOR UPDATE' : ''), [$code])->fetch();
    if (!$game || ($staff && (int) $game['teacher_id'] !== $account)) {
        throw new DomainException('Кімната недоступна.');
    }
    return $game;
}

function quizPlayers(int $game): array
{
    return query('SELECT student_id,name,team,ready FROM quiz_players WHERE game_id=? ORDER BY name,student_id', [$game])->fetchAll();
}

function quizRound(int $game): ?array
{
    return query('SELECT * FROM quiz_rounds WHERE game_id=? ORDER BY id DESC LIMIT 1', [$game])->fetch() ?: null;
}

function quizRoundPlayers(int $round): array
{
    return query('SELECT student_id,name,team,answer,correct,question_id FROM quiz_round_players WHERE round_id=? ORDER BY team,name,student_id',
        [$round])->fetchAll();
}

function quizDistribute(array $game, array $players): void
{
    if ($game['distribution'] === 'manual') {
        throw new DomainException('Призначте учасників вручну.');
    }
    shuffle($players);
    $count = (int) $game['team_count'];
    $sizes = array_fill(1, $count, 0);
    $grades = [];
    if ($game['distribution'] === 'balanced') {
        $rows = query("SELECT latest.student_id, AVG(a.grade) AS average FROM (
            SELECT aa.id AS attempt_id, aa.student_id,
                ROW_NUMBER() OVER (PARTITION BY aa.student_id,aa.test_id ORDER BY aa.graded_at DESC,aa.id DESC) AS recency
            FROM attempts aa JOIN tests t ON t.id=aa.test_id
            JOIN quiz_players p ON p.student_id=aa.student_id AND p.game_id=?
            JOIN students s ON s.id=p.student_id AND s.class_id=aa.class_id
            WHERE t.subject_id=? AND aa.status='graded' AND aa.grade IS NOT NULL
            ) latest JOIN attempts a ON a.id=latest.attempt_id WHERE latest.recency=1 GROUP BY latest.student_id",
            [$game['id'], $game['subject_id']])->fetchAll();
        $grades = array_column($rows, 'average', 'student_id');
        usort($players, static fn($a, $b) => ($grades[$b['student_id']] ?? -1) <=> ($grades[$a['student_id']] ?? -1));
    }
    foreach ($players as $index => $player) {
        $team = $index % $count + 1;
        if ($game['distribution'] === 'balanced') {
            if (!isset($grades[$player['student_id']])) {
                $team = array_search(min($sizes), $sizes, true);
            } elseif (intdiv($index, $count) % 2 === 1) {
                $team = $count + 1 - $team;
            }
        }
        $sizes[$team]++;
        if ((int) $player['team'] !== $team) {
            query('UPDATE quiz_players SET team=?,ready=0 WHERE game_id=? AND student_id=?', [$team, $game['id'], $player['student_id']]);
        }
    }
}

function quizCounts(int $count, array $players): array
{
    $teams = array_fill(1, $count, ['correct' => 0, 'total' => 0]);
    foreach ($players as $player) {
        $team = $player['team'];
        $teams[$team]['total']++;
        $teams[$team]['correct'] += (int) $player['correct'];
    }
    return $teams;
}

function quizPoints(array $game, array $players): array
{
    $teams = quizCounts((int) $game['team_count'], $players);
    $points = array_fill_keys(array_keys($teams), 0);
    $fewestMisses = PHP_INT_MAX;
    $leaders = [];
    foreach ($teams as $number => $team) {
        if ($team['correct'] === 0) {
            continue;
        }
        $misses = $team['total'] - $team['correct'];
        if ($misses < $fewestMisses) {
            $fewestMisses = $misses;
            $leaders = [];
        }
        if ($misses === $fewestMisses) {
            $leaders[] = $number;
        }
    }
    if (count($leaders) === 1 || $game['tie_rule'] === 'leaders') {
        foreach ($leaders as $number) {
            $points[$number] = 1;
        }
    }
    return $points;
}

// Call within a transaction after locking the room.
function quizRecountPublished(array $game, bool $apply): array
{
    $rounds = query("SELECT id,points FROM quiz_rounds WHERE game_id=? AND status='published' ORDER BY id",
        [$game['id']])->fetchAll();
    $changes = [];
    foreach ($rounds as $index => $round) {
        $before = quizJson($round['points']);
        $after = quizPoints($game, quizRoundPlayers((int) $round['id']));
        if ($before === $after) {
            continue;
        }
        $changes[] = [$index + 1, $before, $after];
        if ($apply) {
            query('UPDATE quiz_rounds SET points=? WHERE id=?', [json_encode($after, JSON_THROW_ON_ERROR), $round['id']]);
        }
    }
    return $changes;
}

function quizLiveAction(string $code, bool $staff, array $account, string $action): void
{
    quizTransaction(function () use ($code, $staff, $account, $action) {
        $game = quizGame($code, $staff, (int) $account['id'], true);
        $id = (int) $game['id'];
        $round = quizRound($id);
        $previouslySaved = $action === 'answer' && !$staff
            && query('SELECT rp.answer FROM quiz_round_players rp JOIN quiz_rounds r ON r.id=rp.round_id
                WHERE r.game_id=? AND rp.round_id=? AND rp.student_id=?',
                [$id, quizInt('round_id', 1, PHP_INT_MAX), $account['id']])->fetchColumn();
        if ($previouslySaved || ($staff && $action === 'finish' && $game['status'] === 'finished')) {
            return;
        }
        if ($game['status'] === 'finished') {
            throw new DomainException('Вікторину завершено.');
        }
        if ($round && $round['status'] === 'open' && quizClock() >= $round['deadline']) {
            $round['status'] = quizCloseRound($game, $round);
        }
        if (!$staff) {
            quizStudentAction($game, $round, $account, $action);
            return;
        }
        quizTeacherAction($game, $round, $action);
    });
}

function quizStudentAction(array $game, ?array $round, array $student, string $action): void
{
    $id = (int) $game['id'];
    $studentId = (int) $student['id'];
    $player = query('SELECT * FROM quiz_players WHERE game_id=? AND student_id=?', [$id, $studentId])->fetch();
    if ($action === 'join') {
        if ($player) {
            return;
        }
        if (!quizCanJoin($game, $student)) {
            throw new DomainException('Реєстрація закрита або ваш клас не має доступу до цієї кімнати.');
        }
        query('INSERT INTO quiz_players (game_id,student_id,name) VALUES (?,?,?)', [$id, $studentId, $student['full_name']]);
        return;
    }
    if (!$player) {
        throw new DomainException('Спочатку приєднайтесь до вікторини.');
    }
    if ($action === 'ready' && $game['status'] === 'lobby' && $player['team']) {
        if ($game['show_player_team'] && (int) $player['team'] !== quizInt('team', 1, (int) $game['team_count'])) {
            throw new DomainException('Команду змінено. Підтвердьте готовність для нової команди.');
        }
        query('UPDATE quiz_players SET ready=1 WHERE game_id=? AND student_id=?', [$id, $studentId]);
        return;
    }
    if ($action !== 'answer' || !$round || (int) $round['id'] !== quizInt('round_id', 1, PHP_INT_MAX)
        || $round['status'] !== 'open' || quizClock() >= $round['deadline']) {
        throw new DomainException('Приймання відповідей у цьому турі закрито.');
    }
    $question = query('SELECT q.options,q.correct,q.kind FROM quiz_round_players rp JOIN quiz_questions q
        ON q.id=COALESCE(rp.question_id,?) WHERE rp.round_id=? AND rp.student_id=?',
        [$round['question_id'], $round['id'], $studentId])->fetch();
    if (!$question) {
        throw new DomainException('Запитання недоступне.');
    }
    $submitted = $_POST['answer'] ?? [];
    if (!is_array($submitted) || !$submitted || count($submitted) > 12) {
        throw new DomainException('Оберіть відповідь.');
    }
    $limit = count(quizJson($question['options']));
    foreach ($submitted as $value) {
        if (!is_string($value) || !ctype_digit($value) || (int) $value < 1 || (int) $value > $limit) {
            throw new DomainException('Варіант відповіді недоступний.');
        }
    }
    $answer = array_values(array_unique(array_map('intval', $submitted)));
    if ($question['kind'] === 'order') {
        if (count($answer) !== $limit || count($submitted) !== $limit) {
            throw new DomainException('Розташуйте всі кроки по одному разу.');
        }
    } else {
        sort($answer);
    }
    if (count(quizJson($question['correct'])) === 1 && count($answer) > 1) {
        throw new DomainException('Оберіть один варіант.');
    }
    $saved = query('UPDATE quiz_round_players SET answer=?,correct=? WHERE round_id=? AND student_id=? AND answer IS NULL',
        [json_encode($answer, JSON_THROW_ON_ERROR), (int) ($answer === quizJson($question['correct'])), $round['id'], $studentId]);
    if (!$saved->rowCount()) {
        throw new DomainException('Відповідь недоступна.');
    }
    if (!query('SELECT 1 FROM quiz_round_players WHERE round_id=? AND answer IS NULL LIMIT 1', [$round['id']])->fetchColumn()) {
        quizCloseRound($game, $round);
    }
}

function quizUnusedQuestions(array $game): array
{
    return query('SELECT id,prompt FROM quiz_questions WHERE quiz_id=? AND id NOT IN
        (SELECT question_id FROM quiz_rounds WHERE game_id=?) ORDER BY id', [$game['quiz_id'], $game['id']])->fetchAll();
}

function quizCloseRound(array $game, array $round): string
{
    if ($game['auto_advance']) {
        quizPublishRound($game, $round);
        return 'published';
    }
    query("UPDATE quiz_rounds SET status='closed' WHERE id=?", [$round['id']]);
    return 'closed';
}

function quizPublishRound(array $game, array $round): void
{
    $points = quizPoints($game, quizRoundPlayers((int) $round['id']));
    $nextAt = $game['auto_advance'] && quizUnusedQuestions($game)
        ? quizClock() + (int) $game['reading_seconds'] * 1000 : null;
    query("UPDATE quiz_rounds SET status='published',points=?,next_at=? WHERE id=?",
        [json_encode($points, JSON_THROW_ON_ERROR), $nextAt, $round['id']]);
}

function quizAdvanceDueRound(array $game): void
{
    if (!$game['auto_advance'] || $game['status'] !== 'playing') {
        return;
    }
    $round = quizRound((int) $game['id']);
    if (!$round) {
        return;
    }
    if ($round['status'] === 'closed' || ($round['status'] === 'open' && quizClock() >= $round['deadline'])) {
        quizPublishRound($game, $round);
    } elseif ($round['status'] === 'published' && $round['next_at'] !== null && quizClock() >= $round['next_at']) {
        quizStartRound($game, quizPlayers((int) $game['id']), null);
    }
}

function quizTeacherAction(array $game, ?array $round, string $action): void
{
    $id = (int) $game['id'];
    $lobby = $game['status'] === 'lobby';
    switch ($action) {
        case 'finish':
            if ($round && in_array($round['status'], ['open','closed'], true)) {
                query("UPDATE quiz_rounds SET status='interrupted' WHERE id=?", [$round['id']]);
            }
            query("UPDATE quiz_games SET status='finished' WHERE id=?", [$id]);
            return;
        case 'team_visibility':
            if (!$lobby) {
                throw new DomainException('Видимість команд можна змінити лише до першого туру.');
            }
            query('UPDATE quiz_games SET show_player_team_override=? WHERE id=?',
                [quizInt('show_player_team', 0, 1), $id]);
            return;
        case 'distribute':
            if ($lobby) {
                quizDistribute($game, quizPlayers($id));
                return;
            }
            break;
        case 'remove':
            if ($lobby) {
                query('DELETE FROM quiz_players WHERE game_id=? AND student_id=?', [$id, quizInt('student_id', 1, PHP_INT_MAX)]);
                return;
            }
            break;
        case 'move':
            $team = quizInt('team', 1, (int) $game['team_count']);
            query('UPDATE quiz_players SET team=?,ready=0 WHERE game_id=? AND student_id=? AND (team IS NULL OR team<>?)',
                [$team, $id, quizInt('student_id', 1, PHP_INT_MAX), $team]);
            return;
        case 'next':
            $previous = quizInt('round_id', 0, PHP_INT_MAX);
            if ($game['auto_advance'] && $round && $previous < (int) $round['id']) {
                return;
            }
            if ((int) ($round['id'] ?? 0) !== $previous || ($round && $round['status'] !== 'published')) {
                break;
            }
            $players = quizPlayers($id);
            $counts = array_count_values(array_filter(array_column($players, 'team')));
            if ($lobby && (count($counts) !== (int) $game['team_count']
                || in_array(0, array_map('intval', array_column($players, 'ready')), true))) {
                throw new DomainException('Заповніть усі команди. Перед першим туром усі учні мають підтвердити готовність.');
            }
            $question = $game['random_questions'] ? null : quizInt('question_id', 1, PHP_INT_MAX);
            quizStartRound($game, $players, $question);
            return;
        case 'publish':
            if ($round && (int) $round['id'] === quizInt('round_id', 1, PHP_INT_MAX)) {
                if ($round['status'] === 'published') {
                    return;
                }
                if ($round['status'] === 'closed') {
                    quizPublishRound($game, $round);
                    return;
                }
            }
            break;
    }
    throw new DomainException('Ця дія зараз недоступна. Оновіть стан гри.');
}

function quizStartRound(array $game, array $players, ?int $question): void
{
    if ($game['random_questions']) {
        quizStartRandomRound($game, $players);
        return;
    }
    $id = (int) $game['id'];
    $unused = array_column(quizUnusedQuestions($game), 'id');
    $question ??= $unused[0] ?? null;
    if ($question === null || !in_array($question, array_map('intval', $unused), true)) {
        throw new DomainException('Запитання недоступне.');
    }
    query("UPDATE quiz_games SET status='playing' WHERE id=?", [$id]);
    query('INSERT INTO quiz_rounds (game_id,question_id,deadline) VALUES (?,?,?)',
        [$id, $question, quizClock() + (int) $game['seconds'] * 1000]);
    $roundId = (int) db()->lastInsertId();
    query('INSERT INTO quiz_round_players (round_id,student_id,name,team)
        SELECT ?,student_id,name,team FROM quiz_players WHERE game_id=?', [$roundId, $id]);
}

function quizStartRandomRound(array $game, array $players): void
{
    $id = (int) $game['id'];
    $order = $game['question_order'] ? quizJson($game['question_order']) : [];
    if (!$order) {
        $order = query('SELECT id FROM quiz_questions WHERE quiz_id=? ORDER BY id', [$game['quiz_id']])->fetchAll(PDO::FETCH_COLUMN);
        shuffle($order);
    }
    $used = query('SELECT question_id FROM quiz_rounds WHERE game_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN);
    $available = array_diff($order, $used);
    if (!$available) {
        throw new DomainException('Усі запитання використано.');
    }
    $turn = array_rand($available);
    query("UPDATE quiz_games SET status='playing',question_order=? WHERE id=?", [json_encode($order, JSON_THROW_ON_ERROR), $id]);
    query('INSERT INTO quiz_rounds (game_id,question_id,deadline) VALUES (?,?,?)',
        [$id, $order[$turn], quizClock() + (int) $game['seconds'] * 1000]);
    $roundId = (int) db()->lastInsertId();
    // The roster order is fixed after registration. Rotating the shuffled list gives each
    // player every question once, with the fewest possible repeats within a turn.
    foreach ($players as $index => $player) {
        $question = $order[($turn + $index) % count($order)];
        query('INSERT INTO quiz_round_players (round_id,student_id,name,team,question_id) VALUES (?,?,?,?,?)',
            [$roundId, $player['student_id'], $player['name'], $player['team'], $question]);
    }
}
