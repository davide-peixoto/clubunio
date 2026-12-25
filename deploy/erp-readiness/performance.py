"""Low-volume HTTPS probe. Never follows redirects or persists cookies."""
from http.client import HTTPSConnection
from time import perf_counter, sleep
from statistics import median


def probe(host):
    samples = []
    for _ in range(12):
        con = HTTPSConnection(host, timeout=8)
        try:
            start = perf_counter()
            con.request('GET', '/')
            response = con.getresponse()
            response.read()
            samples.append(round(1000 * (perf_counter() - start)))
            if response.status != 302:
                raise RuntimeError((host, response.status))
        finally:
            con.close()
        sleep(0.5)
    print(host, 'milliseconds', 'median', median(samples), 'max', max(samples), samples)


if __name__ == '__main__':
    for domain in ['sv-sissach-erp-pilot-stage.clubunio.com', 'erp-264-stage.clubunio.com']:
        probe(domain)
