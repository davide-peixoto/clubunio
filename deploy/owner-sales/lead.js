frappe.ui.form.on('Lead', {
  refresh(frm) {
    if (frm.is_new() || frm.doc.company !== 'Clubunio') return;
    frm.add_custom_button(__('Open sales case'), async () => {
      const r = await frappe.db.get_value('ClubUnio Sales Case', {lead: frm.doc.name}, 'name');
      if (r.message?.name) frappe.set_route('Form', 'ClubUnio Sales Case', r.message.name);
      else frappe.new_doc('ClubUnio Sales Case', {company: 'Clubunio', lead: frm.doc.name,
        language: frm.doc.language === 'en' ? 'en' : 'de'});
    }, __('ClubUnio Sales'));
  }
});
