"""Run only with a disposable local 3. Tasarım demo database and isolated browser contexts."""
import sys, os, re, json, sqlite3, subprocess, time
from pathlib import Path
from playwright.sync_api import sync_playwright
r=Path(os.environ['QR_TEST_DIR'])
base=os.environ['QR_TEST_URL']
assert re.fullmatch('http://127[.]0[.]0[.]1:[0-9]+',base) and r.name.startswith('sts-qr-test-')
credentials=json.loads((r/'runtime/demo-credentials.json').read_text())
state=sqlite3.connect('file:'+str(r/'runtime/sts.sqlite')+'?mode=ro',uri=True,isolation_level=None)
def query(q):
    return state.execute(q).fetchone()[0]
def check(name, condition):
    if not condition: raise AssertionError(name)
    print('PASS',name,flush=True)
def login(key, path='/login',width=1280):
    p=b.new_page(viewport={'width':width,'height':910},locale='tr-TR',timezone_id='Europe/Istanbul',reduced_motion='reduce')
    p.set_default_timeout(5600)
    p.on('pageerror',lambda e:errors.append(str(e)[:76]))
    p.goto(base+path)
    c=credentials[key]
    p.fill('#login-identifier',c.get('username') or c['phone_login'])
    p.fill('#login-password',c['password'])
    p.click('.login-submit')
    p.wait_for_selector('.page-app')
    return p
def metrics(p,label):
    p.wait_for_timeout(100)
    f=p.evaluate("""()=>{
     const text=[...document.querySelectorAll('body *')].filter(e=>e.getClientRects().length && [...e.childNodes].some(n=>n.nodeType===3&&n.textContent.trim()));
     return [Math.min(...text.map(e=>parseFloat(getComputedStyle(e).fontSize))),document.documentElement.scrollWidth<=innerWidth]
    }""")
    check(label+' fonts & screen '+str(f), f[0]>=14 and f[1])
def openqr(p):
    p.goto(base+'/qr')
    p.wait_for_selector('[data-qr-panel]')
def issue(p,n):
    card=p.locator(f'[data-station="{n}"]')
    if card.locator('[value=issue]').count(): card.locator('[value=issue]').click()
    card.locator('[data-qr-print]:enabled').wait_for()
    return card
def decode(card):
    target=r/'code.png'
    card.locator('canvas').screenshot(path=str(target))
    result=subprocess.check_output([os.environ.get('QR_TEST_PYTHON',sys.executable),'-c',
        'import zxingcpp,sys;from PIL import Image;print(zxingcpp.read_barcode(Image.open(sys.argv[1])).text)',str(target)],text=True).strip()
    check('QR read from rendered pixels',bool(re.fullmatch(re.escape(base)+r'/qr/s/[a-f0-9]{40}',result)))
    return result[len(base):]
def event_count():
    return query('select count(*) from qr_days')
errors=[]
with sync_playwright() as pw:
    b=pw.chromium.launch(executable_path=os.environ.get('QR_TEST_CHROMIUM'),args=['--disable-dev-shm-usage'])
    a=login('admin',width=1440)
    a.evaluate('window.stsSameDocument=1')
    a.locator('a[href="/qr"]').first.click()
    a.wait_for_selector('.qr-site')
    card=issue(a,2)
    link=decode(card)
    check('admin visit and issue without reload',a.evaluate('window.stsSameDocument')==1)
    metrics(a,'admin')
    a.screenshot(path=str(r/'qr-admin.png'))
    student=login('student_efe',link,390)
    check('resume after login',student.url==base+link)
    metrics(student,'student preview')
    student.screenshot(path=str(r/'qr-confirm.png'))
    check('GET alone does not record', event_count()==0)
    initial=query('select count(*) from attendance')
    student.locator('form[action="/qr/confirm"] button').click()
    student.wait_for_selector('[data-state=open]')
    check('entry alone awaits exit',event_count()==1 and query('select count(*) from attendance')==initial)
    start=time.monotonic()
    student.goto(base+link)
    check('immediate repeat ignored',student.url==base+'/qr' and not student.locator('form[action="/qr/confirm"]').count() and query('select exited_at from qr_days') is None)
    wrong=login('student_elif',link,320)
    check('different workplace cannot enter',wrong.url==base+'/qr' and event_count()==1)
    check('guardian excluded',login('guardian_yilmaz_siblings').goto(base+'/qr').status==403)
    staff=login('official_kuzey')
    openqr(staff)
    check('assigned workplace scope',staff.locator('.qr-site').count()==1 and staff.locator('[data-station="2"]').count()==1)
    check('no approval without exit',not staff.locator('[value=approved]').count())
    other=login('official_salih')
    openqr(other)
    check('unrelated workplace cannot see event',not other.locator('.qr-event').count())
    for width in (320,390,768,1366):
        student.set_viewport_size({'width':width,'height':860})
        for m in range(2):
            metrics(student,'student '+str(width)+' theme '+str(m))
            student.click('#theme-toggle')
    time.sleep(max(0,31-time.monotonic()+start))
    student.goto(base+link)
    check('exit proposed',student.get_by_text('Çıkışımı onayla').count()==1)
    student.locator('form[action="/qr/confirm"] button').click()
    student.wait_for_selector('[data-state=review]')
    check('awaits review',query('select count(*) from attendance')==initial)
    openqr(staff)
    staff.locator('[value=approved]').click()
    staff.wait_for_selector('[data-state=done]')
    check('one approved day',query("select count(*) from attendance a join qr_days d on d.attendance_id=a.id where a.status='present' and a.internship_id=2")==1 and query('select count(*) from attendance')==initial+1)
    student.goto(base+link)
    check('closed day stays closed',student.url==base+'/qr' and event_count()==1)
    card.locator('button[value=rotate]').click()
    a.locator('[data-accept-action]').click()
    a.wait_for_function('arg=>document.querySelector(\'[data-station="2"] canvas\')?.dataset.qrLabel !==arg',arg=link.split('/')[-1])
    check('previous code invalid',query('select count(*) from qr_stations where revision=2')==1)
    card.locator('[value=disable]').click()
    a.locator('[data-accept-action]').click()
    card.locator('[value=issue]').wait_for()
    check('deactivation retains history',query('select count(*) from qr_stations where code is not null')==0 and event_count()==1)
    check('no JavaScript exceptions '+str(errors),not errors)
    check('database integrity',query('pragma integrity_check')=='ok' and not state.execute('pragma foreign_key_check').fetchall())
    a=login('admin',width=1440)
    openqr(a)
    card=issue(a,1)
    link=decode(card)
    student=login('student_elif',width=390)
    openqr(student)
    src=card.locator('canvas').evaluate("el=>el.toDataURL()")
    student.evaluate("""async src=>{
        const image=new Image(); image.src=src; await image.decode();
        const c=document.createElement('canvas'); c.width=c.height=720;
        const f=c.getContext('2d');
        const loop=()=>{f.fillStyle='white'; f.fillRect(0,0,720,720);f.drawImage(image,60,60,600,600)};
        loop();
        navigator.mediaDevices.getUserMedia=async options=>{
          if(options.audio!==false) throw Error('unexpected audio');
          window.qaCamera=c.captureStream(10);window.qaLoop=setInterval(loop,100);return qaCamera
        };
    }""",src)
    student.locator('[data-qr-start]').click()
    student.locator('form[action="/qr/confirm"] button').wait_for(timeout=11500)
    check('in-app jsQR rendered camera frame',student.url==base+link)
    check('camera track stops on valid scan',student.evaluate("()=>{clearInterval(qaLoop);return qaCamera.getVideoTracks()[0].readyState==='ended'}"))
    check('camera alone creates no entry',query("select count(*) from qr_days where internship_id=3")==0)
    card.locator('button[value=rotate]').click()
    a.locator('[data-accept-action]').click()
    a.wait_for_function('arg=>document.querySelector(\'[data-station="1"] canvas\')?.dataset.qrLabel !==arg',arg=link.split('/')[-1])
    student.locator('form[action="/qr/confirm"] button').click()
    student.wait_for_url(base+'/qr')
    check('rotating blocks an open confirmation',query('select count(*) from qr_days where internship_id=3')==0)
    card.locator('[data-qr-print]:enabled').wait_for()
    card.evaluate("e=>e.classList.add('qr-printing')")
    a.pdf(path=str(r/'label.pdf'),format='A4',print_background=True)
    result=subprocess.check_output([os.environ.get('QR_TEST_PYTHON',sys.executable),'-c',
       'import zxingcpp,sys,pypdfium2 as p;d=p.PdfDocument(sys.argv[1]);print(len(d));print(zxingcpp.read_barcode(d[0].render(scale=2).to_pil()).text)',str(r/'label.pdf')],text=True).strip().splitlines()
    check('single-page A4 printable, readable QR',result[0]=='1' and result[1]==base+decode(card))
    student.evaluate("()=>{navigator.mediaDevices.getUserMedia=()=>Promise.reject(new Error('denied'));}")
    student.locator('[data-qr-start]').click()
    student.get_by_text('Kamera açılamadı.',exact=False).wait_for()
    check('permission refusal offers fallback',student.locator('[data-qr-start]').is_enabled())
    check('no browser exceptions '+str(errors),not errors)
    b.close()
    print("DONE")
