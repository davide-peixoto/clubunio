FROM clubunio-erp-dev:v16
WORKDIR /home/frappe/frappe-bench
COPY --chown=frappe:root app/ apps/cu_owner_issue/
COPY --chown=frappe:root cu_owner_issue.pth env/lib/python3.14/site-packages/cu_owner_issue.pth
