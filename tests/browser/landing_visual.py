"""Anonymous landing: responsive layout and unchanged authentication overlays."""
import os,tempfile,json
from pathlib import Path
from playwright.sync_api import sync_playwright,expect
BASE='http://127.0.0.1:8098'
with sync_playwright() as p:
    browser=p.chromium.launch(headless=True)
    context=browser.new_context(service_workers='block')
    page=context.new_page();errors=[];page.on('pageerror',lambda e:errors.append(str(e)))
    results=[]
    for width in map(int,os.environ.get('BOVISOFT_LANDING_WIDTHS','360,390,768,1440').split(',')):
        page.set_viewport_size({'width':width,'height':900});page.goto(BASE,wait_until='networkidle')
        expect(page.locator('h1')).to_have_count(1)
        expect(page.locator('#inicio img')).to_be_visible()
        expect(page.locator('#inicio img')).to_have_attribute('src',BASE+'/images/ganaderia.jpg')
        expect(page.locator('#caracteristicas img')).to_have_attribute('src',BASE+'/images/caracteristicas.png')
        assert 'linear-gradient' in page.locator('#landing-surface').evaluate('el=>getComputedStyle(el).backgroundImage')
        assert page.locator('#landing-page section').evaluate_all('nodes=>nodes.every(el=>getComputedStyle(el).backgroundImage==="none"&&getComputedStyle(el).backgroundColor==="rgba(0, 0, 0, 0)")')
        if width==1440:
            link=page.locator('#public-nav a[href="#inicio"]');page.mouse.move(0,0);page.wait_for_timeout(350)
            assert link.locator('span').evaluate('el=>el.getBoundingClientRect().width')==0
            link.hover();page.wait_for_timeout(350)
            assert link.evaluate('el=>getComputedStyle(el).color')=='rgb(220, 38, 38)'
            assert abs(link.locator('span').bounding_box()['width']-link.bounding_box()['width'])<1
            for button in [page.locator('#inicio .lp-button'),page.locator('#mainNav [data-open]')]:
                button.hover();page.wait_for_timeout(350)
                assert button.evaluate('el=>getComputedStyle(el).fontWeight')=='800'
                assert button.evaluate('el=>getComputedStyle(el,"::before").animationName')=='bovi-button-shine'
                button.focus()
                assert button.evaluate('el=>el.matches(":focus-visible")')
                page.emulate_media(reduced_motion='reduce')
                assert button.evaluate('el=>getComputedStyle(el,"::before").animationName')=='none'
                page.emulate_media(reduced_motion='no-preference');button.evaluate('el=>el.blur()')
        assert not page.evaluate('document.documentElement.scrollWidth>innerWidth+1')
        page.locator('#inicio [data-open=register]').click();expect(page.locator('#authOverlay')).to_be_visible();expect(page.locator('#panelRegister')).to_be_visible();page.keyboard.press('Escape');expect(page.locator('#authOverlay')).to_be_hidden()
        page.locator('#mainNav [data-open=login]').click();expect(page.locator('#panelLogin')).to_be_visible();page.keyboard.press('Escape');expect(page.locator('#authOverlay')).to_be_hidden()
        page.locator('summary').first.click();expect(page.locator('details').first).to_have_attribute('open','')
        if width<1024:
            page.locator('#public-nav-toggle').click();expect(page.locator('#public-nav')).to_be_visible();page.locator('#public-nav a[href="#beneficios"]').click()
        page.evaluate('scrollTo(0,0)');page.wait_for_timeout(350)
        if width==1440:
            photo=page.locator('#inicio img');page.mouse.move(0,0);page.wait_for_timeout(850)
            assert photo.evaluate('el=>getComputedStyle(el).transform')=='none'
            before=photo.bounding_box()
            photo.hover();page.wait_for_timeout(850)
            after=photo.bounding_box()
            assert after['y']<before['y']-1
            assert photo.evaluate('el=>new DOMMatrix(getComputedStyle(el).transform).m12')<0
            assert page.locator('.lp-livestock').evaluate('el=>getComputedStyle(el,"::after").opacity')=='1'
            page.screenshot(path=str(Path(tempfile.gettempdir())/'bovisoft-landing-hover.png'))
            page.emulate_media(reduced_motion='reduce')
            assert page.locator('.lp-livestock').evaluate('el=>getComputedStyle(el,"::after").animationName')=='none'
            assert photo.evaluate('el=>getComputedStyle(el).transitionDuration')=='0s'
            assert photo.evaluate('el=>new DOMMatrix(getComputedStyle(el).transform).m12')<0
            page.emulate_media(reduced_motion='no-preference');page.mouse.move(0,0);page.wait_for_timeout(850)
        page.screenshot(path=str(Path(tempfile.gettempdir())/f'bovisoft-landing-hero-{width}.png'))
        page.screenshot(path=str(Path(tempfile.gettempdir())/f'bovisoft-landing-{width}.png'),full_page=True)
        results.append({'width':width,'overflow':False,'auth_overlays':True,'faq':True})
    assert not errors,errors
    print(json.dumps(results));browser.close()
