import os, glob, frappe, sys
os.chdir("sites")
site=glob.glob("*/site_config.json")[0].split("/")[0]
assert set(os.listdir("/sys/class/net")) == {"lo"}
frappe.init(site=site,sites_path=".")
assert frappe.conf.db_host in ("127.0.0.1","localhost") and frappe.conf.mute_emails and frappe.conf.pause_scheduler
frappe.connect()
frappe.set_user("Administrator")
