export function iniciarSenhaProvisoria() {
  document.querySelectorAll('[data-one-time-secret]').forEach(container => {
    const clear = () => {
      container.querySelectorAll('[data-secret-value]').forEach(field => {
        field.type = 'password';
        field.value = '';
        field.defaultValue = '';
        field.removeAttribute('value');
        field.disabled = true;
      });
      container.querySelectorAll('[data-secret-toggle]').forEach(button => {
        button.disabled = true;
        button.setAttribute('aria-pressed', 'false');
      });
      const status = container.querySelector('[data-secret-status]');
      if (status) status.textContent = 'Esta senha não está mais disponível nesta página. Volte à listagem; não reenvie a operação.';
    };
    addEventListener('pagehide', clear);
    addEventListener('pageshow', event => {
      if (event.persisted || performance.getEntriesByType('navigation')[0]?.type === 'reload') clear();
    });
  });
}
