'use strict';

for (const kind of document.querySelectorAll('select[name="kind"]')) {
    const form = kind.form;
    const answer = form.querySelector('[data-truth-answer]');
    const options = form.querySelector('[data-quiz-options]');
    function updateKind() {
        answer.hidden = kind.value !== 'truth';
        options.hidden = kind.value === 'truth';
        options.disabled = options.hidden;
        options.classList.toggle('quiz-order-editor', kind.value === 'order');
        options.querySelector('.hint').textContent = kind.value === 'order'
            ? 'Введіть кроки в правильній послідовності. Учні отримають їх перемішаними.'
            : 'Заповніть щонайменше два рядки й позначте правильні варіанти.';
    }
    kind.addEventListener('change', updateKind);
    updateKind();
}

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

for (const preview of document.querySelectorAll('[data-quiz-image-preview]')) {
    const editor = preview.closest('details');
    const urlInput = preview.querySelector('[name="explanation_image_url"]');
    const fileInput = preview.querySelector('[name="explanation_image"]');
    const thumbnail = preview.querySelector('img');
    const error = preview.querySelector('[role="status"]');
    let objectUrl;
    let selectedFile;
    let timer;

    function refreshPreview() {
        if (!editor.open) return;

        let source = urlInput.value.trim();
        if (!/^https:\/\//i.test(source) && !/^uploads\/question-images\/[a-f0-9]{32}\.(png|jpg|webp|gif)$/.test(source)) {
            source = '';
        }
        const file = fileInput.files[0];
        if (file !== selectedFile) {
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = file ? URL.createObjectURL(file) : null;
            selectedFile = file;
        }
        source = objectUrl || source;
        if ((thumbnail.getAttribute('src') || '') === source) return;

        thumbnail.hidden = true;
        error.hidden = true;
        if (source) thumbnail.src = source;
        else thumbnail.removeAttribute('src');
    }

    thumbnail.addEventListener('load', () => { thumbnail.hidden = false; });
    thumbnail.addEventListener('error', () => { error.hidden = !thumbnail.hasAttribute('src'); });
    urlInput.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(refreshPreview, 350);
    });
    fileInput.addEventListener('change', refreshPreview);
    editor.addEventListener('toggle', refreshPreview);
    refreshPreview();
}
