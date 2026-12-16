"""Public and authenticated documentation checks without external requests."""
import http.cookiejar
import re
import urllib.parse
import urllib.request


def check(origin, password, tls):
    browser = urllib.request.build_opener(urllib.request.ProxyHandler({}),
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), urllib.request.HTTPSHandler(context=tls))

    def open_page(query, body=None):
        data = None if body is None else urllib.parse.urlencode(body).encode()
        with browser.open(origin + query, data, timeout=15) as result:
            return result.read().decode("utf-8")

    for locale, title in [("es", "Identidades para Email API"), ("en", "Email API sender identities")]:
        open_page("?action=public_lang&lang=" + locale)
        public = open_page("?page=home")
        assert title in public and 'id="email-api"' in public and 'id="threads"' in public
        assert 'id="envFullForm"' not in public and 'id="serviceMonitorForm"' not in public
    login = open_page("?page=login")
    csrf = re.search(r'name="csrf" value="([^"]+)"', login)[1]
    open_page("?page=login", {"action": "login", "email": "inbox@example.invalid", "password": password, "csrf": csrf})
    for locale, title in [("es", "Navegación Premium"), ("en", "Premium navigation")]:
        open_page("?action=lang&lang=" + locale + "&page=documentation")
        docs = open_page("?page=documentation")
        assert title in docs and 'id="webhooks-diagnostico"' in docs
        assert 'v1/email/identities' in open_page("?page=integrations")
    print("OK documentación pública y administrativa ES/EN, anclas y ayuda contextual")
