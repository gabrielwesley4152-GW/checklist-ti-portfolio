(() => {
  'use strict';
  // No celular a barra lateral vira barra de topo; o botão Menu abre a navegação.
  const botao = document.getElementById('menu-botao');
  const lateral = document.getElementById('lateral');
  if (!botao || !lateral) return;
  botao.addEventListener('click', () => {
    const aberto = lateral.classList.toggle('aberto');
    botao.setAttribute('aria-expanded', aberto ? 'true' : 'false');
  });
})();
