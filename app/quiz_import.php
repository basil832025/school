<?php
declare(strict_types=1);

function quizImportQuestions(DOMElement $root): array
{
    $questions = [];
    foreach ($root->childNodes as $node) {
        if (!$node instanceof DOMElement) {
            continue;
        }
        if ($node->tagName !== 'question' || count($questions) >= 200) {
            throw new DomainException('Додайте від 1 до 200 елементів <question> всередині <quiz_questions>.');
        }
        try {
            $questions[] = quizImportQuestion($node);
        } catch (DomainException $error) {
            throw new DomainException('Запитання ' . (count($questions) + 1) . '. ' . $error->getMessage());
        }
    }
    if (!$questions) {
        throw new DomainException('Файл не містить запитань.');
    }
    return $questions;
}

function quizImportQuestion(DOMElement $question): array
{
    $type = $question->getAttribute('type');
    if (!in_array($type, ['single', 'multiple', 'truth', 'order'], true)) {
        throw new DomainException('Вкажіть тип single, multiple, truth або order.');
    }
    $options = $correct = $fields = [];
    foreach ($question->childNodes as $element) {
        if (!$element instanceof DOMElement) {
            continue;
        }
        $tag = $element->tagName;
        if ($element->childElementCount) {
            throw new DomainException('У полях запитання використовуйте звичайний текст.');
        }
        $value = trim($element->textContent);
        if ($tag === 'option') {
            $flag = $type === 'order' ? '0' : $element->getAttribute('correct');
            if ($value === '' || preg_match('/\R/u', $value) || !in_array($flag, ['0', '1'], true)) {
                throw new DomainException('Кожен варіант має містити один рядок тексту та correct="0" або correct="1".');
            }
            $options[] = $value;
            if ($flag === '1') {
                $correct[] = count($options);
            }
        } elseif (in_array($tag, ['prompt', 'explanation'], true) && !isset($fields[$tag])) {
            $fields[$tag] = $element;
        } else {
            throw new DomainException('Невідоме або повторене поле <' . $tag . '>. Скористайтеся шаблоном.');
        }
    }
    $prompt = trim($fields['prompt']->textContent ?? '');
    $explanation = trim($fields['explanation']->textContent ?? '');
    if ($prompt === '' || mb_strlen($prompt) > 10000 || mb_strlen($explanation) > 10000) {
        throw new DomainException('Додайте текст запитання. Запитання й пояснення можуть містити до 10 000 символів кожне.');
    }
    if (count($options) < 2 || count($options) > 12 || mb_strlen(implode("\n", $options)) > 6000) {
        throw new DomainException('Додайте від 2 до 12 варіантів загальною довжиною до 6000 символів.');
    }
    if ($type === 'truth' && ($options !== ['Правда', 'Вигадка'] || count($correct) !== 1)) {
        throw new DomainException('Для truth додайте «Правда» і «Вигадка» в такому порядку та позначте одну правильну відповідь.');
    }
    if ($type === 'order') {
        [$options, $correct] = quizOrderAnswers(array_combine(range(1, count($options)), $options));
    }
    if (($type === 'single' && count($correct) !== 1) || ($type === 'multiple' && count($correct) < 2)) {
        throw new DomainException('Для single позначте один правильний варіант, для multiple — щонайменше два.');
    }
    [$image] = imageData($question->getAttribute('image_url'), 'medium');
    [$explanationImage] = imageData(isset($fields['explanation']) ? $fields['explanation']->getAttribute('image_url') : '', 'medium');
    return [$prompt, json_encode($options, JSON_THROW_ON_ERROR), json_encode($correct, JSON_THROW_ON_ERROR),
        $image, $explanation, $explanationImage, in_array($type, ['truth', 'order'], true) ? $type : 'choice'];
}
