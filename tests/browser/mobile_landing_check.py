from playwright.sync_api import sync_playwright

BASE_URL = "http://127.0.0.1:8010"
WIDTHS = (320, 360, 390, 430)

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(
        executable_path="C:/Program Files/Google/Chrome/Application/chrome.exe"
    )
    for width in WIDTHS:
        page = browser.new_page(viewport={"width": width, "height": 844})
        errors = []
        page.on("pageerror", lambda error, errors=errors: errors.append(str(error)))
        response = page.goto(BASE_URL, wait_until="networkidle")
        assert response and response.status == 200, (width, response.status if response else None)
        result = page.evaluate(
            """() => ({
                viewport: innerWidth,
                document: document.documentElement.scrollWidth,
                menu: (() => { const e=document.querySelector('#mobileMenuBtn'); const r=e.getBoundingClientRect(); return {width:r.width,height:r.height,label:e.innerText}; })(),
                tabs: ['#tabBtnUnggulan','#tabBtnReguler'].map(s => { const r=document.querySelector(s).getBoundingClientRect(); return {width:r.width,height:r.height}; }),
                timerColumns: (() => { const grid=document.querySelector('[data-countdown-target] .grid'); return grid ? getComputedStyle(grid).gridTemplateColumns.split(' ').length : null; })()
            })"""
        )
        print(result, "pageerrors=", errors)
        assert result["document"] == width, result
        assert result["menu"]["width"] >= 44 and result["menu"]["height"] >= 44, result
        assert all(tab["height"] >= 44 for tab in result["tabs"]), result
        assert not errors, errors
        if result["timerColumns"] is not None:
            assert result["timerColumns"] == 2, result
        page.close()
    browser.close()
