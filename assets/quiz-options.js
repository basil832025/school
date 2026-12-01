'use strict';

for (const button of document.querySelectorAll('[data-quiz-add-option]')) {
    button.addEventListener('click', () => {
        const rows = button.closest('[data-quiz-options]').querySelectorAll('.option-row');
        if (rows.length >= 12) return;

        const index = rows.length + 1;
        const row = rows[0].cloneNode(true);
        const text = row.querySelector('input[type="text"]');
        const checkbox = row.querySelector('input[type="checkbox"]');
        text.name = 'options[' + index + ']';
        text.value = '';
        text.placeholder = 'Варіант ' + index;
        text.setAttribute('aria-label', text.placeholder);
        checkbox.value = index;
        checkbox.checked = false;
        checkbox.setAttribute('aria-label', text.placeholder + ' правильний');
        button.before(row);
        button.hidden = index === 12;
        text.focus();
    });
}
