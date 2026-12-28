/*
 * Despesas lançadas sem internet (app Vivensi).
 *
 * Ficam só neste aparelho (caixa "despesas-offline" do navegador), marcadas
 * com a conta de quem lançou. Quando a internet volta, o app mostra um aviso
 * e o formulário de despesa abre preenchido: a pessoa confere e salva. Nada
 * é enviado sozinho.
 */
(function () {
  var CACHE = 'despesas-offline';
  var INDEX = '/rascunhos/index';

  function open() { return caches.open(CACHE); }
  function readIndex(c) {
    return c.match(INDEX).then(function (r) { return r ? r.json() : []; }).catch(function () { return []; });
  }
  function writeIndex(c, list) {
    return c.put(INDEX, new Response(JSON.stringify(list), { headers: { 'Content-Type': 'application/json' } }));
  }
  function user() {
    try { return JSON.parse(localStorage.getItem('vv-user') || 'null'); } catch (e) { return null; }
  }

  // foto grande vira JPEG de até 2000 px (cabe no limite de 5 MB do anexo)
  function shrink(file) {
    return new Promise(function (resolve) {
      if (!file || !/^image\//.test(file.type) || (file.size < 900 * 1024 && /^image\/(jpeg|png)$/.test(file.type))) return resolve(file);
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () {
        var k = Math.min(1, 2000 / Math.max(img.naturalWidth, img.naturalHeight));
        var cv = document.createElement('canvas'); cv.width = Math.round(img.naturalWidth * k); cv.height = Math.round(img.naturalHeight * k);
        cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height); URL.revokeObjectURL(url);
        cv.toBlob(function (b) {
          resolve(b ? new File([b], (file.name || 'nota').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : file);
        }, 'image/jpeg', 0.85);
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  window.VivensiRascunhos = {
    user: user,
    shrink: shrink,
    // fields: description, amount, date, type, category_id, project_id, stage_id
    save: function (fields, file) {
      var u = user();
      if (!u || !u.id) return Promise.reject(new Error('sem-conta'));
      var id = Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
      return shrink(file).then(function (f) {
        return open().then(function (c) {
          var put = f ? c.put('/rascunhos/' + id + '/arquivo', new Response(f, { headers: { 'Content-Type': f.type || 'application/octet-stream' } })) : Promise.resolve();
          return put.then(function () { return readIndex(c); }).then(function (list) {
            list.push({
              id: id, at: Date.now(), user: u.id, fields: fields || {},
              file: f ? { name: f.name || 'nota', type: f.type || '', size: f.size } : null,
            });
            return writeIndex(c, list).then(function () { return id; });
          });
        });
      });
    },
    // rascunhos da conta logada (ou de quem foi a última conta neste aparelho)
    list: function (userId) {
      return open().then(readIndex).then(function (list) {
        return list.filter(function (r) { return !userId || r.user === userId; });
      });
    },
    get: function (id) {
      return open().then(function (c) {
        return readIndex(c).then(function (list) {
          var r = list.filter(function (x) { return x.id === id; })[0];
          if (!r) return null;
          if (!r.file) return { meta: r, file: null };
          return c.match('/rascunhos/' + id + '/arquivo').then(function (res) { return res ? res.blob() : null; }).then(function (b) {
            return { meta: r, file: b ? new File([b], r.file.name, { type: r.file.type || b.type }) : null };
          });
        });
      });
    },
    remove: function (id) {
      return open().then(function (c) {
        return c.delete('/rascunhos/' + id + '/arquivo').then(function () { return readIndex(c); }).then(function (list) {
          return writeIndex(c, list.filter(function (x) { return x.id !== id; }));
        });
      });
    },
  };
})();
