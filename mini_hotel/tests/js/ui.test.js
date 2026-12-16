'use strict';
const { describe, it } = require('node:test');
const assert = require('node:assert/strict');
const { loadApp, plain, ok, httpError, networkDown, router, TYPES, ROOMS } = require('./helpers/load-app');

const USER = { user_id: 5, full_name: 'Alice', username: 'alice', role: 'user' };
const ADMIN = { user_id: 1, full_name: 'Admin', username: 'admin', role: 'admin' };

const rowsOf = (table) => table.children.map((row) => row.innerHTML);

/* ------------------------------------------------------------------ login */
describe('login form', () => {
  const loginElements = {
    loginForm: {}, username: { value: '  alice  ' }, password: { value: ' secret ' }, loginMessage: {},
  };
  const submit = async (app) => {
    let prevented = false;
    await app.el('loginForm').listeners.submit[0]({ preventDefault: () => { prevented = true; } });
    return prevented;
  };

  it('posts trimmed username and untouched password to login.php', async () => {
    const app = await loadApp({ elements: loginElements });
    app.setFetch(async () => ok({ success: false, message: 'nope' }));
    assert.equal(await submit(app), true, 'default form submit must be prevented');
    const call = app.calls[0];
    assert.equal(call.url, 'login.php');
    assert.equal(call.init.method, 'POST');
    assert.equal(call.init.body.get('username'), 'alice');
    assert.equal(call.init.body.get('password'), ' secret ');
  });

  it('stores the user and sends a regular user to rooms.html', async () => {
    const app = await loadApp({ elements: loginElements });
    app.setFetch(async () => ok({ success: true, user: USER }));
    await submit(app);
    assert.deepEqual(JSON.parse(app.localStorage.getItem('CurrentCustomer')), USER);
    assert.equal(app.location.href, 'rooms.html');
  });

  it('sends an admin to admin.html', async () => {
    const app = await loadApp({ elements: loginElements });
    app.setFetch(async () => ok({ success: true, user: ADMIN }));
    await submit(app);
    assert.equal(app.location.href, 'admin.html');
  });

  it('shows the server message and stores nothing on failure', async () => {
    const app = await loadApp({ elements: loginElements });
    app.setFetch(async () => ok({ success: false, message: 'Invalid username or password.' }));
    await submit(app);
    assert.equal(app.el('loginMessage').textContent, 'Invalid username or password.');
    assert.equal(app.el('loginMessage').className, 'message error');
    assert.equal(app.localStorage.getItem('CurrentCustomer'), null);
    assert.equal(app.location.href, '');
  });

  it('shows a generic error when the request itself fails', async () => {
    const app = await loadApp({ elements: loginElements });
    app.setFetch(networkDown);
    await submit(app);
    assert.equal(app.el('loginMessage').textContent, 'invalid input.');
  });
});

/* ------------------------------------------------------------ room search */
describe('RoomTypeOptions', () => {
  it('lists every type, with an "All types" entry when requested', async () => {
    const app = await loadApp();
    app.setData({ types: TYPES });
    const select = app.addElement('roomType');
    app.call('RoomTypeOptions', 'roomType', true);
    assert.equal(select.innerHTML, '<option value="">All types</option>');
    assert.deepEqual(select.children.map((o) => o.textContent), ['Single', 'Suite']);
    assert.deepEqual(select.children.map((o) => o.value), [1, 2]);
  });

  it('omits "All types" when not requested and tolerates a missing select', async () => {
    const app = await loadApp();
    app.setData({ types: TYPES });
    const select = app.addElement('addRoomType');
    app.call('RoomTypeOptions', 'addRoomType', false);
    assert.equal(select.innerHTML, '');
    assert.equal(select.children.length, 2);
    assert.doesNotThrow(() => app.call('RoomTypeOptions', 'missing', true));
  });
});

describe('showRooms', () => {
  async function setup(filters = {}) {
    const app = await loadApp({ localStorage: { CurrentCustomer: USER } });
    app.setData({ rooms: ROOMS, types: TYPES });
    app.addElement('roomsTable');
    app.addElement('checkIn', { value: filters.checkIn || '' });
    app.addElement('checkOut', { value: filters.checkOut || '' });
    app.addElement('roomType', { value: filters.type || '' });
    app.addElement('maxPrice', { value: filters.maxPrice || '' });
    if (filters.busy) app.run(`busyRoomIds = ${JSON.stringify(filters.busy)};`);
    app.call('showRooms');
    return { app, rows: rowsOf(app.el('roomsTable')) };
  }
  const numbers = (rows) => rows.map((html) => (html.match(/<td>([^<]*)<\/td>/) || [])[1]);

  it('lists bookable rooms and hides rooms under maintenance', async () => {
    const { rows } = await setup();
    assert.deepEqual(numbers(rows), ['101', '201', '202']);
  });

  it('shows each room\'s own status when no dates are chosen', async () => {
    const { rows } = await setup();
    assert.match(rows[1], /<td>reserved<\/td>/);
    assert.match(rows[2], /<td>occupied<\/td>/);
  });

  it('formats the nightly price with two decimals and the currency', async () => {
    const { rows } = await setup();
    assert.match(rows[0], /40\.00 JOD/);
    assert.match(rows[1], /120\.00 JOD/);
  });

  it('filters by room type', async () => {
    const { rows } = await setup({ type: '2' });
    assert.deepEqual(numbers(rows), ['201', '202']);
  });

  it('filters by max price (inclusive)', async () => {
    assert.deepEqual(numbers((await setup({ maxPrice: '40' })).rows), ['101']);
    assert.deepEqual(numbers((await setup({ maxPrice: '120' })).rows), ['101', '201', '202']);
  });

  it('treats a max price of 0 as a real filter, not "no filter"', async () => {
    const { app } = await setup({ maxPrice: '0' });
    assert.match(app.el('roomsTable').innerHTML, /No available rooms found/);
  });

  it('hides rooms that are busy on the chosen dates and shows "available"', async () => {
    const { rows } = await setup({ checkIn: '2027-03-10', checkOut: '2027-03-12', busy: [1, 4] });
    assert.deepEqual(numbers(rows), ['201']);
    assert.match(rows[0], /<td>available<\/td>/);
  });

  it('ignores busy rooms when the dates are invalid', async () => {
    const { rows } = await setup({ checkIn: '2027-03-12', checkOut: '2027-03-10', busy: [1] });
    assert.deepEqual(numbers(rows), ['101', '201', '202']);
  });

  it('shows an empty-state row when nothing matches', async () => {
    const { app } = await setup({ type: '1', maxPrice: '10' });
    assert.match(app.el('roomsTable').innerHTML, /No available rooms found\./);
  });

  it('gives every row a Book button wired to the room id', async () => {
    const { rows } = await setup();
    assert.match(rows[0], /chooseRoom\(1\)/);
  });

  // Known problem: type_name and room_number are inserted into innerHTML unescaped
  // (other tables use escapeHtml). A type name like <img src=x onerror=...> is only 28
  // chars, so an admin account could inject script into every guest's room list.
  it('escapes the room type name (XSS)', { todo: 'known bug: showRooms does not call escapeHtml' }, async () => {
    const app = await loadApp({ localStorage: { CurrentCustomer: USER } });
    app.setData({
      rooms: [ROOMS[0]],
      types: [{ type_id: 1, type_name: '<img src=x onerror=alert(1)>', base_rate: 40, max_capacity: 1 }],
    });
    ['roomsTable', 'checkIn', 'checkOut', 'roomType', 'maxPrice'].forEach((id) => app.addElement(id));
    app.call('showRooms');
    assert.doesNotMatch(rowsOf(app.el('roomsTable'))[0], /<img/);
  });
});

describe('loadBusyRooms / searchRooms', () => {
  it('does not call the server for invalid dates and clears the list', async () => {
    const app = await loadApp();
    app.run('busyRoomIds = [9];');
    await app.call('loadBusyRooms', '2027-03-12', '2027-03-10');
    assert.equal(app.calls.length, 0);
    assert.deepEqual(app.get('busyRoomIds'), []);
  });

  it('requests busy rooms for the dates and stores numeric ids', async () => {
    const app = await loadApp();
    app.setFetch(async () => ok({ success: true, busy_room_ids: ['1', '4'] }));
    await app.call('loadBusyRooms', '2027-03-10', '2027-03-12');
    assert.equal(app.calls[0].url,
      'api.php?action=getBusyRooms&check_in_d=2027-03-10&check_out_d=2027-03-12');
    assert.deepEqual(app.get('busyRoomIds'), [1, 4]);
  });

  it('survives a network error', async () => {
    const app = await loadApp();
    app.setFetch(networkDown);
    await assert.doesNotReject(app.call('loadBusyRooms', '2027-03-10', '2027-03-12'));
    assert.deepEqual(app.get('busyRoomIds'), []);
  });

  it('searchRooms rejects a half-filled date range', async () => {
    const app = await loadApp({ localStorage: { CurrentCustomer: USER } });
    ['roomsTable', 'roomType', 'maxPrice', 'roomSearchMessage'].forEach((id) => app.addElement(id));
    app.addElement('checkIn', { value: '2027-03-10' });
    app.addElement('checkOut', { value: '' });
    await app.call('searchRooms');
    assert.equal(app.el('roomSearchMessage').className, 'message error');
    assert.equal(app.calls.length, 0);
  });

  it('searchRooms with no dates searches without hitting the server', async () => {
    const app = await loadApp({ localStorage: { CurrentCustomer: USER } });
    app.setData({ rooms: ROOMS, types: TYPES });
    ['roomsTable', 'roomSearchMessage'].forEach((id) => app.addElement(id));
    ['checkIn', 'checkOut', 'roomType', 'maxPrice'].forEach((id) => app.addElement(id, { value: '' }));
    await app.call('searchRooms');
    assert.equal(app.el('roomSearchMessage').textContent, 'Search completed.');
    assert.equal(app.calls.length, 0);
  });

  it('chooseRoom remembers the room and opens booking.html', async () => {
    const app = await loadApp();
    app.call('chooseRoom', 3);
    assert.equal(app.sessionStorage.getItem('selected_room_id'), '3');
    assert.equal(app.location.href, 'booking.html');
  });
});

/* ---------------------------------------------------------------- booking */
describe('changePrice', () => {
  async function setup(roomId, start, end) {
    const app = await loadApp();
    app.setData({ rooms: ROOMS, types: TYPES });
    app.addElement('bookingRoom', { value: String(roomId) });
    app.addElement('bookingCheckIn', { value: start });
    app.addElement('bookingCheckOut', { value: end });
    app.addElement('nightCount');
    app.addElement('totalPrice');
    app.call('changePrice');
    return app;
  }

  it('multiplies nights by the room type rate', async () => {
    const app = await setup(3, '2027-03-10', '2027-03-13');
    assert.equal(app.el('nightCount').textContent, 3);
    assert.equal(app.el('totalPrice').textContent, '360.00 JOD');
  });

  it('shows zero for invalid dates', async () => {
    const app = await setup(1, '2027-03-13', '2027-03-10');
    assert.equal(app.el('nightCount').textContent, 0);
    assert.equal(app.el('totalPrice').textContent, '0.00 JOD');
  });

  it('shows zero for an unknown room', async () => {
    const app = await setup(99, '2027-03-10', '2027-03-13');
    assert.equal(app.el('totalPrice').textContent, '0.00 JOD');
  });
});

describe('fillBookingRooms', () => {
  it('lists bookable rooms, flags busy ones and keeps the room chosen on the previous page', async () => {
    const app = await loadApp();
    app.setData({ rooms: ROOMS, types: TYPES });
    app.sessionStorage.setItem('selected_room_id', '3');
    app.run('busyRoomIds = [1];');
    const select = app.addElement('bookingRoom');
    app.call('fillBookingRooms');
    const labels = select.children.map((o) => o.textContent);
    assert.equal(labels.length, 3, 'maintenance room 102 is excluded');
    assert.match(labels[0], /^Room 101 - Single \(40 JOD\/night\) - booked for these dates$/);
    assert.equal(labels[1], 'Room 201 - Suite (120 JOD/night)');
    assert.equal(select.value, 3);
  });

  it('does not duplicate options when called twice', async () => {
    const app = await loadApp();
    app.setData({ rooms: ROOMS, types: TYPES });
    const select = app.addElement('bookingRoom');
    app.call('fillBookingRooms');
    app.call('fillBookingRooms');
    assert.equal(select.children.length, 3);
  });
});

describe('checkSelectedRoom', () => {
  async function setup(booked, start, end) {
    const app = await loadApp();
    app.addElement('bookingRoom', { value: '1' });
    app.addElement('bookingCheckIn', { value: start });
    app.addElement('bookingCheckOut', { value: end });
    app.addElement('bookingMessage');
    app.setFetch(async () => ok({ success: true, booked }));
    await app.call('checkSelectedRoom');
    return app;
  }
  const booked = [{ check_in_d: '2027-03-10', check_out_d: '2027-03-15' }];

  it('warns with an error when the chosen dates clash', async () => {
    const app = await setup(booked, '2027-03-12', '2027-03-14');
    assert.equal(app.el('bookingMessage').className, 'message error');
    assert.match(app.el('bookingMessage').textContent, /not available.*10 Mar 2027 to 15 Mar 2027/);
    assert.match(app.calls[0].url, /action=getRoomBookings&room_id=1$/);
  });

  it('only informs when the room has bookings but the dates are free', async () => {
    const app = await setup(booked, '2027-03-20', '2027-03-22');
    assert.equal(app.el('bookingMessage').className, 'message ');
    assert.match(app.el('bookingMessage').textContent, /already booked on: 10 Mar 2027 to 15 Mar 2027/);
  });

  it('clears the message when the room has no bookings', async () => {
    const app = await setup([], '2027-03-20', '2027-03-22');
    assert.equal(app.el('bookingMessage').textContent, '');
  });
});

/* --------------------------------------------------------- manage bookings */
describe('searchBookings', () => {
  const bookings = [
    { booking_id: 11, user_id: 5, room_id: 1, guest_name: 'Alice', check_in_d: '2027-03-10', check_out_d: '2027-03-12', total_price: 80, status: 'reserved' },
    { booking_id: 12, user_id: 6, room_id: 3, guest_name: 'Bob', check_in_d: '2027-04-01', check_out_d: '2027-04-03', total_price: 240, status: 'confirmed' },
    { booking_id: 13, user_id: 5, room_id: 4, guest_name: 'Alice', check_in_d: '2027-05-01', check_out_d: '2027-05-02', total_price: 120, status: 'canceled' },
  ];
  async function setup(user, text = '') {
    const app = await loadApp({ localStorage: { CurrentCustomer: user } });
    app.setData({ rooms: ROOMS, types: TYPES, bookings });
    app.addElement('bookingSearch', { value: text });
    app.addElement('bookingsTable');
    app.addElement('manageMessage');
    app.call('searchBookings');
    return { app, rows: rowsOf(app.el('bookingsTable')) };
  }
  const ids = (rows) => rows.map((html) => (html.match(/<td>(\d+)<\/td>/) || [])[1]);

  it('shows a regular user only their own bookings', async () => {
    const { rows } = await setup(USER);
    assert.deepEqual(ids(rows), ['11', '13']);
  });

  it('shows an admin every booking', async () => {
    const { rows } = await setup(ADMIN);
    assert.deepEqual(ids(rows), ['11', '12', '13']);
  });

  it('never leaks other guests\' bookings through the search box', async () => {
    const { app } = await setup(USER, 'bob');
    assert.match(app.el('bookingsTable').innerHTML, /No bookings found/);
  });

  it('searches by guest name (case-insensitive) and by booking id', async () => {
    assert.deepEqual(ids((await setup(ADMIN, 'BOB')).rows), ['12']);
    assert.deepEqual(ids((await setup(ADMIN, '13')).rows), ['13']);
  });

  it('reports how many bookings were found', async () => {
    const { app } = await setup(ADMIN);
    assert.equal(app.el('manageMessage').textContent, '3 booking(s) found.');
  });

  it('shows Edit and Cancel for an active booking', async () => {
    const { rows } = await setup(USER);
    assert.match(rows[0], /editBooking\(11\)/);
    assert.match(rows[0], /cancelBooking\(11\)/);
  });

  it('gives a user no actions on a canceled booking', async () => {
    const { rows } = await setup(USER);
    assert.match(rows[1], /<td>-<\/td>/);
    assert.doesNotMatch(rows[1], /editBooking|cancelBooking/);
  });

  it('lets an admin edit (but not re-cancel) a canceled booking', async () => {
    const { rows } = await setup(ADMIN);
    assert.match(rows[2], /editBooking\(13\)/);
    assert.doesNotMatch(rows[2], /cancelBooking\(13\)/);
  });

  it('shows the room number, price and handles an unknown room', async () => {
    const { rows } = await setup(USER);
    assert.match(rows[0], /<td>101<\/td>/);
    assert.match(rows[0], /80\.00 JOD/);
    const app = await loadApp({ localStorage: { CurrentCustomer: ADMIN } });
    app.setData({ rooms: [], types: TYPES, bookings: [bookings[0]] });
    ['bookingSearch', 'bookingsTable', 'manageMessage'].forEach((id) => app.addElement(id, { value: '' }));
    app.call('searchBookings');
    assert.match(rowsOf(app.el('bookingsTable'))[0], /<td>N\/A<\/td>/);
  });

  it('escapes the guest name', async () => {
    const app = await loadApp({ localStorage: { CurrentCustomer: ADMIN } });
    app.setData({ rooms: ROOMS, types: TYPES, bookings: [{ ...bookings[0], guest_name: '<script>x()</script>' }] });
    ['bookingSearch', 'bookingsTable', 'manageMessage'].forEach((id) => app.addElement(id, { value: '' }));
    app.call('searchBookings');
    assert.doesNotMatch(rowsOf(app.el('bookingsTable'))[0], /<script>/);
  });
});

describe('editBooking / closeEdit', () => {
  const bookings = [
    { booking_id: 11, user_id: 5, room_id: 1, check_in_d: '2027-03-10', check_out_d: '2027-03-12', status: 'reserved' },
    { booking_id: 12, user_id: 6, room_id: 3, check_in_d: '2027-04-01', check_out_d: '2027-04-03', status: 'confirmed' },
  ];
  async function setup(user) {
    const app = await loadApp({ localStorage: { CurrentCustomer: user } });
    app.setData({ bookings });
    ['editBookingId', 'editCheckIn', 'editCheckOut', 'editStatus'].forEach((id) => app.addElement(id));
    app.addElement('editPanel', { hidden: true });
    return app;
  }

  it('fills the edit form and opens the panel for the owner', async () => {
    const app = await setup(USER);
    app.call('editBooking', 11);
    assert.equal(app.el('editBookingId').value, 11);
    assert.equal(app.el('editCheckIn').value, '2027-03-10');
    assert.equal(app.el('editCheckOut').value, '2027-03-12');
    assert.equal(app.el('editStatus').value, 'reserved');
    assert.equal(app.el('editPanel').hidden, false);
  });

  it('refuses to open someone else\'s booking for a regular user', async () => {
    const app = await setup(USER);
    app.call('editBooking', 12);
    assert.equal(app.el('editPanel').hidden, true);
  });

  it('lets an admin open anyone\'s booking', async () => {
    const app = await setup(ADMIN);
    app.call('editBooking', 12);
    assert.equal(app.el('editPanel').hidden, false);
  });

  it('ignores unknown booking ids and closeEdit hides the panel', async () => {
    const app = await setup(ADMIN);
    app.call('editBooking', 999);
    assert.equal(app.el('editPanel').hidden, true);
    app.el('editPanel').hidden = false;
    app.call('closeEdit');
    assert.equal(app.el('editPanel').hidden, true);
  });
});

describe('cancelBooking', () => {
  async function setup(confirmAnswer, fetchImpl) {
    const app = await loadApp({ localStorage: { CurrentCustomer: USER }, confirm: () => confirmAnswer });
    app.addElement('manageMessage');
    app.setFetch(fetchImpl);
    return app;
  }

  it('does nothing when the user declines the confirmation', async () => {
    const app = await setup(false, networkDown);
    await app.call('cancelBooking', 7);
    assert.equal(app.calls.length, 0);
    assert.equal(app.confirms.length, 1);
  });

  it('posts the booking id, reloads bookings and reports success', async () => {
    const app = await setup(true, router([
      ['action=cancelBooking', ok({ success: true })],
      ['action=getBookings', ok({ success: true, bookings: [] })],
    ]));
    await app.call('cancelBooking', 7);
    assert.equal(app.calls[0].url, 'api.php?action=cancelBooking');
    assert.equal(app.calls[0].init.method, 'POST');
    assert.equal(app.calls[0].init.body.get('booking_id'), '7');
    assert.ok(app.calls.some((c) => c.url.includes('action=getBookings')), 'bookings are reloaded');
    assert.equal(app.el('manageMessage').textContent, 'Booking canceled.');
    assert.equal(app.el('manageMessage').className, 'message success');
  });

  it('shows the server error message', async () => {
    const app = await setup(true, async () => ok({ success: false, message: 'You can only cancel your own bookings.' }));
    await app.call('cancelBooking', 7);
    assert.equal(app.el('manageMessage').textContent, 'You can only cancel your own bookings.');
    assert.equal(app.el('manageMessage').className, 'message error');
  });

  it('shows a friendly error when the server is unreachable', async () => {
    const app = await setup(true, networkDown);
    await app.call('cancelBooking', 7);
    assert.match(app.el('manageMessage').textContent, /Could not reach the server/);
  });
});

/* ------------------------------------------------------------------ data */
describe('data loading', () => {
  it('reloadRoomData converts ids, floors and prices to numbers', async () => {
    const app = await loadApp();
    app.setFetch(async () => ok({
      success: true,
      rooms: [{ room_id: '1', type_id: '2', room_number: '101', floor: '3', status: 'available' }],
      room_types: [{ type_id: '2', type_name: 'Suite', base_rate: '120.50', max_capacity: '4' }],
    }));
    await app.call('reloadRoomData');
    assert.deepEqual(app.get('databaseData.hotel_rooms'),
      [{ room_id: 1, type_id: 2, room_number: '101', floor: 3, status: 'available' }]);
    assert.deepEqual(app.get('databaseData.room_types'),
      [{ type_id: 2, type_name: 'Suite', base_rate: 120.5, max_capacity: 4 }]);
  });

  it('reloadRoomData rejects when the API reports failure', async () => {
    const app = await loadApp();
    app.setFetch(async () => ok({ success: false, message: 'boom' }));
    await assert.rejects(app.call('reloadRoomData'), /boom/);
  });

  it('loadBookings converts ids and prices to numbers', async () => {
    const app = await loadApp();
    app.setFetch(async () => ok({ success: true, bookings: [
      { booking_id: '9', user_id: '5', room_id: '1', total_price: '80.00', status: 'reserved' }] }));
    await app.call('loadBookings');
    assert.deepEqual(app.get('databaseData.bookings'),
      [{ booking_id: 9, user_id: 5, room_id: 1, total_price: 80, status: 'reserved' }]);
  });

  it('loadBookings reports an error when the server says no', async () => {
    const app = await loadApp();
    app.addElement('manageMessage');
    app.setFetch(async () => httpError(401));
    await app.call('loadBookings');
    assert.equal(app.el('manageMessage').textContent, 'Could not load bookings.');
    assert.equal(app.get('databaseData.bookings'), null);
  });

  it('adminPost sends every field as form data to the named action', async () => {
    const app = await loadApp();
    app.setFetch(async () => ok({ success: true, room_id: 4 }));
    const result = await app.call('adminPost', 'addRoom', { room_number: '301', floor: 3 });
    assert.deepEqual(plain(result), { success: true, room_id: 4 });
    assert.equal(app.calls[0].url, 'api.php?action=addRoom');
    assert.equal(app.calls[0].init.method, 'POST');
    assert.equal(app.calls[0].init.body.get('room_number'), '301');
    assert.equal(app.calls[0].init.body.get('floor'), '3');
  });
});

/* ------------------------------------------------------------------ admin */
describe('AdminPage', () => {
  it('shows the headline counts and escapes names', async () => {
    const app = await loadApp({ localStorage: { CurrentCustomer: ADMIN } });
    app.setData({
      rooms: [...ROOMS, { room_id: 5, type_id: 1, room_number: '<b>9</b>', floor: 0, status: 'available' }],
      types: TYPES,
      bookings: [{ booking_id: 1 }, { booking_id: 2 }],
    });
    ['totalRooms', 'freeRooms', 'occupiedRooms', 'totalBookings', 'adminRoomsTable', 'typesTable',
      'addRoomType', 'editRoomType'].forEach((id) => app.addElement(id));
    app.call('AdminPage');
    assert.equal(app.el('totalRooms').textContent, 5);
    assert.equal(app.el('freeRooms').textContent, 3, 'available + reserved');
    assert.equal(app.el('occupiedRooms').textContent, 1);
    assert.equal(app.el('totalBookings').textContent, 2);
    assert.equal(app.el('adminRoomsTable').children.length, 5);
    assert.equal(app.el('typesTable').children.length, 2);
    assert.match(app.el('adminRoomsTable').children[4].innerHTML, /&lt;b&gt;9&lt;\/b&gt;/);
    assert.equal(app.el('addRoomType').children.length, 2);
  });
});

describe('loadRoom / closeRoomEdit / loadType', () => {
  async function setup() {
    const app = await loadApp({ localStorage: { CurrentCustomer: ADMIN } });
    app.setData({ rooms: ROOMS, types: TYPES });
    ['editRoomId', 'editRoomTitle', 'editRoomNumber', 'editRoomFloor', 'editRoomType', 'editRoomStatus',
      'editRoomMessage', 'editTypeId', 'typeName', 'baseRate', 'maxCapacity'].forEach((id) => app.addElement(id));
    app.addElement('editRoomPanel');
    app.addElement('editRoomForm');
    app.addElement('typeForm', { offsetTop: 500 });
    return app;
  }

  it('loadRoom fills the form and opens the panel', async () => {
    const app = await setup();
    app.call('loadRoom', 1);
    assert.equal(app.el('editRoomId').value, 1);
    assert.equal(app.el('editRoomTitle').textContent, 'Edit Room 101');
    assert.equal(app.el('editRoomNumber').value, '101');
    assert.equal(app.el('editRoomFloor').value, 1);
    assert.equal(app.el('editRoomType').value, 1);
    assert.equal(app.el('editRoomPanel').style.display, 'block');
  });

  it('loadRoom shows maintenance as maintenance and any other status as available', async () => {
    const app = await setup();
    app.call('loadRoom', 2);
    assert.equal(app.el('editRoomStatus').value, 'maintenance');
    app.call('loadRoom', 4); // occupied is computed from bookings, so admins edit it as "available"
    assert.equal(app.el('editRoomStatus').value, 'available');
  });

  it('loadRoom ignores unknown rooms', async () => {
    const app = await setup();
    app.call('loadRoom', 999);
    assert.equal(app.el('editRoomPanel').style.display, undefined);
  });

  it('closeRoomEdit hides the panel and clears the id and message', async () => {
    const app = await setup();
    app.call('loadRoom', 1);
    app.call('closeRoomEdit');
    assert.equal(app.el('editRoomPanel').style.display, 'none');
    assert.equal(app.el('editRoomId').value, '');
    assert.equal(app.el('editRoomMessage').textContent, '');
  });

  it('loadType fills the type form', async () => {
    const app = await setup();
    app.call('loadType', 2);
    assert.equal(app.el('editTypeId').value, 2);
    assert.equal(app.el('typeName').value, 'Suite');
    assert.equal(app.el('baseRate').value, 120);
    assert.equal(app.el('maxCapacity').value, 4);
  });
});

describe('deleteRoom / deleteType', () => {
  async function setup(confirmAnswer, fetchImpl) {
    const app = await loadApp({ localStorage: { CurrentCustomer: ADMIN }, confirm: () => confirmAnswer });
    app.addElement('adminMessage');
    app.setFetch(fetchImpl);
    return app;
  }

  it('deleteRoom does nothing when declined', async () => {
    const app = await setup(false, networkDown);
    await app.call('deleteRoom', 1);
    assert.equal(app.calls.length, 0);
  });

  it('deleteRoom shows the server\'s reason when the room cannot be deleted', async () => {
    const app = await setup(true, async () => ok({ success: false, message: 'This room has bookings' }));
    await app.call('deleteRoom', 1);
    assert.equal(app.calls[0].url, 'api.php?action=deleteRoom');
    assert.equal(app.calls[0].init.body.get('room_id'), '1');
    assert.equal(app.el('adminMessage').textContent, 'This room has bookings');
  });

  it('deleteType posts type_id and shows the server error', async () => {
    const app = await setup(true, async () => ok({ success: false, message: 'in use' }));
    await app.call('deleteType', 2);
    assert.equal(app.calls[0].url, 'api.php?action=deleteRoomType');
    assert.equal(app.calls[0].init.body.get('type_id'), '2');
    assert.equal(app.el('adminMessage').textContent, 'in use');
  });

  it('both report network errors', async () => {
    const app = await setup(true, networkDown);
    await app.call('deleteRoom', 1);
    assert.match(app.el('adminMessage').textContent, /Could not reach the server/);
    app.el('adminMessage').textContent = '';
    await app.call('deleteType', 1);
    assert.match(app.el('adminMessage').textContent, /Could not reach the server/);
  });
});

describe('edit room form (needs_confirmation flow)', () => {
  const elements = {
    editRoomForm: {}, editRoomId: { value: '1' }, editRoomNumber: { value: ' 101 ' },
    editRoomFloor: { value: '1' }, editRoomType: { value: '1' }, editRoomStatus: { value: 'available' },
    editRoomMessage: {},
  };
  const submit = (app) => app.el('editRoomForm').listeners.submit[0]({ preventDefault() {} });
  const needsConfirm = { success: false, needs_confirmation: true, message: 'Room 101 has 2 active booking(s).' };

  it('asks before cancelling bookings and stops if the admin declines', async () => {
    const app = await loadApp({ elements, localStorage: { CurrentCustomer: ADMIN }, confirm: () => false });
    app.setFetch(async () => ok(needsConfirm));
    await submit(app);
    assert.equal(app.calls.length, 1);
    assert.match(app.confirms[0], /2 active booking\(s\)/);
  });

  it('re-sends with cancel_bookings=1 once the admin agrees', async () => {
    const app = await loadApp({ elements, localStorage: { CurrentCustomer: ADMIN }, confirm: () => true });
    let n = 0;
    app.setFetch(async () => ok(++n === 1 ? needsConfirm : { success: false, message: 'stop here' }));
    await submit(app);
    assert.equal(app.calls.length, 2);
    assert.equal(app.calls[0].init.body.get('cancel_bookings'), null);
    assert.equal(app.calls[1].init.body.get('cancel_bookings'), '1');
    assert.equal(app.calls[1].init.body.get('room_number'), '101', 'room number is trimmed');
    assert.equal(app.el('editRoomMessage').textContent, 'stop here');
  });
});

describe('updateReport', () => {
  async function setup(date, fetchImpl) {
    const app = await loadApp();
    app.addElement('reportDate', { value: date });
    app.addElement('reportResult');
    app.addElement('reportTable');
    if (fetchImpl) app.setFetch(fetchImpl);
    return app;
  }
  const report = (over = {}) => ({
    success: true, total_rooms: 6, occupied_rooms: 2, maintenance_rooms: 0, free_rooms: 4, stays: [], ...over,
  });

  it('asks for a date when none is chosen', async () => {
    const app = await setup('');
    await app.call('updateReport');
    assert.equal(app.el('reportResult').textContent, 'Please choose a date.');
    assert.equal(app.calls.length, 0);
  });

  it('summarises occupancy and shows the empty state', async () => {
    const app = await setup('2027-03-15', async () => ok(report()));
    await app.call('updateReport');
    assert.match(app.calls[0].url, /action=getOccupancyReport&date=2027-03-15$/);
    assert.equal(app.el('reportResult').textContent,
      'Date: 15 Mar 2027 | Occupied rooms: 2 | Free rooms: 4 | Total rooms: 6');
    assert.match(app.el('reportTable').innerHTML, /No rooms are occupied on this date\./);
  });

  it('mentions maintenance only when there are rooms under maintenance', async () => {
    const app = await setup('2027-03-15', async () => ok(report({ maintenance_rooms: 1, free_rooms: 3 })));
    await app.call('updateReport');
    assert.match(app.el('reportResult').textContent, /\| Under maintenance: 1 \|/);
  });

  it('renders one row per stay and escapes guest names', async () => {
    const stay = { room_number: '101', type_name: 'Single', guest_name: '<i>Eve</i>',
      check_in_d: '2027-03-14', check_out_d: '2027-03-16', total_price: '80.00', status: 'reserved' };
    const app = await setup('2027-03-15', async () => ok(report({ stays: [stay, { ...stay, guest_name: null }] })));
    await app.call('updateReport');
    const rows = rowsOf(app.el('reportTable'));
    assert.equal(rows.length, 2);
    assert.match(rows[0], /&lt;i&gt;Eve&lt;\/i&gt;/);
    assert.match(rows[0], /14 Mar 2027/);
    assert.match(rows[0], /80\.00 JOD/);
    assert.match(rows[1], /<td>N\/A<\/td>/);
  });

  it('shows the API error and handles network failures', async () => {
    const app = await setup('2027-03-15', async () => ok({ success: false, message: 'Admin access required.' }));
    await app.call('updateReport');
    assert.equal(app.el('reportResult').textContent, 'Admin access required.');
    app.setFetch(networkDown);
    await app.call('updateReport');
    assert.equal(app.el('reportResult').textContent, 'Could not load the report.');
  });
});
