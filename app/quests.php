<?php
declare(strict_types=1);

function questCheckCsrf(): void
{
    if (empty($_SESSION['csrf']) || !is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        throw new DomainException('Оновіть сторінку й повторіть дію.');
    }
}

function questText(mixed $value, int $limit): string
{
    if (!is_string($value) || mb_strlen($value) > $limit) {
        throw new DomainException("Перевірте текст сцени або вибору. Максимум — $limit символів.");
    }
    return trim($value);
}

function questScenes(mixed $input, bool $publish): array
{
    if (!is_array($input) || !$input || count($input) > 30) {
        throw new DomainException('Додайте від 1 до 30 сцен.');
    }
    $scenes = [];
    $reachable = [1 => true];
    foreach (array_values($input) as $index => $scene) {
        $number = $index + 1;
        $choices = $scene['choices'] ?? [];
        if (!is_array($scene) || !is_array($choices) || count($choices) > 4) {
            throw new DomainException("Сцена $number. Дозволено до чотирьох варіантів.");
        }
        $text = questText($scene['text'] ?? '', 4000);
        $options = [];
        foreach ($choices as $choice) {
            if (!is_array($choice)) {
                throw new DomainException("Перевірте варіанти сцени $number.");
            }
            $label = questText($choice['label'] ?? '', 250);
            $result = questText($choice['result'] ?? '', 1500);
            $next = $choice['next'] ?? '';
            if ($label === '' && $result === '' && $next === '') {
                continue;
            }
            $target = filter_var($next, FILTER_VALIDATE_INT);
            if ($next !== '' && ($target === false || $target <= $number || $target > 30)) {
                throw new DomainException("Сцена $number. Вкажіть номер наступної сцени, більший за $number.");
            }
            if ($publish && ($label === '' || $result === '' || !$target || $target > count($input))) {
                throw new DomainException("Сцена $number. Вкажіть дію, її наслідок і номер наявної наступної сцени.");
            }
            if ($target) {
                $reachable[$target] = true;
            }
            $options[] = ['label' => $label, 'result' => $result, 'next' => $target ?: ''];
        }
        if ($publish && ($text === '' || !isset($reachable[$number]))) {
            throw new DomainException("Сцена $number. Додайте текст і перевірте, чи є перехід до цієї сцени.");
        }
        if ($publish && (count($options) === 1 || ($number === 1 && !$options))) {
            throw new DomainException("Сцена $number. Додайте щонайменше два варіанти. Фінальні сцени залиште без варіантів.");
        }
        $scenes[] = ['text' => $text, 'choices' => $options];
    }
    return $scenes;
}

function questSave(int $id, int $teacher, bool $publish): int
{
    $title = textField('title', 150);
    $classes = selectedClasses();
    $scenes = json_encode(questScenes($_POST['scenes'] ?? [], $publish), JSON_THROW_ON_ERROR);
    db()->beginTransaction();
    try {
        if ($id) {
            $draft = query('SELECT id FROM school_quests WHERE id=? AND teacher_id=? AND published=0 FOR UPDATE',
                [$id, $teacher])->fetchColumn();
            if (!$draft) {
                throw new DomainException('Чернетка недоступна.');
            }
            query('UPDATE school_quests SET title=?,scenes=?,published=? WHERE id=?', [$title, $scenes, (int) $publish, $id]);
            query('DELETE FROM school_quest_classes WHERE quest_id=?', [$id]);
        } else {
            query('INSERT INTO school_quests (teacher_id,title,scenes,published) VALUES (?,?,?,?)',
                [$teacher, $title, $scenes, (int) $publish]);
            $id = (int) db()->lastInsertId();
        }
        foreach ($classes as $class) {
            query('INSERT INTO school_quest_classes (quest_id,class_id) VALUES (?,?)', [$id, $class]);
        }
        db()->commit();
        return $id;
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $error;
    }
}

function questRoute(array $scenes, array $path): array
{
    $number = 1;
    $history = [];
    foreach ($path as $index) {
        $choice = $scenes[$number - 1]['choices'][$index];
        $history[] = ['number' => $number, 'label' => $choice['label'], 'result' => $choice['result']];
        $number = $choice['next'];
    }
    return [$number, $history];
}

function questChoose(int $quest, int $student, array $scenes, array $path): void
{
    $step = filter_var($_POST['step'] ?? null, FILTER_VALIDATE_INT);
    $choice = filter_var($_POST['choice'] ?? null, FILTER_VALIDATE_INT);
    [$number] = questRoute($scenes, $path);
    if ($step !== count($path) || !isset($scenes[$number - 1]['choices'][$choice])) {
        throw new DomainException('Вибір уже збережено або він недоступний. Оновіть сторінку.');
    }
    $path[] = $choice;
    $json = json_encode($path, JSON_THROW_ON_ERROR);
    if ($step === 0) {
        $saved = query('INSERT INTO school_quest_progress (quest_id,student_id,path) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE path=path', [$quest, $student, $json]);
    } else {
        $saved = query('UPDATE school_quest_progress SET path=? WHERE quest_id=? AND student_id=? AND JSON_LENGTH(path)=?',
            [$json, $quest, $student, $step]);
    }
    if (!$saved->rowCount()) {
        throw new DomainException('Вибір уже збережено. Оновіть сторінку.');
    }
}
