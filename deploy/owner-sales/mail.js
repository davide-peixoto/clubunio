frappe.ui.form.on('ClubUnio Sales Mail', {
  refresh(frm) {
    if (frm.is_new() || frm.doc.company !== 'Clubunio') return;
    frm.add_custom_button(__('Open sales case'), () => frappe.set_route('Form', 'ClubUnio Sales Case', frm.doc.sales_case));
    frm.add_custom_button(__('Preview email'), () => {
      const d = new frappe.ui.Dialog({ title: __('Preview email'), size: 'extra-large',
        fields: [{ fieldname: 'preview', fieldtype: 'HTML' }] });
      const iframe = document.createElement('iframe');
      iframe.setAttribute('sandbox', ''); iframe.style.cssText = 'width:100%;height:70vh;border:0';
      iframe.srcdoc = frm.doc.body || '';
      d.fields_dict.preview.$wrapper.empty().append(iframe); d.show();
    });
    if (frm.doc.status === 'Draft') {
      frm.add_custom_button(__('Approve and send'), () => frappe.confirm(
        __('Approve this email for delivery to {0}?', [frappe.utils.escape_html(frm.doc.recipient)]), async () => {
          if (frm.is_dirty()) await frm.save();
          await frm.reload_doc();
          await frm.set_value('status', 'Approved'); await frm.save();
          frappe.show_alert({message: __('Delivery starts after your explicit approval.'), indicator: 'blue'});
        })).addClass('btn-primary');
    }
    if (frm.doc.status === 'Approved') frm.add_custom_button(__('Cancel delivery'), async () => {
      await frappe.call({method:'clubunio_sales_action', args:{sales_case:frm.doc.sales_case,
        action:'cancel_mail',mail:frm.doc.name},freeze:true});
      await frm.reload_doc();
    });
    if (frm.doc.status !== 'Draft') {
      for (const key of ['recipient', 'subject', 'body', 'kind', 'sales_case']) frm.set_df_property(key, 'read_only', 1);
    }
  }
});
