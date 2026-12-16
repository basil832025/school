<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/works.php';
require __DIR__ . '/app/work_response_view.php';

header('Cache-Control: no-store');
$teacher = teacher();
if (!$teacher || $teacher['role'] !== 'teacher') {
    redirect('teacher.php');
}
$teacherId = (int) $teacher['id'];
$id = max(0, (int) ($_GET['id'] ?? 0));
$studentId = max(0, (int) ($_GET['student'] ?? 0));
$new = ($_GET['new'] ?? '') === '1';
$imported = false;
$error = '';
$work = $student = null;
$submission = $students = $classes = $assigned = $list = [];
try {
    $work = $id ? workTeacher($id, $teacherId) : null;
    if ($work && $studentId) {
        $student = query('SELECT st.id,st.full_name FROM students st WHERE st.id=? AND
            (EXISTS (SELECT 1 FROM school_work_classes c WHERE c.work_id=? AND c.class_id=st.class_id)
            OR EXISTS (SELECT 1 FROM school_work_submissions s WHERE s.work_id=? AND s.student_id=st.id))',
            [$studentId, $id, $id])->fetch();
        if (!$student) {
            throw new DomainException('Учень не має доступу до цієї роботи.');
        }
        $submission = workSubmission($id, $studentId);
        if (isset($_GET['file'])) {
            workDownload((int) $_GET['file'], (int) ($submission['id'] ?? 0));
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        workCsrf();
        $action = $_POST['action'] ?? '';
        if ($action === 'import' && ($new || $work) && !$studentId && empty($work['published'])) {
            require_once __DIR__ . '/app/work_import.php';
            $_POST = workImportXml(uploadedQuestionXml('work')) + $_POST;
            $imported = true;
        } elseif ($action === 'deadline') {
            $deadline = workDate('deadline');
            workTransaction(function () use ($id, $teacherId, $studentId, $student, $deadline) {
                workTeacher($id, $teacherId, true);
                if ($student) {
                    query("INSERT INTO school_work_submissions (work_id,student_id,answers,deadline_override) VALUES (?,?,'[]',?)
                        ON DUPLICATE KEY UPDATE deadline_override=?", [$id, $studentId, $deadline, $deadline]);
                } else {
                    query('UPDATE school_works SET deadline=? WHERE id=?', [$deadline, $id]);
                }
            });
        } elseif ($action === 'grade' && $student && !empty($submission['submitted_at'])) {
            $grades = [];
            foreach (workArray($work['prompts']) as $index => $prompt) {
                if ($prompt === '') {
                    continue;
                }
                $grade = filter_var($_POST['grade'][$index + 1] ?? '', FILTER_VALIDATE_INT);
                if ($grade === false || $grade < 0 || $grade > 12) {
                    throw new DomainException('Поставте від 0 до 12 балів за кожну групу з завданням.');
                }
                $grades[$index] = $grade;
            }
            query('UPDATE school_work_submissions SET grades=?,feedback=? WHERE id=? AND work_id=?',
                [json_encode($grades, JSON_THROW_ON_ERROR), workText($_POST['feedback'] ?? ''), $submission['id'], $id]);
        } elseif (in_array($action, ['save', 'publish'], true) && !$studentId) {
            $id = workSaveSettings($id, $teacherId);
        } else {
            throw new DomainException('Ця дія для роботи недоступна.');
        }
        if (!$imported) {
            $_SESSION['work_teacher_notice'] = 'Зміни збережено.';
            redirect('teacher-works.php?id=' . $id . ($studentId ? '&student=' . $studentId : ''));
        }
    }
    if ($id && !$studentId) {
        $assigned = query('SELECT class_id FROM school_work_classes WHERE work_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN);
        $students = query('SELECT st.id,st.full_name,s.id AS submission_id,s.submitted_at,s.grades,s.deadline_override
            FROM students st LEFT JOIN school_work_submissions s ON s.student_id=st.id AND s.work_id=?
            WHERE s.id IS NOT NULL OR EXISTS (SELECT 1 FROM school_work_classes c WHERE c.work_id=? AND c.class_id=st.class_id)
            ORDER BY st.full_name,st.id', [$id, $id])->fetchAll();
    }
    if (!$studentId) {
        $classes = query('SELECT * FROM classes ORDER BY grade,section')->fetchAll();
    }
    if (!$id && !$new) {
        $list = query('SELECT id,title,published,deadline FROM school_works WHERE teacher_id=? ORDER BY id DESC', [$teacherId])->fetchAll();
    }
} catch (DomainException $problem) {
    $error = $problem->getMessage();
    if (!$studentId) {
        $classes = query('SELECT * FROM classes ORDER BY grade,section')->fetchAll();
    }
} catch (PDOException $problem) {
    error_log((string) $problem);
    $error = 'Не вдалося завантажити або зберегти роботу. Перевірте налаштування бази.';
}
$notice = $_SESSION['work_teacher_notice'] ?? '';
unset($_SESSION['work_teacher_notice']);

function workDateInput(?string $date): string
{
    return $date ? str_replace(' ', 'T', substr($date, 0, 16)) : '';
}

pageStart('Практичні роботи', 'Кабінет учителя', true, 'works');
?>
<link rel="stylesheet" href="assets/works.css?v=<?= e(filemtime(__DIR__ . '/assets/works.css')) ?>">
<main class="teacher works-page">
<?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if ($notice): ?><p role="status"><?= e($notice) ?></p><?php endif ?>
<?php if ($work && $student):
    $answers = workArray($submission['answers'] ?? null);
    $grades = workArray($submission['grades'] ?? null);
    $rubric = workArray($work['rubric']);
    $files = workFiles($submission);
?>
    <a href="?id=<?= $id ?>">Назад до роботи</a>
    <h1><?= e($student['full_name']) ?></h1>
    <p><?= !empty($submission['submitted_at']) ? 'Здано ' . e($submission['submitted_at']) : 'Роботу ще не здано.' ?></p>
    <form method="post" class="panel"><?= csrf() ?>
        <label>Особистий строк здавання за Києвом
            <input type="datetime-local" name="deadline" value="<?= e(workDateInput($submission['deadline_override'] ?? null)) ?>">
        </label>
        <p>Порожнє поле означає загальний строк роботи.</p>
        <button name="action" value="deadline">Зберегти особистий строк</button>
    </form>
    <?php if (!empty($submission['submitted_at'])): ?>
        <form method="post"><?= csrf() ?>
        <?php foreach (workArray($work['prompts']) as $index => $prompt):
            if ($prompt === '') continue;
            $group = $index + 1;
        ?>
            <section class="panel">
                <h2>ГР <?= $group ?></h2>
                <?php workResponseView($prompt, $group, $answers[$index] ?? '', false); ?>
                <?php if (!empty($rubric[$index])): ?><h3>Критерії</h3><p class="work-text"><?= e($rubric[$index]) ?></p><?php endif ?>
                <?php foreach ($files as $file): if ((int) $file['result_group'] !== $group) continue; ?>
                    <div class="work-file"><a href="?id=<?= $id ?>&amp;student=<?= $studentId ?>&amp;file=<?= e($file['id']) ?>"><?= e($file['name']) ?></a></div>
                <?php endforeach ?>
                <label>Бали за групу <input type="number" min="0" max="12" required name="grade[<?= $group ?>]" value="<?= e($_POST['grade'][$group] ?? $grades[$index] ?? '') ?>"></label>
            </section>
        <?php endforeach ?>
        <label>Коментар учню<textarea name="feedback" rows="4" maxlength="12000"><?= e($_POST['feedback'] ?? $submission['feedback'] ?? '') ?></textarea></label>
        <button name="action" value="grade">Зберегти оцінки</button></form>
    <?php endif ?>
<?php elseif (($work && !$studentId) || (!$id && $new)):
    $retry = $imported || ($error && in_array($_POST['action'] ?? '', ['save','publish','import'], true));
    $values = $retry ? $_POST : ($work ?? []);
    $open = !empty($work['published']);
    $prompts = workArray($work['prompts'] ?? null);
    $rubrics = workArray($work['rubric'] ?? null);
?>
    <a href="teacher-works.php">Усі роботи</a>
    <h1><?= e($work['title'] ?? 'Нова робота') ?></h1>
    <?php if ($open): ?>
        <details class="panel"><summary>Завдання та критерії</summary>
            <?php if ($work['instructions'] !== ''): ?><p class="work-text"><?= e($work['instructions']) ?></p><?php endif ?>
            <?php foreach ($prompts as $index => $prompt): ?>
                <?php if ($prompt === '') continue; ?>
                <h3>ГР <?= $index + 1 ?></h3><p class="work-text"><?= e($prompt) ?></p>
                <?php if ($rubrics[$index] ?? ''): ?><p class="work-text"><?= e($rubrics[$index]) ?></p><?php endif ?>
            <?php endforeach ?>
        </details>
        <form method="post" class="panel"><?= csrf() ?>
            <label>Загальний строк здавання за Києвом<input type="datetime-local" name="deadline" value="<?= e(workDateInput($work['deadline'])) ?>"></label>
            <button name="action" value="deadline">Зберегти строк</button>
        </form>
        <section class="panel"><h2>Учні</h2>
            <?php foreach ($students as $entry): ?>
                <div class="work-file"><a href="?id=<?= $id ?>&amp;student=<?= e($entry['id']) ?>"><?= e($entry['full_name']) ?></a>
                    <span><?= $entry['grades'] ? 'Оцінено' : ($entry['submitted_at'] ? 'Очікує перевірки' : 'Не здано') ?></span></div>
            <?php endforeach ?>
        </section>
    <?php else: ?>
        <form method="post" enctype="multipart/form-data" class="panel"><?= csrf() ?>
            <button type="submit" name="action" value="save" hidden>Зберегти чернетку</button>
            <fieldset><legend>Швидкий імпорт з XML</legend>
                <p>Імпорт заповнить назву, інструкції, завдання й критерії у формі.</p>
                <p><a href="assets/work-template.xml" download>Завантажити XML-шаблон для ШІ</a></p>
                <label>XML-файл до 1 МБ<input type="file" name="questions_xml" accept=".xml,text/xml,application/xml"></label>
                <button name="action" value="import" formnovalidate class="secondary">Заповнити форму з XML</button>
                <?php if ($imported): ?><p role="status">Форму заповнено. Перевірте завдання, виберіть класи й збережіть роботу.</p><?php endif ?>
            </fieldset>
            <label>Назва<input name="title" required maxlength="150" value="<?= e($values['title'] ?? '') ?>"></label>
            <label>Загальні інструкції<textarea name="instructions" rows="3" maxlength="12000"><?= e($values['instructions'] ?? '') ?></textarea></label>
            <fieldset><legend>Класи</legend><div class="work-inline">
            <?php foreach ($classes as $class): ?>
                <label><input type="checkbox" name="classes[]" value="<?= e($class['id']) ?>"
                    <?= in_array($class['id'], (array) ($retry ? ($_POST['classes'] ?? []) : $assigned)) ? 'checked' : '' ?>> <?= e(className($class)) ?></label>
            <?php endforeach ?>
            </div></fieldset>
            <label>Посилання на онлайн-редактор (необов’язково)<input type="url" name="editor_url" value="<?= e($values['editor_url'] ?? '') ?>"></label>
            <label>Строк здавання за Києвом (необов’язково)<input type="datetime-local" name="deadline" value="<?= e($retry ? ($_POST['deadline'] ?? '') : workDateInput($work['deadline'] ?? null)) ?>"></label>
            <?php foreach (WORK_GROUPS as $group): ?>
                <fieldset><legend>ГР <?= $group ?></legend>
                    <label>Завдання для учня<textarea name="prompt[<?= $group ?>]" rows="4" maxlength="12000"><?= e($retry ? ($_POST['prompt'][$group] ?? '') : ($prompts[$group - 1] ?? '')) ?></textarea></label>
                    <label>Критерії для вчителя<textarea name="rubric[<?= $group ?>]" rows="3" maxlength="12000"><?= e($retry ? ($_POST['rubric'][$group] ?? '') : ($rubrics[$group - 1] ?? '')) ?></textarea></label>
                </fieldset>
            <?php endforeach ?>
            <div class="toolbar"><button name="action" value="save" class="secondary">Зберегти чернетку</button><button name="action" value="publish">Відкрити учням</button></div>
        </form>
    <?php endif ?>
<?php elseif (!$id): ?>
    <h1>Практичні та підсумкові роботи</h1>
    <p><a class="quiz-link" href="?new=1">Нова робота</a></p>
    <?php foreach ($list as $item): ?><section class="panel"><h2><a href="?id=<?= e($item['id']) ?>"><?= e($item['title']) ?></a></h2>
        <p><?= $item['published'] ? 'Відкрито для учнів' : 'Чернетка' ?></p></section><?php endforeach ?>
<?php endif ?>
</main></body></html>
