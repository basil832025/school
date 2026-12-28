<?php
declare(strict_types=1);

define('STUDENT_SESSION', true);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/student.php';
require __DIR__ . '/app/quests.php';
header('Cache-Control: no-store');
$student = currentStudent();
if (!$student) {
    redirect('student-account.php');
}
$id = max(0, (int) ($_GET['id'] ?? 0));
$quest = null;
$list = $path = $scenes = [];
$error = '';
try {
    $available = ' FROM school_quests q JOIN school_quest_classes c ON c.quest_id=q.id
        LEFT JOIN school_quest_progress p ON p.quest_id=q.id AND p.student_id=?
        WHERE q.published=1 AND c.class_id=?';
    $params = [$student['id'], $student['class_id']];
    if ($id) {
        $quest = query('SELECT q.title,q.scenes,p.path' . $available . ' AND q.id=?', [...$params, $id])->fetch();
        if (!$quest) {
            throw new DomainException('Квест недоступний для твого класу.');
        }
        $scenes = json_decode($quest['scenes'], true, 512, JSON_THROW_ON_ERROR);
        $path = json_decode($quest['path'] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            questCheckCsrf();
            questChoose($id, (int) $student['id'], $scenes, $path);
            redirect('student-quests.php?id=' . $id);
        }
    } else {
        $list = query('SELECT q.id,q.title,q.scenes,p.path' . $available . ' ORDER BY q.id DESC', $params)->fetchAll();
    }
} catch (DomainException $problem) {
    $error = $problem->getMessage();
} catch (PDOException $problem) {
    error_log((string) $problem);
    $error = 'Не вдалося завантажити або зберегти квест. Спробуй ще раз.';
}
pageStart('Квести', 'Кабінет учня', empty($_SESSION['telegram_mini_app']));
?>
<link rel="stylesheet" href="assets/quests.css">
<main class="teacher quest-page">
<?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($quest):
    [$number, $history] = questRoute($scenes, $path);
    $scene = $scenes[$number - 1];
?>
    <a href="student-quests.php">Усі квести</a>
    <h1><?= e($quest['title']) ?></h1>
    <?php if ($history): ?>
        <section class="quest-result">
            <h2>Твій вибір</h2>
            <p><?= e($history[array_key_last($history)]['label']) ?></p>
            <p class="quest-text"><?= e($history[array_key_last($history)]['result']) ?></p>
        </section>
    <?php endif ?>
    <section class="panel">
        <h2><?= $scene['choices'] ? 'Сцена ' . $number : 'Квест завершено!' ?></h2>
        <p class="quest-text"><?= e($scene['text']) ?></p>
        <?php if ($scene['choices']): ?>
            <form method="post" class="quest-options">
                <?= csrf() ?><input type="hidden" name="step" value="<?= count($path) ?>">
                <?php foreach ($scene['choices'] as $index => $choice): ?>
                    <button name="choice" value="<?= $index ?>"><?= e($choice['label']) ?></button>
                <?php endforeach ?>
            </form>
        <?php else: ?>
            <a class="quiz-link" href="student-quests.php">До списку квестів</a>
        <?php endif ?>
    </section>
    <?php if ($history): ?>
        <details class="panel"><summary>Мої рішення</summary>
            <ol><?php foreach ($history as $step): ?>
                <li><strong><?= e($step['label']) ?></strong><p class="quest-text"><?= e($step['result']) ?></p></li>
            <?php endforeach ?></ol>
        </details>
    <?php endif ?>
<?php elseif (!$id): ?>
    <h1>Квести</h1>
    <?php if (!$list && !$error): ?><p>Для твого класу поки немає відкритих квестів.</p><?php endif ?>
    <?php foreach ($list as $item):
        $scenes = json_decode($item['scenes'], true, 512, JSON_THROW_ON_ERROR);
        [$number] = questRoute($scenes, json_decode($item['path'] ?? '[]', true, 512, JSON_THROW_ON_ERROR));
    ?>
        <section class="panel">
            <h2><?= e($item['title']) ?></h2>
            <a class="quiz-link" href="?id=<?= e($item['id']) ?>"><?= !$item['path'] ? 'Почати' : ($scenes[$number - 1]['choices'] ? 'Продовжити' : 'Переглянути фінал') ?></a>
        </section>
    <?php endforeach ?>
    <p><a href="index.php">До кабінету учня</a></p>
<?php endif ?>
</main></body></html>
