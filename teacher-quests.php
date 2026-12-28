<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/teacher_actions.php';
require __DIR__ . '/app/quests.php';
header('Cache-Control: no-store');
$teacher = teacher();
if (!$teacher || $teacher['role'] !== 'teacher') {
    redirect('teacher.php');
}
$owner = (int) $teacher['id'];
$id = max(0, (int) ($_GET['id'] ?? 0));
$new = !$id && isset($_GET['new']);
$error = '';
$imported = false;
$quest = null;
$classes = $assigned = $list = $progress = [];
$scenes = [['text' => '', 'choices' => []]];
$title = '';
try {
    if ($id) {
        $quest = query('SELECT * FROM school_quests WHERE id=? AND teacher_id=?', [$id, $owner])->fetch();
        if (!$quest) {
            throw new DomainException('Квест недоступний.');
        }
        $title = $quest['title'];
        $scenes = json_decode($quest['scenes'], true, 512, JSON_THROW_ON_ERROR);
        $assigned = query('SELECT class_id FROM school_quest_classes WHERE quest_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN);
    }
    if ($new || $quest) {
        $classes = query('SELECT * FROM classes ORDER BY grade,section')->fetchAll();
        if ($quest && $quest['published']) {
            $progress = query('SELECT s.full_name,p.path FROM school_quest_progress p JOIN students s ON s.id=p.student_id
                WHERE p.quest_id=? ORDER BY s.full_name,s.id', [$id])->fetchAll();
        }
    } else {
        $list = query('SELECT id,title,published FROM school_quests WHERE teacher_id=? ORDER BY id DESC', [$owner])->fetchAll();
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        questCheckCsrf();
        $action = $_POST['action'] ?? '';
        if ((!$new && !$quest) || !in_array($action, ['save', 'publish', 'import'], true) || !empty($quest['published'])) {
            throw new DomainException('Чернетка недоступна.');
        }
        $title = $_POST['title'] ?? '';
        $assigned = is_array($_POST['classes'] ?? null) ? $_POST['classes'] : [];
        $scenes = questScenes($_POST['scenes'] ?? [], false);
        if ($action === 'import') {
            require_once __DIR__ . '/app/quest_import.php';
            [$title, $scenes] = questImportXml(uploadedQuestionXml('quest'));
            $imported = true;
        } else {
            $id = questSave($id, $owner, $action === 'publish');
            redirect('teacher-quests.php?id=' . $id);
        }
    }
} catch (DomainException $problem) {
    $error = $problem->getMessage();
} catch (PDOException $problem) {
    error_log((string) $problem);
    $error = 'Не вдалося завантажити або зберегти квест. Перевірте налаштування бази.';
}
if ($new && isset($_GET['example']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $title = 'Несподіваний виграш';
    $scenes = [
        ['text' => 'У чаті тобі написали, що ти виграв навушники. Для отримання подарунка просять надіслати домашню адресу. Що зробиш?',
            'choices' => [
                ['label' => 'Перевірю повідомлення разом із дорослим', 'result' => 'Ви помітили, що відправник видає себе за магазин.', 'next' => 2],
                ['label' => 'Відповім, що готовий отримати приз', 'result' => 'Відправник просить ще й код із SMS. Час зупинитися й перевірити, хто пише.', 'next' => 3],
            ]],
        ['text' => 'Ви поскаржилися на повідомлення. Твоя адреса залишилася приватною. Як вчасно помітити обман? Перевіряй відправника через офіційні канали.', 'choices' => []],
        ['text' => 'Завершуй розмову й звернися до дорослого. Коди з SMS можуть відкривати доступ до облікового запису. Тримай їх у таємниці.', 'choices' => []],
    ];
}

function questSceneEditor(int $number, array $scene): void
{
    ?>
    <fieldset class="quest-scene" data-scene>
        <legend>Сцена <?= $number ?></legend>
        <label>Ситуація або фінал<textarea name="scenes[<?= $number ?>][text]" rows="4" maxlength="4000"><?= e($scene['text'] ?? '') ?></textarea></label>
        <?php for ($index = 0; $index < 4; $index++):
            $choice = $scene['choices'][$index] ?? [];
            $prefix = "scenes[$number][choices][$index]";
        ?>
            <details <?= $choice || $index < 2 ? 'open' : '' ?>>
                <summary>Варіант <?= $index + 1 ?></summary>
                <label>Дія учня<input name="<?= e($prefix) ?>[label]" maxlength="250" value="<?= e($choice['label'] ?? '') ?>"></label>
                <label>Наслідок вибору<textarea name="<?= e($prefix) ?>[result]" rows="2" maxlength="1500"><?= e($choice['result'] ?? '') ?></textarea></label>
                <label>Перейти до сцени №<input type="number" name="<?= e($prefix) ?>[next]" min="<?= $number + 1 ?>" max="30" value="<?= e($choice['next'] ?? '') ?>"></label>
            </details>
        <?php endfor ?>
    </fieldset>
    <?php
}

pageStart('Квести', 'Кабінет учителя', true, 'quests');
?>
<link rel="stylesheet" href="assets/quests.css">
<main class="teacher quest-page">
<?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($new || $quest): ?>
    <a href="teacher-quests.php">Усі квести</a>
    <h1><?= e($title ?: 'Новий квест') ?></h1>
    <?php if (!empty($quest['published'])): ?>
        <section class="panel">
            <h2>Проходження</h2>
            <?php if (!$progress): ?><p>Учні ще не зробили першого вибору.</p><?php endif ?>
            <?php foreach ($progress as $entry):
                [$number, $history] = questRoute($scenes, json_decode($entry['path'], true, 512, JSON_THROW_ON_ERROR));
            ?>
                <details>
                    <summary><?= e($entry['full_name']) ?> · <?= $scenes[$number - 1]['choices'] ? 'Сцена ' . $number : 'Завершено · фінал ' . $number ?></summary>
                    <ol><?php foreach ($history as $step): ?><li>Сцена <?= $step['number'] ?> — <?= e($step['label']) ?></li><?php endforeach ?></ol>
                </details>
            <?php endforeach ?>
        </section>
        <details class="panel"><summary>Сценарій</summary>
            <?php foreach ($scenes as $index => $scene): ?>
                <h3>Сцена <?= $index + 1 ?></h3><p class="quest-text"><?= e($scene['text']) ?></p>
                <?php foreach ($scene['choices'] as $choice): ?>
                    <p><?= e($choice['label']) ?> → Сцена <?= e($choice['next']) ?> · <?= e($choice['result']) ?></p>
                <?php endforeach ?>
            <?php endforeach ?>
        </details>
    <?php else: ?>
        <?php if ($new && !isset($_GET['example'])): ?><p><a href="?new=1&amp;example=1">Заповнити приклад «Несподіваний виграш»</a></p><?php endif ?>
        <form method="post" enctype="multipart/form-data" class="panel"><?= csrf() ?>
            <button type="submit" name="action" value="save" hidden>Зберегти чернетку</button>
            <fieldset><legend>Швидкий імпорт з XML</legend>
                <p><a href="assets/quest-template.xml" download>Завантажити приклад «Хто зламав шкільне радіо?»</a></p>
                <label>XML-файл до 1 МБ<input type="file" name="questions_xml" accept=".xml,text/xml,application/xml"></label>
                <button type="submit" name="action" value="import" formnovalidate class="secondary">Заповнити форму з XML</button>
                <?php if ($imported): ?><p role="status">Імпортовано сцен: <?= count($scenes) ?>. Виберіть класи та збережіть або відкрийте квест.</p><?php endif ?>
            </fieldset>
            <label>Назва<input name="title" required maxlength="150" value="<?= e($title) ?>"></label>
            <fieldset><legend>Класи</legend><div class="class-choices">
                <?php foreach ($classes as $class): ?>
                    <label><input type="checkbox" name="classes[]" value="<?= e($class['id']) ?>" <?= in_array($class['id'], $assigned) ? 'checked' : '' ?>> <?= e(className($class)) ?></label>
                <?php endforeach ?>
            </div></fieldset>
            <p>Почніть зі сцени 1. Для кожної дії вкажіть наслідок і номер наступної сцени. Для фіналу заповніть лише текст сцени.</p>
            <div id="quest-scenes">
                <?php foreach ($scenes as $index => $scene) questSceneEditor($index + 1, $scene); ?>
            </div>
            <template id="quest-scene-template"><?php questSceneEditor(1, []); ?></template>
            <div class="toolbar"><button type="button" class="secondary" id="quest-add">+ Додати сцену</button>
                <button type="button" class="secondary" id="quest-remove">Прибрати останню сцену</button></div>
            <div class="toolbar"><button name="action" value="save" class="secondary">Зберегти чернетку</button>
                <button name="action" value="publish">Відкрити учням</button></div>
        </form>
        <script src="assets/quest-editor.js" defer></script>
    <?php endif ?>
<?php elseif (!$id): ?>
    <h1>Мої квести</h1><p><a class="quiz-link" href="?new=1">Новий квест</a></p>
    <?php foreach ($list as $item): ?>
        <section class="panel"><h2><a href="?id=<?= e($item['id']) ?>"><?= e($item['title']) ?></a></h2>
            <p><?= $item['published'] ? 'Відкрито для учнів' : 'Чернетка' ?></p>
        </section>
    <?php endforeach ?>
<?php endif ?>
</main></body></html>
