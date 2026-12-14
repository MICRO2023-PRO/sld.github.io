// Enhance single-select fields while preserving their names, form owners and change events.
(() => {
  let current = null;
  const header = document.querySelector('header');

  // Both controls are mounted on the body. Keep the page and its fields stationary.
  window.positionPicker = (anchor, panel, matchWidth = false) => {
    const rect = anchor.getBoundingClientRect();
    const viewport = document.documentElement.clientWidth;
    const gap = 8,
      edge = 10;
    if (matchWidth)
      panel.style.width = Math.min(viewport - 2 * edge, Math.max(156, rect.width)) + 'px';
    const left = Math.max(edge, Math.min(rect.left, viewport - panel.offsetWidth - edge));
    const above = rect.top - (header?.offsetHeight || 0) - gap - edge;
    const below = window.innerHeight - rect.bottom - gap - edge;
    panel.style.removeProperty('--picker-space');
    const openAbove = panel.offsetHeight > below && above > below;
    panel.style.setProperty('--picker-space', Math.max(0, openAbove ? above : below) + 'px');
    panel.style.left = left + 'px';
    panel.style.top = (openAbove ? rect.top - gap - panel.offsetHeight : rect.bottom + gap) + 'px';
  };

  function place(menu) {
    window.positionPicker(menu.anchor, menu.list, true);
  }

  function close() {
    if (!current) return;
    current.list.hidden = true;
    current.button.setAttribute('aria-expanded', 'false');
    current.button.removeAttribute('aria-activedescendant');
    current = null;
  }

  function highlight(menu, index) {
    const { items, list, button } = menu;
    if (!items[index]) return;
    items[menu.active]?.classList.remove('highlight');
    menu.active = index;
    const item = items[index];
    item.classList.add('highlight');
    button.setAttribute('aria-activedescendant', item.id);
    const top = item.getBoundingClientRect().top - list.getBoundingClientRect().top + list.scrollTop - 6;
    const bottom = top + item.offsetHeight + 12;
    if (top < list.scrollTop) list.scrollTop = top;
    else if (bottom > list.scrollTop + list.clientHeight)
      list.scrollTop = bottom - list.clientHeight;
  }

  function open(menu) {
    if (menu.select.matches(':disabled')) return;
    close();
    current = menu;
    menu.button.focus({ preventScroll: true });
    menu.button.setAttribute('aria-expanded', 'true');
    menu.list.hidden = false;
    menu.prefix = '';
    place(menu);
    const selected = menu.select.selectedOptions[0];
    const index = selected && !selected.matches(':disabled')
      ? menu.select.selectedIndex
      : menu.items.findIndex((row) => row.getAttribute('aria-disabled') !== 'true');
    highlight(menu, index);
  }

  function choose(menu, index) {
    const { select, button } = menu;
    if (!select.options[index] || select.options[index].matches(':disabled')) return;
    close();
    button.focus({ preventScroll: true });
    if (index === select.selectedIndex) return;
    select.selectedIndex = index;
    select.dispatchEvent(new Event('input', { bubbles: true }));
    select.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function navigate(menu, event) {
    const { key } = event;
    if (key === 'Tab' || key === 'Escape') {
      if (current === menu) {
        close();
        if (key === 'Escape') {
          event.preventDefault();
          event.stopPropagation();
        }
      }
      return;
    }
    if (key === 'Enter' || key === ' ') {
      event.preventDefault();
      if (current === menu) choose(menu, menu.active);
      else open(menu);
      return;
    }
    if (event.ctrlKey || event.metaKey || event.altKey) return;
    const moves = ['ArrowUp', 'ArrowDown', 'Home', 'End', 'PageUp', 'PageDown'];
    if (!moves.includes(key) && key.length !== 1) return;
    event.preventDefault();
    if (current !== menu) open(menu);
    const enabled = menu.items.filter((item) => item.getAttribute('aria-disabled') !== 'true');
    const position = enabled.indexOf(menu.items[menu.active]);
    const last = enabled.length - 1;
    const targets = {
      Home: 0,
      End: last,
      ArrowUp: position - 1,
      ArrowDown: position + 1,
      PageUp: position - 5,
      PageDown: position + 5,
    };
    let target;
    if (moves.includes(key)) {
      target = enabled[Math.min(last, Math.max(0, targets[key]))];
    } else {
      if (Date.now() - menu.typedAt > 700) menu.prefix = '';
      menu.typedAt = Date.now();
      menu.prefix += key.toLowerCase();
      target = enabled.find((item) => item.textContent.toLowerCase().startsWith(menu.prefix));
    }
    if (target) highlight(menu, Number(target.dataset.index));
  }

  document.querySelectorAll('select:not([multiple], [hidden], [data-native-select])').forEach((select, id) => {
    if (!select.options.length || select.size > 1) return;
    const picker = select.closest('.picker');
    const label = select.labels?.[0];
    const name =
      select.getAttribute('aria-label') ||
      (picker?.querySelector('span') || label)?.firstChild?.textContent.trim() ||
      select.name;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'choice';
    button.setAttribute('role', 'combobox');
    button.setAttribute('aria-label', name);
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-haspopup', 'listbox');
    const value = document.createElement('span');
    value.className = 'choice-value';
    button.append(value);
    if (picker) picker.querySelector('strong')?.remove();
    else {
      const arrow = document.createElement('span');
      arrow.className = 'choice-arrow';
      button.append(arrow);
    }
    const list = document.createElement('div');
    list.id = 'choices-' + id;
    list.className = 'choice-list';
    list.hidden = true;
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', name);
    button.setAttribute('aria-controls', list.id);
    const error = document.createElement('small');
    error.id = list.id + '-error';
    error.className = 'choice-error';
    error.hidden = true;
    const description = [select.getAttribute('aria-describedby'), error.id].filter(Boolean);
    button.setAttribute('aria-describedby', description.join(' '));
    const groups = new Map();
    const items = Array.from(select.options, (option, index) => {
      const row = document.createElement('div');
      row.id = list.id + '-' + index;
      row.dataset.index = index;
      row.setAttribute('role', 'option');
      row.textContent = option.label;
      const group = option.parentElement;
      if (group.tagName === 'OPTGROUP') {
        if (!groups.has(group)) {
          const container = document.createElement('div');
          container.className = 'choice-group';
          container.setAttribute('role', 'group');
          container.setAttribute('aria-label', group.label);
          const heading = document.createElement('div');
          heading.className = 'choice-group-label';
          heading.setAttribute('aria-hidden', 'true');
          heading.textContent = group.label;
          container.append(heading);
          list.append(container);
          groups.set(group, container);
        }
        groups.get(group).append(row);
      } else {
        list.append(row);
      }
      row.hidden = option.hidden;
      return row;
    });
    const menu = { select, button, list, items, anchor: picker || button };
    const sync = () => {
      const selected = select.selectedOptions[0];
      value.textContent = selected?.label || 'Select an option';
      button.classList.toggle('choice-placeholder', select.required && !select.value);
      button.disabled = select.matches(':disabled');
      button.setAttribute('aria-required', String(select.required));
      items.forEach((row, index) => {
        row.setAttribute('aria-selected', String(index === select.selectedIndex));
        row.setAttribute('aria-disabled', String(row.hidden || select.options[index].matches(':disabled')));
      });
      if (select.validity.valid) {
        button.removeAttribute('aria-invalid');
        error.hidden = true;
      }
    };
    select.before(button, error);
    select.hidden = true;
    document.body.append(list);
    button.addEventListener('click', () => (current === menu ? close() : open(menu)));
    button.addEventListener('keydown', (event) => navigate(menu, event));
    list.addEventListener('mousedown', (event) => event.preventDefault());
    list.addEventListener('click', (event) => {
      const row = event.target.closest('[role=option]');
      if (row) choose(menu, Number(row.dataset.index));
    });
    select.addEventListener('change', sync);
    select.addEventListener('invalid', (event) => {
      event.preventDefault();
      button.setAttribute('aria-invalid', 'true');
      error.textContent = select.validationMessage;
      error.hidden = false;
      button.focus();
    });
    select.form?.addEventListener('reset', () => queueMicrotask(() => {
      button.removeAttribute('aria-invalid');
      error.hidden = true;
      sync();
    }));
    window.addEventListener('pageshow', sync);
    sync();
  });

  function outside(event) {
    if (current && !current.anchor.contains(event.target) && !current.list.contains(event.target))
      close();
  }
  document.addEventListener('pointerdown', outside);
  document.addEventListener('focusin', outside);
  document.addEventListener('submit', close);
  window.addEventListener('pagehide', close);
  window.addEventListener('resize', () => {
    if (current) place(current);
  });
  window.addEventListener(
    'scroll',
    (event) => {
      if (!current || (event.target instanceof Node && current.list.contains(event.target))) return;
      const rect = current.anchor.getBoundingClientRect();
      if (rect.bottom <= (header?.offsetHeight || 0) || rect.top >= window.innerHeight) close();
      else place(current);
    },
    { passive: true, capture: true },
  );
})();
