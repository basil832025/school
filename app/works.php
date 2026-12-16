<?php
declare(strict_types=1);

const WORK_GROUPS = [1, 2, 3, 4];
const WORK_FILE_TYPES = 'jpg,jpeg,png,webp,heic,pdf,txt,py,pptx,odp,zip';
const WORK_FILE_LIMIT = 5 * 1024 * 1024;

function workArray(?string $json): array
{
    return $json === null ? [] : json_decode($json, true, 512, JSON_THROW_ON_ERROR);
}

function workText(mixed $value, int $limit = 12000): string
{
    if (!is_string($value) || mb_strlen($value) > $limit) {
        throw new DomainException('Перевірте довжину тексту в полях роботи.');
    }
    return trim($value);
}

function workFields(string $field): array
{
    $values = $_POST[$field] ?? [];
    if (!is_array($values)) {
        throw new DomainException('Перевірте поля груп результатів.');
    }
    return array_map(static fn(int $group) => workText($values[$group] ?? ''), WORK_GROUPS);
}

function workPromptParts(string $prompt): array
{
    $pattern = '/^\h*(?<number>\d+\.\d+)\.?\h+/mu';
    preg_match_all($pattern, $prompt, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    if (!$matches) {
        preg_match_all('/^\h*Завдання\h+(?<number>\d+)\.\h+/mu', $prompt, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        if (count($matches) < 2) {
            return [$prompt, []];
        }
    }
    $parts = [];
    foreach ($matches as $index => $match) {
        $start = $match[0][1];
        $end = $matches[$index + 1][0][1] ?? strlen($prompt);
        $key = $match['number'][0];
        if (isset($parts[$key])) {
            return [$prompt, []];
        }
        $parts[$key] = trim(substr($prompt, $start, $end - $start));
    }
    return [trim(substr($prompt, 0, $matches[0][0][1])), $parts];
}

function workAnswer(mixed $response, string $prompt): string|array
{
    if (!is_array($response)) {
        return workText($response);
    }
    [, $parts] = workPromptParts($prompt);
    $answers = [];
    foreach (array_keys($parts + ['legacy' => true]) as $number) {
        $answer = workText($response[$number] ?? '');
        if ($answer !== '') {
            $answers[$number] = $answer;
        }
    }
    return $answers;
}

function workDate(string $field): ?string
{
    $value = workText($_POST[$field] ?? '', 16);
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('Europe/Kyiv'));
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
        throw new DomainException('Вкажіть коректний строк здавання.');
    }
    return $date->format('Y-m-d H:i:s');
}

function workExpired(?string $deadline): bool
{
    return $deadline !== null && $deadline < (new DateTimeImmutable('now', new DateTimeZone('Europe/Kyiv')))->format('Y-m-d H:i:s');
}

function workCsrf(): void
{
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf']) || empty($_SESSION['csrf'])) {
        http_response_code(403);
        throw new DomainException('Оновіть сторінку та повторіть дію.');
    }
}

function workTeacher(int $id, int $teacher, bool $lock = false): array
{
    $work = query('SELECT * FROM school_works WHERE id=? AND teacher_id=?' . ($lock ? ' FOR UPDATE' : ''), [$id, $teacher])->fetch();
    if (!$work) {
        throw new DomainException('Робота недоступна.');
    }
    return $work;
}

function workStudent(int $id, array $student, bool $lock = false): array
{
    $work = query('SELECT * FROM school_works w WHERE w.id=? AND w.published=1 AND EXISTS
        (SELECT 1 FROM school_work_classes c WHERE c.work_id=w.id AND c.class_id=?)' . ($lock ? ' FOR UPDATE' : ''),
        [$id, $student['class_id']])->fetch();
    if (!$work) {
        throw new DomainException('Робота недоступна для вашого класу.');
    }
    return $work;
}

function workTransaction(callable $operation): mixed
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

function workSubmission(int $work, int $student): array
{
    return query('SELECT * FROM school_work_submissions WHERE work_id=? AND student_id=?', [$work, $student])->fetch() ?: [];
}

function workDeadline(array $work, array $submission): ?string
{
    return $submission['deadline_override'] ?? $work['deadline'];
}

function workSaveSettings(int $id, int $teacher): int
{
    $title = textField('title', 150);
    $instructions = workText($_POST['instructions'] ?? '');
    $prompts = workFields('prompt');
    $rubric = workFields('rubric');
    $editor = workText($_POST['editor_url'] ?? '', 2048);
    if ($editor !== '' && (!filter_var($editor, FILTER_VALIDATE_URL) || strtolower((string) parse_url($editor, PHP_URL_SCHEME)) !== 'https')) {
        throw new DomainException('Вкажіть повне HTTPS-посилання на онлайн-редактор.');
    }
    $classes = $_POST['classes'] ?? [];
    if (!is_array($classes) || !$classes) {
        throw new DomainException('Виберіть щонайменше один клас.');
    }
    $classes = array_values(array_unique(array_map(static function ($value): int {
        if (!is_string($value) || !ctype_digit($value) || !(int) $value) {
            throw new DomainException('Перевірте вибрані класи.');
        }
        return (int) $value;
    }, $classes)));
    $deadline = workDate('deadline');
    $publish = ($_POST['action'] ?? '') === 'publish';
    if ($publish && !array_filter($prompts, static fn($prompt) => $prompt !== '')) {
        throw new DomainException('Додайте завдання щонайменше до однієї групи результатів.');
    }
    return workTransaction(function () use ($id, $teacher, $title, $instructions, $prompts, $rubric, $editor, $classes, $deadline, $publish) {
        $values = [$title, $instructions, json_encode($prompts, JSON_THROW_ON_ERROR),
            json_encode($rubric, JSON_THROW_ON_ERROR), $editor ?: null, $deadline];
        if ($id) {
            $work = workTeacher($id, $teacher, true);
            if ($work['published']) {
                throw new DomainException('Для відкритої роботи строк здавання змінюється окремо.');
            }
            query('UPDATE school_works SET title=?,instructions=?,prompts=?,rubric=?,editor_url=?,deadline=?,published=? WHERE id=?',
                [...$values, (int) $publish, $id]);
            query('DELETE FROM school_work_classes WHERE work_id=?', [$id]);
        } else {
            query('INSERT INTO school_works (teacher_id,title,instructions,prompts,rubric,editor_url,deadline,published) VALUES (?,?,?,?,?,?,?,?)',
                [$teacher, ...$values, (int) $publish]);
            $id = (int) db()->lastInsertId();
        }
        foreach ($classes as $class) {
            query('INSERT INTO school_work_classes (work_id,class_id) VALUES (?,?)', [$id, $class]);
        }
        return $id;
    });
}

function workUploads(array $file, int $group, int $submission): void
{
    foreach ($file['error'][$group] ?? [] as $index => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $name = str_replace('\\', '/', (string) ($file['name'][$group][$index] ?? ''));
        $name = basename($name);
        $path = $file['tmp_name'][$group][$index] ?? '';
        $size = (int) ($file['size'][$group][$index] ?? 0);
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($path) || $size <= 0 || $size > WORK_FILE_LIMIT
            || mb_strlen($name) > 180 || !mb_check_encoding($name, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $name)
            || !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), explode(',', WORK_FILE_TYPES), true)) {
            throw new DomainException('Файл для ГР ' . $group . ' не прийнято. Перевірте формат і розмір до 5 МБ.');
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new DomainException('Не вдалося прочитати завантажений файл.');
        }
        query('INSERT INTO school_work_files (submission_id,result_group,name,contents) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE contents=VALUES(contents)', [$submission, $group, $name, $contents]);
    }
    if ((int) query('SELECT COUNT(*) FROM school_work_files WHERE submission_id=? AND result_group=?', [$submission, $group])->fetchColumn() > 5) {
        throw new DomainException('Для кожної групи можна додати до п’яти файлів.');
    }
}

function workSaveSubmission(int $id, array $student, string $action, bool $allowFiles = true): void
{
    if (!$allowFiles && ($action === 'remove_file' || isset($_FILES['work_file']))) {
        throw new DomainException('Файли можна додати або прибрати на сайті.');
    }
    $responses = $_POST['answer'] ?? [];
    if (!is_array($responses)) {
        throw new DomainException('Перевірте поля відповідей.');
    }
    workTransaction(function () use ($id, $student, $action, $responses, $allowFiles) {
        $work = workStudent($id, $student, true);
        $submission = workSubmission($id, (int) $student['id']);
        if ($submission['submitted_at'] ?? null) {
            if ($action === 'submit') {
                return;
            }
            throw new DomainException('Цю роботу вже здано.');
        }
        if (workExpired(workDeadline($work, $submission))) {
            throw new DomainException('Строк здавання минув.');
        }
        if (!$submission) {
            query("INSERT INTO school_work_submissions (work_id,student_id,answers) VALUES (?,?,'[]')", [$id, $student['id']]);
            $submission = ['id' => (int) db()->lastInsertId()];
        }
        $submissionId = (int) $submission['id'];
        $prompts = workArray($work['prompts']);
        $answers = [];
        foreach (WORK_GROUPS as $group) {
            $prompt = $prompts[$group - 1] ?? '';
            $answers[] = $prompt === '' ? '' : workAnswer($responses[$group] ?? '', $prompt);
            if ($allowFiles && $prompt !== '' && isset($_FILES['work_file'])) {
                workUploads($_FILES['work_file'] ?? [], $group, $submissionId);
            }
        }
        if ($action === 'submit' && !array_filter($answers, static fn($answer) => $answer !== '' && $answer !== [])
            && !query('SELECT 1 FROM school_work_files WHERE submission_id=? LIMIT 1', [$submissionId])->fetchColumn()) {
            throw new DomainException('Додайте відповідь або файл перед здаванням.');
        }
        if ($action === 'remove_file') {
            query('DELETE FROM school_work_files WHERE id=? AND submission_id=?', [(int) ($_POST['file_id'] ?? 0), $submissionId]);
        }
        $submitted = $action === 'submit' ? (new DateTimeImmutable('now', new DateTimeZone('Europe/Kyiv')))->format('Y-m-d H:i:s') : null;
        query('UPDATE school_work_submissions SET answers=?,submitted_at=? WHERE id=?',
            [json_encode($answers, JSON_THROW_ON_ERROR), $submitted, $submissionId]);
    });
}

function workFiles(array $submission): array
{
    return $submission ? query('SELECT id,result_group,name FROM school_work_files WHERE submission_id=? ORDER BY result_group,id', [$submission['id']])->fetchAll() : [];
}

function workDownload(int $file, int $submission): never
{
    $row = query('SELECT name,contents FROM school_work_files WHERE id=? AND submission_id=?', [$file, $submission])->fetch();
    if (!$row) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($row['name']));
    echo $row['contents'];
    exit;
}
