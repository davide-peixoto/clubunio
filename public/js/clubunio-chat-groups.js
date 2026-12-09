const node = (tag, text) => {
    const result = document.createElement(tag);
    if (text !== undefined) result.textContent = text;
    return result;
};
const key = value => 'club_chat_groups.' + value;
const button = (chat, label, action) => {
    const result = node('button', chat.t(key(label))); result.type = 'button';
    result.addEventListener('click', () => chat.guard(action)); return result;
};

export async function configureSystemGroups(chat) {
    if (!chat.cap.configure_system_groups) return;
    const body = chat.open(key('system_settings')), version = chat.dialogVersion;
    const snapshot = (await chat.api('group-system-settings')).data;
    if (!chat.dialogCurrent(version)) return;
    const form = node('form'), label = node('label'), select = node('select');
    label.append(node('span', chat.t(key('board_functions'))), select);
    select.multiple = true; select.size = Math.max(3, Math.min(10, snapshot.choices.length));
    select.style.width = '100%'; select.style.maxWidth = '100%'; select.setAttribute('aria-label', chat.t(key('board_functions')));
    const selected = new Set(snapshot.function_ids);
    for (const choice of snapshot.choices) {
        const option = node('option', choice.name); option.value = String(choice.id); option.selected = selected.has(choice.id);
        select.append(option);
    }
    form.append(label, chat.submit(key('save'))); body.append(form);
    if (!snapshot.choices.length) body.append(node('p', chat.t(key('no_functions'))));
    const refresh = node('button', chat.t('Aktualisieren')); refresh.type = 'button';
    refresh.addEventListener('click', () => chat.guard(() => configureSystemGroups(chat))); body.append(refresh);
    let pending = null;
    chat.bindForm(form, async () => {
        pending ||= {fingerprint: snapshot.fingerprint, function_ids: [...select.selectedOptions].map(option => Number(option.value))};
        try { await chat.api('group-system-settings-save', pending, true); }
        catch (error) { if (error.status) pending = null; select.disabled = Boolean(pending); throw error; }
        if (!chat.dialogCurrent(version)) return;
        chat.error.hidden = true;
        chat.dialog.close();
        await chat.refreshList();
        if (chat.stopped || !chat.chat) return;
        if (chat.chats.some(row => row.id === chat.chat.id)) await chat.select(chat.chat.id, true);
        else {
            chat.generation++; chat.chat = null; chat.messages.clear(); chat.renderMessages(); chat.toolbar(); chat.renderList();
            chat.root.querySelector('[data-title]').textContent = chat.t('Unterhaltung auswählen');
            chat.root.classList.remove('has-conversation');
        }
    });
}

// Discovery always comes from the existing server-side contact policy.
function contactPicker(chat, body, id, selected) {
    const form = node('form'), search = chat.field(form, key('search'), 'search'); search.maxLength = 120;
    const results = node('div'), chosen = node('ul'); form.append(chat.submit(key('search'))); body.append(form, chosen, results);
    const version = chat.dialogVersion; let sequence = 0;
    const render = () => {
        chosen.replaceChildren();
        for (const person of selected.values()) {
            const li = node('li', person.name);
            li.append(button(chat, 'remove', () => { selected.delete(person.id); render(); })); chosen.append(li);
        }
    };
    const find = async () => {
        const run = ++sequence;
        const response = await chat.api('group-contacts', {q: search.value, ...(id ? {chat_id: id} : {})});
        if (!chat.dialogCurrent(version) || run !== sequence) return;
        results.replaceChildren();
        for (const person of response.data) {
            const choose = node('button', person.name); choose.type = 'button'; choose.disabled = selected.has(person.id);
            choose.addEventListener('click', () => {
                if (!chat.dialogCurrent(version) || selected.size >= 100) return;
                selected.set(person.id, person); choose.disabled = true; render();
            }); results.append(choose);
        }
        if (!response.data.length) results.append(node('p', chat.t(key('none'))));
    };
    form.addEventListener('submit', event => { event.preventDefault(); chat.guard(find); });
    chat.guard(find); return selected;
}

export function createGroup(chat) {
    if (!chat.cap.create_group) return;
    const body = chat.open(key('create')), form = node('form');
    const name = chat.field(form, key('name')); name.required = true; name.maxLength = 120;
    const description = chat.field(form, key('description'), 'textarea'); description.maxLength = 1000;
    body.append(form);
    const selected = contactPicker(chat, body, null, new Map());
    const submit = chat.submit(key('create')); form.append(submit);
    // Keep the immutable command on uncertain retries, not just the UUID.
    let pending = null;
    chat.bindForm(form, async () => {
        pending ||= {command_id: crypto.randomUUID(), name: name.value, description: description.value, participants: [...selected.keys()]};
        let response;
        try { response = await chat.api('group-create', pending, true); }
        catch (error) { if (error.status) pending = null; throw error; }
        if (chat.stopped) return;
        chat.dialog.close(); await chat.refreshList(); await chat.select(response.data.id, true);
    });
}

export async function manageGroup(chat) {
    const id = chat.chat?.id;
    if (!id) return;
    const body = chat.open(key('manage')), version = chat.dialogVersion;
    const group = (await chat.api('group-details', {chat_id: id})).data;
    if (!chat.dialogCurrent(version) || chat.chat?.id !== id) return;
    const current = () => chat.dialogCurrent(version) && chat.chat?.id === id;
    const commands = new Map();
    const changed = async (action, fields, commandId) => {
        if (!current()) return;
        if (!commands.has(commandId)) commands.set(commandId, {chat_id: id, command_id: commandId, revision: group.revision, ...fields});
        await chat.api('group-' + action, commands.get(commandId), true);
        if (!current()) return;
        chat.dialog.close();
        await chat.refreshList();
        if (action === 'leave') {
            chat.generation++; chat.chat = null; chat.messages.clear(); chat.renderMessages(); chat.toolbar(); chat.renderList();
            chat.root.classList.remove('has-conversation');
        }
        else { await chat.select(id, true); await manageGroup(chat); }
    };
    if (group.archived) body.append(node('p', chat.t(key('archived'))));
    if (group.image_attachment_id && chat.cap.download && chat.cap.uploads_enabled) {
        const image = node('img'); image.alt = chat.t(key('image')); image.width = 96; image.height = 96; image.style.objectFit = 'cover';
        const blob = await chat.api('group-image', {chat_id: id});
        if (!current()) return;
        const url = URL.createObjectURL(blob); chat.objectUrls.add(url); image.src = url; body.append(image);
    }
    if (group.can_manage) {
        const form = node('form'), name = chat.field(form, key('name'), 'text', group.name);
        name.required = true; name.maxLength = 120;
        const description = chat.field(form, key('description'), 'textarea', group.description || ''); description.maxLength = 1000;
        const image = chat.field(form, key('image'), 'file'); image.accept = 'image/jpeg,image/png,image/webp';
        image.disabled = !chat.cap.upload || !chat.cap.uploads_enabled;
        let pending = null, staged = null, uploadId = crypto.randomUUID();
        form.append(chat.submit(key('save'))); body.append(form);
        chat.bindForm(form, async () => {
            if (!pending) {
                let imageId;
                if (image.files[0]) {
                    staged ||= (await chat.api('upload', {chat_id: id, client_id: uploadId}, true, image.files[0])).data;
                    const scan = await chat.api('scan', {attachment_id: staged.id}, true);
                    if (scan.data.state !== 'clean') throw Object.assign(new Error('image scan'), {status: 422});
                    imageId = staged.id;
                }
                pending = {name: name.value, description: description.value, ...(imageId ? {image_attachment_id: imageId} : {})};
            }
            await changed('update', pending, saveId);
        });
        const saveId = crypto.randomUUID();
        if (group.image_attachment_id) {
            const removeId = crypto.randomUUID(); body.append(button(chat, 'image_remove', () => changed('update', {image_attachment_id: null}, removeId)));
        }
    } else if (group.description) body.append(node('p', group.description));
    const list = node('ul'); body.append(node('h3', chat.t(key('participants'))), list);
    for (const person of group.participants) {
        const li = node('li', person.name);
        if (group.can_manage) {
            const label = node('label'), toggle = node('input'); toggle.type = 'checkbox'; toggle.checked = person.moderator;
            label.append(toggle, node('span', chat.t(key('moderator'))));
            const moderatorId = crypto.randomUUID();
            toggle.addEventListener('change', () => chat.guard(() => chat.exclusive(() => changed('moderator', {account_id: person.id, moderator: toggle.checked}, moderatorId))));
            const removeId = crypto.randomUUID(); li.append(label, button(chat, 'remove', () => chat.exclusive(() => changed('remove', {account_id: person.id}, removeId))));
        } else if (person.moderator) li.append(node('small', ' ' + chat.t(key('moderator'))));
        list.append(li);
    }
    if (group.can_manage) {
        const selected = contactPicker(chat, body, id, new Map()), addId = crypto.randomUUID(); let pendingAdd = null;
        body.append(button(chat, 'add', () => chat.exclusive(() => {
            pendingAdd ||= {participants: [...selected.keys()]}; return changed('add', pendingAdd, addId);
        })));
        const archiveId = crypto.randomUUID();
        body.append(button(chat, 'archive', () => {
            if (window.confirm(chat.t(key('confirm')))) return chat.exclusive(() => changed('archive', {}, archiveId));
        }));
    }
    const leaveId = crypto.randomUUID();
    body.append(button(chat, 'leave', () => {
        if (window.confirm(chat.t(key('confirm')))) return chat.exclusive(() => changed('leave', {}, leaveId));
    }));
}
