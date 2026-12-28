<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/teacher_actions.php';
require __DIR__ . '/app/quiz.php';
require __DIR__ . '/app/quiz_state.php';

header('Cache-Control: no-store');
$account = teacher();
if (!$account || $account['role'] !== 'teacher') {
    if (isset($_GET['live'])) {
        http_response_code(401);
        exit;
    }
    redirect('teacher.php');
}
$staff = true;
if (isset($_GET['live'])) {
    require __DIR__ . '/app/quiz_endpoint.php';
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$viewGame = filter_input(INPUT_GET, 'game', FILTER_VALIDATE_INT) ?: 0;
$newQuiz = !$id && (($_GET['new'] ?? '') === '1' || ($_POST['action'] ?? '') === 'create');
$statuses = ['draft' => 'Чернетка', 'lobby' => 'Кімната відкрита', 'playing' => 'Триває', 'finished' => 'Завершено'];
$listColumns = ['title' => 'Назва', 'class' => 'Класи', 'subject' => 'Предмет', 'questions' => 'Запитань',
    'status' => 'Стан', 'games' => 'Ігор'];
$sortOptions = ['newest' => 'Спочатку нові', 'oldest' => 'Спочатку старі', 'last' => 'За останньою відкритою кімнатою'];
foreach ($listColumns as $key => $label) {
    $sortOptions[$key . '_asc'] = $label . ' ↑';
    $sortOptions[$key . '_desc'] = $label . ' ↓';
}
$filterClass = max(0, filter_input(INPUT_GET, 'class', FILTER_VALIDATE_INT) ?: 0);
$filterSubject = max(0, filter_input(INPUT_GET, 'subject', FILTER_VALIDATE_INT) ?: 0);
$filterStatus = is_string($_GET['status'] ?? null) && isset($statuses[$_GET['status']]) ? $_GET['status'] : '';
$sort = is_string($_GET['sort'] ?? null) && isset($sortOptions[$_GET['sort']]) ? $_GET['sort'] : 'newest';
$error = '';
$notice = $_SESSION['quiz_notice'] ?? '';
unset($_SESSION['quiz_notice']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uploads = [];
    $action = '';
    try {
        quizCheckCsrf();
        $action = textField('action', 40);
        $id = quizDraftAction($action, (int) $account['id'], $uploads);
        if ($action === 'import_questions') {
            $_SESSION['quiz_notice'] = 'Запитання з XML додано до вікторини.';
        } elseif ($action === 'replace_questions') {
            $_SESSION['quiz_notice'] = 'Усі запитання вікторини замінено запитаннями з XML.';
        } elseif ($action === 'save_settings') {
            $_SESSION['quiz_notice'] = 'Налаштування вікторини збережено.';
        }
        redirect('teacher-quizzes.php?id=' . $id
            . (in_array($action, ['save_classes', 'save_settings', 'recount'], true) && $viewGame ? '&game=' . $viewGame : ''));
    } catch (Throwable $problem) {
        foreach ($uploads as $file) {
            @unlink($file);
        }
        $error = quizTeacherError($problem, $action);
    }
}

$loadError = '';
try {
    $draft = $id ? query('SELECT * FROM quizzes WHERE id=? AND teacher_id=?', [$id, $account['id']])->fetch() : null;
    $games = $draft ? query('SELECT id,code,status FROM quiz_games WHERE quiz_id=? ORDER BY id DESC', [$id])->fetchAll() : [];
    $latestGame = $games[0] ?? null;
    $game = (array_column($games, null, 'id')[$viewGame] ?? null) ?? $latestGame;
    $assigned = $draft ? query('SELECT class_id FROM quiz_classes WHERE quiz_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN) : [];
    $questions = $draft && !$game ? query('SELECT * FROM quiz_questions WHERE quiz_id=? ORDER BY id', [$id])->fetchAll() : [];
    $classes = query('SELECT * FROM classes ORDER BY grade,section')->fetchAll();
    $subjects = (!$id || $draft) ? query('SELECT * FROM subjects ORDER BY name')->fetchAll() : [];
    $list = !$id && !$newQuiz ? quizTeacherList((int) $account['id'], $filterClass, $filterSubject, $filterStatus, $sort) : [];
} catch (PDOException $problem) {
    http_response_code(503);
    $loadError = quizTeacherError($problem, 'load');
    $draft = null;
}

function quizClassChoices(array $classes, array $selected): void
{
    $checked = array_map('strval', array_filter($selected, 'is_scalar'));
    ?>
    <fieldset><legend>Доступно для класів</legend><div class="class-choices">
    <?php foreach ($classes as $class): ?>
        <label><input type="checkbox" name="classes[]" value="<?= e($class['id']) ?>"
            <?= in_array((string) $class['id'], $checked, true) ? 'checked' : '' ?>> <?= e(className($class)) ?></label>
    <?php endforeach ?>
    </div></fieldset>
    <?php
}

function quizSettingsFields(array $subjects, array $values): void
{
    ?>
    <label>Назва<input name="title" required maxlength="150" value="<?= e($values['title'] ?? '') ?>"></label>
    <label>Предмет<select name="subject_id" required><option value="">Оберіть предмет</option>
        <?php foreach ($subjects as $subject): ?>
            <option value="<?= e($subject['id']) ?>" <?= e($values['subject_id'] ?? '') === (string) $subject['id'] ? 'selected' : '' ?>>
                <?= e($subject['name']) ?>
            </option>
        <?php endforeach ?>
    </select></label>
    <label>Кількість команд<input name="teams" type="number" min="2" max="20" required value="<?= e($values['teams'] ?? 2) ?>"></label>
    <label>Час на відповідь, секунд<input name="seconds" type="number" min="1" max="3600" required value="<?= e($values['seconds'] ?? 30) ?>"></label>
    <label>Перехід до наступного запитання<select name="auto_advance">
        <option value="0">Вручну</option>
        <option value="1" <?= e($values['auto_advance'] ?? 0) === '1' ? 'selected' : '' ?>>Автоматично після показу відповіді</option>
    </select></label>
    <label>Час на читання правильної відповіді, секунд
        <input name="reading_seconds" type="number" min="5" max="3600" required value="<?= e($values['reading_seconds'] ?? 15) ?>">
    </label>
    <label>Порядок запитань<select name="random_questions">
        <option value="0">Одне запитання для всіх</option>
        <option value="1" <?= e($values['random_questions'] ?? 0) === '1' ? 'selected' : '' ?>>Випадковий для кожного учня</option>
    </select></label>
    <label>Команда учня<select name="show_player_team">
        <option value="1">Показувати під час гри</option>
        <option value="0" <?= e($values['show_player_team'] ?? 1) === '0' ? 'selected' : '' ?>>Приховувати до завершення гри</option>
    </select></label>
    <?php foreach ([
        'distribution' => ['Розподіл', ['random' => 'Випадковий', 'balanced' => 'За оцінками', 'manual' => 'Вручну']],
        'tie_rule' => ['Правило нічиєї', ['leaders' => 'Бал кожному лідеру', 'single' => 'Бал лише за одноосібну перемогу']],
    ] as $field => [$label, $choices]): ?>
        <label><?= e($label) ?><select name="<?= e($field) ?>">
            <?php foreach ($choices as $value => $text): ?>
                <option value="<?= e($value) ?>" <?= ($values[$field] ?? '') === $value ? 'selected' : '' ?>><?= e($text) ?></option>
            <?php endforeach ?>
        </select></label>
    <?php endforeach;
}

$submittedClasses = is_array($_POST['classes'] ?? null) ? $_POST['classes'] : [];

pageStart('Вікторини', 'Кабінет учителя', true, 'quizzes');
?>
<link rel="stylesheet" href="assets/quiz.css?v=<?= e(filemtime(__DIR__ . '/assets/quiz.css')) ?>">
<main class="quiz-shell">
<?php if ($error || $loadError): ?><p class="quiz-error" role="alert"><?= e($error ?: $loadError) ?></p><?php endif ?>
<?php if ($notice): ?><p class="quiz-panel" role="status"><?= e($notice) ?></p><?php endif ?>
<?php if ($draft): ?>
    <a href="teacher-quizzes.php">Усі вікторини</a>
    <h1><?= e($draft['title']) ?></h1>
    <details class="quiz-panel" <?= !$game || ($_POST['action'] ?? '') === 'save_classes' ? 'open' : '' ?>>
        <summary>Призначені класи</summary>
        <form method="post" class="quiz-form">
            <?= csrf() ?><input type="hidden" name="quiz_id" value="<?= e($id) ?>">
            <?php quizClassChoices($classes, ($_POST['action'] ?? '') === 'save_classes' ? $submittedClasses : $assigned); ?>
            <?php if (($latestGame['status'] ?? '') === 'lobby'): ?>
                <p>Якщо зняти позначку з класу, його учнів буде вилучено з кімнати очікування.</p>
            <?php endif ?>
            <div><button name="action" value="save_classes">Зберегти класи</button></div>
        </form>
    </details>
    <?php if (!$latestGame || $latestGame['status'] === 'finished' || $game['id'] === $latestGame['id']):
        $settingsRetry = ($_POST['action'] ?? '') === 'save_settings';
        $settings = $settingsRetry ? $_POST : ['teams' => $draft['team_count']] + $draft;
    ?>
        <details class="quiz-panel" id="quiz-settings" <?= !$latestGame || $settingsRetry ? 'open' : '' ?>
            <?= $latestGame && $latestGame['status'] !== 'finished' ? 'hidden' : '' ?>>
            <summary>Налаштування вікторини</summary>
            <form method="post" class="quiz-form">
                <?= csrf() ?><input type="hidden" name="quiz_id" value="<?= e($id) ?>">
                <?php quizSettingsFields($subjects, $settings); ?>
                <div><button name="action" value="save_settings">Зберегти налаштування</button></div>
            </form>
        </details>
    <?php endif ?>
<?php endif ?>
<?php if ($draft && $game): ?>
    <?php if (count($games) > 1): ?>
        <nav class="quiz-panel" aria-label="Історія ігор"><strong>Історія ігор</strong><ul>
        <?php foreach ($games as $index => $item): ?>
            <li><a href="?id=<?= e($id) ?>&amp;game=<?= e($item['id']) ?>" <?= $item['id'] === $game['id'] ? 'aria-current="page"' : '' ?>>
                Гра <?= count($games) - $index ?> · <?= e($item['code']) ?> · <?= e($statuses[$item['status']]) ?></a></li>
        <?php endforeach ?>
        </ul></nav>
    <?php endif ?>
    <?php if ($latestGame['status'] === 'finished' || $game['id'] === $latestGame['id']): ?>
        <form method="post" class="quiz-panel" id="quiz-reopen" <?= $latestGame['status'] !== 'finished' ? 'hidden' : '' ?>>
            <?= csrf() ?><input type="hidden" name="quiz_id" value="<?= e($id) ?>">
            <button name="action" value="open">Відкрити нову кімнату</button>
        </form>
    <?php endif ?>
    <p>Код кімнати <strong class="quiz-code"><?= e($game['code']) ?></strong> · <a href="quiz.php?code=<?= e($game['code']) ?>">Посилання для учнів</a></p>
    <?php if ($game['status'] === 'finished'): ?>
        <details class="quiz-panel" <?= ($_POST['action'] ?? '') === 'recount' ? 'open' : '' ?>>
            <summary>Перерахувати бали цієї гри</summary>
            <form method="post" class="quiz-form">
                <?= csrf() ?>
                <input type="hidden" name="quiz_id" value="<?= e($id) ?>">
                <input type="hidden" name="game_id" value="<?= e($game['id']) ?>">
                <label>Правило нічиєї<select name="tie_rule">
                    <option value="leaders">Бал кожному лідеру</option>
                    <option value="single" <?= $draft['tie_rule'] === 'single' ? 'selected' : '' ?>>Бал лише за одноосібну перемогу</option>
                </select></label>
                <label class="quiz-inline-checkbox"><input type="checkbox" name="confirm_recount" value="1" required> Підтверджую перерахунок усіх опублікованих турів цієї гри</label>
                <div><button name="action" value="recount">Перерахувати бали</button></div>
            </form>
        </details>
    <?php endif ?>
    <?php $code = $game['code']; require __DIR__ . '/app/quiz_live_view.php'; ?>
<?php elseif ($draft): ?>
    <section class="quiz-panel" id="quiz-import">
        <h2>Імпорт запитань з XML</h2>
        <p>Надішліть шаблон ШІ разом із темою вікторини, а отриманий XML завантажте сюди. До 200 запитань і 1 МБ на файл.</p>
        <p><a class="import-template" href="assets/quiz-questions-template.xml" download>Завантажити XML-шаблон вікторини</a></p>
        <form method="post" enctype="multipart/form-data" class="quiz-form">
            <?= csrf() ?><input type="hidden" name="quiz_id" value="<?= e($id) ?>">
            <label>XML-файл<input type="file" name="questions_xml" accept=".xml,text/xml,application/xml" required></label>
            <div><button name="action" value="import_questions">Додати запитання з XML</button></div>
            <?php if ($questions): ?>
                <details <?= ($_POST['action'] ?? '') === 'replace_questions' ? 'open' : '' ?>>
                    <summary>Замінити всі запитання</summary>
                    <p class="hint">Після перевірки XML попередні запитання буде замінено. Налаштування вікторини збережуться.</p>
                    <label class="quiz-inline-checkbox"><input type="checkbox" name="confirm_replace" value="1"> Підтверджую заміну всіх запитань</label>
                    <button class="attempt-button-delete" name="action" value="replace_questions">Імпортувати із заміною</button>
                </details>
            <?php endif ?>
        </form>
    </section>
    <?php
    foreach ([...$questions, null] as $index => $question):
        $questionId = $question['id'] ?? 0;
        $options = $question ? quizJson($question['options']) : [];
        $correct = $question ? quizJson($question['correct']) : [];
        $kind = $question['kind'] ?? 'choice';
        if ($kind === 'order') {
            $options = array_map(static fn($index) => $options[$index - 1], $correct);
        }
        $retry = $error && ($_POST['action'] ?? '') === 'save_question'
            && ($_POST['question_id'] ?? '') === (string) $questionId;
        $formQuestion = $retry ? $_POST : ($question ?? []);
        $formKind = $formQuestion['kind'] ?? 'choice';
        $formRows = $retry && is_array($_POST['options'] ?? null)
            ? $_POST['options'] : ['', ...$options];
        $formCorrect = $retry
            ? (is_array($_POST['correct'] ?? null) ? $_POST['correct'] : [])
            : array_map('strval', $correct);
        $rowCount = min(12, max(4, $retry ? count($formRows) : count($options)));
    ?>
        <article class="quiz-panel question-preview">
        <?php if ($question): ?>
            <h3><?= $index + 1 ?>. <?= nl2br(e($question['prompt'])) ?></h3>
            <p class="hint"><?= match ($kind) {
                'truth' => 'Правда чи вигадка?',
                'order' => 'Що було спочатку?',
                default => count($correct) > 1 ? 'Кілька правильних відповідей' : 'Одна правильна відповідь',
            } ?></p>
            <?php questionImage($question, 'Ілюстрація до запитання'); ?>
            <ul class="quiz-option-preview">
                <?php foreach ($options as $optionIndex => $option):
                    $isCorrect = in_array($optionIndex + 1, $correct, true);
                ?>
                    <li class="<?= $isCorrect && $kind !== 'order' ? 'correct-answer' : '' ?>"><?= $kind === 'order' ? ($optionIndex + 1) . '. ' : ($isCorrect ? '✓ ' : '○ ') ?><?= e($option) ?></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
        <details <?= !$question || $retry ? 'open' : '' ?>>
            <summary><?= $question ? 'Редагувати запитання' : 'Додати запитання' ?></summary>
            <form method="post" class="quiz-form" enctype="multipart/form-data">
                <?= csrf() ?>
                <input type="hidden" name="quiz_id" value="<?= e($id) ?>">
                <input type="hidden" name="question_id" value="<?= e($question['id'] ?? 0) ?>">
                <label>Тип запитання<select name="kind">
                    <option value="choice">Вибір відповіді</option>
                    <option value="truth" <?= $formKind === 'truth' ? 'selected' : '' ?>>Правда чи вигадка?</option>
                    <option value="order" <?= $formKind === 'order' ? 'selected' : '' ?>>Що було спочатку?</option>
                </select></label>
                <label>Запитання<textarea name="prompt" required maxlength="10000"><?= e($formQuestion['prompt'] ?? '') ?></textarea></label>
                <label>Посилання на зображення запитання<input name="image_url" maxlength="2000" value="<?= e($formQuestion['image_url'] ?? '') ?>"></label>
                <label>Або файл зображення запитання<input type="file" name="question_image" accept="image/png,image/jpeg,image/webp,image/gif"></label>
                <label data-truth-answer hidden>Правильна відповідь<select name="truth">
                    <option value="1">Правда</option>
                    <option value="2" <?= ($formQuestion['truth'] ?? ($correct[0] ?? 1)) == 2 ? 'selected' : '' ?>>Вигадка</option>
                </select></label>
                <fieldset data-quiz-options>
                    <legend>Варіанти відповіді</legend>
                    <p class="hint">Заповніть щонайменше два рядки й позначте правильні варіанти.</p>
                    <?php for ($row = 1; $row <= $rowCount; $row++): ?>
                        <div class="option-row">
                            <input type="text" name="options[<?= $row ?>]" maxlength="6000" aria-label="Варіант <?= $row ?>"
                                placeholder="Варіант <?= $row ?>" value="<?= e($formRows[$row] ?? '') ?>">
                            <label><input type="checkbox" name="correct[]" value="<?= $row ?>"
                                aria-label="Варіант <?= $row ?> правильний" <?= in_array((string) $row, $formCorrect, true) ? 'checked' : '' ?>> Правильна</label>
                        </div>
                    <?php endfor ?>
                    <button type="button" class="secondary" data-quiz-add-option <?= $rowCount >= 12 ? 'hidden' : '' ?>>+ Додати варіант</button>
                </fieldset>
                <label>Пояснення правильної відповіді<textarea name="explanation" maxlength="10000"><?= e($formQuestion['explanation'] ?? '') ?></textarea></label>
                <div class="quiz-explanation-image" data-quiz-image-preview>
                    <label>Посилання на зображення пояснення<input name="explanation_image_url" maxlength="2000" value="<?= e($formQuestion['explanation_image_url'] ?? '') ?>"></label>
                    <img class="quiz-image-thumbnail" alt="Мініатюра зображення до пояснення" referrerpolicy="no-referrer" hidden>
                    <p class="hint" role="status" hidden>Не вдалося завантажити мініатюру.</p>
                    <label>Або файл зображення пояснення<input type="file" name="explanation_image" accept="image/png,image/jpeg,image/webp,image/gif"></label>
                </div>
                <div><button name="action" value="save_question">Зберегти запитання</button>
                <?php if ($question): ?><button name="action" value="delete_question" formnovalidate>Видалити</button><?php endif ?></div>
            </form>
        </details>
        </article>
    <?php endforeach ?>
    <script src="assets/quiz-options.js?v=<?= e(filemtime(__DIR__ . '/assets/quiz-options.js')) ?>" defer></script>
    <?php if ($questions): ?>
        <form method="post" class="quiz-panel"><?= csrf() ?><input type="hidden" name="quiz_id" value="<?= e($id) ?>">
            <button name="action" value="open">Відкрити кімнату</button>
        </form>
    <?php endif ?>
<?php elseif ($loadError): ?>
    <h1>Вікторини</h1>
<?php elseif ($id): ?>
    <h1>Вікторина недоступна</h1><a href="teacher-quizzes.php">Усі вікторини</a>
<?php elseif ($newQuiz): ?>
    <a href="teacher-quizzes.php">Усі вікторини</a>
    <h1>Нова вікторина</h1>
    <section class="quiz-panel">
        <form method="post" class="quiz-form">
            <?= csrf() ?>
            <?php quizSettingsFields($subjects, $_POST); ?>
            <?php quizClassChoices($classes, $submittedClasses); ?>
            <div><button name="action" value="create">Створити вікторину</button></div>
        </form>
    </section>
<?php else: ?>
    <h1>Вікторини</h1>
    <section class="panel question-editor">
        <div class="quiz-list-heading">
            <h2>Мої вікторини <span class="badge"><?= count($list) ?></span></h2>
            <a class="quiz-link" href="?new=1">Нова вікторина</a>
        </div>
        <form method="get" action="teacher-quizzes.php" class="teacher-test-filters">
            <label>Клас<select name="class"><option value="0">Усі класи</option>
                <?php foreach ($classes as $class): ?>
                    <option value="<?= e($class['id']) ?>" <?= $filterClass === (int) $class['id'] ? 'selected' : '' ?>><?= e(className($class)) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>Предмет<select name="subject"><option value="0">Усі предмети</option>
                <?php foreach ($subjects as $subject): ?>
                    <option value="<?= e($subject['id']) ?>" <?= $filterSubject === (int) $subject['id'] ? 'selected' : '' ?>><?= e($subject['name']) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>Стан<select name="status"><option value="">Усі стани</option>
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $filterStatus === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>Сортування<select name="sort">
                <?php foreach ($sortOptions as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $sort === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach ?>
            </select></label>
            <button>Показати</button><a class="import-template" href="teacher-quizzes.php">Скинути</a>
        </form>
        <?php if ($list): ?>
            <div class="results-scroll" tabindex="0" aria-label="Таблиця вікторин">
                <table class="results-table teacher-tests-table">
                    <thead><tr>
                    <?php foreach ($listColumns as $key => $label):
                        $ascending = $sort === $key . '_asc';
                        $descending = $sort === $key . '_desc';
                        $url = '?' . http_build_query(['class' => $filterClass, 'subject' => $filterSubject,
                            'status' => $filterStatus, 'sort' => $key . ($ascending ? '_desc' : '_asc')]);
                    ?>
                        <th scope="col" <?= $ascending ? 'aria-sort="ascending"' : ($descending ? 'aria-sort="descending"' : '') ?>>
                            <a class="result-sort" href="<?= e($url) ?>"><?= e($label) ?><span aria-hidden="true"><?= $ascending ? '↑' : ($descending ? '↓' : '↕') ?></span></a>
                        </th>
                    <?php endforeach ?>
                    <th scope="col">Дії</th></tr></thead>
                    <tbody>
                    <?php foreach ($list as $item): ?>
                        <tr>
                            <th scope="row"><a href="?id=<?= e($item['id']) ?>"><?= e($item['title']) ?></a></th>
                            <td><?= e($item['class_names'] ?? '—') ?></td>
                            <td><?= e($item['subject_name']) ?></td>
                            <td><?= e($item['question_count']) ?></td>
                            <td><span class="badge"><?= e($statuses[$item['status']]) ?></span></td>
                            <td><?= e($item['game_count']) ?></td>
                            <td>
                                <?php if ($item['status'] !== 'finished'): ?>
                                    <a href="?id=<?= e($item['id']) ?>"><?= $item['status'] === 'draft' ? 'Редагувати' : 'Кімната' ?></a>
                                <?php endif ?>
                                <?php if ($item['finished_game_id']): ?>
                                    <a href="?id=<?= e($item['id']) ?>&amp;game=<?= e($item['finished_game_id']) ?>">Результати</a>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p><?= $filterClass || $filterSubject || $filterStatus !== '' ? 'За вибраними фільтрами вікторин немає.' : 'Вікторин ще немає.' ?></p>
        <?php endif ?>
    </section>
<?php endif ?>
</main>
