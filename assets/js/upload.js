(function () {
  var input = document.getElementById('coverInput'), img = document.getElementById('preview');
  input.addEventListener('change', function () {
    var f = input.files[0]; if (!f) return;
    if (f.size > 5 * 1024 * 1024) { toast('Image must be 5 MB or smaller.', 'error'); input.value = ''; return; }
    var r = new FileReader(); r.onload = function (e) { img.src = e.target.result; }; r.readAsDataURL(f);
  });
  var lt = document.getElementById('ltype'), pr = document.getElementById('priceRow');
  function sync() { pr.hidden = lt.value !== 'sale'; } lt.addEventListener('change', sync); sync();
  var form = document.querySelector('[data-upload]'), prog = document.getElementById('prog');
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var x = new XMLHttpRequest(); prog.hidden = false;
    x.upload.onprogress = function (e) { if (e.lengthComputable) prog.firstElementChild.style.width = (e.loaded / e.total * 100) + '%'; };
    x.onload = function () {
      if (x.responseURL && x.responseURL !== location.href && x.responseURL.indexOf('upload.php') === -1) { location.href = x.responseURL; }
      else { document.open(); document.write(x.responseText); document.close(); }
    };
    x.onerror = function () { prog.hidden = true; toast('Upload failed. Check your connection and try again.', 'error'); };
    x.open('POST', location.href); x.send(new FormData(form));
  });
})();
