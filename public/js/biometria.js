/*
 * Entrar com digital ou rosto (WebAuthn / passkey) — lado do navegador.
 * A digital e o rosto nunca saem do aparelho: o sistema operacional confere
 * e o aparelho só assina um desafio. O servidor guarda a chave pública.
 */
(function () {
  function b64uToBuf(s) {
    s = String(s).replace(/-/g, '+').replace(/_/g, '/');
    while (s.length % 4) s += '=';
    var bin = atob(s), out = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out.buffer;
  }
  function bufToB64u(buf) {
    var b = new Uint8Array(buf), s = '';
    for (var i = 0; i < b.length; i++) s += String.fromCharCode(b[i]);
    return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]'), i = document.querySelector('input[name="_token"]');
    return (m && m.content) || (i && i.value) || '';
  }
  function post(url, body) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify(body || {}),
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (d) {
        if (!r.ok) { var e = new Error(d.erro || d.message || 'Não deu certo. Tente de novo.'); e.status = r.status; throw e; }
        return d;
      });
    });
  }
  function nomeAparelho() {
    var ua = navigator.userAgent, so = /Android/i.test(ua) ? 'Android' : /iPhone|iPad/i.test(ua) ? 'iPhone' : /Mac/i.test(ua) ? 'Mac' : /Windows/i.test(ua) ? 'Windows' : 'Aparelho';
    var nav = /Edg\//.test(ua) ? 'Edge' : /SamsungBrowser/.test(ua) ? 'Samsung Internet' : /Chrome\//.test(ua) ? 'Chrome' : /Safari\//.test(ua) ? 'Safari' : /Firefox\//.test(ua) ? 'Firefox' : '';
    return so + (nav ? ' · ' + nav : '');
  }
  function cancelou(e) { return e && (e.name === 'NotAllowedError' || e.name === 'AbortError'); }
  // qualquer erro do aparelho vira uma frase simples, sem instruções técnicas
  var NAO_ACEITOU = 'Este celular não aceitou a digital. Sem problema: você continua entrando normalmente.';
  // conta à equipe (Sentry) o motivo técnico quando o celular recusa
  function relata(e, etapa) {
    try {
      if (!e || e.status || e.name === 'NotAllowedError' || e.name === 'AbortError') return;
      if (etapa === 'entrar') return;   // na entrada a pessoa ainda não está logada
      post('/profile/biometria/falha', { name: String(e.name || ''), message: String(e.message || '').slice(0, 300), etapa: etapa }).catch(function () {});
    } catch (x) {}
  }
  function traduz(e) {
    if (!e || e.status) return e;          // erro do servidor já vem em português
    if (e.name === 'InvalidStateError') return new Error('Este aparelho já está ativado.');
    var err = new Error(NAO_ACEITOU);
    err.naoAceitou = true;
    return err;
  }

  window.VivensiBiometria = {
    // aparelho com digital/rosto e navegador compatível
    suportado: function () {
      if (!window.PublicKeyCredential || !navigator.credentials || !PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable) return Promise.resolve(false);
      return PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable().catch(function () { return false; });
    },
    NAO_ACEITOU: NAO_ACEITOU,
    // marca no aparelho (localStorage) ou aviso guardado pelo servidor (cookie vv_passkey)
    ativadoAqui: function () {
      if (window.VV_PASSKEY_SERVIDOR) { try { localStorage.setItem('vv-passkey', '1'); } catch (e) {} return true; }
      try { return localStorage.getItem('vv-passkey') === '1'; } catch (e) { return false; }
    },

    ativar: function () {
      return post('/profile/biometria/opcoes').then(function (a) {
        var pk = a.publicKey;
        pk.challenge = b64uToBuf(pk.challenge);
        pk.user.id = b64uToBuf(pk.user.id);
        (pk.excludeCredentials || []).forEach(function (c) { c.id = b64uToBuf(c.id); });
        return navigator.credentials.create({ publicKey: pk });
      }).then(function (cred) {
        return post('/profile/biometria', {
          clientDataJSON: bufToB64u(cred.response.clientDataJSON),
          attestationObject: bufToB64u(cred.response.attestationObject),
          name: nomeAparelho(),
        });
      }).then(function (d) {
        try { localStorage.setItem('vv-passkey', '1'); } catch (e) {}
        return d;
      }).catch(function (e) {
        if (e && e.name === 'InvalidStateError') { try { localStorage.setItem('vv-passkey', '1'); } catch (x) {} }
        if (e && e.name !== 'InvalidStateError') relata(e, 'ativar');
        if (cancelou(e)) throw new Error('Cancelado.');
        throw traduz(e);
      });
    },

    entrar: function () {
      return post('/login/biometria/opcoes').then(function (a) {
        if (!a.publicKey) { location.href = a.redirect || '/dashboard'; return new Promise(function () {}); }   // já está logado
        var pk = a.publicKey;
        pk.challenge = b64uToBuf(pk.challenge);
        (pk.allowCredentials || []).forEach(function (c) { c.id = b64uToBuf(c.id); });
        return navigator.credentials.get({ publicKey: pk });
      }).then(function (cred) {
        return post('/login/biometria', {
          id: bufToB64u(cred.rawId),
          clientDataJSON: bufToB64u(cred.response.clientDataJSON),
          authenticatorData: bufToB64u(cred.response.authenticatorData),
          signature: bufToB64u(cred.response.signature),
          userHandle: cred.response.userHandle ? bufToB64u(cred.response.userHandle) : null,
        });
      }).then(function (d) {
        location.href = d.redirect || '/dashboard';
        return d;
      }).catch(function (e) {
        if (e && e.status === 404) { window.VV_PASSKEY_SERVIDOR = false; try { localStorage.removeItem('vv-passkey'); } catch (x) {} }
        if (cancelou(e)) throw new Error('Cancelado.');
        throw traduz(e);
      });
    },
  };
})();
