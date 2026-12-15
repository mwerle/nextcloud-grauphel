/**
 * Undo
 *
 * Single action:
 * 1. User clicks "delete"
 * 2. Notification appears for 5 seconds
 * 3. Token row is faded out
 * 4a User clicks on notification:
 *    - Action is cancelled
 *    - Token row is faded in
 * 4b User does not click on notification:
 *    - Action gets executed 5 seconds after the delete click
 *    - Token row gets removed
 *
 *
 * Multiple actions:
 * 1. User clicks "delete"
 * 2. Notification appears for 5 seconds
 * 3. User clicks "delete"
 * 4. Notification appears for 5 seconds
 * 5a User clicks on notification: All pending actions are cancelled
 * 5b User does not click on notification
 *    - Action 1 gets executed 5 seconds after the first click
 *    - Action 2 gets executed 5 seconds after the second click
 */
OC.grauphel = {
    simpleUndo: function(undoTask) {
        var notifier = $('#notification');
        var timeout = 5;
        notifier.off('click');
        notifier.text('Token has been deleted. Click to undo.');
        notifier.fadeIn();

        $('#' + undoTask.elementId).fadeOut();

        OC.grauphel.startGuiTimer(timeout, notifier);
        var timer = setTimeout(
            function() {
                var dataid = timer.toString();
                OC.grauphel.executeTask(notifier.data(dataid), true);
                notifier.removeData(dataid);
            },
            timeout * 1000
        );
        var dataid = timer.toString();
        notifier.data(dataid, undoTask);

        notifier.on('click', function() {
            for (var id in notifier.data()) {
                clearTimeout(parseInt(id));
                notifier.off('click');
                OC.grauphel.restore(notifier.data(id));
                notifier.removeData(id);
            }
        });
    },

    executeTask: function(task, async) {
        //console.log("execute task: ", task);
        jQuery.ajax({
            url:   task.url,
            type:  task.method,
            async: async
        });
    },

    restore: function(undoTask) {
        $('#' + undoTask.elementId).fadeIn();

        var notifier = $('#notification');
        var timeout = 5;
        notifier.off('click');
        notifier.text('Token has been restored.');

        OC.grauphel.startGuiTimer(timeout, notifier);
        notifier.on('click', function() {
            clearTimeout(OC.grauphel.guiTimer);
            notifier.fadeOut();
        });
    },

    executeAllTasks: function() {
        var notifier = $('#notification');
        for (var id in notifier.data()) {
            clearTimeout(parseInt(id));
            OC.grauphel.executeTask(notifier.data(id), false);
            notifier.removeData(id);
        }
    },

    guiTimer: null,

    startGuiTimer: function(timeout, notifier) {
        if (OC.grauphel.guiTimer !== null) {
            clearTimeout(OC.grauphel.guiTimer);
        }
        OC.grauphel.guiTimer = setTimeout(
            function() {
                notifier.fadeOut();
                notifier.off('click');
            },
            timeout * 1000
        );
    }
};

document.addEventListener('DOMContentLoaded', function() {
    const deleteButtons = document.querySelectorAll('#grauphel-tokens .delete');

    deleteButtons.forEach(function(button) {
        button.addEventListener('click', function(event) {
            event.preventDefault();

            const form = event.currentTarget.closest('form');
            const undoTask = {
                'method': 'DELETE',
                'url': form ? form.action : '',
                'elementId': event.currentTarget.dataset.token
            };

            // Execute the custom app logic
            if (typeof OC.grauphel !== 'undefined') {
                OC.grauphel.simpleUndo(undoTask);
            }
        });
    });

    // In case a user deletes tokens and leaves the page within the 5 seconds
    window.addEventListener('beforeunload', function(e) {
        if (typeof OC.grauphel !== 'undefined') {
            OC.grauphel.executeAllTasks();
        }
    });
});

/* Nextcloud deprecated templated UI's in favor of Vue. But until we can port
 * to it, we work-around it and re-implement the settings-button section. */
document.addEventListener('DOMContentLoaded', () => {
	const button = document.querySelector('.settings-button');
	const appSettings = document.querySelector('#app-settings');

	if (button && appSettings) {
		button.addEventListener('click', () => {
			// Toggle the 'open' class on the PARENT div, as required by core app.scss
			appSettings.classList.toggle('open');
		});
	}
});

document.addEventListener('DOMContentLoaded', () => {
    const newNoteBtn = document.getElementById('grauphel-new-note');
    if (newNoteBtn) {
        newNoteBtn.addEventListener('click', async () => {
            const activeEntry = document.querySelector('#app-navigation .app-navigation-entry.selected');
            let notebook = '';
            if (activeEntry && activeEntry.dataset.id && activeEntry.dataset.id.startsWith('system:notebook:')) {
                notebook = activeEntry.dataset.id.slice(16);
            }
            const form = new URLSearchParams();
            if (notebook) form.append('notebook', notebook);

            const resp = await fetch(newNoteBtn.dataset.createUrl, {
                method: 'POST',
                headers: { 'requesttoken': OC.requestToken },
                body: form
            });
            const data = await resp.json();
            if (data.status === 'ok' && data.url) {
                window.location.href = data.url + '#new';
            }
        });
    }

    const container = document.getElementById('grauphel-note-container');
    if (!container) return;

    const btnEdit   = document.getElementById('grauphel-btn-edit');
    const btnSave   = document.getElementById('grauphel-btn-save');
    const btnCancel = document.getElementById('grauphel-btn-cancel');
    const btnDelete = document.getElementById('grauphel-btn-delete');
    const viewPane  = document.getElementById('grauphel-view-pane');
    const editPane  = document.getElementById('grauphel-edit-pane');
    const cmMount   = document.getElementById('grauphel-cm-mount');

    const nbReadonly = document.getElementById('grauphel-notebooks-readonly');
    const nbEditor   = document.getElementById('grauphel-notebooks-editor');
    const nbBoxes    = document.getElementById('grauphel-notebook-checkboxes');
    const nbInput    = document.getElementById('grauphel-new-notebook-input');

    let allNotebooks    = JSON.parse(container.dataset.allNotebooks || '[]') || [];
    let activeNotebooks = JSON.parse(container.dataset.activeNotebooks || '[]') || [];
    const allNotes      = JSON.parse(container.dataset.allNotes || '[]') || [];
    let cmView          = null;
    let isUnsavedNew    = false;

    function renderNotebookCheckboxes() {
        nbBoxes.innerHTML = '';
        allNotebooks.forEach(nb => {
            const label = document.createElement('label');
            label.className = 'grauphel-nb-label';
            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.value = nb;
            cb.checked = activeNotebooks.includes(nb);
            label.appendChild(cb);
            label.appendChild(document.createTextNode(' ' + nb));
            nbBoxes.appendChild(label);
        });
    }

    nbInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            const val = nbInput.value.trim();
            if (val && !allNotebooks.includes(val)) {
                allNotebooks.push(val);
                allNotebooks.sort((a, b) => a.localeCompare(b));
            }
            if (val && !activeNotebooks.includes(val)) {
                activeNotebooks.push(val);
            }
            nbInput.value = '';
            renderNotebookCheckboxes();
        }
    });

    async function enterEditMode() {
        const currentGuid = container.dataset.guid;
        const otherTitles = allNotes
            .filter(n => n.guid !== currentGuid)
            .map(n => n.title);

        cmMount.innerHTML = '';
        cmView = window.GrauphelCM6.createEditor(
            cmMount,
            container.dataset.markdown || '',
            otherTitles
        );

        renderNotebookCheckboxes();
        viewPane.classList.add('hidden');
        nbReadonly.classList.add('hidden');
        editPane.classList.remove('hidden');
        nbEditor.classList.remove('hidden');

        btnEdit.classList.add('hidden');
        btnSave.classList.remove('hidden');
        btnCancel.classList.remove('hidden');
        cmView.focus();
    }

    function exitEditMode() {
        editPane.classList.add('hidden');
        nbEditor.classList.add('hidden');
        viewPane.classList.remove('hidden');
        nbReadonly.classList.remove('hidden');

        btnSave.classList.add('hidden');
        btnCancel.classList.add('hidden');
        btnEdit.classList.remove('hidden');
    }

    btnEdit.addEventListener('click', enterEditMode);
    btnCancel.addEventListener('click', async () => {
        if (isUnsavedNew) {
            btnCancel.disabled = true;
            try {
                const resp = await fetch(container.dataset.deleteUrl, {
                    method: 'POST',
                    headers: { 'requesttoken': OC.requestToken }
                });
                const data = await resp.json();
                if (data.status === 'ok' && data.url) {
                    window.location.href = data.url;
                    return;
                }
            } finally {
                btnCancel.disabled = false;
            }
        }
        exitEditMode();
    });

    btnSave.addEventListener('click', async () => {
        const markdown = cmView.state.doc.toString();
        const checked = Array.from(nbBoxes.querySelectorAll('input[type="checkbox"]:checked'))
            .map(cb => cb.value);

        const form = new URLSearchParams();
        form.append('markdown', markdown);
        form.append('notebooks', JSON.stringify(checked));

        btnSave.disabled = true;
        try {
            const resp = await fetch(container.dataset.saveUrl, {
                method: 'POST',
                headers: { 'requesttoken': OC.requestToken },
                body: form
            });
            const data = await resp.json();
            if (data.status === 'ok') {
                isUnsavedNew = false;
                container.dataset.markdown = data.markdown;
                activeNotebooks = data.notebooks;
                allNotebooks = data.allNotebooks;

                document.getElementById('grauphel-note-title').innerHTML = data.title;
                document.getElementById('grauphel-note-html').innerHTML = data.renderedHtml;
                document.getElementById('grauphel-last-modified').textContent = data.lastModified;
                nbReadonly.innerHTML = activeNotebooks.length
                    ? activeNotebooks.join(', ')
                    : '<em>None</em>';

                exitEditMode();
            } else {
                alert('Save failed: ' + (data.message || 'Unknown error'));
            }
        } finally {
            btnSave.disabled = false;
        }
    });

    btnDelete.addEventListener('click', async () => {
        if (!confirm('Delete this note?')) return;
        const resp = await fetch(container.dataset.deleteUrl, {
            method: 'POST',
            headers: { 'requesttoken': OC.requestToken }
        });
        const data = await resp.json();
        if (data.status === 'ok' && data.url) {
            window.location.href = data.url;
        }
    });

    if (window.location.hash === '#new' || window.location.hash === '#edit') {
        isUnsavedNew = (window.location.hash === '#new');
        history.replaceState(null, '', window.location.pathname + window.location.search);
        enterEditMode();
    }
});
