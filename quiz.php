<?php
declare(strict_types=1);
define('STUDENT_SESSION', true);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/student.php';
require __DIR__ . '/app/quiz.php';
require __DIR__ . '/app/quiz_state.php';

header('Cache-Control: no-store');
$account = currentStudent();
$staff = false;
if (isset($_GET['live'])) {
    if (!$account) {
        http_response_code(401);
        exit;
    }
    require __DIR__ . '/app/quiz_endpoint.php';
}
$code = quizCode($_GET['code'] ?? null);
$error = isset($_GET['code']) && !$code ? 'Введіть чотиризначний код кімнати.' : '';
$member = false;
$game = null;
if ($code && $account) {
    try {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            quizCheckCsrf();
            quizLiveAction($code, false, $account, 'join');
            redirect('quiz.php?code=' . $code);
        }
        $room = quizGame($code, false, (int) $account['id']);
        $member = (bool) query('SELECT 1 FROM quiz_players WHERE game_id=? AND student_id=?',
            [$room['id'], $account['id']])->fetchColumn();
        if (!$member && !quizCanJoin($room, $account)) {
            throw new DomainException('Реєстрація закрита або ваш клас не має доступу до цієї кімнати.');
        }
        $game = $room;
    } catch (DomainException $problem) {
        $error = $problem->getMessage();
    }
}
pageStart('Вікторини', 'Вікторини', empty($_SESSION['telegram_mini_app']));
?>
<link rel="stylesheet" href="assets/quiz.css?v=<?= e(filemtime(__DIR__ . '/assets/quiz.css')) ?>">
<main class="quiz-shell">
    <h1><?= e($game['title'] ?? 'Командна вікторина') ?></h1>
    <?php if ($error): ?><p class="quiz-error" role="alert"><?= e($error) ?></p><?php endif ?>
    <?php if ($code && $account && !$member && !$account['class_id']): ?>
        <p><a href="student-account.php?room=<?= e($code) ?>">Вкажіть клас в обліковому записі</a>, щоб приєднатися.</p>
    <?php endif ?>
    <?php if (!$code || ($account && !$game)): ?>
        <form method="get" class="quiz-panel quiz-form">
            <label>Код кімнати<input name="code" required inputmode="numeric" autocomplete="off" placeholder="Наприклад, 4826"></label>
            <div><button>Знайти кімнату</button></div>
        </form>
    <?php elseif (!$account): ?>
        <p><a href="student-account.php?room=<?= e($code) ?>">Увійти або зареєструватися</a>, щоб приєднатися до вікторини.</p>
    <?php elseif (!$member): ?>
        <form method="post" class="quiz-panel"><?= csrf() ?><button>Приєднатися</button></form>
    <?php else: ?>
        <?php require __DIR__ . '/app/quiz_live_view.php'; ?>
    <?php endif ?>
</main>
