"""The browser of pagetest.php. Prints PASS or FAIL, a tab and what was seen; END at the end."""
import json
import sys

from playwright.sync_api import sync_playwright

facts = json.load(open(sys.argv[1], encoding='utf-8'))

WIDE = '''() => {
    const width = document.documentElement.clientWidth;
    const scrolls = e => { for (let p = e.parentElement; p; p = p.parentElement) { if (/auto|scroll|hidden/.test(getComputedStyle(p).overflowX)) return true; } return false; };
    const over = [...document.querySelectorAll('.a4-page *')].filter(e => { const b = e.getBoundingClientRect(); return b.width && b.right > width + 1 && !scrolls(e); });
    return {width: width, page: document.documentElement.scrollWidth, over: over.slice(0, 5).map(e => e.tagName + '.' + e.className)};
}'''
# every text on a plain background: at least 4.5 to 1
FAINT = '''() => {
    const numbers = s => (s.match(/[\\d.]+/g) || []).map(Number);
    const light = c => { const a = c.slice(0, 3).map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }); return 0.2126 * a[0] + 0.7152 * a[1] + 0.0722 * a[2]; };
    const found = {};
    for (const e of document.querySelectorAll('.a4-page *')) {
        if (![...e.childNodes].some(n => n.nodeType === 3 && n.data.trim()) || !e.getClientRects().length || e.closest('.a4-sr-only') || e.disabled) continue;
        let back = null;
        for (let p = e; p && !back; p = p.parentElement) {
            const c = numbers(getComputedStyle(p).backgroundColor);
            if (getComputedStyle(p).backgroundColor.startsWith('rgb') && (c.length === 3 || c[3] === 1)) back = c;
            else if (c[3] > 0 || !getComputedStyle(p).backgroundColor.startsWith('rgb')) back = 'mixed';
        }
        const color = getComputedStyle(e).color;
        if (!back || back === 'mixed' || !color.startsWith('rgb')) continue;
        const x = light(numbers(color)), y = light(back);
        const ratio = (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
        if (ratio < 4.5) found[e.tagName + '.' + e.className] = ratio.toFixed(2) + ' ' + e.textContent.trim().slice(0, 30);
    }
    return found;
}'''
FOCUS = '''() => {
    const e = document.activeElement, s = getComputedStyle(e);
    return {inside: !!e.closest('[data-expmatrix-panel]'), what: e.tagName + ' ' + (e.getAttribute('aria-label') || e.placeholder || e.textContent || e.type || '').trim().slice(0, 40),
            seen: (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0) || s.boxShadow !== 'none'};
}'''


def say(what, good, more=''):
    print(('PASS ' if good else 'FAIL ') + what + ('' if good else '\t' + json.dumps(more, ensure_ascii=False)), flush=True)


def sign_in(page, access):
    page.goto(facts['base'] + access + '/user/login')
    page.fill('input[name="Login"]', facts['login'])
    page.fill('input[name="Password"]', facts['password'])
    with page.expect_navigation(wait_until='networkidle'):  # the page after it is loaded to its end, or its errors would count for the next one
        page.press('input[name="Password"]', 'Enter')


def panel_ready(page):
    page.wait_for_selector('[data-expmatrix-panel]:not([hidden]):not([aria-busy])')


with sync_playwright() as playwright:
    browser = playwright.chromium.launch()
    for access in ('matrixsite', 'matrixgerman'):
        for width, height, scale in ((1440, 900, 1), (960, 600, 2)):
            context = browser.new_context(viewport={'width': width, 'height': height}, device_scale_factor=scale)
            page = context.new_page()
            errors = []
            page.on('console', lambda message: errors.append(message.text + ' ' + message.location.get('url', '')) if message.type == 'error' and 'directupload/presign' not in message.location.get('url', '') else None)
            page.on('pageerror', lambda error: errors.append(str(error)))
            sign_in(page, access)
            say(f'{access}, {width} px: no error in the console after the sign-in', not errors, errors[:3])
            for name in ('files', 'one', 'none', 'edit'):
                errors.clear()
                answer = page.goto(facts['base'] + access + '/' + facts[name])
                page.wait_for_load_state('networkidle')
                if name == 'edit':
                    panel_ready(page)
                    page.click('[data-expmatrix-panel] button[aria-pressed]')
                where = f'{access}, {name}, {width} px'
                say(f'{where}: the page is there', answer.status == 200, answer.status)
                for theme in ('light', 'dark'):
                    page.evaluate("theme => document.documentElement.setAttribute('data-a4-theme', theme)", theme)
                    page.wait_for_timeout(400)
                    page.screenshot(path=f"{facts['pictures']}/{access}-{name}-{width}-{theme}.png", full_page=True)
                    faint = page.evaluate(FAINT)
                    say(f'{where}, {theme}: every text can be read', not faint, faint)
                wide = page.evaluate(WIDE)
                say(f'{where}: nothing is wider than the page', wide['page'] <= wide['width'] + 1 and not wide['over'], wide)
                if name == 'one':
                    say(f'{where}: the picture is shown', page.evaluate("() => document.querySelector('.a4-expmatrix-preview').naturalWidth") == 640)
                if name == 'none':
                    say(f'{where}: a file that only has the name of a picture shows none', page.locator('.a4-expmatrix-preview').count() == 0)
                say(f'{where}: no error in the console', not errors, errors[:3])
            context.close()

    context = browser.new_context(viewport={'width': 1440, 'height': 900})
    page = context.new_page()
    sign_in(page, 'matrixgerman')
    page.goto(facts['base'] + 'matrixgerman/' + facts['edit'])
    panel_ready(page)
    units = page.get_attribute('[data-expmatrix-uploads]', 'data-text-timehours')
    say('the units of time are German', 'Std.' in units and 'Min.' in units, units)

    # the keyboard: every step inside of the panel is seen
    page.focus('[data-expmatrix-panel] [data-do="refresh"]')
    unseen, steps = [], 0
    for _ in range(80):
        page.keyboard.press('Tab')
        now = page.evaluate(FOCUS)
        if not now['inside']:
            break
        steps += 1
        if not now['seen']:
            unseen.append(now['what'])
    say('keyboard: every place in the panel shows that it has the focus, and there is a way out', steps > 10 and steps < 80 and not unseen, [steps, unseen])
    page.focus('[data-expmatrix-panel] button[aria-haspopup="menu"]')
    page.wait_for_timeout(1000)  # the page may scroll to the button, and scrolling closes the menu
    page.keyboard.press('Enter')
    opened = page.evaluate("() => document.activeElement.getAttribute('role')")
    page.keyboard.press('ArrowDown')
    page.keyboard.press('Escape')
    closed = page.evaluate("() => document.activeElement.getAttribute('aria-haspopup')")
    say('keyboard: the menu of a row opens, and Escape goes back to its button', opened == 'menuitem' and closed == 'menu', [opened, closed])
    page.keyboard.press('Enter')
    page.evaluate("() => window.dispatchEvent(new Event('scroll'))")
    after = page.evaluate("() => [document.querySelector('[data-expmatrix-panel] [data-part=\"menu\"]').hidden, document.activeElement.getAttribute('aria-haspopup')]")
    say('keyboard: scrolling closes the menu, and the focus goes back to its button', after == [True, 'menu'], after)

    # a folder is typed, and a file dropped before anything else is done
    page.locator('[data-expmatrix-panel] [data-part="folder"]').fill(facts['folder'] + 'Folder 2')
    page.set_input_files('[data-expmatrix-panel] [data-up="files"]', facts['file'])
    start = page.locator('[data-expmatrix-panel] [data-up-do="start"]')
    try:
        start.click(timeout=15000)
        page.wait_for_function("key => document.querySelector('[data-expmatrix-path]').value === key", arg=facts['folder'] + 'Folder 2/dropped.txt', timeout=30000)
        say('a typed folder: the file goes there and is chosen', True)
    except Exception as problem:
        say('a typed folder: the file goes there and is chosen', False, [str(problem)[:300], page.input_value('[data-expmatrix-path]')])
    panel_ready(page)
    page.screenshot(path=f"{facts['pictures']}/matrixgerman-uploaded.png", full_page=True)
    say('... the list shows that folder', page.input_value('[data-expmatrix-panel] [data-part="folder"]') == facts['folder'] + 'Folder 2/', page.input_value('[data-expmatrix-panel] [data-part="folder"]'))

    # signed out and in again in another tab: the page here has the token of the earlier session
    page.goto(facts['base'] + 'matrixgerman/' + facts['edit'])
    panel_ready(page)
    page.fill('[data-expmatrix-panel] [data-part="folder"]', facts['folder'])
    page.press('[data-expmatrix-panel] [data-part="folder"]', 'Enter')
    page.wait_for_selector('[data-expmatrix-panel] button[title="to-rename.txt"]')
    other = context.new_page()
    other.goto(facts['base'] + 'matrixgerman/user/logout')
    sign_in(other, 'matrixgerman')
    refused = []
    page.on('response', lambda response: refused.append(response.status) if '/rename' in response.url else None)
    try:
        page.click('[data-expmatrix-panel] button[title="to-rename.txt"]')
        page.locator('[data-expmatrix-panel] [data-part="actions"] button', has_text='Umbenennen').click()
        page.locator('[data-expmatrix-panel] [data-part="newname"]').fill('umbenannt-ü.txt')
        page.keyboard.press('Enter')
        page.wait_for_selector('[data-expmatrix-panel] button[title="umbenannt-ü.txt"]', timeout=20000)
        say('after a new sign-in: refused once, then renamed with the new token', refused == [403, 200], refused)
    except Exception as problem:
        page.screenshot(path=f"{facts['pictures']}/matrixgerman-rename-failed.png", full_page=True)
        say('after a new sign-in: refused once, then renamed with the new token', False, [refused, str(problem)[:300]])
    context.close()
    browser.close()
print('END')
