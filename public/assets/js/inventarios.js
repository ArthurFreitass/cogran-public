const form = document.querySelector('[data-inventario-escopo]');
if (form) {
  const scope = form.querySelector('[name="escopo_tipo"]');
  const update = () => {
    for (const group of form.querySelectorAll('[data-escopo]')) {
      const active = group.dataset.escopo === scope.value;
      group.hidden = !active;
      for (const input of group.querySelectorAll('input, select')) input.disabled = !active;
    }
    form.querySelector('[name="categoria_id"]').required = scope.value === 'CATEGORIA';
    form.querySelector('[name="motivo"]').required = form.querySelector('[name="tipo"]').value === 'EXTRAORDINARIO';
  };
  form.addEventListener('change', update);
  update();
}
