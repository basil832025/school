<?php
declare(strict_types=1);

define('STUDENT_SESSION', true);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/student.php';
require __DIR__ . '/app/works.php';
require __DIR__ . '/app/work_response_view.php';

header('Cache-Control: no-store');
$student = currentStudent();
if (!$student) {
    redirect('student-account.php');
}
$id = max(0, (int) ($_GET['id'] ?? 0));
$miniApp = !empty($_SESSION['telegram_mini_app']);
$autosave = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'autosave';
$error = '';
$work = null;
$submission = $files = $list = [];
try {
    if ($id) {
        $work = workStudent($id, $student);
        $submission = workSubmission($id, (int) $student['id']);
        if (!$miniApp && isset($_GET['file'])) {
            workDownload((int) $_GET['file'], (int) ($submission['id'] ?? 0));
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$_POST && !empty($_SERVER['CONTENT_LENGTH'])) {
                throw new DomainException('Сервер не прийняв завантаження. Спробуйте надіслати менше файлів за один раз.');
            }
            workCsrf();
            $action = ($_GET['remove'] ?? '') === '1' && isset($_POST['file_id']) ? 'remove_file' : ($_POST['action'] ?? '');
            if (!in_array($action, ['save', 'submit', 'remove_file', 'autosave'], true)) {
                throw new DomainException('Виберіть дію для роботи.');
            }
            workSaveSubmission($id, $student, $action, !$miniApp);
            if ($autosave) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['saved' => true]);
                exit;
            }
            $_SESSION['work_notice'] = $action === 'submit' ? 'Роботу здано.' : 'Чернетку збережено.';
            redirect('student-works.php?id=' . $id);
        }
    } else {
        $list = query('SELECT w.id,w.title,COALESCE(s.deadline_override,w.deadline) AS deadline,s.submitted_at,s.grades
            FROM school_works w JOIN school_work_classes c ON c.work_id=w.id
            LEFT JOIN school_work_submissions s ON s.work_id=w.id AND s.student_id=?
            WHERE c.class_id=? AND w.published=1 ORDER BY w.id DESC', [$student['id'], $student['class_id']])->fetchAll();
    }
} catch (DomainException $problem) {
    $error = $problem->getMessage();
} catch (PDOException $problem) {
    error_log((string) $problem);
    $error = 'Не вдалося відкрити або зберегти роботу.';
}
if ($autosave) {
    if (http_response_code() < 400) {
        http_response_code(409);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $error ?: 'Не вдалося зберегти чернетку.']);
    exit;
}
if ($work && !$miniApp) {
    $files = workFiles($submission);
}
$notice = $_SESSION['work_notice'] ?? '';
unset($_SESSION['work_notice']);
pageStart('Практичні роботи', 'Кабінет учня', !$miniApp);
?>
<link rel="stylesheet" href="assets/works.css?v=<?= e(filemtime(__DIR__ . '/assets/works.css')) ?>">
<main class="teacher works-page">
<?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($notice): ?><p role="status"><?= e($notice) ?></p><?php endif ?>
<?php if ($work):
    $deadline = workDeadline($work, $submission);
    $submitted = $submission['submitted_at'] ?? null;
    $editable = !$submitted && !workExpired($deadline);
    $answers = workArray($submission['answers'] ?? null);
    $grades = workArray($submission['grades'] ?? null);
    if ($editable && $error && is_array($_POST['answer'] ?? null)) {
        foreach (WORK_GROUPS as $group) {
            $answers[$group - 1] = $_POST['answer'][$group] ?? '';
        }
    }
?>
    <a href="student-works.php">Усі роботи</a>
    <h1><?= e($work['title']) ?></h1>
    <?php if ($deadline): ?><p>Здати до <?= e(substr($deadline, 0, 16)) ?> за Києвом.</p><?php endif ?>
    <?php if ($submitted): ?><p><?= $grades ? 'Роботу оцінено.' : 'Роботу здано. Очікує перевірки.' ?></p><?php endif ?>
    <?php if (!$editable && !$submitted): ?><p>Строк здавання минув. Збережену чернетку можна переглянути.</p><?php endif ?>
    <?php if ($work['instructions'] !== ''): ?><p class="work-text"><?= e($work['instructions']) ?></p><?php endif ?>
    <?php if ($work['editor_url']): ?><p><a href="<?= e($work['editor_url']) ?>" target="_blank" rel="noopener noreferrer">Відкрити онлайн-редактор</a></p><?php endif ?>
    <?php if ($editable): ?>
        <form method="post" <?= !$miniApp ? 'enctype="multipart/form-data"' : '' ?> id="work-submission"><?= csrf() ?>
    <?php endif ?>
    <?php foreach (workArray($work['prompts']) as $index => $prompt):
        if ($prompt === '') continue;
        $group = $index + 1;
    ?>
        <section class="panel">
            <h2>ГР <?= $group ?><?= isset($grades[$index]) ? ' · ' . e($grades[$index]) . ' із 12' : '' ?></h2>
            <?php workResponseView($prompt, $group, $answers[$index] ?? '', $editable); ?>
            <?php if ($editable && !$miniApp): ?>
                <label>Додати файли<input name="work_file[<?= $group ?>][]" type="file" multiple accept=".<?= e(str_replace(',', ',.', WORK_FILE_TYPES)) ?>"></label>
            <?php endif ?>
            <?php foreach ($files as $file): if ((int) $file['result_group'] !== $group) continue; ?>
                <div class="work-file"><a href="?id=<?= $id ?>&amp;file=<?= e($file['id']) ?>"><?= e($file['name']) ?></a>
                <?php if ($editable): ?><button class="secondary" name="file_id" value="<?= e($file['id']) ?>" formaction="?id=<?= $id ?>&amp;remove=1">Прибрати</button><?php endif ?></div>
            <?php endforeach ?>
        </section>
    <?php endforeach ?>
    <?php if ($editable): ?>
        <?php if (!$miniApp): ?><p>До п’яти файлів на групу, до 5 МБ на файл.</p><?php endif ?>
        <div class="toolbar work-actions">
            <button name="action" value="save" class="secondary">Зберегти чернетку</button>
            <button name="action" value="submit">Здати роботу</button>
            <span id="work-save-status" role="status"></span>
        </div></form><script src="assets/works-draft.js" defer></script>
    <?php endif ?>
    <?php if (!empty($submission['feedback'])): ?><section class="panel"><h2>Коментар учителя</h2><p class="work-text"><?= e($submission['feedback']) ?></p></section><?php endif ?>
<?php elseif (!$id): ?>
    <h1>Практичні та підсумкові роботи</h1>
    <?php if (!$list && !$error): ?><p>Для вашого класу поки немає відкритих робіт.</p><?php endif ?>
    <?php foreach ($list as $item): ?>
        <section class="panel"><h2><a href="?id=<?= e($item['id']) ?>"><?= e($item['title']) ?></a></h2>
            <p><?= $item['grades'] ? 'Оцінено' : ($item['submitted_at'] ? 'Очікує перевірки' : (workExpired($item['deadline']) ? 'Строк минув' : 'Доступно для виконання')) ?></p>
        </section>
    <?php endforeach ?>
<?php endif ?>
<p><a href="index.php">До кабінету учня</a></p>
</main></body></html>
