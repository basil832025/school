<?php
declare(strict_types=1);

function workResponseView(string $prompt, int $group, mixed $answer, bool $editable): void
{
    [$context, $parts] = workPromptParts($prompt);
    if ($context !== '') {
        $context = preg_replace('/(?<!\n)\n(?=\h*[АБ]\.\h)/u', "\n\n", $context);
        ?>
        <div class="work-text <?= $parts ? 'work-context' : '' ?>"><?= e($context) ?></div>
        <?php
    }
    if (!$parts) {
        workResponseField("answer[$group]", 'Відповідь', $answer, $editable, 6);
        return;
    }
    $values = is_array($answer) ? $answer : ['legacy' => $answer];
    if (e($values['legacy'] ?? '') !== '') {
        workResponseField("answer[$group][legacy]", 'Раніше збережена відповідь на групу', $values['legacy'], $editable, 4);
    }
    foreach ($parts as $number => $question) {
        ?>
        <div class="work-question">
            <p class="work-text work-question-prompt"><?= e($question) ?></p>
            <?php workResponseField("answer[$group][$number]", 'Відповідь до ' . $number, $values[$number] ?? '', $editable, 3); ?>
        </div>
        <?php
    }
}

function workResponseField(string $name, string $label, mixed $value, bool $editable, int $rows): void
{
    if ($editable): ?>
        <label><?= e($label) ?><textarea name="<?= e($name) ?>" rows="<?= $rows ?>" maxlength="12000"><?= e($value) ?></textarea></label>
    <?php else: ?>
        <p class="work-answer work-text"><strong><?= e($label) ?></strong><br><?= e($value) !== '' ? e($value) : '—' ?></p>
    <?php endif;
}
