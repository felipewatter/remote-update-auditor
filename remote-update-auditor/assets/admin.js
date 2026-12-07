(() => {
  'use strict';
  const search = document.getElementById('rua-search');
  const filter = document.getElementById('rua-filter');
  const count = document.getElementById('rua-filter-count');
  const rows = Array.from(document.querySelectorAll('[data-rua-status]'));
  const apply = () => {
    const query = search.value.trim().toLocaleLowerCase('pt-BR');
    let visible = 0;
    rows.forEach(row => {
      const match = filter.value === 'all' || (filter.value === 'attention' ? row.dataset.ruaAttention === '1' : row.dataset.ruaStatus === filter.value);
      row.hidden = !(match && row.textContent.toLocaleLowerCase('pt-BR').includes(query));
      if (!row.hidden) visible++;
    });
    if (count) count.textContent = `${visible} de ${rows.length} componentes`;
  };
  if (search && filter) { search.addEventListener('input', apply); filter.addEventListener('change', apply); apply(); }
  document.querySelectorAll('.rua-scan').forEach(form => form.addEventListener('submit', () => {
    const progress = document.querySelector('.rua-progress');
    if (progress) progress.hidden = false;
    const button = form.querySelector('button');
    if (button) { button.disabled = true; button.textContent = 'Executando auditoria…'; }
  }));
  document.querySelectorAll('.rua-delete').forEach(form => form.addEventListener('submit', event => {
    if (!window.confirm('Excluir o último relatório de auditoria?')) event.preventDefault();
  }));
})();
