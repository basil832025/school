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
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uploads = [];
    try {
        quizCheckCsrf();
        $id = quizDraftAction(textField('action', 40), (int) $account['id'], $uploads);
        redirect('teacher-quizzes.php?id=' . $id);
    } catch (Throwable $problem) {
        foreach ($uploads as $file) {
            @unlink($file);
        }
        if ($problem instanceof DomainException) {
            $error = $problem->getMessage();
        } else {
            error_log((string) $problem);
            $error = 'Не вдалося зберегти вікторину.';
        }
    }
}

$draft = $id ? query('SELECT q.*,g.code,g.status FROM quizzes q LEFT JOIN quiz_games g ON g.quiz_id=q.id
    WHERE q.id=? AND q.teacher_id=?', [$id, $account['id']])->fetch() : null;
$list = !$id ? query('SELECT q.id,q.title,g.status FROM quizzes q LEFT JOIN quiz_games g ON g.quiz_id=q.id
    WHERE q.teacher_id=? ORDER BY q.id DESC', [$account['id']])->fetchAll() : [];

pageStart('Вікторини', 'Кабінет учителя', true, 'quizzes');
?>
<link rel="stylesheet" href="assets/quiz.css">
<main class="quiz-shell">
<?php if ($error): ?><p class="quiz-error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($draft && $draft['code']): ?>
    <a href="teacher-quizzes.php">Усі вікторини</a>
    <h1><?= e($draft['title']) ?></h1>
    <p>Код кімнати <strong class="quiz-code"><?= e($draft['code']) ?></strong> · <a href="quiz.php?code=<?= e($draft['code']) ?>">Посилання для учнів</a></p>
    <?php $code = $draft['code']; require __DIR__ . '/app/quiz_live_view.php'; ?>
<?php elseif ($draft): ?>
    <a href="teacher-quizzes.php">Усі вікторини</a>
    <h1><?= e($draft['title']) ?></h1>
    <p>Команд: <?= e($draft['team_count']) ?> · Час на відповідь: <?= e($draft['seconds']) ?> с</p>
    <?php
    $questions = query('SELECT * FROM quiz_questions WHERE quiz_id=? ORDER BY id', [$id])->fetchAll();
    foreach ([...$questions, null] as $index => $question):
    ?>
        <details class="quiz-panel" <?= $question ? '' : 'open' ?>>
            <summary><?= $question ? e(($index + 1) . '. ' . mb_strimwidth($question['prompt'], 0, 100, '…')) : 'Додати запитання' ?></summary>
            <form method="post" class="quiz-form" enctype="multipart/form-data">
                <?= csrf() ?>
                <input type="hidden" name="quiz_id" value="<?= e($id) ?>">
                <input type="hidden" name="question_id" value="<?= e($question['id'] ?? 0) ?>">
                <label>Запитання<textarea name="prompt" required maxlength="10000"><?= e($question['prompt'] ?? '') ?></textarea></label>
                <label>Посилання на зображення запитання<input name="image_url" maxlength="2000" value="<?= e($question['image_url'] ?? '') ?>"></label>
                <label>Або файл зображення запитання<input type="file" name="question_image" accept="image/png,image/jpeg,image/webp,image/gif"></label>
                <label>Варіанти (кожен з нового рядка)<textarea name="options" required maxlength="6000"><?= $question ? e(implode("\n", quizJson($question['options']))) : '' ?></textarea></label>
                <label>Номери правильних варіантів через кому<input name="correct" required maxlength="80" placeholder="1, 3" value="<?= $question ? e(implode(', ', quizJson($question['correct']))) : '' ?>"></label>
                <label>Пояснення правильної відповіді<textarea name="explanation" maxlength="10000"><?= e($question['explanation'] ?? '') ?></textarea></label>
                <label>Посилання на зображення пояснення<input name="explanation_image_url" maxlength="2000" value="<?= e($question['explanation_image_url'] ?? '') ?>"></label>
                <label>Або файл зображення пояснення<input type="file" name="explanation_image" accept="image/png,image/jpeg,image/webp,image/gif"></label>
                <div><button name="action" value="save_question">Зберегти запитання</button>
                <?php if ($question): ?><button name="action" value="delete_question" formnovalidate>Видалити</button><?php endif ?></div>
            </form>
        </details>
    <?php endforeach ?>
    <?php if ($questions): ?>
        <form method="post" class="quiz-panel"><?= csrf() ?><input type="hidden" name="quiz_id" value="<?= e($id) ?>">
            <button name="action" value="open">Відкрити кімнату</button>
        </form>
    <?php endif ?>
<?php elseif ($id): ?>
    <h1>Вікторина недоступна</h1><a href="teacher-quizzes.php">Усі вікторини</a>
<?php else: ?>
    <h1>Вікторини</h1>
    <?php if ($list): ?>
        <ul class="quiz-panel"><?php foreach ($list as $item): ?>
            <li><a href="?id=<?= e($item['id']) ?>"><?= e($item['title']) ?></a>
                · <?= e([null => 'Чернетка', 'lobby' => 'Кімната відкрита', 'playing' => 'Триває', 'finished' => 'Завершено'][$item['status']]) ?></li>
        <?php endforeach ?></ul>
    <?php endif ?>
    <section class="quiz-panel">
        <h2>Нова вікторина</h2>
        <form method="post" class="quiz-form">
            <?= csrf() ?>
            <label>Назва<input name="title" required maxlength="150"></label>
            <label>Клас<select name="class_id" required><option value="">Оберіть клас</option>
                <?php foreach (query('SELECT * FROM classes ORDER BY grade,section') as $class): ?>
                    <option value="<?= e($class['id']) ?>"><?= e(className($class)) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>Предмет<select name="subject_id" required><option value="">Оберіть предмет</option>
                <?php foreach (query('SELECT * FROM subjects ORDER BY name') as $subject): ?>
                    <option value="<?= e($subject['id']) ?>"><?= e($subject['name']) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>Кількість команд<input name="teams" type="number" min="2" max="20" required value="2"></label>
            <label>Розподіл<select name="distribution"><option value="random">Випадковий</option><option value="balanced">За оцінками</option><option value="manual">Вручну</option></select></label>
            <label>Час на відповідь, секунд<input name="seconds" type="number" min="1" max="3600" required value="30"></label>
            <label>Правило нічиєї<select name="tie_rule"><option value="leaders">Бал кожному лідеру</option><option value="single">Бал лише за одноосібну перемогу</option></select></label>
            <div><button name="action" value="create">Створити вікторину</button></div>
        </form>
    </section>
<?php endif ?>
</main>
