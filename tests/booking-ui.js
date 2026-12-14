// Run with node --test tests/booking-ui.js. PHP/SQL behavior is covered by check.py.
const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const flush = () => new Promise((resolve) => setImmediate(resolve));

test('booking details reject invalid counts, recover and ignore outdated prices', async () => {
  const pending = [];
  const next = { disabled: false },
    back = {},
    label = { dataset: { stock: 2 } };
  const picker = { querySelector: () => null };
  const qty = {
    value: '3',
    closest: () => picker,
    dispatchEvent: () => form.change({ target: qty }),
  };
  const listen = function (name, callback) {
    this[name] = callback;
  };
  const form = {
    elements: {
      qty,
      people: { value: '1' },
      arrival: { value: '2026-12-15' },
      departure: { value: '2026-12-16' },
      category_id: { name: 'category_id', value: '2' },
    },
    querySelector: (key) => (key === '[data-continue]' ? next : back),
    querySelectorAll: () => [label],
    addEventListener: listen,
  };
  const quote = {
    closest: () => form,
    addEventListener: listen,
    setAttribute() {},
    removeAttribute() {},
    querySelector: () => ({ dataset: { availability: '{"2":"1 available"}' } }),
  };
  const page = {
    document: { querySelector: () => quote, querySelectorAll: () => [], addEventListener() {} },
    window: { addEventListener() {} },
    lucide: { createIcons() {} },
    URLSearchParams,
    Event,
    fetch: (url) => new Promise((resolve, reject) => pending.push({ url, resolve, reject })),
  };
  vm.runInNewContext(readFileSync(require.resolve('../public/assets/app.js'), 'utf8'), page);
  function reply(i, status, text) {
    pending[i].resolve(new Response(text, { status, headers: { 'X-Booking-Quote': '1' } }));
    return flush();
  }
  qty.dispatchEvent();
  assert.equal(next.disabled, true);
  await reply(0, 422, 'Estimated total');
  assert.equal(next.disabled, true);
  assert.equal(quote.innerHTML, 'Estimated total');
  assert.equal(label.textContent, '1 available');
  const submit = new Event('submit', { cancelable: true });
  form.submit(submit);
  assert.ok(submit.defaultPrevented);

  quote.click({
    target: {
      closest: (key) => (key === '[data-use-rooms]' ? { dataset: { useRooms: '1' } } : null),
    },
  });
  assert.equal(qty.value, '1');
  assert.match(pending[1].url, /people=1&qty=1/);
  await reply(1, 200, '₱10,413');
  assert.equal(quote.innerHTML, '₱10,413');
  assert.equal(next.disabled, false);

  qty.dispatchEvent();
  qty.value = '3';
  qty.dispatchEvent();
  await reply(3, 422, 'Only 2 rooms');
  await reply(2, 200, 'Old price');
  assert.equal(quote.innerHTML, 'Only 2 rooms');
  assert.equal(next.disabled, true);
  qty.value = '1';
  qty.dispatchEvent();
  pending[4].reject(new Error('Offline'));
  await flush();
  assert.match(quote.innerHTML, /Try again/);
  assert.equal(next.disabled, true);
  quote.click({ target: { closest: (key) => key === '[data-retry]' } });
  await reply(5, 200, '₱10,413');
  assert.equal(next.disabled, false);
  form.elements.people.value = '3';
  form.elements.departure.value = '2027-01-01';
  qty.value = '2';
  qty.dispatchEvent();
  assert.match(pending[6].url, /people=3&qty=2&arrival=2026-12-15&departure=2027-01-01/);
  assert.match(pending[6].url, /category_id=2/);
  await reply(6, 422, '₱300,935.70');
  assert.equal(next.disabled, true);
  assert.equal(quote.innerHTML, '₱300,935.70');
  form.elements.category_id.value = '1';
  form.change({ target: form.elements.category_id });
  assert.match(pending[7].url, /category_id=1/);
  await reply(7, 200, '₱199,496.70');
  assert.equal(quote.innerHTML, '₱199,496.70');
  assert.equal(next.disabled, false);
  assert.match(back.href, /p=rooms&people=3&qty=2/);
  form.elements.arrival.dispatchEvent = () => form.change({ target: qty });
  quote.click({
    target: {
      closest: (key) =>
        key === '[data-arrival]'
          ? { dataset: { arrival: '2026-12-16', departure: '2027-01-02' } }
          : null,
    },
  });
  assert.match(pending[8].url, /arrival=2026-12-16&departure=2027-01-02/);
  await reply(8, 200, 'Updated');
  assert.equal(quote.innerHTML, 'Updated');
});
