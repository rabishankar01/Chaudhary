"""End-to-end test of the main workflows. Usage: python3 tests/smoke_test.py http://127.0.0.1:8080
Needs: pip install requests pillow. Uses a throw-away set of users (test_*@example.com)."""
import re, sys, io, threading, uuid
import requests
from PIL import Image
BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8080').rstrip('/')
RUN = uuid.uuid4().hex[:6]
ok = fail = 0
def check(name, cond, info=''):
    global ok, fail
    if cond: ok += 1; print('  PASS', name)
    else: fail += 1; print('  FAIL', name, info)
def png():
    b = io.BytesIO(); Image.new('RGB', (600, 800), (255, 200, 0)).save(b, 'PNG'); return b.getvalue()

class C:
    def __init__(s): s.s = requests.Session()
    def tok(s, html=None):
        html = html or s.s.get(BASE + '/login.php').text
        m = re.search(r'name="csrf" content="(\w+)"', html) or re.search(r'meta name="csrf" content="(\w+)"', html)
        return m.group(1)
    def post(s, path, data=None, files=None, **kw):
        data = dict(data or {}); data['csrf'] = s.tok(s.s.get(BASE + '/dashboard.php').text if 'uid' in s.s.cookies.get_dict() or True else None)
        return s.s.post(BASE + path, data=data, files=files, **kw)
    def get(s, path, **kw): return s.s.get(BASE + path, **kw)

def make_user(tag):
    c = C(); email = f'test_{tag}_{RUN}@example.com'
    r = c.s.get(BASE + '/register.php'); t = c.tok(r.text)
    r = c.s.post(BASE + '/register.php', data={'csrf': t, 'full_name': f'Tester {tag}', 'email': email, 'phone': '+9779812345678', 'location': 'Janakpur', 'password': 'Passw0rd!x', 'password2': 'Passw0rd!x'})
    link = re.search(r'(http://[^\s<"]+verify\.php\?token=\w+)', r.text)
    check(f'register {tag} + dev verify link shown', bool(link))
    c.s.get(link.group(1).replace('http://127.0.0.1:8080', BASE).replace('http://localhost:8080', BASE))
    t = c.tok(c.s.get(BASE + '/login.php').text)
    r = c.s.post(BASE + '/login.php', data={'csrf': t, 'email': email, 'password': 'Passw0rd!x'})
    check(f'login {tag}', 'Hello,' in r.text, r.url)
    c.id = int(re.search(r'users', 'users') and 0) ; return c

def add_book(c, title, ltype):
    t = c.tok(c.get('/upload.php').text)
    r = c.s.post(BASE + '/upload.php', data={'csrf': t, 'title': title, 'author': 'An Author', 'condition_type': 'good', 'listing_type': ltype, 'language': 'English', 'location': 'Janakpur', 'show_whatsapp': 'on', 'description': '<script>alert(1)</script>Nice'},
                 files={'cover': ('c.png', png(), 'image/png')})
    m = re.search(r'details\.php\?id=(\d+)', r.url); check(f'upload "{title}"', bool(m) and title in r.text, r.url)
    return int(m.group(1)), r.text

def req_update(c, rid, op, typ):
    return c.post('/actions.php', {'do': 'request_update', 'id': rid, 'op': op, 'type': typ})
def last_request(book, requester_email_like=None):
    import subprocess
    return None
def sql(q):
    import subprocess
    return subprocess.run(['mysql', '-uroot', 'digital_library', '-N', '-e', q], capture_output=True, text=True).stdout.strip()

print('Setup'); A, B, Cc = make_user('A'), make_user('B'), make_user('C')
uid = lambda tag: int(sql(f"select id from users where email='test_{tag}_{RUN}@example.com'"))
ua, ub, uc = uid('A'), uid('B'), uid('C')

print('Books'); b1, html = add_book(A, f'Borrow Book {RUN}', 'borrow')
check('script tags in description are neutralised', '<script>alert(1)' not in html)
b2, _ = add_book(A, f'Race Book {RUN}', 'borrow')
b3, _ = add_book(A, f'Exchange Book {RUN}', 'exchange')
b4, _ = add_book(A, f'Donate Book {RUN}', 'donate')
bB, _ = add_book(B, f'B Swap Book {RUN}', 'exchange')
check('cover recompressed to jpg', sql(f"select cover from books where id={b1}").endswith('.jpg'))
r = B.get(f'/explore.php?q=Borrow+Book+{RUN}'); check('explore finds book', f'Borrow Book {RUN}' in r.text)
check('whatsapp link on details', 'wa.me/9779812345678' in B.get(f'/details.php?id={b1}').text)
check('bad file type rejected', 'Only JPG' in A.s.post(BASE + '/upload.php', data={'csrf': A.tok(A.get('/upload.php').text), 'title': 'x', 'author': 'y', 'condition_type': 'good', 'listing_type': 'borrow'}, files={'cover': ('x.png', b'<?php echo 1;', 'image/png')}).text)

print('Borrow workflow')
B.post('/actions.php', {'do': 'request_create', 'book_id': b1, 'type': 'borrow'}); Cc.post('/actions.php', {'do': 'request_create', 'book_id': b1, 'type': 'borrow'})
rB = int(sql(f"select id from requests where book_id={b1} and requester_id={ub}")); rC = int(sql(f"select id from requests where book_id={b1} and requester_id={uc}"))
check('owner notified', int(sql(f"select count(*) from notifications where user_id={ua} and type='borrow'")) >= 2)
check('own book cannot be requested', 'cannot request your own' in A.post('/actions.php', {'do': 'request_create', 'book_id': b1, 'type': 'borrow'}, allow_redirects=True).text)
check('borrower cannot accept', 'not allowed' in req_update(B, rB, 'accept', 'borrow').text)
req_update(A, rB, 'accept', 'borrow')
check('book reserved after accept', sql(f"select status from books where id={b1}") == 'reserved')
check('competing request auto-rejected', sql(f"select status from requests where id={rC}") == 'rejected')
req_update(A, rB, 'handover', 'borrow')
check('handover -> borrowed + due date', sql(f"select status from books where id={b1}") == 'borrowed' and sql(f"select due_date from requests where id={rB}") != 'NULL')
check('stranger cannot touch request', 'not found' in req_update(Cc, rB, 'confirm_return', 'borrow').text.lower())
req_update(B, rB, 'return_notice', 'borrow'); req_update(A, rB, 'confirm_return', 'borrow')
check('return confirmed -> available again', sql(f"select status from books where id={b1}") == 'available' and sql(f"select status from requests where id={rB}") == 'completed')

print('Race condition: two accepts at once on different requests for the same book')
B.post('/actions.php', {'do': 'request_create', 'book_id': b2, 'type': 'borrow'}); Cc.post('/actions.php', {'do': 'request_create', 'book_id': b2, 'type': 'borrow'})
ids = [int(x) for x in sql(f"select id from requests where book_id={b2} order by id").split()]
tokens = [A.tok(A.get('/dashboard.php').text)] * 2
def go(i): A.s.post(BASE + '/actions.php', data={'csrf': tokens[i], 'do': 'request_update', 'id': ids[i], 'op': 'accept', 'type': 'borrow'})
th = [threading.Thread(target=go, args=(i,)) for i in range(2)]; [t.start() for t in th]; [t.join() for t in th]
acc = int(sql(f"select count(*) from requests where book_id={b2} and status='accepted'"))
check('exactly one request accepted', acc == 1, acc)

print('Exchange + donation')
B.post('/actions.php', {'do': 'request_create', 'book_id': b3, 'type': 'exchange', 'offered_book_id': bB})
rE = int(sql(f"select id from requests where book_id={b3} and type='exchange'"))
req_update(A, rE, 'accept', 'exchange')
check('both books reserved', sql(f"select group_concat(status) from books where id in ({b3},{bB})") == 'reserved,reserved')
req_update(A, rE, 'confirm_exchange', 'exchange'); check('one confirmation is not enough', sql(f"select status from requests where id={rE}") == 'accepted')
req_update(B, rE, 'confirm_exchange', 'exchange')
check('exchange completed + ownership swapped', sql(f"select concat(owner_id) from books where id={b3}") == str(ub) and sql(f"select owner_id from books where id={bB}") == str(ua))
Cc.post('/actions.php', {'do': 'request_create', 'book_id': b4, 'type': 'donate'}); rD = int(sql(f"select id from requests where book_id={b4}"))
req_update(A, rD, 'accept', 'donate'); req_update(A, rD, 'mark_donated', 'donate')
check('donation completed', sql(f"select status from books where id={b4}") == 'donated' and sql(f"select status from requests where id={rD}") == 'completed')

print('Chat')
r = B.post('/messages.php', {'start_book': b2}, allow_redirects=False)
loc = r.headers.get('Location', ''); m = re.search(r'c=(\d+)&book=(\d+)', loc); check('Message owner creates conversation', bool(m), loc)
cid = int(m.group(1))
B.post('/messages.php', {'start_book': b2}, allow_redirects=False)
check('conversation reused (no duplicates)', sql(f"select count(*) from conversations where user_a={min(ua,ub)} and user_b={max(ua,ub)}") == '1')
check('cannot message yourself', 'cannot message yourself' in A.post('/messages.php', {'start_book': b2}, allow_redirects=True).text)
tok = B.tok(B.get('/dashboard.php').text)
r = B.s.post(BASE + '/api/chat.php', data={'action': 'send', 'c': cid, 'body': 'Hi! Is it free? <b>x</b>', 'book_id': b2, 'csrf': tok}).json()
check('send message with book context', r.get('message', {}).get('book', {}).get('id') == b2, r)
check('image message', B.s.post(BASE + '/api/chat.php', data={'action': 'send', 'c': cid, 'body': '', 'csrf': tok}, files={'image': ('p.png', png(), 'image/png')}).json().get('message', {}).get('image'))
check('owner sees unread', A.get('/api/chat.php?action=unread').json()['unread'] == 2)
d = A.get(f'/api/chat.php?action=messages&c={cid}').json()
check('owner reads history', len(d['messages']) == 2 and d['messages'][0]['book']['title'].startswith('Race Book'))
check('messages marked read', A.get('/api/chat.php?action=unread').json()['unread'] == 0)
check('message notification de-duplicated', sql(f"select count(*) from notifications where user_id={ua} and type='message'") == '1')
tokA = A.tok(A.get('/dashboard.php').text)
check('reply works', A.s.post(BASE + '/api/chat.php', data={'action': 'send', 'c': cid, 'body': 'Yes!', 'csrf': tokA}).json().get('message', {}).get('sender_id') == ua)
check('outsider cannot read conversation', Cc.get(f'/api/chat.php?action=messages&c={cid}').status_code == 403)
check('outsider cannot send', Cc.s.post(BASE + '/api/chat.php', data={'action': 'send', 'c': cid, 'body': 'hack', 'csrf': Cc.tok(Cc.get('/dashboard.php').text)}).status_code == 403)
check('outsider cannot open chat page', Cc.get(f'/messages.php?c={cid}').status_code == 403)
check('send without CSRF blocked', B.s.post(BASE + '/api/chat.php', data={'action': 'send', 'c': cid, 'body': 'x'}).status_code == 419)

print('Notifications, security, admin')
n = A.get('/api/notifications.php').json(); check('notification list + unread count', n['unread'] > 0 and n['items'])
A.s.post(BASE + '/api/notifications.php', data={'action': 'read_all', 'csrf': tokA}); check('mark all read', A.get('/api/notifications.php').json()['unread'] == 0)
check('non-admin blocked from admin', B.get('/admin/index.php').status_code == 403)
check('anonymous API blocked', requests.get(BASE + '/api/chat.php?action=list').status_code == 401)
check('POST without CSRF rejected', B.s.post(BASE + '/actions.php', data={'do': 'book_delete', 'book_id': bB}).status_code == 419)
check('cannot edit others listing', B.get(f'/upload.php?id={b2}').status_code == 403)
check('cannot delete others listing', 'only delete your own' in B.post('/actions.php', {'do': 'book_delete', 'book_id': b2}).text)
check('SQLi attempt in search is harmless', B.get("/explore.php?q=' OR 1=1 --").status_code == 200)
sql(f"update users set role='superadmin' where id={ua}")
for tab in ['stats', 'users', 'books', 'reports', 'activity', 'categories', 'settings', 'audit']:
    check(f'admin tab {tab}', A.get(f'/admin/index.php?tab={tab}').status_code == 200)
A.post('/actions.php', {'do': 'book_delete', 'book_id': b1}); check('owner can delete (soft) listing', sql(f"select status from books where id={b1}") == 'removed')
r = B.post('/logout.php'); check('logout', 'Welcome back' in r.text)
check('after logout chat API denied', B.get('/api/chat.php?action=list').status_code == 401)
check('after logout chat page redirects to login', 'login.php' in B.get('/messages.php').url)
print(f'\n{ok} passed, {fail} failed'); sys.exit(1 if fail else 0)
