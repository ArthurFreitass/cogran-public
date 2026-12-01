export function iniciarCargos() {
  document.querySelectorAll('[data-role-form]').forEach(form => {
    const dialog = document.getElementById(form.dataset.roleConfirm || '');
    if (dialog && typeof dialog.showModal === 'function') {
      let confirmed = false;
      form.addEventListener('submit', event => {
        if (confirmed) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        dialog.showModal();
      });
      dialog.querySelector('[data-role-cancel]').addEventListener('click', () => dialog.close());
      dialog.querySelector('[data-role-proceed]').addEventListener('click', () => {
        confirmed = true;
        dialog.close();
        form.requestSubmit();
      });
      addEventListener('pageshow', () => { confirmed = false; });
    }
    const warning = form.querySelector('[data-role-risk]');
    if (!warning) return;
    const update = () => {
      const selected = code => {
        const field = form.querySelector(`[data-permission="${code}"]`);
        return !!field && field.value !== 'NEGADA';
      };
      warning.hidden = !(selected('solicitar_ajuste') && selected('aprovar_ajuste'));
    };
    form.addEventListener('change', update);
    update();
  });
}
