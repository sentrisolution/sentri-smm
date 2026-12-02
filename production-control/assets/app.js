// Dialoqlar: data-dialog="id" düyməsi dialoqu açır, data-fill JSON-u formaya doldurur
document.addEventListener('click', (e) => {
  const opener = e.target.closest('[data-dialog]');
  if (opener) {
    const dlg = document.getElementById(opener.dataset.dialog);
    if (!dlg) return;
    const form = dlg.querySelector('form');
    if (opener.dataset.fill) {
      const data = JSON.parse(opener.dataset.fill);
      for (const [k, v] of Object.entries(data)) {
        const el = form.elements[k];
        if (el && !(el instanceof RadioNodeList)) el.value = v ?? '';
        else if (el instanceof RadioNodeList) el.value = v ?? '';
        dlg.querySelectorAll(`[data-text="${k}"]`).forEach((n) => (n.textContent = v ?? ''));
      }
      if (form.elements.password) form.elements.password.value = '';
    }
    dlg.showModal();
    const first = form.querySelector('input:not([type=hidden]):not([type=radio]),select,textarea');
    if (first && !opener.dataset.fill) first.focus();
    return;
  }
  if (e.target.closest('[data-close]')) e.target.closest('dialog').close();
});

// Dialoqun xaricinə klik edəndə bağla
document.querySelectorAll('dialog').forEach((d) =>
  d.addEventListener('click', (e) => { if (e.target === d) d.close(); })
);

// Formu iki dəfə göndərməyin qarşısını al
document.addEventListener('submit', (e) => {
  if (e.defaultPrevented) return;
  const b = e.target.querySelector('button:not([type=button])');
  if (b) setTimeout(() => (b.disabled = true), 0);
});

// Flash mesajlarını avtomatik gizlət
setTimeout(() => document.querySelectorAll('.content > .alert-ok').forEach((a) => a.classList.add('fade')), 4500);
