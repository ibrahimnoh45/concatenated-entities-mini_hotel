'use strict';
const { describe, it } = require('node:test');
const assert = require('node:assert/strict');
const { loadApp, plain, TYPES, ROOMS } = require('./helpers/load-app');

const USER = { user_id: 5, full_name: 'Alice', username: 'alice', role: 'user' };
const ADMIN = { user_id: 1, full_name: 'Admin', username: 'admin', role: 'admin' };

describe('getData / saveData', () => {
  it('returns the default when nothing is stored', async () => {
    const app = await loadApp();
    assert.deepEqual(plain(app.call('getData', 'nothing', [])), []);
    assert.equal(app.call('getData', 'nothing', null), null);
  });

  it('round-trips values through localStorage', async () => {
    const app = await loadApp();
    app.call('saveData', 'prefs', { theme: 'dark' });
    assert.deepEqual(plain(app.call('getData', 'prefs', null)), { theme: 'dark' });
  });

  it('prefers the data loaded from the database over localStorage', async () => {
    const app = await loadApp({ localStorage: { hotel_rooms: [{ room_id: 99 }] } });
    app.setData({ rooms: ROOMS });
    assert.equal(plain(app.call('getData', 'hotel_rooms', [])).length, ROOMS.length);
  });

  it('falls back to localStorage while the database data has not loaded', async () => {
    const app = await loadApp({ localStorage: { bookings: [{ booking_id: 1 }] } });
    assert.deepEqual(plain(app.call('getData', 'bookings', [])), [{ booking_id: 1 }]);
  });
});

describe('session helpers', () => {
  it('CurrentCustomer returns null when nobody is logged in', async () => {
    const app = await loadApp();
    assert.equal(app.call('CurrentCustomer'), null);
  });

  it('requireLogin redirects guests to index.html', async () => {
    const app = await loadApp();
    assert.equal(app.call('requireLogin'), false);
    assert.equal(app.location.href, 'index.html');
  });

  it('requireLogin lets a logged-in user through without redirecting', async () => {
    const app = await loadApp({ localStorage: { CurrentCustomer: USER } });
    app.location.href = '';
    assert.equal(app.call('requireLogin'), true);
    assert.equal(app.location.href, '');
  });

  it('requireAdmin sends regular users to rooms.html', async () => {
    const app = await loadApp({ localStorage: { CurrentCustomer: USER } });
    assert.equal(app.call('requireAdmin'), false);
    assert.equal(app.location.href, 'rooms.html');
  });

  it('requireAdmin sends guests away too', async () => {
    const app = await loadApp();
    assert.equal(app.call('requireAdmin'), false);
    assert.equal(app.location.href, 'rooms.html');
  });

  it('requireAdmin allows admins', async () => {
    const app = await loadApp({ localStorage: { CurrentCustomer: ADMIN } });
    app.location.href = '';
    assert.equal(app.call('requireAdmin'), true);
    assert.equal(app.location.href, '');
  });

  it('logout clears the stored user and returns to index.html', async () => {
    const app = await loadApp({ localStorage: { CurrentCustomer: USER } });
    app.call('logout');
    assert.equal(app.localStorage.getItem('CurrentCustomer'), null);
    assert.equal(app.location.href, 'index.html');
  });
});

describe('escapeHtml', () => {
  const cases = [
    ['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;'],
    ['Tom & Jerry', 'Tom &amp; Jerry'],
    ['say "hi"', 'say &quot;hi&quot;'],
    ["it's", 'it&#39;s'],
    ['plain text', 'plain text'],
    ['<img src=x onerror="a()">', '&lt;img src=x onerror=&quot;a()&quot;&gt;'],
  ];
  for (const [input, expected] of cases) {
    it(`escapes ${JSON.stringify(input)}`, async () => {
      const app = await loadApp();
      assert.equal(app.call('escapeHtml', input), expected);
    });
  }

  it('turns null/undefined into an empty string and stringifies numbers', async () => {
    const app = await loadApp();
    assert.equal(app.call('escapeHtml', null), '');
    assert.equal(app.call('escapeHtml', undefined), '');
    assert.equal(app.call('escapeHtml', 42), '42');
  });
});

describe('showMessage', () => {
  it('sets text and css class', async () => {
    const app = await loadApp();
    app.addElement('msg');
    app.call('showMessage', 'msg', 'Saved', 'success');
    assert.equal(app.el('msg').textContent, 'Saved');
    assert.equal(app.el('msg').className, 'message success');
  });

  it('works without a type', async () => {
    const app = await loadApp();
    app.addElement('msg');
    app.call('showMessage', 'msg', 'Hello');
    assert.equal(app.el('msg').className, 'message ');
  });

  it('does nothing (and does not throw) when the element is missing', async () => {
    const app = await loadApp();
    assert.doesNotThrow(() => app.call('showMessage', 'nope', 'x', 'error'));
  });

  it('uses textContent, so markup in a message is not interpreted', async () => {
    const app = await loadApp();
    app.addElement('msg');
    app.call('showMessage', 'msg', '<b>x</b>', 'error');
    assert.equal(app.el('msg').innerHTML, '');
    assert.equal(app.el('msg').textContent, '<b>x</b>');
  });
});

describe('lookups', () => {
  it('getRoomType finds a type by number or numeric string', async () => {
    const app = await loadApp();
    app.setData({ types: TYPES });
    assert.equal(plain(app.call('getRoomType', 2)).type_name, 'Suite');
    assert.equal(plain(app.call('getRoomType', '1')).type_name, 'Single');
    assert.equal(app.call('getRoomType', 99), undefined);
  });

  it('getRoom finds a room by number or numeric string', async () => {
    const app = await loadApp();
    app.setData({ rooms: ROOMS });
    assert.equal(plain(app.call('getRoom', 3)).room_number, '201');
    assert.equal(plain(app.call('getRoom', '4')).room_number, '202');
    assert.equal(app.call('getRoom', 99), undefined);
  });
});

describe('getDateNights', () => {
  const cases = [
    ['2027-03-10', '2027-03-13', 3, 'normal stay'],
    ['2027-03-10', '2027-03-10', 0, 'same day'],
    ['2027-03-13', '2027-03-10', -3, 'reversed range is negative'],
    ['2027-02-28', '2027-03-01', 1, 'non-leap February'],
    ['2028-02-28', '2028-03-01', 2, 'leap February'],
    ['2026-12-31', '2027-01-01', 1, 'year boundary'],
    ['2026-03-07', '2026-03-09', 2, 'spans a US daylight-saving change'],
    ['2027-01-01', '2028-01-01', 365, 'a full year'],
  ];
  for (const [start, end, nights, label] of cases) {
    it(`${label}: ${start} -> ${end} = ${nights}`, async () => {
      const app = await loadApp();
      assert.equal(app.call('getDateNights', start, end), nights);
    });
  }
});

describe('ValidDates', () => {
  it('accepts a range of at least one night', async () => {
    const app = await loadApp();
    assert.ok(app.call('ValidDates', '2027-03-10', '2027-03-11'));
  });
  it('rejects equal and reversed ranges', async () => {
    const app = await loadApp();
    assert.ok(!app.call('ValidDates', '2027-03-10', '2027-03-10'));
    assert.ok(!app.call('ValidDates', '2027-03-12', '2027-03-10'));
  });
  it('rejects empty values', async () => {
    const app = await loadApp();
    assert.ok(!app.call('ValidDates', '', '2027-03-10'));
    assert.ok(!app.call('ValidDates', '2027-03-10', ''));
    assert.ok(!app.call('ValidDates', '', ''));
  });
});

describe('roomsConflict', () => {
  const bookings = [
    { booking_id: 1, room_id: 1, check_in_d: '2027-03-10', check_out_d: '2027-03-15', status: 'reserved' },
    { booking_id: 2, room_id: 1, check_in_d: '2027-04-01', check_out_d: '2027-04-05', status: 'canceled' },
    { booking_id: 3, room_id: 2, check_in_d: '2027-03-10', check_out_d: '2027-03-15', status: 'confirmed' },
  ];
  const cases = [
    ['overlaps the start', '2027-03-08', '2027-03-11', true],
    ['overlaps the end', '2027-03-14', '2027-03-18', true],
    ['sits inside', '2027-03-11', '2027-03-13', true],
    ['surrounds', '2027-03-08', '2027-03-20', true],
    ['identical dates', '2027-03-10', '2027-03-15', true],
    ['starts on the existing check-out day (back to back)', '2027-03-15', '2027-03-17', false],
    ['ends on the existing check-in day (back to back)', '2027-03-05', '2027-03-10', false],
    ['completely before', '2027-02-01', '2027-02-05', false],
    ['overlaps only a canceled booking', '2027-04-02', '2027-04-04', false],
  ];
  for (const [label, start, end, expected] of cases) {
    it(`room 1: ${label} -> ${expected}`, async () => {
      const app = await loadApp();
      app.setData({ bookings });
      assert.equal(app.call('roomsConflict', 1, start, end), expected);
    });
  }

  it('ignores other rooms', async () => {
    const app = await loadApp();
    app.setData({ bookings: [bookings[2]] });
    assert.equal(app.call('roomsConflict', 1, '2027-03-10', '2027-03-15'), false);
  });

  it('accepts a numeric string room id', async () => {
    const app = await loadApp();
    app.setData({ bookings });
    assert.equal(app.call('roomsConflict', '1', '2027-03-11', '2027-03-12'), true);
  });

  it('ignores the booking being edited', async () => {
    const app = await loadApp();
    app.setData({ bookings });
    assert.equal(app.call('roomsConflict', 1, '2027-03-11', '2027-03-12', 1), false);
    assert.equal(app.call('roomsConflict', 1, '2027-03-11', '2027-03-12', '1'), false);
  });
});

describe('isBookableRoom', () => {
  for (const [status, expected] of [
    ['available', true], ['reserved', true], ['occupied', true],
    ['maintenance', false], ['canceled', false], ['', false],
  ]) {
    it(`status "${status}" -> ${expected}`, async () => {
      const app = await loadApp();
      assert.equal(app.call('isBookableRoom', { status }), expected);
    });
  }
});

describe('formatDate / formatRanges', () => {
  it('formats an ISO date for display', async () => {
    const app = await loadApp();
    assert.equal(app.call('formatDate', '2027-03-15'), '15 Mar 2027');
  });

  it('formats and joins several ranges', async () => {
    const app = await loadApp();
    const text = app.call('formatRanges', [
      { check_in_d: '2027-03-10', check_out_d: '2027-03-15' },
      { check_in_d: '2027-04-01', check_out_d: '2027-04-05' },
    ]);
    assert.equal(text, '10 Mar 2027 to 15 Mar 2027, 1 Apr 2027 to 5 Apr 2027');
  });

  it('returns an empty string for no ranges', async () => {
    const app = await loadApp();
    assert.equal(app.call('formatRanges', []), '');
  });
});

describe('selectedRoomConflicts', () => {
  it('returns only the booked ranges that overlap the chosen dates', async () => {
    const app = await loadApp();
    app.run(`roomBookedRanges = [
      { check_in_d: '2027-03-10', check_out_d: '2027-03-15' },
      { check_in_d: '2027-05-01', check_out_d: '2027-05-03' }];`);
    const hits = plain(app.call('selectedRoomConflicts', '2027-03-14', '2027-03-16'));
    assert.deepEqual(hits, [{ check_in_d: '2027-03-10', check_out_d: '2027-03-15' }]);
  });

  it('treats back-to-back dates as free', async () => {
    const app = await loadApp();
    app.run(`roomBookedRanges = [{ check_in_d: '2027-03-10', check_out_d: '2027-03-15' }];`);
    assert.deepEqual(plain(app.call('selectedRoomConflicts', '2027-03-15', '2027-03-17')), []);
  });

  it('returns nothing for invalid dates', async () => {
    const app = await loadApp();
    app.run(`roomBookedRanges = [{ check_in_d: '2027-03-10', check_out_d: '2027-03-15' }];`);
    assert.deepEqual(plain(app.call('selectedRoomConflicts', '', '')), []);
    assert.deepEqual(plain(app.call('selectedRoomConflicts', '2027-03-12', '2027-03-11')), []);
  });
});
