"""Role UI at representative widths, actual forms and fake mail; no OAuth network."""
import json, os, tempfile, uuid
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

BASE = os.getenv('BOVISOFT_TEST_URL', 'http://127.0.0.1:8112')
OUT = Path(tempfile.gettempdir()) / 'bovisoft-collaborative-evidence'

def fits(page):
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), 'Desbordamiento horizontal'

with sync_playwright() as p:
    OUT.mkdir(exist_ok=True)
    browser = p.chromium.launch()
    context = browser.new_context(viewport={'width': 390, 'height': 844}, has_touch=True)
    page = context.new_page()
    errors = []
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.goto(BASE + '/register', wait_until='networkidle')
    for width in [390, 768, 1440]:
        page.set_viewport_size({'width': width, 'height': 844})
        fits(page)
        expect(page.locator('[name=account_role][value=veterinario]')).to_be_visible()
        page.screenshot(path=str(OUT / f'register-{width}.png'), full_page=True)
    page.set_viewport_size({'width': 390, 'height': 844})
    page.locator('[name=account_role][value=veterinario]').check()
    page.locator('[name=name]').fill('Veterinaria ficticia móvil')
    page.locator('[name=email]').fill('ui-' + uuid.uuid4().hex[:10] + '@example.test')
    page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('[name=password_confirmation]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/register"] button[type=submit]').tap()
    page.wait_for_url('**/email/verify')
    expect(page.get_by_role('heading', name='Verifica tu correo')).to_be_visible()
    response = page.request.get(BASE + '/api/offline/v1/workspace/changes', headers={'Accept': 'application/json'})
    assert response.status == 403
    context.close()
    context = browser.new_context(viewport={'width': 390, 'height': 844}, has_touch=True)
    page = context.new_page()
    page.goto(BASE + '/login', wait_until='networkidle')
    page.locator('[name=email]').fill('google-pending@example.test')
    page.locator('[name=password]').fill(os.environ['BOVISOFT_BROWSER_TEST_PASSWORD'])
    page.locator('form[action$="/login"] button[type=submit]').tap()
    page.wait_for_url('**/cuenta/tipo')
    for width in [390, 768, 1440]:
        page.set_viewport_size({'width': width, 'height': 844})
        fits(page)
        page.screenshot(path=str(OUT / f'google-role-{width}.png'), full_page=True)
    page.set_viewport_size({'width': 390, 'height': 844})
    page.locator('[name=account_role][value=veterinario]').check()
    page.get_by_role('button', name='Confirmar tipo de cuenta').tap()
    page.wait_for_url('**/dashboard')
    assert page.request.get(BASE + '/fincas/create').status == 404
    assert not errors, errors
    browser.close()
    print(json.dumps({'registro': 'verificación obligatoria', 'seleccion_google': 'confirmada con toque', 'anchos': [390, 768, 1440], 'errores_js': errors, 'evidencia': str(OUT)}, ensure_ascii=False))
