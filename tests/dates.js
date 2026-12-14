// Optional DOM integration checks. Run with TEST_DATES=1 and jsdom on NODE_PATH
// via tests/check.py to use PHP-rendered pages from the disposable test database.
const { JSDOM } = require('jsdom');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const pages = JSON.parse(fs.readFileSync(0, 'utf8'));
const assets = ['lucide.min', 'app', 'dropdowns', 'dates', 'filters'].map((name) =>
  fs.readFileSync('public/assets/' + name + '.js', 'utf8'),
);

for (const [page, html] of Object.entries(pages)) {
  const dom = new JSDOM(html, { runScripts: 'outside-only', url: 'http://localhost/' });
  const { window } = dom;
  const doc = window.document;
  const get = (selector) => doc.querySelector(selector);
  const all = (selector) => [...doc.querySelectorAll(selector)];
  const field = (name) => get('input[name="' + name + '"]');
  const trigger = (name) => field(name).previousElementSibling;
  const day = (date) => get('[data-day="' + date + '"]');
  const key = (key) =>
    doc.activeElement.dispatchEvent(
      new window.KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }),
    );
  const requests = [];
  const errors = [];
  // jsdom has no layout engine. Simulate a field near the lower right edge.
  const mobile = page === 'home' || page === 'admin/reports';
  const width = mobile ? 390 : 1440;
  const height = mobile ? 760 : 900;
  Object.defineProperty(doc.documentElement, 'clientWidth', { value: width });
  window.innerHeight = height;
  window.scrollBy = ({ top }) => {
    window.scrollY += top;
  };
  window.addEventListener('error', (event) => errors.push(event.message));
  window.fetch = (url) => {
    requests.push(url);
    return new Promise(() => {});
  };
  doc.body.dataset.today = '2026-12-13';
  if (field('arrival')) {
    field('arrival').value = '2026-12-15';
    field('departure').value = '2026-12-16';
  }
  for (const script of assets) window.eval(script);
  if (page === 'admin/reservations&id=5') {
    const cancel = get('button[value="cancelled"]');
    const dialog = get('#confirmation');
    const keep = dialog.querySelector('[autofocus]');
    const submissions = [];
    let navigations = 0;
    window.history.back = () => navigations++;
    dialog.showModal = () => (dialog.open = true);
    dialog.close = () => (dialog.open = false);
    doc.addEventListener('submit', (event) => {
      if (!event.defaultPrevented) submissions.push(event.submitter.value);
      event.preventDefault();
    });
    cancel.click();
    assert.equal(dialog.open, true);
    assert.equal(keep.textContent, 'Keep Booking');
    keep.click();
    assert.equal(dialog.open, false);
    assert.deepEqual(submissions, []);
    cancel.click();
    dialog.querySelector('[data-accept]').click();
    assert.deepEqual(submissions, ['cancelled']);
    assert.equal(navigations, 0);
    console.log('PASS cancellation stays on the booking and submits only after approval');
  }
  if (page === 'rooms') {
    const toggle = get('[data-saved]');
    const hearts = all('[data-favorite]');
    const rows = all('.listing-row');
    assert.ok(hearts.length > 1 && !toggle.hidden);
    hearts[0].click();
    assert.equal(
      window.localStorage.getItem('aurelia.favorite.' + hearts[0].dataset.favorite),
      'yes',
    );
    assert.equal(toggle.querySelector('span').textContent, '1');
    toggle.click();
    assert.equal(new window.FormData(get('#filters')).get('saved'), '1');
    assert.deepEqual(
      rows.filter((r) => !r.hidden),
      [rows[0]],
    );
    assert.equal(get('.listing-photo a').href, get('.listing-row .btn.light').href);
    hearts[0].click();
    assert.equal(doc.activeElement, toggle);
    assert.ok(!get('[data-saved-empty]').hidden);
    toggle.click();
    assert.ok(rows.every((r) => !r.hidden));
    assert.ok(get('[data-saved-empty]').hidden);
    console.log('PASS saved rooms, filtered results, focus recovery and photo links');
  }
  if (get('[data-photo]')) {
    const photos = all('[data-photo]');
    photos[1].click();
    assert.equal(get('#preview').src, photos[1].querySelector('img').src);
    assert.equal(photos[1].getAttribute('aria-pressed'), 'true');
    assert.equal(photos[0].getAttribute('aria-pressed'), 'false');
    console.log('PASS gallery preview and thumbnail selection');
  }
  for (const button of all('button.choice:not(.date-trigger)')) {
    const anchor = button.closest('.picker') || button;
    const list = doc.getElementById(button.getAttribute('aria-controls'));
    Object.defineProperty(list, 'offsetHeight', { value: 200 });
    for (const top of [110, height - 110]) {
      anchor.getBoundingClientRect = () => ({ left: 20, width: 160, top, bottom: top + 46 });
      button.click();
      assert.equal(window.scrollY, 0);
      assert.equal(parseFloat(list.style.top), top === 110 ? top + 54 : top - 208);
      key('Escape');
      assert.ok(list.hidden);
    }
  }
  const calendar = get('#hotel-calendar');
  Object.defineProperty(calendar, 'offsetWidth', { value: 354 });
  Object.defineProperty(calendar, 'offsetHeight', { value: 414 });
  for (const b of all('.date-trigger')) {
    const anchor = b.closest('.picker') || b;
    anchor.getBoundingClientRect = () => ({
      left: width - 180,
      top: height - 110 - window.scrollY,
      bottom: height - 50 - window.scrollY,
    });
  }
  function checkPosition() {
    assert.equal(window.scrollY, 0);
    assert.equal(parseFloat(calendar.style.top) + calendar.offsetHeight, height - 110 - 8);
    assert.ok(parseFloat(calendar.style.left) + calendar.offsetWidth <= width);
    assert.ok(parseFloat(calendar.style.top) + calendar.offsetHeight - window.scrollY <= height);
  }
  assert.ok(calendar.hidden);
  assert.equal(all('.date-trigger').length, all('input[type=date]').length);
  if (field('arrival')) {
    trigger('arrival').click();
    checkPosition();
    assert.ok(!calendar.hidden);
    assert.ok(day('2026-12-12').disabled);
    assert.equal(day('2026-12-13').getAttribute('aria-current'), 'date');
    assert.equal(day('2026-12-15').getAttribute('aria-pressed'), 'true');
    assert.ok(day('2026-12-16').classList.contains('date-last'));
    day('2026-12-20').click();
    assert.equal(field('departure').value, '2026-12-21');
    assert.equal(trigger('departure').textContent, 'Dec 21, 2026');
    assert.equal(field('departure').max, '2027-03-20');
    assert.equal(doc.activeElement, trigger('arrival'));
    trigger('departure').click();
    assert.ok(day('2026-12-20').disabled);
    day('2026-12-26').dispatchEvent(new window.Event('pointerover', { bubbles: true }));
    assert.ok(day('2026-12-26').classList.contains('date-last'));
    assert.ok(day('2026-12-23').classList.contains('date-range'));
    assert.match(get('.date-foot span').textContent, /6 nights/);
    assert.equal(field('departure').value, '2026-12-21');
    get('.date-grid').dispatchEvent(new window.Event('pointerleave'));
    assert.match(get('.date-foot span').textContent, /1 night$/);
    assert.ok(day('2026-12-21').classList.contains('date-last'));
    get('[data-step="1"]').click();
    day('2027-01-06').click();
    const submission = new window.FormData(field('arrival').form);
    assert.equal(submission.get('arrival'), '2026-12-20');
    assert.equal(submission.get('departure'), '2027-01-06');
    if (page === 'booking') {
      assert.equal(requests.length, 2);
      assert.match(requests[0], /arrival=2026-12-20&departure=2026-12-21/);
      assert.match(requests[1], /arrival=2026-12-20&departure=2027-01-06/);
    }
    trigger('departure').click();
    assert.match(get('.date-foot span').textContent, /17 nights/);
    key('ArrowRight');
    assert.equal(doc.activeElement.dataset.day, '2027-01-07');
    assert.match(get('.date-foot span').textContent, /18 nights/);
    key('Escape');
    assert.ok(calendar.hidden);
    assert.equal(field('departure').value, '2027-01-06');
    trigger('arrival').click();
    get('.date-today').click();
    assert.equal(field('arrival').value, '2026-12-13');
    if (get('.picker select')) {
      trigger('arrival').click();
      get('.picker select').previousElementSibling.click();
      assert.ok(calendar.hidden);
      assert.ok(get('.choice-list:not([hidden])'));
    }
  } else {
    const name = field('from') ? 'from' : 'date';
    trigger(name).click();
    checkPosition();
    get('.date-title').click();
    get('.date-title').click();
    get('.date-grid [aria-label="2024"]').click();
    get('.date-grid [aria-label="February 2024"]').click();
    day('2024-02-29').click();
    assert.equal(field(name).value, '2024-02-29');
    if (name === 'from') {
      assert.equal(field('to').min, '2024-02-29');
      trigger('to').click();
      get('.date-title').click();
      get('.date-title').click();
      get('.date-grid [aria-label="2024"]').click();
      get('.date-grid [aria-label="February 2024"]').click();
      assert.ok(day('2024-02-28').disabled);
      day('2024-02-29').click();
      assert.equal(field('to').value, '2024-02-29');
    }
  }
  assert.deepEqual(errors, []);
  console.log('PASS date picker on ' + page);
  dom.window.close();
}
