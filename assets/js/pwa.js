(() => {
  'use strict';
  const installButton = document.getElementById('pwaInstall');
  const iosHelp = document.getElementById('pwaIosHelp');
  const iosClose = document.getElementById('pwaIosClose');
  let installPrompt = null;
  const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  const isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);

  if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
      const appVersion = document.documentElement.dataset.appVersion || '0.0.0';
      navigator.serviceWorker.register(`sw.js?v=${encodeURIComponent(appVersion)}`, { scope: './' }).catch(() => {});
    }, { once: true });
  }

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installPrompt = event;
    if (installButton && !isStandalone) installButton.hidden = false;
  });

  window.addEventListener('appinstalled', () => {
    installPrompt = null;
    if (installButton) installButton.hidden = true;
  });

  if (installButton && isIos && !isStandalone) {
    installButton.hidden = false;
    installButton.addEventListener('click', () => { if (iosHelp) iosHelp.hidden = false; });
  }

  if (installButton && !isIos) {
    installButton.addEventListener('click', async () => {
      if (!installPrompt) return;
      installPrompt.prompt();
      await installPrompt.userChoice.catch(() => null);
      installPrompt = null;
      installButton.hidden = true;
    });
  }

  if (iosClose && iosHelp) {
    iosClose.addEventListener('click', () => { iosHelp.hidden = true; });
    iosHelp.addEventListener('click', (event) => {
      if (event.target === iosHelp) iosHelp.hidden = true;
    });
  }
})();
