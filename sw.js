// Service worker mínimo: só existe para o Edge/Chrome oferecer "Instalar app".
// Não guarda nada em cache — o checklist precisa sempre dos dados e testes ao vivo.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', () => {});
