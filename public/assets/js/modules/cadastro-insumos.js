export function iniciarCadastroInsumos() {
  document.querySelectorAll('[data-m2-confirm]').forEach(form => {
    const dialog = form.parentElement.querySelector('[data-m2-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    let approved = false;
    form.addEventListener('submit', event => {
      if (approved) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      dialog.showModal();
    });
    dialog.querySelector('[data-m2-cancel]').addEventListener('click', () => dialog.close());
    dialog.querySelector('[data-m2-accept]').addEventListener('click', () => {
      approved = true;
      dialog.close();
      form.requestSubmit();
    });
    addEventListener('pageshow', () => { approved = false; dialog.close(); });
  });
}
