'use strict';

const scenes = document.querySelector('#quest-scenes');
const add = document.querySelector('#quest-add');
const remove = document.querySelector('#quest-remove');
const template = document.querySelector('#quest-scene-template');

function updateButtons() {
    add.disabled = scenes.children.length >= 30;
    remove.disabled = scenes.children.length <= 1;
}

add.addEventListener('click', () => {
    const number = scenes.children.length + 1;
    const scene = template.content.firstElementChild.cloneNode(true);
    scene.querySelector('legend').textContent = 'Сцена ' + number;
    for (const field of scene.querySelectorAll('[name]')) {
        field.name = field.name.replace('scenes[1]', 'scenes[' + number + ']');
        if (field.type === 'number') field.min = number + 1;
    }
    scenes.append(scene);
    scene.querySelector('textarea').focus();
    updateButtons();
});

remove.addEventListener('click', () => {
    if (scenes.children.length > 1 && window.confirm('Прибрати останню сцену з форми?')) {
        scenes.lastElementChild.remove();
        updateButtons();
    }
});

updateButtons();
