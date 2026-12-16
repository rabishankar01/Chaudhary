function toast(msg, type) {
  var box = document.getElementById('toasts'); if (!box) return;
  var t = document.createElement('div'); t.className = 'toast ' + (type || 'success'); t.setAttribute('role', 'status'); t.textContent = msg; box.appendChild(t);
  setTimeout(function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 300); }, 4500);
}
(function () {
  document.querySelectorAll('.toast').forEach(function (t) { setTimeout(function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 300); }, 6000); });
  var base = (document.querySelector('meta[name=base]') || {}).content || '', csrfM = document.querySelector('meta[name=csrf]'), csrf = csrfM ? csrfM.content : '';
  var burger = document.getElementById('burger'), side = document.getElementById('sidebar');
  if (burger) burger.addEventListener('click', function () { var o = side.classList.toggle('open'); burger.setAttribute('aria-expanded', o); });
  document.querySelectorAll('form[data-confirm]').forEach(function (f) { f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirm)) e.preventDefault(); }); });
  // stop double submits
  document.querySelectorAll('form').forEach(function (f) { f.addEventListener('submit', function () { var b = f.querySelector('button:not([type=button])'); if (b && !f.hasAttribute('data-upload')) setTimeout(function () { b.disabled = true; }, 0); }); });

  var bell = document.getElementById('bell'); if (!bell) return;
  var menu = document.getElementById('bellMenu'), list = document.getElementById('bellList'), cnt = document.getElementById('bellCount');
  function post(action, id) { var fd = new FormData(); fd.append('action', action); fd.append('csrf', csrf); if (id) fd.append('id', id); return fetch(base + '/api/notifications.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function render(d) {
    cnt.textContent = d.unread; cnt.hidden = !d.unread; list.textContent = '';
    if (!d.items.length) { var p = document.createElement('p'); p.className = 'muted pad'; p.textContent = 'You are all caught up.'; list.appendChild(p); }
    d.items.forEach(function (n) {
      var a = document.createElement('a'); a.href = n.link || '#'; a.className = 'note' + (n.is_read == 1 ? '' : ' unread');
      var s = document.createElement('span'); s.textContent = n.message; var t = document.createElement('small'); t.textContent = n.ago; a.appendChild(s); a.appendChild(t);
      a.addEventListener('click', function () { post('read', n.id); }); list.appendChild(a);
    });
  }
  var last = -1;
  function refresh() { if (document.hidden) return; fetch(base + '/api/notifications.php', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
    if (last >= 0 && d.unread > last && d.items[0]) toast(d.items[0].message, 'info'); last = d.unread; render(d); }).catch(function () {}); }
  bell.addEventListener('click', function () { var open = menu.hidden; menu.hidden = !open; bell.setAttribute('aria-expanded', open); if (open) refresh(); });
  document.addEventListener('click', function (e) { if (!menu.hidden && !e.target.closest('.dropwrap')) { menu.hidden = true; bell.setAttribute('aria-expanded', 'false'); } });
  document.getElementById('markAll').addEventListener('click', function () { post('read_all').then(render); });
  refresh(); setInterval(refresh, 15000);
})();
