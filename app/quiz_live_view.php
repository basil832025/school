<?php declare(strict_types=1); ?>
<div id="quiz-live" data-endpoint="<?= e(($staff ? 'teacher-quizzes.php' : 'quiz.php') . '?live=1&code=' . $code) ?>"
    data-staff="<?= $staff ? '1' : '0' ?>">
    <?= csrf() ?>
    <p id="quiz-error" class="quiz-error" role="alert" hidden></p>
    <section id="quiz-score" class="quiz-score" aria-label="Загальний рахунок"></section>
    <p id="quiz-clock" class="quiz-clock" role="timer" hidden></p>
    <div id="quiz-countdown" class="quiz-countdown" role="timer" hidden>
        <span>До наступного запитання</span><strong></strong>
    </div>
    <div id="quiz-screen"><p>Завантаження вікторини…</p></div>
    <div id="quiz-controls"></div>
    <div id="quiz-report"></div>
</div>
<script src="assets/quiz.js?v=<?= e(substr(hash_file('sha256', dirname(__DIR__) . '/assets/quiz.js'), 0, 12)) ?>" defer></script>
