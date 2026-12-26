FROM clubunio-erp-dev:v16
WORKDIR /home/frappe/frappe-bench
ARG WIKI_REV=4ddc7dc06fcc4585eb293f5d3a5932abe43ab35c
RUN mkdir apps/wiki && curl --fail --show-error --silent --location --retry 3 "https://codeload.github.com/frappe/wiki/tar.gz/${WIKI_REV}" | tar xz -C apps/wiki --strip-components=1 && env/bin/pip install --disable-pip-version-check --no-cache-dir -e apps/wiki
RUN cd apps/wiki && yarn install --frozen-lockfile --network-concurrency 3 --network-timeout 90000
RUN echo '{"socketio_port":9000}' > sites/common_site_config.json && cd apps/wiki && NODE_OPTIONS=--max-old-space-size=2752 yarn build && echo '{}' > ../../sites/common_site_config.json
RUN ln -s /home/frappe/frappe-bench/apps/wiki/wiki/public assets/wiki && test -f assets/wiki/css/tailwind.css
