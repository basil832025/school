'use strict';

const workForm = document.querySelector('#work-submission');
const workSaveStatus = document.querySelector('#work-save-status');
let workDraftTimer;
let workSaving = null;
let workRevision = 0;
let workSavedRevision = 0;
let workSubmitting = false;

async function saveWorkDraft() {
    if (workSubmitting || workSaving) return;
    const revision = workRevision;
    const data = new FormData();
    data.set('csrf', workForm.elements.csrf.value);
    data.set('action', 'autosave');
    for (const field of workForm.querySelectorAll('textarea')) {
        data.set(field.name, field.value);
    }
    workSaveStatus.textContent = 'Зберігаємо текст…';
    workSaving = (async () => {
        try {
            const response = await fetch(location.href, {method: 'POST', body: data, signal: AbortSignal.timeout(8000)});
            const result = await response.json();
            if (!response.ok || !result.saved) throw new Error(result.error || 'Не вдалося зберегти текст.');
            workSavedRevision = revision;
            if (revision === workRevision) workSaveStatus.textContent = 'Текст збережено.';
        } catch (error) {
            if (revision === workRevision) {
                workSaveStatus.textContent = 'Текст не збережено. Спробуйте знову після відновлення зв’язку.';
            }
        }
    })();
    await workSaving;
    workSaving = null;
    if (revision !== workRevision) scheduleWorkDraft();
}

function scheduleWorkDraft() {
    clearTimeout(workDraftTimer);
    if (!workSubmitting) workDraftTimer = setTimeout(saveWorkDraft, 1200);
}

workForm.addEventListener('input', event => {
    if (event.target.tagName !== 'TEXTAREA') return;
    workRevision++;
    scheduleWorkDraft();
});

window.addEventListener('online', () => {
    if (workRevision !== workSavedRevision) scheduleWorkDraft();
});

workForm.addEventListener('submit', async event => {
    clearTimeout(workDraftTimer);
    workSubmitting = true;
    if (!workSaving) return;
    event.preventDefault();
    await workSaving;
    if (event.submitter) workForm.requestSubmit(event.submitter);
    else workForm.requestSubmit();
});
