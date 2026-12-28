'use strict';

const root = document.querySelector('#quiz-live');
const staff = root.dataset.staff === '1';
const endpoint = root.dataset.endpoint;
const csrf = root.querySelector('[name="csrf"]').value;
const errorBox = root.querySelector('#quiz-error');
const scoreboard = root.querySelector('#quiz-score');
const screen = root.querySelector('#quiz-screen');
const controls = root.querySelector('#quiz-controls');
const report = root.querySelector('#quiz-report');
const clock = root.querySelector('#quiz-clock');
const countdown = root.querySelector('#quiz-countdown');
const countdownNumber = countdown.querySelector('strong');

let busy = false;
let finished = false;
let revision = 0;
let latestRefresh = 0;
let deadline = null;
let nextDeadline = null;
const rendered = new WeakMap();

function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
}

function render(node, data, draw) {
    const key = JSON.stringify(data);
    if (rendered.get(node) === key) return;
    rendered.set(node, key);
    node.replaceChildren(...draw());
}

function teamName(team) {
    return 'Команда ' + team;
}

function colorTeam(node, team) {
    node.style.setProperty('--team-hue', String((Number(team) * 137 + 75) % 360));
}

function showError(message) {
    errorBox.textContent = message;
    errorBox.hidden = !message;
}

async function request(body) {
    const options = { signal: AbortSignal.timeout(8000) };
    const response = await fetch(endpoint, body ? { ...options, method: 'POST', body } : options);
    if (response.status === 401) throw new Error('Сеанс входу завершився. Оновіть сторінку.');
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'Кімната недоступна.');
    return data;
}

async function refresh() {
    const version = revision;
    if (busy || finished) return;
    const sequence = ++latestRefresh;
    const started = performance.now();
    const current = () => version === revision && sequence === latestRefresh && !busy;
    try {
        const state = await request();
        if (!current()) return;
        if (errorBox.dataset.connection) {
            delete errorBox.dataset.connection;
            showError('');
        }
        drawState(state, started);
    } catch (error) {
        if (current()) {
            showError(error.name === 'TimeoutError' ? 'З’єднання перервано. Відновлюємо…' : error.message);
            errorBox.dataset.connection = '1';
        }
    }
}

async function act(action, form, values = {}) {
    if (busy || finished) return;
    busy = true;
    revision++;
    delete errorBox.dataset.connection;
    showError('');
    const data = form ? new FormData(form) : new FormData();
    data.set('csrf', csrf);
    data.set('action', action);
    for (const [key, value] of Object.entries(values)) data.set(key, value);
    try {
        await request(data);
        return true;
    } catch (error) {
        showError(error.name === 'TimeoutError' ? 'Сервер не підтвердив дію. Перевірте стан і повторіть за потреби.' : error.message);
        return false;
    } finally {
        busy = false;
        await refresh();
    }
}

function button(label, handler) {
    const node = element('button', label);
    node.type = 'button';
    node.addEventListener('click', handler);
    return node;
}

function actionButton(label, action, values = {}) {
    return button(label, () => act(action, null, values));
}

function image(src, alt) {
    const node = element('img', undefined, 'quiz-image');
    node.src = src;
    node.alt = alt;
    node.referrerPolicy = 'no-referrer';
    return node;
}

function table(headers, rows, caption) {
    const node = element('table');
    if (caption) node.append(element('caption', caption));
    const head = node.createTHead().insertRow();
    headers.forEach(label => {
        const cell = element('th', label);
        cell.scope = 'col';
        head.append(cell);
    });
    const body = node.createTBody();
    rows.forEach(row => {
        const line = body.insertRow();
        row.forEach(value => {
            const cell = line.insertCell();
            if (value instanceof Node) cell.append(value);
            else cell.textContent = value;
        });
    });
    const wrapper = element('div', undefined, 'quiz-table');
    wrapper.append(node);
    return wrapper;
}

function orderForm(round) {
    const form = element('form', undefined, 'quiz-answers');
    const list = element('ol');
    const order = round.options.map((_, index) => index + 1);
    function display() {
        list.replaceChildren();
        order.forEach((value, index) => {
            const row = element('li', undefined, 'quiz-order-row');
            const input = element('input');
            input.type = 'hidden';
            input.name = 'answer[]';
            input.value = value;
            row.append(input, element('span', (index + 1) + '. ' + round.options[value - 1]));
            for (const direction of [-1, 1]) {
                const next = index + direction;
                const move = button(direction < 0 ? '↑' : '↓', () => {
                    [order[index], order[next]] = [order[next], order[index]];
                    display();
                    list.children[next].querySelector('button:not(:disabled)')?.focus();
                });
                move.setAttribute('aria-label', (direction < 0 ? 'Вище' : 'Нижче') + ' — ' + round.options[value - 1]);
                move.disabled = next < 0 || next >= order.length;
                row.append(move);
            }
            list.append(row);
        });
    }
    display();
    form.append(element('p', 'Розташуйте кроки від першого до останнього.'), list, element('button', 'Надіслати відповідь'));
    form.addEventListener('submit', event => {
        event.preventDefault();
        act('answer', form, { round_id: round.id });
    });
    return form;
}

function answerForm(round) {
    if (round.kind === 'order') return orderForm(round);
    const form = element('form', undefined, 'quiz-answers');
    const options = element('fieldset');
    options.append(element('legend', round.kind === 'truth' ? 'Правда чи вигадка?' : round.multiple ? 'Оберіть усі правильні варіанти' : 'Оберіть один варіант'));
    round.options.forEach((option, index) => {
        const label = element('label');
        const input = element('input');
        input.type = round.multiple ? 'checkbox' : 'radio';
        input.name = 'answer[]';
        input.value = index + 1;
        input.required = !round.multiple;
        label.append(input, element('span', option));
        options.append(label);
    });
    form.append(options, element('button', 'Надіслати відповідь'));
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!form.querySelector('input:checked')) {
            showError('Оберіть відповідь.');
            return;
        }
        act('answer', form, { round_id: round.id });
    });
    return form;
}

function roundResult(round) {
    const nodes = [];
    if (round.ownAnswer) {
        const answer = round.ownAnswer.map(index => round.options[index - 1]).join(round.kind === 'order' ? ' → ' : ' · ');
        const [style, emoji, title] = round.ownCorrect === null
            ? ['missed', '⏳', 'Без відповіді']
            : round.ownCorrect ? ['right', '🥳', 'Правильно! Чудова робота!']
                : ['wrong', '😔', 'Цього разу помилка. Спробуй далі!'];
        const feedback = element('div', undefined, 'quiz-feedback quiz-feedback-' + style);
        feedback.setAttribute('role', 'status');
        const face = element('span', emoji, 'quiz-feedback-face');
        face.setAttribute('aria-hidden', 'true');
        const message = element('div');
        message.append(element('strong', title));
        if (answer) message.append(element('p', 'Твоя відповідь — ' + answer, 'quiz-text'));
        feedback.append(face, message);
        nodes.push(feedback);
    }
    if (round.correct) {
        nodes.push(element('h3', 'Правильна відповідь'),
            element('p', round.correct.map(index => round.options[index - 1]).join(round.kind === 'order' ? ' → ' : ' · '), 'quiz-text'));
    }
    if (round.explanation) nodes.push(element('p', round.explanation, 'quiz-text'));
    if (round.explanationImage) nodes.push(image(round.explanationImage, 'Зображення до пояснення'));
    const points = round.points !== null;
    const rows = Object.entries(round.counts).map(([team, count]) =>
        [teamName(team), count.correct + ' із ' + count.total, count.total - count.correct,
            ...(points ? [round.points[team]] : [])]);
    nodes.push(table(['Команда', 'Правильні відповіді', 'Неправильні або пропущені',
        ...(points ? ['Бали за тур'] : [])], rows, 'Результати туру'));
    return nodes;
}

function livePlayers(round) {
    const headers = ['Учень', 'Команда', 'Відповідь', 'Статус'];
    if (round.questions) headers.splice(2, 0, 'Запитання', 'Правильна відповідь');
    const rows = round.players.map(player => {
        const question = round.questions ? round.questions[player.question_id] : round;
        const labels = indices => indices.map(index => question.options[index - 1]).join(question.kind === 'order' ? ' → ' : ' · ');
        const row = [player.name, teamName(player.team)];
        if (round.questions) row.push(question.prompt, labels(question.correct));
        row.push(player.answer ? labels(player.answer) : '—',
            player.answer ? (Number(player.correct) === 1 ? 'Правильно' : 'Неправильно')
                : (round.status === 'open' ? 'Очікуємо відповідь' : 'Без відповіді'));
        return row;
    });
    return table(headers, rows, 'Відповіді учасників');
}

function drawRound(round) {
    const panel = element('section', undefined, 'quiz-panel');
    panel.append(element('h2', 'Тур ' + round.number));
    if (round.prompt) panel.append(element('p', round.prompt, 'quiz-question quiz-text'));
    if (round.image) panel.append(image(round.image, 'Зображення до запитання'));
    if (round.team) panel.append(element('p', 'Ваша команда в цьому турі — ' + teamName(round.team)));
    if (staff) {
        panel.append(...roundResult(round), livePlayers(round));
    } else if (round.status === 'published') {
        panel.append(...roundResult(round));
    } else if (round.status === 'open' && !round.answered) {
        panel.append(answerForm(round));
    } else {
        if (round.answered) panel.append(element('p', 'Відповідь зараховано.'));
        panel.append(element('p', round.status === 'open' ? 'Чекаємо відповіді інших учасників.' : 'Очікуємо, поки вчитель відкриє правильну відповідь.'));
    }
    return panel;
}

function drawLobby(member, showPlayerTeam) {
    const panel = element('section', undefined, 'quiz-panel');
    panel.append(element('h2', 'Очікування початку'));
    if (staff) {
        const visibility = picker([
            ['1', 'Показувати під час гри'],
            ['0', 'Приховувати до завершення гри'],
        ], '', 'Команда учня');
        visibility.value = showPlayerTeam ? '1' : '0';
        const label = element('label', 'Команда учня');
        label.append(visibility);
        const settings = element('div', undefined, 'quiz-actions');
        const savedMode = element('p', showPlayerTeam
            ? 'Поточне налаштування — команда видима під час гри.'
            : 'Поточне налаштування — команда прихована до завершення гри.', 'hint');
        const feedback = element('p', '', 'hint');
        feedback.setAttribute('role', 'status');
        feedback.dataset.teamVisibilityFeedback = '';
        const save = button('Зберегти для цієї кімнати', async () => {
            if (busy || finished) return;
            save.disabled = true;
            visibility.disabled = true;
            feedback.textContent = 'Зберігаємо…';
            try {
                const confirmed = await act('team_visibility', null, { show_player_team: visibility.value });
                const currentFeedback = screen.querySelector('[data-team-visibility-feedback]');
                if (currentFeedback) {
                    currentFeedback.textContent = confirmed ? 'Налаштування збережено.' : 'Збереження не підтверджено.';
                }
            } finally {
                save.disabled = false;
                visibility.disabled = false;
            }
        });
        visibility.addEventListener('change', () => {
            feedback.textContent = visibility.value === (showPlayerTeam ? '1' : '0') ? '' : 'Зміну ще не збережено.';
        });
        settings.append(label, save);
        panel.append(settings, savedMode, feedback);
        return panel;
    }
    if (!member) return panel;
    if (!member.assigned) {
        panel.append(element('p', 'Учитель ще не призначив вам команду.'));
    } else {
        panel.append(element('p', member.team ? 'Ваша команда — ' + teamName(member.team)
            : 'Команду призначено. Ви дізнаєтеся її після завершення гри.'));
        panel.append(Number(member.ready) ? element('p', 'Готовність підтверджено.')
            : actionButton('Готовий', 'ready', member.team ? { team: member.team } : {}));
    }
    return panel;
}

function picker(items, placeholder, label) {
    const node = element('select');
    node.setAttribute('aria-label', label);
    if (placeholder) {
        const option = element('option', placeholder);
        option.value = '';
        node.append(option);
    }
    items.forEach(([value, name]) => {
        const option = element('option', name);
        option.value = value;
        node.append(option);
    });
    return node;
}

function drawStaffControls(state) {
    const lobby = state.status === 'lobby';
    const items = [];
    const round = state.round;
    const actionPanel = element('section', undefined, 'quiz-panel quiz-actions');
    if (lobby && state.distribution !== 'manual') {
        actionPanel.append(actionButton('Розподілити команди', 'distribute'));
    }
    if (round?.status === 'closed') {
        actionPanel.append(actionButton('Показати правильну відповідь', 'publish', { round_id: round.id }));
    }
    if (!round || round.status === 'published') {
        if (state.randomQuestions && state.remainingQuestions > 0) {
            actionPanel.append(element('p', 'Випадковий порядок для кожного учня · Залишилося турів: ' + state.remainingQuestions),
                actionButton(lobby ? 'Почати перший тур' : 'Наступний тур', 'next', { round_id: round?.id || 0 }));
        } else if (state.questions.length) {
            const question = picker(state.questions.map(item => [item.id, item.prompt]), '', 'Запитання для наступного туру');
            const launch = button(lobby ? 'Почати перший тур' : 'Наступний тур',
                () => act('next', null, { round_id: round?.id || 0, question_id: question.value }));
            actionPanel.append(question, launch);
        } else {
            actionPanel.append(element('p', 'Усі запитання використано.'));
        }
    }
    actionPanel.append(button('Завершити вікторину', () => {
        const message = round && ['open', 'closed'].includes(round.status)
            ? 'Завершити вікторину? Поточний тур залишиться у звіті без балів.'
            : 'Завершити вікторину?';
        if (window.confirm(message)) act('finish');
    }));
    items.push(actionPanel);
    return items;
}

function drawRoster(state) {
    const lobby = state.status === 'lobby';
    const teams = Object.keys(state.scores).map(team => [team, teamName(team)]);
    const section = element('section', undefined, 'quiz-panel');
    section.append(element('h2', lobby ? 'Учасники кімнати' : 'Склад команд для наступного туру'));
    if (!lobby) section.append(element('p', 'Переміщення враховуються з наступного туру.'));
    if (!state.players.length) {
        section.append(element('p', 'Поки ніхто не приєднався.'));
        return section;
    }
    const rows = state.players.map(player => {
        const pick = picker(teams, 'Без команди', 'Команда учасника ' + player.name);
        pick.options[0].disabled = true;
        pick.value = player.team ?? '';
        pick.addEventListener('change', () => act('move', null, { student_id: player.student_id, team: pick.value }));
        const cells = [player.name, pick];
        if (lobby) cells.push(Number(player.ready) ? 'Готовий' : 'Очікуємо', actionButton('Прибрати', 'remove', { student_id: player.student_id }));
        return cells;
    });
    section.append(table(['Учень', 'Команда', ...(lobby ? ['Готовність', 'Дія'] : [])], rows));
    return section;
}

function quizGrade(correct, incorrect, missing) {
    const mistakes = incorrect + missing;
    if (correct + mistakes === 0) return '—';
    return Math.max(1, 11 - Math.floor(mistakes / 2));
}

function drawReport(state) {
    const section = element('section', undefined, 'quiz-panel');
    const finished = state.status === 'finished';
    const headers = ['Учень', 'Правильно', 'Неправильно', 'Без відповіді'];
    const lastTeams = new Map();
    const teamPlaces = new Map();
    if (finished) {
        headers.splice(1, 0, 'Команда', 'Місце команди');
        headers.push('Оцінка');
        for (const player of state.players) lastTeams.set(String(player.student_id), player.team);
        for (const round of state.history) {
            for (const player of round.players) lastTeams.set(String(player.student_id), player.team);
        }
        if (state.published) {
            const scores = Object.values(state.scores);
            for (const [team, points] of Object.entries(state.scores)) {
                teamPlaces.set(team, 1 + scores.filter(score => score > points).length);
            }
        }
    }
    const rows = state.stats.map(row => {
        const correct = Number(row.correct);
        const incorrect = Number(row.incorrect);
        const missing = Number(row.missing);
        const cells = [row.name, correct, incorrect, missing];
        if (finished) {
            const team = lastTeams.get(String(row.student_id));
            const badge = team ? element('span', teamName(team), 'quiz-team-badge') : '—';
            if (team) colorTeam(badge, team);
            cells.splice(1, 0, badge, teamPlaces.get(String(team)) ?? '—');
            cells.push(quizGrade(correct, incorrect, missing));
        }
        return cells;
    });
    const statistics = table(headers, rows, 'Зараховані тури');
    if (finished) {
        const results = statistics.querySelector('table');
        results.classList.add('results-table');
        results.dataset.sortable = 'quiz-stats';
        enableTableSort(results, 0);
    }
    section.append(element('h2', 'Статистика учнів'), statistics);
    for (const played of state.history || []) {
        const details = element('details');
        details.append(element('summary', 'Тур ' + played.number + ' · ' + (played.prompt || 'Індивідуальні запитання')
            + (played.status === 'interrupted' ? ' (перервано)' : '')), ...roundResult(played), livePlayers(played));
        section.append(details);
    }
    return section;
}

function finalScreen(state) {
    const panel = element('section', undefined, 'quiz-panel');
    panel.append(element('h2', 'Вікторину завершено'));
    if (state.member?.team) panel.append(element('p', 'Ваша команда — ' + teamName(state.member.team)));
    if (!state.published) {
        panel.append(element('p', 'Зіграних турів немає.'));
        return panel;
    }
    const max = Math.max(...Object.values(state.scores));
    const leaders = Object.keys(state.scores).filter(team => state.scores[team] === max);
    if (state.member?.team) {
        const first = leaders.includes(String(state.member.team));
        const [style, title, message] = !first
            ? ['encourage', 'Цього разу ваша команда поступилася',
                'Дякуємо за гру! Ви талановиті й допитливі. Беріть із собою нові знання й сміливо пробуйте знову!']
            : leaders.length === 1
                ? ['win', 'Ваша команда перемогла!',
                    'Ви чудово зіграли разом. Зберігайте цікавість і сміливо беріться за нові виклики!']
                : ['tie', 'Ваша команда розділила перше місце!',
                    'Ви чудово попрацювали разом. Продовжуйте дивувати одне одного знаннями!'];
        const result = element('div', undefined, 'quiz-finale quiz-finale-' + style);
        result.append(element('h3', title), element('p', message));
        panel.append(result);
    }
    panel.append(element('p', (leaders.length === 1 ? 'Переможець — ' : 'Перше місце поділили ') + leaders.map(teamName).join(', ')));
    return panel;
}

function drawState(state, started) {
    const { round, status, scores, member } = state;
    deadline = round?.status === 'open' ? started + round.remaining : null;
    nextDeadline = round?.nextRemaining != null ? started + round.nextRemaining : null;
    const visibleRound = round ? { ...round, remaining: undefined, nextRemaining: undefined } : null;
    render(scoreboard, scores, () => Object.entries(scores).map(([team, points]) => {
        const card = element('div', undefined, 'quiz-score-team');
        colorTeam(card, team);
        card.append(element('span', teamName(team)), element('strong', points));
        return card;
    }));
    if (status === 'finished') {
        finished = true;
        const reopen = document.querySelector('#quiz-reopen');
        if (staff && reopen) reopen.hidden = false;
        const settings = document.querySelector('#quiz-settings');
        if (staff && settings) settings.hidden = false;
        render(screen, state.status, () => [finalScreen(state)]);
        controls.replaceChildren();
        if (staff) report.replaceChildren(drawReport(state));
        return;
    }
    render(screen, round ? visibleRound : { status, member, showPlayerTeam: state.showPlayerTeam },
        () => [round ? drawRound(visibleRound) : drawLobby(member, state.showPlayerTeam)]);
    if (staff) {
        render(controlActions, [status, round?.id, round?.status, state.questions], () => drawStaffControls(state));
        render(roster, [status, state.players], () => [drawRoster(state)]);
        render(report, state.stats, () => [drawReport(state)]);
    }
}

const controlActions = element('div');
const roster = element('div');
controls.append(controlActions, roster);

function tick() {
    const next = nextDeadline === null ? null : Math.ceil((nextDeadline - performance.now()) / 1000);
    countdown.hidden = next === null || next > 5 || next <= 0;
    if (!countdown.hidden && countdownNumber.textContent !== String(next)) {
        countdownNumber.textContent = String(next);
        countdown.dataset.second = String(next);
    }
    clock.hidden = deadline === null;
    if (deadline !== null) {
        const seconds = Math.max(0, Math.ceil((deadline - performance.now()) / 1000));
        const text = 'Час на відповідь · ' + seconds + ' с';
        if (clock.textContent !== text) clock.textContent = text;
    }
}

async function poll() {
    await refresh();
    if (!finished) setTimeout(poll, 750);
}

setInterval(tick, 100);
poll();
