// One calendar for the guest and staff forms. The date inputs keep their ISO form values.
(() => {
  const inputs = [...document.querySelectorAll('input[type="date"]')];
  if (!inputs.length) return;

  const today = document.body.dataset.today;
  const parse = (iso) => new Date(iso + 'T00:00:00Z');
  const iso = (date) => date.toISOString().slice(0, 10);
  const add = (day, count) => iso(new Date(parse(day).getTime() + count * 86400000));
  const formatters = new Map();
  function format(day, options) {
    const key = JSON.stringify(options);
    if (!formatters.has(key))
      formatters.set(key, new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', ...options }));
    return formatters.get(key).format(parse(day));
  }
  const compact = (day) => format(day, { month: 'short', day: 'numeric' });
  const display = (day) => format(day, { month: 'short', day: 'numeric', year: 'numeric' });
  const full = (day) =>
    format(day, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
  const firstDay = (year, month) => iso(new Date(Date.UTC(year, month, 1)));
  const bound = (day, min, max) => (day < min ? min : day > max ? max : day);
  const controls = new Map();
  const header = document.querySelector('header');
  let active = null;
  let cursor, view;

  const calendar = document.createElement('section');
  calendar.className = 'date-panel';
  calendar.id = 'hotel-calendar';
  calendar.hidden = true;
  calendar.setAttribute('role', 'dialog');
  calendar.innerHTML = `
    <div class="date-bar">
      <button type="button" data-step="-1"><i data-lucide="chevron-left"></i></button>
      <button type="button" class="date-title"><span aria-live="polite"></span><i data-lucide="chevron-down"></i></button>
      <button type="button" data-step="1"><i data-lucide="chevron-right"></i></button>
    </div>
    <div class="date-week" aria-hidden="true">${['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'].map((d) => '<span>' + d + '</span>').join('')}</div>
    <div class="date-grid"></div>
    <div class="date-foot"><span aria-live="polite" aria-atomic="true"></span><button type="button" class="date-today">Today</button></div>`;
  document.body.append(calendar);
  const grid = calendar.querySelector('.date-grid');
  const title = calendar.querySelector('.date-title');
  const jumpToday = calendar.querySelector('.date-today');

  function sync(input) {
    const control = controls.get(input);
    if (!control) return;
    const text = input.value ? display(input.value) : 'Select date';
    control.text.textContent = text;
    control.button.setAttribute('aria-label', control.name + ', ' + text);
    const end = control.end;
    if (input !== control.start || !end || !input.value) return;
    const stay = input.name === 'arrival';
    end.min = stay ? add(input.value, 1) : input.value;
    if (stay) end.max = add(input.value, 90);
    else {
      const limit = parse(input.value);
      limit.setUTCFullYear(limit.getUTCFullYear() + 5);
      end.max = iso(limit);
    }
    // Keep the paired value valid before the change bubbles to checkout pricing.
    if (!end.value || end.value < end.min || end.value > end.max) end.value = end.min;
    sync(end);
  }

  function place() {
    if (active) window.positionPicker(active.anchor, calendar);
  }

  function close(restore = false) {
    if (!active) return;
    const { button } = active;
    active = null;
    calendar.hidden = true;
    button.setAttribute('aria-expanded', 'false');
    if (restore) button.focus({ preventScroll: true });
  }

  function open(control) {
    if (active === control) return close(true);
    close();
    active = control;
    const { input, button, name } = control;
    control.min = input.min || '2000-01-01';
    control.max = input.max && input.max < '2099-12-31' ? input.max : '2099-12-31';
    cursor = bound(input.value || today, control.min, control.max);
    view = 'days';
    button.setAttribute('aria-expanded', 'true');
    calendar.setAttribute('aria-label', name + ' calendar');
    calendar.hidden = false;
    render();
  }

  function choose(day) {
    if (!active || day < active.min || day > active.max) return;
    const { input } = active;
    close(true);
    if (input.value === day) return;
    input.value = day;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function cell(label, date, accessibleLabel, disabled) {
    const b = document.createElement('button');
    b.type = 'button';
    b.textContent = label;
    b.disabled = disabled;
    b.dataset.day = date;
    b.setAttribute('aria-label', accessibleLabel);
    b.tabIndex = -1;
    grid.append(b);
    return b;
  }

  // Preview only. The form and price stay unchanged until choose() runs.
  function paintRange(candidate) {
    if (!active) return;
    const { input, start, end } = active;
    const preview =
      view === 'days' &&
      input === end &&
      start?.name === 'arrival' &&
      candidate &&
      candidate !== end.value &&
      candidate >= active.min &&
      candidate <= active.max;
    const until = preview ? candidate : end?.value;
    const footer = calendar.querySelector('.date-foot span');
    calendar.classList.toggle('previewing', Boolean(preview));
    if (!start?.value || !until) {
      footer.textContent = input.value ? display(input.value) : active.name;
      return;
    }
    if (view === 'days') {
      for (const b of grid.children) {
        if (b.classList.contains('date-muted')) continue;
        const day = b.dataset.day;
        b.classList.toggle('date-range', day >= start.value && day <= until);
        b.classList.toggle('date-first', day === start.value);
        b.classList.toggle('date-last', day === until);
      }
    }
    const duration = (parse(until) - parse(start.value)) / 86400000;
    footer.textContent = compact(start.value) + ' – ' + compact(until);
    if (start.name === 'arrival')
      footer.textContent += ' · ' + duration + (duration === 1 ? ' night' : ' nights');
  }
  grid.addEventListener('pointerover', (event) => {
    if (view !== 'days' || active?.input.name !== 'departure' || event.pointerType === 'touch')
      return;
    const day = event.target.closest('button');
    if (day) paintRange(day.disabled ? null : day.dataset.day);
  });
  grid.addEventListener('pointerleave', () => {
    if (calendar.classList.contains('previewing')) paintRange();
  });

  function render(previewCursor = false) {
    const { input, min, max } = active;
    const year = parse(cursor).getUTCFullYear();
    const month = parse(cursor).getUTCMonth();
    const first = firstDay(year, month);
    const next = firstDay(year, month + 1);
    const block = 2000 + Math.floor((year - 2000) / 12) * 12;
    const days = view === 'days';
    const months = view === 'months';
    const unit = days ? 'month' : months ? 'year' : '12 years';
    const caption = days
      ? format(first, { month: 'long', year: 'numeric' })
      : months
        ? String(year)
        : block + ' – ' + Math.min(2099, block + 11);
    title.querySelector('span').textContent = caption;
    title.setAttribute(
      'aria-label',
      caption + (days ? ', choose month' : months ? ', choose year' : ', calendar days'),
    );
    const periodStart = days ? first : firstDay(months ? year : block, 0);
    const periodEnd = days ? next : firstDay(months ? year + 1 : block + 12, 0);
    for (const b of calendar.querySelectorAll('[data-step]')) {
      const prev = b.dataset.step === '-1';
      b.disabled = prev ? periodStart <= min : periodEnd > max;
      b.setAttribute('aria-label', (prev ? 'Previous ' : 'Next ') + unit);
    }
    grid.replaceChildren();
    grid.classList.toggle('date-overview', !days);
    calendar.querySelector('.date-week').hidden = !days;
    let focused;
    if (days) {
      const startIndex = parse(first).getUTCDay();
      const last = parse(add(next, -1)).getUTCDate();
      const count = Math.ceil((startIndex + last) / 7) * 7;
      for (let i = 0; i < count; i++) {
        const date = add(first, i - startIndex);
        const other = date < first || date >= next;
        const b = cell(
          parse(date).getUTCDate(),
          date,
          full(date),
          other || date < min || date > max,
        );
        if (other) {
          b.className = 'date-muted';
          continue;
        }
        if (date === today) b.setAttribute('aria-current', 'date');
        if (date === cursor) focused = b;
        if (date === input.value) b.setAttribute('aria-pressed', 'true');
      }
    } else {
      for (let i = 0; i < 12; i++) {
        const date = months ? firstDay(year, i) : firstDay(block + i, 0);
        const after = months ? firstDay(year, i + 1) : firstDay(block + i + 1, 0);
        const label = months ? format(date, { month: 'short' }) : String(block + i);
        const b = cell(
          label,
          date,
          months ? format(date, { month: 'long', year: 'numeric' }) : label,
          after <= min || date > max,
        );
        if (date <= cursor && cursor < after) focused = b;
        if (date <= input.value && input.value < after) b.setAttribute('aria-pressed', 'true');
      }
    }
    paintRange(previewCursor ? cursor : null);
    jumpToday.disabled = today < min || today > max;
    place();
    if (focused && !focused.disabled) {
      focused.tabIndex = 0;
      focused.focus({ preventScroll: true });
      if (calendar.scrollHeight > calendar.clientHeight)
        calendar.scrollTop = Math.max(0, focused.offsetTop - calendar.clientHeight / 2);
    }
  }

  function move(offset, previewCursor = false) {
    const d = parse(cursor);
    const first = firstDay(d.getUTCFullYear(), d.getUTCMonth() + offset);
    const last = add(firstDay(d.getUTCFullYear(), d.getUTCMonth() + offset + 1), -1);
    const target = add(first, d.getUTCDate() - 1);
    cursor = bound(target > last ? last : target, active.min, active.max);
    render(previewCursor);
  }

  calendar.addEventListener('click', (event) => {
    const b = event.target.closest('button');
    if (!b || b.disabled || !active) return;
    if (b === jumpToday) return choose(today);
    if (b.dataset.step)
      return move(Number(b.dataset.step) * (view === 'days' ? 1 : view === 'months' ? 12 : 144));
    if (b === title) view = view === 'days' ? 'months' : view === 'months' ? 'years' : 'days';
    else if (view === 'days') return choose(b.dataset.day);
    else {
      cursor = bound(b.dataset.day, active.min, active.max);
      view = view === 'years' ? 'months' : 'days';
    }
    render();
  });
  calendar.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      close(true);
      return;
    }
    // The popup lives at the end of body. Return Tab to the form at either edge.
    if (event.key === 'Tab') {
      const stops = [...calendar.querySelectorAll('button:enabled:not([tabindex="-1"])')];
      if (event.target === (event.shiftKey ? stops[0] : stops.at(-1))) close(true);
      return;
    }
    if (!event.target.dataset.day) return;
    const stride = view === 'days' ? 7 : 3;
    const delta = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -stride, ArrowDown: stride };
    if (event.key === 'PageUp' || event.key === 'PageDown') {
      event.preventDefault();
      return move(
        (event.key === 'PageUp' ? -1 : 1) *
          (view === 'days' ? (event.shiftKey ? 12 : 1) : view === 'months' ? 12 : 144),
        true,
      );
    }
    if (!Object.hasOwn(delta, event.key)) return;
    event.preventDefault();
    if (view !== 'days') return move(delta[event.key] * (view === 'months' ? 1 : 12));
    cursor = bound(add(cursor, delta[event.key]), active.min, active.max);
    render(true);
  });

  for (const input of inputs) {
    const picker = input.closest('.picker');
    const label = input.closest('label');
    const name =
      input.getAttribute('aria-label') ||
      (picker?.querySelector('span') || label)?.firstChild.textContent.trim() ||
      input.name;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'choice date-trigger';
    button.setAttribute('aria-controls', calendar.id);
    button.setAttribute('aria-haspopup', 'dialog');
    button.setAttribute('aria-expanded', 'false');
    const text = document.createElement('span');
    text.className = 'choice-value';
    if (picker) picker.querySelector('strong').remove();
    else button.innerHTML = '<i data-lucide="calendar-days"></i>';
    button.append(text);
    if (!picker) button.insertAdjacentHTML('beforeend', '<span class="choice-arrow"></span>');
    input.before(button);
    input.hidden = true;
    const fields = input.form.elements;
    const control = {
      button,
      input,
      name,
      text,
      anchor: picker || button,
      start: fields.arrival || fields.from,
      end: fields.departure || fields.to,
    };
    if (input.name === 'arrival') input.min = today;
    controls.set(input, control);
    button.addEventListener('click', () => open(control));
    button.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        open(control);
      }
    });
    input.addEventListener('change', () => sync(input));
    input.form.addEventListener('reset', () => requestAnimationFrame(() => sync(input)));
  }
  window.lucide?.createIcons();
  inputs.forEach(sync);
  window.addEventListener('pageshow', () => inputs.forEach(sync));
  function outside(event) {
    if (active && !calendar.contains(event.target) && !active.anchor.contains(event.target))
      close();
  }
  document.addEventListener('pointerdown', outside);
  document.addEventListener('focusin', outside);
  document.addEventListener('submit', () => close());
  window.addEventListener('pagehide', () => close());
  window.addEventListener('resize', () => place());
  window.addEventListener(
    'scroll',
    () => {
      if (!active) return;
      const rect = active.anchor.getBoundingClientRect();
      if (rect.bottom <= (header?.offsetHeight || 0) || rect.top >= window.innerHeight) close();
      else place();
    },
    { passive: true },
  );
})();
