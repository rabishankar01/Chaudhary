(function () {
  var root = document.getElementById('chat'); if (!root) return;
  var base = document.querySelector('meta[name=base]').content, csrf = document.querySelector('meta[name=csrf]').content;
  var meId = +root.dataset.me, cur = +root.dataset.open || 0, ctxBook = +root.dataset.book || 0;
  var lastId = 0, oldestId = 0, polling;
  var $ = function (id) { return document.getElementById(id); };
  function api(q, opt) { return fetch(base + '/api/chat.php?' + q, Object.assign({ credentials: 'same-origin' }, opt || {})).then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || 'Request failed'); return j; }); }); }

  function loadList() {
    api('action=list').then(function (d) {
      var box = $('convs'); box.textContent = '';
      if (!d.conversations.length) { var p = document.createElement('p'); p.className = 'muted pad'; p.textContent = 'No conversations yet. Open a book and choose “Message owner”.'; box.appendChild(p); }
      d.conversations.forEach(function (c) {
        var a = document.createElement('a'); a.href = base + '/messages.php?c=' + c.id; a.className = 'conv' + (c.id === cur ? ' on' : '');
        var av = document.createElement('span'); av.className = 'avatar'; if (c.avatar) { var im = document.createElement('img'); im.src = c.avatar; im.alt = ''; av.appendChild(im); } else av.textContent = c.initial;
        if (c.online) { var dt = document.createElement('i'); dt.className = 'dot on abs'; av.appendChild(dt); }
        var mid = document.createElement('span'); mid.className = 'conv-mid';
        var n = document.createElement('strong'); n.textContent = c.name; var l = document.createElement('small'); l.textContent = c.last || 'No messages yet';
        mid.appendChild(n); mid.appendChild(l);
        var rt = document.createElement('span'); rt.className = 'conv-right'; var t = document.createElement('small'); t.textContent = c.last_at; rt.appendChild(t);
        if (c.unread) { var b = document.createElement('b'); b.className = 'pill'; b.textContent = c.unread; rt.appendChild(b); }
        a.appendChild(av); a.appendChild(mid); a.appendChild(rt);
        a.addEventListener('click', function (e) { e.preventDefault(); openConv(c.id); history.replaceState(null, '', a.href); });
        box.appendChild(a);
      });
      var nav = $('navMsgCount'); if (nav) { nav.textContent = d.unread_total; nav.hidden = !d.unread_total; }
    }).catch(function () {});
  }

  function bubble(m) {
    var wrap = document.createElement('div'); wrap.className = 'msg ' + (m.sender_id === meId ? 'me' : 'them'); wrap.dataset.id = m.id;
    if (m.book) {
      var card = document.createElement('a'); card.className = 'bookctx'; card.href = m.book.link;
      var im = document.createElement('img'); im.src = m.book.cover; im.alt = ''; var t = document.createElement('span');
      var s = document.createElement('strong'); s.textContent = m.book.title; var d = document.createElement('small');
      d.textContent = m.book.author + ' · ' + m.book.condition + ' · ' + m.book.type + ' · ' + m.book.status;
      t.appendChild(s); t.appendChild(document.createElement('br')); t.appendChild(d); card.appendChild(im); card.appendChild(t); wrap.appendChild(card);
    }
    if (m.image) { var pic = document.createElement('img'); pic.className = 'chatimg'; pic.loading = 'lazy'; pic.src = m.image; pic.alt = 'Photo'; wrap.appendChild(pic); }
    if (m.body) { var p = document.createElement('p'); p.textContent = m.body; wrap.appendChild(p); }
    var tm = document.createElement('time'); tm.textContent = m.time + (m.sender_id === meId ? (m.read ? ' ✓✓' : ' ✓') : ''); wrap.appendChild(tm);
    return wrap;
  }

  function setWith(w) { $('withName').textContent = w.name; $('withDot').className = 'dot' + (w.online ? ' on' : ''); $('withState').textContent = w.online ? 'online' : 'offline'; }
  function scrollBottom() { var m = $('msgs'); m.scrollTop = m.scrollHeight; }

  function openConv(id) {
    cur = id; lastId = 0; oldestId = 0; root.classList.add('has-thread');
    $('threadEmpty').hidden = true; $('threadBox').hidden = false; $('msgList').textContent = '';
    api('action=messages&c=' + id).then(function (d) {
      setWith(d.with);
      d.messages.forEach(function (m) { $('msgList').appendChild(bubble(m)); lastId = Math.max(lastId, m.id); if (!oldestId) oldestId = m.id; });
      $('olderBtn').hidden = !d.has_more; scrollBottom(); loadList();
    }).catch(function (e) { toast(e.message, 'error'); });
    clearInterval(polling); polling = setInterval(poll, 3000);
  }
  function poll() {
    if (document.hidden) return;
    if (cur) api('action=messages&c=' + cur + '&after=' + lastId).then(function (d) {
      setWith(d.with); var near = $('msgs').scrollHeight - $('msgs').scrollTop - $('msgs').clientHeight < 120;
      d.messages.forEach(function (m) { if (!document.querySelector('[data-id="' + m.id + '"]')) { $('msgList').appendChild(bubble(m)); } lastId = Math.max(lastId, m.id); });
      if (d.messages.length && near) scrollBottom();
    }).catch(function () {});
    loadList();
  }
  $('olderBtn').addEventListener('click', function () {
    api('action=messages&c=' + cur + '&before=' + oldestId).then(function (d) {
      var h = $('msgs').scrollHeight, list = $('msgList');
      d.messages.slice().reverse().forEach(function (m) { list.insertBefore(bubble(m), list.firstChild); oldestId = m.id; });
      $('olderBtn').hidden = !d.has_more; $('msgs').scrollTop = $('msgs').scrollHeight - h;
    });
  });
  $('backBtn').addEventListener('click', function () { root.classList.remove('has-thread'); history.replaceState(null, '', base + '/messages.php'); });
  if ($('ctxClose')) $('ctxClose').addEventListener('click', function () { ctxBook = 0; $('ctxBar').hidden = true; });
  $('imgInput').addEventListener('change', function () { var f = this.files[0]; $('imgName').hidden = !f; if (f) $('imgName').textContent = 'Photo ready: ' + f.name; });

  $('sendForm').addEventListener('submit', function (e) {
    e.preventDefault(); if (!cur) return;
    var body = $('bodyInput').value.trim(), file = $('imgInput').files[0];
    if (!body && !file) return;
    var fd = new FormData(); fd.append('action', 'send'); fd.append('c', cur); fd.append('body', body); fd.append('csrf', csrf);
    if (ctxBook) fd.append('book_id', ctxBook); if (file) fd.append('image', file);
    var btn = $('sendBtn'); btn.disabled = true; btn.textContent = 'Sending…';
    fetch(base + '/api/chat.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error); return j; }); })
      .then(function (d) {
        $('msgList').appendChild(bubble(d.message)); lastId = Math.max(lastId, d.message.id); scrollBottom();
        $('bodyInput').value = ''; $('imgInput').value = ''; $('imgName').hidden = true;
        if (ctxBook) { ctxBook = 0; $('ctxBar').hidden = true; } loadList();
      }).catch(function (er) { toast(er.message || 'Message not sent. Try again.', 'error'); })
      .finally(function () { btn.disabled = false; btn.textContent = 'Send'; $('bodyInput').focus(); });
  });

  loadList(); if (cur) openConv(cur);
  setInterval(function () { if (!cur) loadList(); }, 8000);
})();
