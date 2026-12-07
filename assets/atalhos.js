(() => {
  'use strict';

  // Botão VNC: abre o link vnc:// e também copia o IP, para colar no viewer se o link não abrir.
  // (Antes se chamava acesso.js; o Bitdefender bloqueou esse caminho em 30/11/2026.)
  function avisar(msg) {
    let el = document.getElementById('toast');
    if (!el) {
      el = document.createElement('div');
      el.id = 'toast';
      el.className = 'toast';
      el.setAttribute('role', 'alert');
      document.body.appendChild(el);
    }
    el.textContent = msg;
    el.classList.add('on');
    clearTimeout(el._t);
    el._t = setTimeout(() => el.classList.remove('on'), 4000);
  }

  async function copiar(texto) {
    // Clipboard API só funciona em localhost/https; em http pela rede usa o jeito antigo.
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(texto);
      return true;
    }
    const ta = document.createElement('textarea');
    ta.value = texto;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    const ok = document.execCommand('copy');
    ta.remove();
    return ok;
  }

  document.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('[data-copiar]');
    if (!btn) return;
    try {
      const ok = await copiar(btn.dataset.copiar);
      avisar(ok ? `Abrindo TightVNC em ${btn.dataset.copiar} (IP também copiado).` : `Abrindo TightVNC em ${btn.dataset.copiar}.`);
    } catch (_) {
      avisar(`Copie o IP: ${btn.dataset.copiar}`);
    }
  });
})();
