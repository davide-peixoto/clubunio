frappe.ui.form.on('ClubUnio Sales Case', {
  refresh(frm) {
    if (frm.is_new() || frm.doc.company !== 'Clubunio') return;
    const act = async (action, kind) => {
      if (frm.is_dirty()) await frm.save();
      const r = await frappe.call({ method: 'clubunio_sales_action',
        args: { sales_case: frm.doc.name, action, kind }, freeze: true });
      if (r.message) frappe.set_route('Form', r.message.doctype, r.message.name);
    };
    const group = __('Prepare email');
    const kinds = ['invitation', 'demo_confirmation', 'demo_reminder', 'after_demo', 'offer',
      'followup_1', 'followup_2', 'order_confirmation', 'closure'];
    for (const kind of kinds) frm.add_custom_button(__(kind), () => act('draft', kind), group);
    frm.add_custom_button(__('Prepare opportunity'), () => act('opportunity'));
    frm.add_custom_button(__('Prepare quotation'), () => act('quotation'));
    frm.add_custom_button(__('Create customer'), () => {
      frappe.model.open_mapped_doc({method: 'erpnext.crm.doctype.lead.lead.make_customer',
        source_name: frm.doc.lead});
    });
    if (frm.doc.quotation) frm.add_custom_button(__('Print ClubUnio offer'), () => {
      const query = new URLSearchParams({doctype:'Quotation', name:frm.doc.quotation,
        format:'ClubUnio Sales Offer',no_letterhead:'1',_lang:frm.doc.language});
      window.open('/printview?' + query.toString(), '_blank', 'noopener');
    });
    if (frm.doc.stage === 'Accepted' && frm.doc.customer && frm.doc.quotation) {
      frm.add_custom_button(__('Create sales order draft'), async () => {
        const r = await frappe.call({method: 'erpnext.selling.doctype.quotation.quotation.make_sales_order',
          args: {source_name: frm.doc.quotation}});
        if (r.message) {
          const docs = frappe.model.sync(r.message);
          docs[0].custom_clubunio_sales_case = frm.doc.name;
          frappe.set_route('Form', docs[0].doctype, docs[0].name);
        }
      });
    }
    frm.add_custom_button(__('Record reply'), async () => {
      await act('reply'); await frm.reload_doc();
    });
    frm.add_custom_button(__('Sales workspace'), () => frappe.set_route('Workspaces', 'ClubUnio Sales'));
    for (const [field, dt] of [['opportunity', 'Opportunity'], ['quotation', 'Quotation'], ['sales_order', 'Sales Order']]) {
      frm.set_query(field, () => ({ filters: { company: 'Clubunio', custom_clubunio_sales_case: frm.doc.name } }));
    }
    frm.set_query('lead', () => ({ filters: { company: 'Clubunio' } }));
    frm.dashboard.set_headline_alert(__('All emails start as drafts. No automatic marketing sequence.'));
  }
});
