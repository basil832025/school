<?php
declare(strict_types=1);

require_once __DIR__ . '/question_import.php';

function questXmlFields(DOMElement $node, array $allowed): array
{
    $fields = [];
    foreach ($node->childNodes as $child) {
        if (!$child instanceof DOMElement) {
            continue;
        }
        $name = $child->tagName;
        if (!in_array($name, $allowed, true) || isset($fields[$name]) || $child->childElementCount) {
            throw new DomainException('Перевірте поле <' . $name . '> в елементі <' . $node->tagName . '>.');
        }
        $fields[$name] = $child->textContent;
    }
    return $fields;
}

function questImportXml(DOMElement $root): array
{
    $title = null;
    $scenes = [];
    foreach ($root->childNodes as $node) {
        if (!$node instanceof DOMElement) {
            continue;
        }
        if ($node->tagName === 'title' && $title === null && !$node->childElementCount) {
            $title = questText($node->textContent, 150);
            continue;
        }
        $number = count($scenes) + 1;
        if ($node->tagName !== 'scene' || $node->getAttribute('number') !== (string) $number) {
            throw new DomainException("Очікується сцена №$number. Нумеруйте сцени послідовно з 1.");
        }
        $scene = ['choices' => []];
        foreach ($node->childNodes as $field) {
            if (!$field instanceof DOMElement) {
                continue;
            }
            if ($field->tagName === 'text' && !isset($scene['text']) && !$field->childElementCount) {
                $scene['text'] = $field->textContent;
            } elseif ($field->tagName === 'choice') {
                $scene['choices'][] = questXmlFields($field, ['label', 'result']) + ['next' => $field->getAttribute('next')];
            } else {
                throw new DomainException("Сцена $number. Додайте один елемент <text> та варіанти <choice>.");
            }
        }
        $scenes[] = $scene;
    }
    if (!$title) {
        throw new DomainException('Вкажіть назву квесту в елементі <title>.');
    }
    return [$title, questScenes($scenes, true)];
}
