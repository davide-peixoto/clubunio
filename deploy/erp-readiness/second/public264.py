"""Anonymous Stage-only HTTPS contract. Never follow the redirect or submit a credential."""
from http.client import HTTPSConnection
from ssl import create_default_context
from urllib.parse import parse_qs, urlsplit

HOST = "erp-264-stage.clubunio.com"
START = "/api/method/clubunio_accounting.sso.start"
CALLBACK = "/api/method/clubunio_accounting.sso.callback"


def main():
    if not __debug__:
        raise RuntimeError("Assertions required")
    context = create_default_context()
    for path in ("/", START, "/desk", "/desk/setup/home", "/api/resource/Company",
                 "/files/clubunio-desk-v5.css", CALLBACK):
        conn = HTTPSConnection(HOST, context=context, timeout=10)
        try:
            conn.connect()
            if path == "/":
                print("Verified TLS", conn.sock.version(), conn.sock.getpeercert()["notAfter"])
            conn.request("GET", path)
            result = conn.getresponse()
            assert result.getheader("Strict-Transport-Security")
            assert "no-store" in result.getheader("Cache-Control", "")
            location = urlsplit(result.getheader("Location", ""))
            if path == "/":
                assert result.status == 302 and location.path == START
                assert not location.hostname or (location.hostname == HOST and location.scheme == "https")
            elif path == START:
                params = parse_qs(location.query)
                assert result.status == 303
                assert location.scheme == "https" and location.netloc == "auth.clubunio.com"
                assert location.path == "/realms/clubunio/protocol/openid-connect/auth"
                assert params["client_id"] == ["clubunio-erp-stage-264"]
                assert params["redirect_uri"] == ["https://" + HOST + CALLBACK]
                assert params["code_challenge_method"] == ["S256"]
                assert params["state"] and params["nonce"] and params["code_challenge"]
            else:
                assert result.status == 403
            print("PASS", path, result.status)
        finally:
            conn.close()


if __name__ == "__main__":
    main()
