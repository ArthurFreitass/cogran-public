const ranges = document.querySelector('[data-m5-ranges]');
document.querySelector('[data-m5-add-range]')?.addEventListener('click', () => {
  if (!ranges || ranges.children.length >= 100) return;
  const row = ranges.lastElementChild.cloneNode(true);
  const index = ranges.children.length;
  row.querySelectorAll('input').forEach((input) => {
    const field = input.name.match(/\[(min|max|fator)\]$/)?.[1];
    if (!field) return;
    const label = row.querySelector(`label[for="${input.id}"]`);
    input.name = `faixas[${index}][${field}]`;
    input.id = `faixa-${index}-${field}`;
    input.value = '';
    if (label) label.htmlFor = input.id;
  });
  ranges.append(row);
});
