<?php
declare(strict_types=1);

require_once __DIR__ . '/question_import.php';

function workImportXml(DOMElement $root): array
{
    $fields = ['prompt' => [], 'rubric' => []];
    $seenGroups = [];
    foreach ($root->childNodes as $node) {
        if (!$node instanceof DOMElement) {
            continue;
        }
        if ($node->tagName === 'group') {
            $number = filter_var($node->getAttribute('number'), FILTER_VALIDATE_INT);
            if (!in_array($number, WORK_GROUPS, true) || isset($seenGroups[$number])) {
                throw new DomainException('Номери груп мають бути від 1 до 4 і не повторюватися.');
            }
            $seenGroups[$number] = true;
            foreach ($node->childNodes as $field) {
                if (!$field instanceof DOMElement) {
                    continue;
                }
                $name = $field->tagName;
                if (!in_array($name, ['prompt', 'rubric'], true) || isset($fields[$name][$number]) || $field->childElementCount) {
                    throw new DomainException('ГР ' . $number . '. Використайте по одному текстовому полю <prompt> і <rubric>.');
                }
                $fields[$name][$number] = workText($field->textContent);
            }
            if (($fields['prompt'][$number] ?? '') === '') {
                throw new DomainException('Додайте текст завдання для ГР ' . $number . '.');
            }
            continue;
        }
        $name = $node->tagName;
        if (!in_array($name, ['title', 'instructions', 'editor_url'], true) || isset($fields[$name]) || $node->childElementCount) {
            throw new DomainException('Невідоме, повторене або вкладене поле <' . $name . '>. Скористайтеся шаблоном.');
        }
        $fields[$name] = workText($node->textContent, match ($name) {'title' => 150, 'editor_url' => 2048, default => 12000});
    }
    if (($fields['title'] ?? '') === '' || !$seenGroups) {
        throw new DomainException('Додайте назву та щонайменше одну групу завдань.');
    }
    $editor = $fields['editor_url'] ?? '';
    if ($editor !== '' && (!filter_var($editor, FILTER_VALIDATE_URL) || strtolower((string) parse_url($editor, PHP_URL_SCHEME)) !== 'https')) {
        throw new DomainException('Посилання на онлайн-редактор має починатися з HTTPS і містити адресу сайту.');
    }
    return $fields + ['instructions' => '', 'editor_url' => ''];
}
