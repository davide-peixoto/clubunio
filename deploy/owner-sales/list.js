// Native Kanban v2 keeps column IDs stable but does not translate custom titles.
// Use its per-DocType rendering extension; never rename stored stage values.
frappe.provide('frappe.kanban_v2.settings');
frappe.kanban_v2.settings['ClubUnio Sales Case'] = {
  ...(frappe.kanban_v2.settings['ClubUnio Sales Case'] || {}),
  renderColumnHeader(column, element) {
    const meta = document.createElement('div');
    meta.className = 'kn-column-meta flex items-center gap-1.5 min-w-0';
    const dot = document.createElement('span');
    dot.className = 'kn-column-dot indicator shrink-0 ' + frappe.scrub(column.color || 'gray', '-');
    dot.setAttribute('aria-hidden', 'true');
    const title = document.createElement('span');
    title.className = 'kn-column-title text-sm-medium text-ink-gray-8 truncate min-w-0';
    title.textContent = __(column.title || column.id);
    const count = document.createElement('span');
    count.className = 'kn-column-count text-sm text-ink-gray-5 shrink-0';
    count.textContent = String(column.total);
    meta.append(dot, title, count); element.appendChild(meta);
    const add = frappe.ui.button({icon:'plus', variant:'ghost', size:'sm',
      tooltip:__('Add sales case'), css_class:'kn-add-card shrink-0',
      onclick:() => this.callbacks.onAddCard(column.id)});
    element.appendChild(add[0]);
  }
};
