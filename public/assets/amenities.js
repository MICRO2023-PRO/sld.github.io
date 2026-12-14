const amenities = document.querySelector('[data-amenities-carousel]');

if (amenities) {
  const track = amenities.querySelector('#amenities-track');
  const viewport = track.parentElement;
  const cards = [...track.children];
  const controls = amenities.querySelector('[data-amenities-controls]');
  const previous = controls.querySelector('[data-amenities-previous]');
  const next = controls.querySelector('[data-amenities-next]');
  const rotation = controls.querySelector('[data-amenities-rotation]');
  const range = controls.querySelector('[data-amenities-range]');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  let paused = reducedMotion.matches;
  let inView = false;
  const pixelsPerSecond = 26;
  let touchStart;
  let frame;
  let lastTime;
  let step;
  let visible;
  let progress = 0;
  let manual;
  let lastLabel;

  function paint() {
    // Move an entire card offscreen before recycling it, keeping the fractional offset.
    while (progress >= 1) {
      track.append(track.firstElementChild);
      progress -= 1;
    }
    while (progress < 0) {
      track.prepend(track.lastElementChild);
      progress += 1;
    }
    track.style.transform = `translate3d(${-progress * step}px, 0, 0)`;
    const leading = cards.indexOf(track.firstElementChild);
    const first = (leading + Math.round(progress)) % cards.length;
    const label = leading + '-' + first + '-' + visible;
    if (label === lastLabel) return;
    lastLabel = label;
    const numbers = [];
    cards.forEach((card, index) => {
      const offset = (index - first + cards.length) % cards.length;
      // Keep links on both partially visible edge cards clickable.
      card.inert = (index - leading + cards.length) % cards.length > visible;
      const link = card.querySelector('a');
      if (link) link.tabIndex = offset < visible ? 0 : -1;
      if (offset < visible) numbers[offset] = index + 1;
    });
    let text = String(numbers[0]);
    if (first + visible > cards.length) text = numbers.join(', ');
    else if (visible > 1) text += '–' + numbers.at(-1);
    range.textContent = text + ' of ' + cards.length;
  }

  function tick(time) {
    const elapsed = Math.min(time - (lastTime ?? time), 50);
    lastTime = time;
    if (manual) {
      manual.elapsed += elapsed;
      const fraction = Math.min(manual.elapsed / 900, 1);
      const eased = fraction * fraction * (3 - 2 * fraction);
      progress += (eased - manual.previous) * manual.distance;
      manual.previous = eased;
      if (fraction === 1) manual = null;
    } else {
      progress += pixelsPerSecond * elapsed / (1000 * step);
    }
    paint();
    frame = null;
    schedule();
  }

  function schedule() {
    const stopped = !step || !inView || document.hidden || touchStart ||
      (!manual && (paused || track.matches(':focus-within')));
    if (stopped) {
      cancelAnimationFrame(frame);
      frame = null;
      lastTime = null;
    } else if (!frame) {
      frame = requestAnimationFrame(tick);
    }
  }

  function move(direction) {
    const distance = Math.round(progress) + direction - progress;
    if (reducedMotion.matches) {
      progress += distance;
      paint();
    } else {
      manual = { distance, elapsed: 0, previous: 0 };
    }
    schedule();
  }

  function setPaused(value) {
    paused = value;
    if (paused) manual = null;
    rotation.dataset.rotationPaused = String(paused);
    rotation.setAttribute('aria-label', paused ? 'Start automatic rotation' : 'Pause automatic rotation');
    range.setAttribute('aria-live', paused ? 'polite' : 'off');
    schedule();
  }

  previous.addEventListener('click', () => move(-1));
  next.addEventListener('click', () => move(1));
  rotation.addEventListener('click', () => setPaused(!paused));
  track.addEventListener('keydown', (event) => {
    if (event.target !== track || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    event.preventDefault();
    move(event.key === 'ArrowRight' ? 1 : -1);
  });
  track.addEventListener('touchstart', (event) => {
    touchStart = event.touches[0];
    schedule();
  }, { passive: true });
  track.addEventListener('touchend', (event) => {
    if (!touchStart) return;
    const end = event.changedTouches[0];
    const dx = end.clientX - touchStart.clientX;
    const dy = end.clientY - touchStart.clientY;
    touchStart = null;
    if (Math.abs(dx) > Math.max(36, Math.abs(dy))) move(dx < 0 ? 1 : -1);
    else schedule();
  }, { passive: true });
  track.addEventListener('touchcancel', () => {
    touchStart = null;
    schedule();
  });
  track.addEventListener('focusin', schedule);
  track.addEventListener('focusout', () => queueMicrotask(schedule));
  document.addEventListener('visibilitychange', schedule);
  reducedMotion.addEventListener('change', (event) => {
    manual = null;
    setPaused(event.matches);
  });
  new ResizeObserver(() => {
    visible = Number(getComputedStyle(track).getPropertyValue('--visible-cards'));
    step = track.children[1].getBoundingClientRect().left -
      track.children[0].getBoundingClientRect().left;
    paint();
    schedule();
  }).observe(track);
  new IntersectionObserver(([entry]) => {
    inView = entry.isIntersecting;
    schedule();
  }).observe(viewport);

  track.dataset.ready = '';
  controls.hidden = false;
  setPaused(paused);
}
