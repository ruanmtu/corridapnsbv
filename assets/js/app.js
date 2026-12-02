(function () {
  'use strict';
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

  /* ---------- Máscaras ---------- */
  function maskCPF(v) {
    v = v.replace(/\D/g, '').slice(0, 11);
    return v.replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d{1,2})$/, '$1-$2');
  }
  function maskFone(v) {
    v = v.replace(/\D/g, '').slice(0, 11);
    if (v.length > 10) return v.replace(/(\d{2})(\d{5})(\d{0,4})/, '($1) $2-$3');
    if (v.length > 6) return v.replace(/(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
    if (v.length > 2) return v.replace(/(\d{2})(\d{0,5})/, '($1) $2');
    return v;
  }
  $$('[data-mask]').forEach(function (el) {
    var fn = el.dataset.mask === 'cpf' ? maskCPF : maskFone;
    el.addEventListener('input', function () { el.value = fn(el.value); });
    if (el.value) el.value = fn(el.value);
  });

  /* ---------- Idade até 31/12 ---------- */
  var nasc = document.getElementById('data_nascimento');
  var idade = document.getElementById('idade_ano');
  if (nasc && idade) {
    var ano = parseInt(idade.dataset.ano, 10);
    var calc = function () {
      if (!nasc.value) { idade.value = ''; return; }
      var a = parseInt(nasc.value.slice(0, 4), 10);
      idade.value = (ano - a) >= 0 ? (ano - a) + ' anos' : '';
      var min = idade.dataset.min, max = idade.dataset.max, aviso = document.getElementById('idade_aviso');
      if (aviso) {
        var n = ano - a, ok = true;
        if (min !== '' && n < parseInt(min, 10)) ok = false;
        if (max !== '' && n > parseInt(max, 10)) ok = false;
        aviso.classList.toggle('hidden', ok);
      }
    };
    nasc.addEventListener('change', calc); nasc.addEventListener('input', calc); calc();
  }

  /* ---------- Copiar Pix ---------- */
  $$('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var alvo = document.getElementById(btn.dataset.copy);
      var txt = btn.dataset.copyValor || (alvo ? alvo.textContent.trim() : '');
      var done = function () { var o = btn.textContent; btn.textContent = 'Copiado!'; setTimeout(function () { btn.textContent = o; }, 2000); };
      if (navigator.clipboard) { navigator.clipboard.writeText(txt).then(done); }
      else { var t = document.createElement('textarea'); t.value = txt; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done(); }
    });
  });

  /* ---------- QR Code (biblioteca qrcodejs carregada na página) ---------- */
  $$('[data-qr]').forEach(function (el) {
    if (window.QRCode) {
      new QRCode(el, { text: el.dataset.qr, width: 210, height: 210, correctLevel: QRCode.CorrectLevel.M });
    } else {
      // alternativa caso a biblioteca de QR Code não carregue
      var img = new Image(210, 210);
      img.alt = 'QR Code Pix';
      img.src = 'https://api.qrserver.com/v1/create-qr-code/?size=420x420&margin=0&data=' + encodeURIComponent(el.dataset.qr);
      img.onerror = function () { el.innerHTML = '<p class="small muted center">Use o código "copia e cola" ao lado.</p>'; };
      el.appendChild(img);
    }
  });

  /* ---------- Confirmação de ações ---------- */
  $$('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (ev) { if (!confirm(el.dataset.confirm)) ev.preventDefault(); });
  });
  $$('form[data-confirm-submit]').forEach(function (f) {
    f.addEventListener('submit', function (ev) { if (!confirm(f.dataset.confirmSubmit)) ev.preventDefault(); });
  });

  /* ---------- Acompanhar pagamento (Mercado Pago) ---------- */
  var poll = document.querySelector('[data-poll]');
  if (poll) {
    var tick = function () {
      fetch(poll.dataset.poll, { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (j) { if (j.status === 'confirmada') { location.reload(); } else { setTimeout(tick, 6000); } })
        .catch(function () { setTimeout(tick, 10000); });
    };
    setTimeout(tick, 5000);
  }

  /* ---------- Admin: construtor de campos extras ---------- */
  var box = document.getElementById('extras-box');
  if (box) {
    var tpl = document.getElementById('extra-tpl');
    var json = document.getElementById('campos_extras');
    var add = function (c) {
      var row = tpl.content.firstElementChild.cloneNode(true);
      c = c || {};
      row.querySelector('.x-label').value = c.label || '';
      row.querySelector('.x-tipo').value = c.tipo || 'texto';
      row.querySelector('.x-opcoes').value = (c.opcoes || []).join(', ');
      row.querySelector('.x-obrig').checked = !!c.obrigatorio;
      row.querySelector('.x-del').addEventListener('click', function () { row.remove(); });
      var syncOp = function () { row.querySelector('.x-opcoes').style.visibility = row.querySelector('.x-tipo').value === 'selecao' ? 'visible' : 'hidden'; };
      row.querySelector('.x-tipo').addEventListener('change', syncOp); syncOp();
      box.appendChild(row);
    };
    try { (JSON.parse(json.value || '[]') || []).forEach(add); } catch (e) {}
    document.getElementById('extra-add').addEventListener('click', function () { add(); });
    box.closest('form').addEventListener('submit', function () {
      var out = [];
      $$('.extra-row', box).forEach(function (row, i) {
        var label = row.querySelector('.x-label').value.trim();
        if (!label) return;
        var nome = label.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '') || ('campo_' + i);
        out.push({
          nome: nome, label: label, tipo: row.querySelector('.x-tipo').value,
          obrigatorio: row.querySelector('.x-obrig').checked,
          opcoes: row.querySelector('.x-opcoes').value.split(',').map(function (s) { return s.trim(); }).filter(Boolean)
        });
      });
      json.value = JSON.stringify(out);
    });
  }

  /* ---------- Revelar elementos ao rolar a página ---------- */
  var revs = $$('.reveal');
  var mostrar = function (el) {
    el.classList.add('visivel');
    var atraso = (parseInt(getComputedStyle(el).getPropertyValue('--i'), 10) || 0) * 110 + 700;
    setTimeout(function () { el.classList.add('pronto'); }, atraso);
  };
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (ents) {
      ents.forEach(function (en) { if (en.isIntersecting) { mostrar(en.target); io.unobserve(en.target); } });
    }, { threshold: 0.15 });
    revs.forEach(function (el) { io.observe(el); });
  } else { revs.forEach(mostrar); }

  /* ---------- Mostrar / ocultar senha ---------- */
  $$('[data-toggle-pass]').forEach(function (b) {
    b.addEventListener('click', function () {
      var i = document.getElementById(b.dataset.togglePass);
      var ver = i.type === 'password';
      i.type = ver ? 'text' : 'password';
      b.classList.toggle('on', ver);
      b.setAttribute('aria-label', ver ? 'Ocultar senha' : 'Mostrar senha');
    });
  });

  /* ---------- Contagem regressiva para a corrida ---------- */
  $$('[data-countdown]').forEach(function (el) {
    var alvo = new Date(el.dataset.countdown).getTime();
    var tick = function () {
      var d = alvo - Date.now();
      if (isNaN(alvo)) return;
      if (d <= 0) { el.textContent = d > -6 * 3600e3 ? 'É hoje! Boa corrida!' : ''; return; }
      var dias = Math.floor(d / 864e5), h = Math.floor(d % 864e5 / 36e5), m = Math.floor(d % 36e5 / 6e4);
      el.textContent = dias > 0 ? 'Faltam ' + dias + (dias === 1 ? ' dia' : ' dias') + (dias < 3 ? ' e ' + h + 'h' : '')
                                : 'Faltam ' + h + 'h ' + m + 'min';
      setTimeout(tick, 60000);
    };
    tick();
  });

  /* ---------- Menu do painel no celular ---------- */
  $$('[data-rail-abrir]').forEach(function (b) { b.addEventListener('click', function () { document.body.classList.add('rail-aberto'); }); });
  $$('[data-rail-fechar]').forEach(function (b) { b.addEventListener('click', function () { document.body.classList.remove('rail-aberto'); }); });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') document.body.classList.remove('rail-aberto'); });

  /* ---------- Campo de comprovante: mostra o arquivo escolhido ---------- */
  $$('[data-drop]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      var lab = inp.closest('.drop'), f = inp.files && inp.files[0];
      if (!f) return;
      lab.classList.add('ok');
      lab.querySelector('.drop-txt').innerHTML = '<strong>' + f.name.replace(/[<>&]/g, '') + '</strong><br><small>Pronto para enviar · ' + Math.max(1, Math.round(f.size / 1024)) + ' KB</small>';
    });
  });

  /* ---------- Seletor de quantidade (− / +) ---------- */
  $$('[data-stepper]').forEach(function (st) {
    var inp = st.querySelector('input');
    var min = parseInt(inp.min || '0', 10), max = parseInt(inp.max || '99', 10);
    $$('[data-step]', st).forEach(function (b) {
      b.addEventListener('click', function () {
        var v = (parseInt(inp.value, 10) || 0) + parseInt(b.dataset.step, 10);
        inp.value = Math.max(min, Math.min(max, v));
        if (st.hasAttribute('data-auto-submit')) st.closest('form').submit();
      });
    });
    if (st.hasAttribute('data-auto-submit')) inp.addEventListener('change', function () { st.closest('form').submit(); });
  });

  /* ---------- Idade até 31/12 em cada atleta do carrinho ---------- */
  $$('.atleta').forEach(function (bl) {
    var nasc = bl.querySelector('[data-nasc]'), out = bl.querySelector('[data-idade]'), aviso = bl.querySelector('[data-idade-aviso]');
    if (!nasc || !out) return;
    var ano = parseInt(bl.dataset.ano, 10), min = bl.dataset.min, max = bl.dataset.max;
    var calc = function () {
      if (!nasc.value) { out.value = ''; if (aviso) aviso.classList.add('hidden'); return; }
      var n = ano - parseInt(nasc.value.slice(0, 4), 10);
      out.value = n >= 0 ? n + ' anos' : '';
      var ok = !(min !== '' && n < parseInt(min, 10)) && !(max !== '' && n > parseInt(max, 10));
      if (aviso) aviso.classList.toggle('hidden', ok);
    };
    nasc.addEventListener('change', calc); nasc.addEventListener('input', calc); calc();
  });
  $$('[data-preencher-eu]').forEach(function (b) {
    b.addEventListener('click', function () {
      var campo = b.closest('.atleta').querySelector('[data-campo-nome]');
      if (campo) { campo.value = b.dataset.nome; campo.focus(); }
    });
  });
})();
