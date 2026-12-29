FROM frappe/erpnext@sha256:2556493fff75a15476bd2f6c3bfd5d443bac28dbd7cee5b5aa91cf43a2e9fdc4
USER root
COPY --chown=frappe:root vendor/ /home/frappe/frappe-bench/apps/swiss_accounting_software/
COPY policy/ /opt/clubunio-swiss-policy/
RUN python /opt/clubunio-swiss-policy/patch.py /home/frappe/frappe-bench/apps/swiss_accounting_software
USER frappe
RUN /home/frappe/frappe-bench/env/bin/pip install --no-cache-dir /home/frappe/frappe-bench/apps/swiss_accounting_software
RUN printf 'frappe\nerpnext\nswiss_accounting_software\n' > sites/apps.txt && bench build --app swiss_accounting_software
# main-entrypoint.sh points the shared sites/assets link at this baked directory.
RUN ln -s /home/frappe/frappe-bench/apps/swiss_accounting_software/swiss_accounting_software/public assets/swiss_accounting_software && test -e assets/swiss_accounting_software
