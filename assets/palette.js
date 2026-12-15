(() => {
  const key = 'familyhold-palette';
  const root = document.documentElement;
  let palette = 'original';
  try {
    if (localStorage.getItem(key) === 'marfil') palette = 'marfil';
  } catch {
    // The selector still works when browser storage is unavailable.
  }
  root.dataset.palette = palette;

  document.addEventListener('DOMContentLoaded', () => {
    const selector = document.createElement('div');
    selector.className = 'palette-selector';
    selector.setAttribute('role', 'group');
    selector.setAttribute('aria-label', 'Paleta de colores');

    const options = [
      { value: 'original', label: 'Paleta verde original' },
      { value: 'marfil', label: 'Paleta marfil y naranja suave' },
    ];
    const buttons = options.map(({ value, label }) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.dataset.option = value;
      button.title = label;
      button.setAttribute('aria-label', label);
      button.setAttribute('aria-pressed', String(value === palette));
      button.addEventListener('click', () => {
        root.dataset.palette = value;
        buttons.forEach(option => option.setAttribute('aria-pressed', String(option === button)));
        try {
          localStorage.setItem(key, value);
        } catch {
          // Keep the current selection for this page.
        }
      });
      selector.append(button);
      return button;
    });
    document.body.append(selector);
  });
})();
