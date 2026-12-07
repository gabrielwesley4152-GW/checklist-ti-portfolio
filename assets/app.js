(() => {
  'use strict';

  const dia = document.querySelector('.dia');
  if (!dia) return;
  const checklistId = Number(dia.dataset.checklist);
  let filtro = 'todos';

  async function api(dados) {
    const resp = await fetch('api.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(dados),
    });
    let json = {};
    try { json = await resp.json(); } catch (_) { /* resposta não-JSON */ }
    if (!resp.ok || json.erro) throw new Error(json.erro || `Erro ${resp.status}`);
    return json;
  }

  function aviso(msg) {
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

  function trocarLinha(li, html) {
    const tmp = document.createElement('template');
    tmp.innerHTML = html.trim();
    const nova = tmp.content.firstElementChild;
    li.replaceWith(nova);
    return nova;
  }

  const linhas = () => [...dia.querySelectorAll('.linha')];
  const escrever = (sel, txt) => dia.querySelectorAll(sel).forEach((el) => { el.textContent = txt; });

  // Mesma frase que a função achado() do index.php.
  function frase(todas, c) {
    const falhas = todas.filter((li) => li.dataset.status === 'falha');
    if (falhas.length) {
      const nomes = falhas.slice(0, 2).map((li) =>
        `${li.closest('.grupo').querySelector('h2').textContent} (${li.querySelector('.desc').textContent})`);
      const resto = falhas.length - nomes.length;
      return `${falhas.length === 1 ? '1 falha: ' : `${falhas.length} falhas: `}${nomes.join(', ')}${resto > 0 ? ` e mais ${resto}` : ''}.`;
    }
    if (c.pendente > 0) return `Nenhuma falha até agora. ${c.pendente === 1 ? 'Falta 1 item.' : `Faltam ${c.pendente} itens.`}`;
    return 'Tudo verificado, nenhuma falha.';
  }

  function atualizarResumo() {
    const todas = linhas();
    const c = { ok: 0, falha: 0, na: 0, pendente: 0 };
    todas.forEach((li) => { c[li.dataset.status] = (c[li.dataset.status] || 0) + 1; });
    const total = todas.length || 1;
    for (const k of Object.keys(c)) escrever(`[data-conta="${k}"]`, c[k]);
    escrever('[data-conta="todos"]', todas.length);
    const feitos = todas.length - c.pendente;
    escrever('[data-conta="feitos"]', feitos);
    const nav = document.querySelector('[data-conta="nav-pendente"]');
    if (nav) { nav.textContent = c.pendente; nav.hidden = c.pendente === 0; }

    escrever('[data-conta="pct"]', todas.length ? Math.round((feitos / todas.length) * 100) : 0);
    const barra = dia.querySelector('.barra');
    if (barra) {
      barra.setAttribute('aria-valuenow', feitos);
      barra.querySelector('.barra-ok').style.width = `${(c.ok / total) * 100}%`;
      barra.querySelector('.barra-na').style.width = `${(c.na / total) * 100}%`;
      barra.querySelector('.barra-falha').style.width = `${(c.falha / total) * 100}%`;
    }

    const achado = document.getElementById('achado');
    achado.textContent = frase(todas, c);
    achado.classList.toggle('tem-falha', c.falha > 0);
    achado.classList.toggle('tudo-ok', c.falha === 0 && c.pendente === 0);

    // Cartão de cada equipamento: cor da borda e selo de status seguem as linhas.
    dia.querySelectorAll('.grupo').forEach((g) => {
      const st = [...g.querySelectorAll('.linha')].map((l) => l.dataset.status);
      const n = (s) => st.filter((x) => x === s).length;
      const estado = n('falha') ? 'falha' : n('pendente') ? 'pendente' : 'ok';
      g.dataset.estado = estado;
      const badge = g.querySelector('[data-badge]');
      if (badge) {
        badge.textContent = estado === 'falha'
          ? (n('falha') === 1 ? '1 falha' : `${n('falha')} falhas`)
          : estado === 'pendente' ? `${st.length - n('pendente')}/${st.length}` : 'Tudo OK';
        badge.title = `${n('ok')} OK, ${n('falha')} com falha, ${n('pendente')} pendentes, ${n('na')} N/A`;
      }
    });
    aplicarFiltro();
  }

  const NOMES_FILTRO = { pendente: 'Mostrando só os pendentes', falha: 'Mostrando só as falhas', ok: 'Mostrando só os OK' };
  const VAZIO_FILTRO = { pendente: 'Nada pendente. ', falha: 'Nenhuma falha. ', ok: 'Nenhum item OK ainda. ' };

  function aplicarFiltro() {
    let visiveis = 0;
    linhas().forEach((li) => {
      li.hidden = filtro !== 'todos' && li.dataset.status !== filtro;
      if (!li.hidden) visiveis += 1;
    });
    dia.querySelectorAll('.grupo').forEach((g) => {
      g.hidden = ![...g.querySelectorAll('.linha')].some((l) => !l.hidden);
    });
    const faixa = document.getElementById('filtro-ativo');
    if (faixa) {
      faixa.hidden = filtro === 'todos';
      faixa.querySelector('span').textContent = visiveis ? NOMES_FILTRO[filtro] + '.' : VAZIO_FILTRO[filtro];
      faixa.classList.toggle('vazio', !visiveis);
    }
    dia.querySelectorAll('[data-filtro-atalho]').forEach((k) => {
      k.setAttribute('aria-pressed', k.dataset.filtroAtalho === filtro ? 'true' : 'false');
    });
  }

  // Os cartões OK / Falhas / Pendentes são o filtro (clicar de novo volta a mostrar tudo).
  dia.querySelectorAll('[data-filtro-atalho]').forEach((k) => {
    k.addEventListener('click', () => {
      filtro = filtro === k.dataset.filtroAtalho ? 'todos' : k.dataset.filtroAtalho;
      aplicarFiltro();
    });
  });
  document.getElementById('mostrar-todos')?.addEventListener('click', () => { filtro = 'todos'; aplicarFiltro(); });

  function marcarUltimoTeste() {
    const el = document.getElementById('ultimo-teste');
    if (!el) return;
    const agora = new Date();
    el.textContent = `Testes às ${String(agora.getHours()).padStart(2, '0')}:${String(agora.getMinutes()).padStart(2, '0')}`;
  }

  async function testar(li) {
    const btn = li.querySelector('.btn-testar');
    li.classList.add('testando');
    if (btn) btn.disabled = true;
    try {
      const r = await api({ acao: 'testar', id: Number(li.dataset.id) });
      trocarLinha(li, r.html);
      marcarUltimoTeste();
    } catch (e) {
      li.classList.remove('testando');
      if (btn) btn.disabled = false;
      aviso(e.message);
    }
    atualizarResumo();
  }

  // Clicar no item abre/fecha as opções dele (mudar resultado, testar de novo, observação).
  function abrir(li, aberto) {
    li.querySelector('.mais').hidden = !aberto;
    li.classList.toggle('aberta', aberto);
    li.querySelector('[data-acao="abrir"]').setAttribute('aria-expanded', aberto ? 'true' : 'false');
  }

  dia.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('button[data-acao]');
    if (!btn) return;
    const li = btn.closest('.linha');
    if (btn.dataset.acao === 'abrir') {
      const vaiAbrir = li.querySelector('.mais').hidden;
      // Só um balão de selo aberto por vez.
      dia.querySelectorAll('.selo.aberta').forEach((o) => { if (o !== li) abrir(o, false); });
      abrir(li, vaiAbrir);
      if (vaiAbrir && !li.classList.contains('selo') && li.dataset.status !== 'pendente') li.querySelector('.obs').focus();
    } else if (btn.dataset.acao === 'testar') {
      testar(li);
    } else if (btn.dataset.acao === 'marcar') {
      try {
        const r = await api({ acao: 'marcar', id: Number(li.dataset.id), status: btn.dataset.status });
        trocarLinha(li, r.html);
        atualizarResumo();
      } catch (e) { aviso(e.message); }
    }
  });

  // Observação de cada item: salva ao sair do campo ou apertar Enter, e aparece embaixo do item.
  dia.addEventListener('change', async (ev) => {
    if (!ev.target.classList.contains('obs')) return;
    const li = ev.target.closest('.linha');
    try {
      await api({ acao: 'obs', id: Number(li.dataset.id), obs: ev.target.value });
      const txt = li.querySelector('.obs-txt');
      if (txt) {
        txt.textContent = ev.target.value.trim();
        txt.hidden = txt.textContent === '';
      }
      ev.target.classList.add('salvo-ok');
      setTimeout(() => ev.target.classList.remove('salvo-ok'), 1200);
    } catch (e) { aviso(e.message); }
  });
  dia.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape') dia.querySelectorAll('.selo.aberta').forEach((o) => abrir(o, false));
    if (ev.key === 'Enter' && ev.target.classList.contains('obs')) {
      ev.target.blur();
      abrir(ev.target.closest('.linha'), false);
    }
  });

  // Menu ⋯ dos equipamentos: só um aberto por vez, e fecha ao clicar fora.
  document.addEventListener('click', (ev) => {
    document.querySelectorAll('details.menu[open]').forEach((m) => { if (!m.contains(ev.target)) m.open = false; });
    dia.querySelectorAll('.selo.aberta').forEach((o) => { if (!o.contains(ev.target)) abrir(o, false); });
  });

  // Roda todos os automáticos, 4 de cada vez.
  const rodar = document.getElementById('rodar-todos');
  rodar?.addEventListener('click', async () => {
    const fila = [...dia.querySelectorAll('.linha[data-auto="1"]')].map((l) => l.dataset.id);
    const rotulo = rodar.querySelector('span');
    rodar.disabled = true;
    rodar.classList.add('rodando');
    let feitos = 0;
    rotulo.textContent = `Testando 0 de ${fila.length}…`;
    const trabalhador = async () => {
      while (fila.length) {
        const id = fila.shift();
        const li = dia.querySelector(`.linha[data-id="${id}"]`);
        if (li) await testar(li);
        feitos += 1;
        rotulo.textContent = `Testando ${feitos} de ${feitos + fila.length}…`;
      }
    };
    await Promise.all([trabalhador(), trabalhador(), trabalhador(), trabalhador()]);
    rodar.disabled = false;
    rodar.classList.remove('rodando');
    rotulo.textContent = 'Rodar testes';
    const falhas = dia.querySelectorAll('.linha[data-status="falha"]').length;
    aviso(falhas ? `Testes concluídos: ${falhas} falha(s) no dia.` : 'Testes concluídos, nenhuma falha.');
  });

  // Finalizar / reabrir o dia.
  const fin = document.getElementById('finalizar');
  fin.addEventListener('click', async () => {
    const finalizado = fin.dataset.finalizado === '1';
    if (!finalizado) {
      const pend = dia.querySelectorAll('.linha[data-status="pendente"]').length;
      if (pend && !confirm(`Ainda há ${pend} item(ns) pendente(s). Finalizar mesmo assim?`)) return;
    }
    try {
      const r = await api({ acao: finalizado ? 'reabrir' : 'finalizar', checklist: checklistId });
      const p = document.getElementById('finalizado');
      p.hidden = !r.finalizado_em;
      if (r.finalizado_em) p.querySelector('span').textContent = r.finalizado_em;
      fin.dataset.finalizado = r.finalizado_em ? '1' : '0';
      fin.textContent = r.finalizado_em ? 'Reabrir dia' : 'Finalizar dia';
    } catch (e) { aviso(e.message); }
  });

  // Anotações do dia: salva sozinho 800 ms depois de parar de digitar.
  const obsDia = document.getElementById('obs-dia');
  const salvo = document.getElementById('obs-dia-salvo');
  let tObs;
  obsDia.addEventListener('input', () => {
    clearTimeout(tObs);
    salvo.hidden = true;
    tObs = setTimeout(async () => {
      try {
        await api({ acao: 'obs_dia', checklist: checklistId, obs: obsDia.value });
        salvo.hidden = false;
      } catch (e) { aviso(e.message); }
    }, 800);
  });

  atualizarResumo();

  // Primeira abertura do dia: roda os testes automáticos sozinho.
  if (rodar?.dataset.rodarAoAbrir === '1') rodar.click();
})();
