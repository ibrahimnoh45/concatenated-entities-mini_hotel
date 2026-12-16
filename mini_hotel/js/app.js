let databaseData = {
    hotel_rooms: null,
    room_types: null,
    bookings: null
};


function getData(key, defaultValue) {

   
    if (key === "hotel_rooms" && databaseData.hotel_rooms !== null) {
        return databaseData.hotel_rooms;
    }

    if (key === "room_types" && databaseData.room_types !== null) {
        return databaseData.room_types;
    }

if (key === "bookings" && databaseData.bookings !== null) {
    return databaseData.bookings;
}
   
    const saved = localStorage.getItem(key);
    return saved ? JSON.parse(saved) : defaultValue;
}


function saveData(key, value) {
    localStorage.setItem(key, JSON.stringify(value));
}

function CurrentCustomer() {
    return getData("CurrentCustomer", null);
}

function requireLogin() {
    if (!CurrentCustomer()) {
        window.location.href = "index.html";
        return false;
    }
    return true;
}

function requireAdmin() {
    const user = CurrentCustomer();
    if (!user || user.role !== "admin") {
          window.location.href = "rooms.html";
    return false;
    }
    return true;
}

function logout() {
    localStorage.removeItem("CurrentCustomer");
    window.location.href = "index.html";
}

function escapeHtml(value) {
    return String(value ?? "").replace(/[&<>"']/g, character => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
    }[character]));
}
function showMessage(elementId, message, type) {
    const element = document.getElementById(elementId);
    if (!element) return;
    element.textContent = message;
    element.className = "message " + (type || "");
}

function getRoomType(typeId) {
    const types = getData("room_types", []);
    return types.find(type => type.type_id === Number(typeId));
}

function getRoom(roomId) {
    const rooms = getData("hotel_rooms", []);
    return rooms.find(room => room.room_id === Number(roomId));
}

function getDateNights(start, end) {
    const first = new Date(start + "T00:00:00");
    const last = new Date(end + "T00:00:00");
    return Math.round((last - first) / (1000 * 60 * 60 * 24));
}
function ValidDates(start, end) {
    return start && end && getDateNights(start, end) > 0;
}
function roomsConflict(roomId, start, end, ignoredBookingId) {
    const bookings = getData("bookings", []);
    return bookings.some(booking => {
     if (booking.room_id !== Number(roomId)) return false;
        if (booking.status === "canceled" || booking.booking_id === Number(ignoredBookingId)) return false;
     return start < booking.check_out_d && end > booking.check_in_d;
    });
}
const loginForm = document.getElementById("loginForm");

if (loginForm) {

    loginForm.addEventListener("submit", async function(event) {

        event.preventDefault();

        const username = document.getElementById("username").value.trim();
        const password = document.getElementById("password").value;

        const formData = new FormData();
        formData.append("username", username);
        formData.append("password", password);

        try {

            const response = await fetch("login.php", {
                method: "POST",
                body: formData
            });

            const data = await response.json();

            if (!data.success) {
                showMessage("loginMessage", data.message, "error");
                return;
            }

            saveData("CurrentCustomer", data.user);

            window.location.href =
                data.user.role === "admin"
                ? "admin.html"
                : "rooms.html";

        } catch (error) {

            showMessage(
                "loginMessage",
                "invalid input.",
                "error"
            );

        }

    });
}


/* UI-2: Browse and search rooms */
function RoomTypeOptions(selectId, includeAll) {
    const select = document.getElementById(selectId);
    if (!select) return;

    const types = getData("room_types", []);
    select.innerHTML = includeAll ? '<option value="">All types</option>' : "";

    types.forEach(type => {
        const option = document.createElement("option");
        option.value = type.type_id;
        option.textContent = type.type_name;
        select.appendChild(option);
    });
}


const BOOKABLE_ROOM_STATUSES = ["available", "reserved", "occupied"];

function isBookableRoom(room) {
    return BOOKABLE_ROOM_STATUSES.includes(room.status);
}


let busyRoomIds = [];

async function loadBusyRooms(start, end) {
    busyRoomIds = [];
    if (!ValidDates(start, end)) return;

    try {
        const response = await fetch(
            "api.php?action=getBusyRooms&check_in_d=" + encodeURIComponent(start) +
            "&check_out_d=" + encodeURIComponent(end)
        );
        const data = await response.json();
        if (data.success) {
            busyRoomIds = data.busy_room_ids.map(Number);
        }
    } catch (error) {
        console.error("Could not check room availability:", error);
    }
}

function showRooms() {
    const table = document.getElementById("roomsTable");
    if (!table) return;

    const rooms = getData("hotel_rooms", []);
    const types = getData("room_types", []);
    const start = document.getElementById("checkIn").value;
    const end = document.getElementById("checkOut").value;
    const selectedType = document.getElementById("roomType").value;
    const maxPrice = document.getElementById("maxPrice").value;

    table.innerHTML = "";

    const filteredRooms = rooms.filter(room => {
        const type = types.find(item => item.type_id === room.type_id);
        if (!type || !isBookableRoom(room)) return false;
        if (selectedType && room.type_id !== Number(selectedType)) return false;
        if (maxPrice !== "" && type.base_rate > Number(maxPrice)) return false;
        if (ValidDates(start, end) && busyRoomIds.includes(room.room_id)) return false;
        return true;
    });

    if (filteredRooms.length === 0) {
        table.innerHTML = '<tr><td colspan="6">No available rooms found.</td></tr>';
        return;
    }

    filteredRooms.forEach(room => {
        const type = types.find(item => item.type_id === room.type_id);
        const row = document.createElement("tr");
        row.innerHTML = `
            <td>${room.room_number}</td>
            <td>${room.floor}</td>
            <td>${type.type_name}</td>
            <td>${Number(type.base_rate).toFixed(2)} JOD</td>
            <td>${ValidDates(start, end) ? "available" : room.status}</td>
            <td><button onclick="chooseRoom(${room.room_id})">Book</button></td>
        `;
        table.appendChild(row);
    });
}

async function searchRooms() {
    const start = document.getElementById("checkIn").value;
    const end = document.getElementById("checkOut").value;

    if ((start || end) && !ValidDates(start, end)) {
        showMessage("roomSearchMessage", "Please enter valid check-in and check-out dates.", "error");
        return;
    }

    await loadBusyRooms(start, end);
    showMessage("roomSearchMessage", "Search completed.", "success");
    showRooms();
}

function chooseRoom(roomId) {
    sessionStorage.setItem("selected_room_id", roomId);
    window.location.href = "booking.html";
}

if (document.getElementById("roomsTable")) {
    if (requireLogin()) {
        RoomTypeOptions("roomType", true);
        showRooms();
    }
}

/* UI-3: Create booking */
function changePrice() {
    const roomId = document.getElementById("bookingRoom").value;
    const start = document.getElementById("bookingCheckIn").value;
    const end = document.getElementById("bookingCheckOut").value;
    const room = getRoom(roomId);
    const type = room ? getRoomType(room.type_id) : null;

    let nights = 0;
    let total = 0;

    if (type && ValidDates(start, end)) {
        nights = getDateNights(start, end);
        total = nights * Number(type.base_rate);
    }

    document.getElementById("nightCount").textContent = nights;
    document.getElementById("totalPrice").textContent = total.toFixed(2) + " JOD";
}

let bookingFormReady = false;


function formatDate(isoDate) {
    return new Date(isoDate + "T00:00:00").toLocaleDateString("en-GB", {
        day: "numeric", month: "short", year: "numeric"
    });
}

function formatRanges(ranges) {
    return ranges
        .map(range => formatDate(range.check_in_d) + " to " + formatDate(range.check_out_d))
        .join(", ");
}

let roomBookedRanges = [];
let availabilityCheckId = 0;

async function loadRoomBookedRanges(roomId) {
    roomBookedRanges = [];
    if (!roomId) return;

    try {
        const response = await fetch("api.php?action=getRoomBookings&room_id=" + encodeURIComponent(roomId));
        const data = await response.json();
        if (data.success) {
            roomBookedRanges = data.booked;
        }
    } catch (error) {
        console.error("Could not load the room's booked dates:", error);
    }
}

function selectedRoomConflicts(start, end) {
    if (!ValidDates(start, end)) return [];
    return roomBookedRanges.filter(range => start < range.check_out_d && end > range.check_in_d);
}


async function checkSelectedRoom() {
    const checkId = ++availabilityCheckId;
    const roomId = Number(document.getElementById("bookingRoom").value);
    const start = document.getElementById("bookingCheckIn").value;
    const end = document.getElementById("bookingCheckOut").value;

    await loadRoomBookedRanges(roomId);
    if (checkId !== availabilityCheckId) return;

    const conflicts = selectedRoomConflicts(start, end);

    if (conflicts.length > 0) {
        showMessage(
            "bookingMessage",
            "This room is not available for the dates you picked. It is already booked: " +
            formatRanges(conflicts) + ".",
            "error"
        );
    } else if (roomBookedRanges.length > 0) {
        showMessage(
            "bookingMessage",
            "This room is already booked on: " + formatRanges(roomBookedRanges) +
            ". Choose dates outside these periods.",
            ""
        );
    } else {
        showMessage("bookingMessage", "", "");
    }
}


function fillBookingRooms() {
    const roomSelect = document.getElementById("bookingRoom");
    if (!roomSelect) return;

    const rooms = getData("hotel_rooms", []);
    const keepRoomId = Number(roomSelect.value) || Number(sessionStorage.getItem("selected_room_id"));

    roomSelect.innerHTML = "";
    rooms
        .filter(room => isBookableRoom(room))
        .forEach(room => {
            const type = getRoomType(room.type_id);
            if (!type) return;
            const option = document.createElement("option");
            option.value = room.room_id;
            option.textContent = "Room " + room.room_number + " - " + type.type_name +
                " (" + type.base_rate + " JOD/night)" +
                (busyRoomIds.includes(room.room_id) ? " - booked for these dates" : "");
            roomSelect.appendChild(option);
        });

    if (Array.from(roomSelect.options).some(option => Number(option.value) === keepRoomId)) {
        roomSelect.value = keepRoomId;
    }
}

async function updateBookingAvailability() {
    const start = document.getElementById("bookingCheckIn").value;
    const end = document.getElementById("bookingCheckOut").value;
    await loadBusyRooms(start, end);
    fillBookingRooms();
    changePrice();
    await checkSelectedRoom();
}
function setupBookingForm() {
    const bookingForm = document.getElementById("bookingForm");
    if (!bookingForm || bookingFormReady) return;
    bookingFormReady = true;

    const roomSelect = document.getElementById("bookingRoom");
    fillBookingRooms();

    document.getElementById("bookingCheckIn").addEventListener("change", updateBookingAvailability);

    document.getElementById("bookingCheckOut").addEventListener("change", updateBookingAvailability);
    roomSelect.addEventListener("change", function() {
        changePrice();
        checkSelectedRoom();
    });
    changePrice();

    checkSelectedRoom();

    bookingForm.addEventListener("submit", async function(event) {
     event.preventDefault();

         const roomId = Number(roomSelect.value);
 const start = document.getElementById("bookingCheckIn").value;
        const end = document.getElementById("bookingCheckOut").value;

        if (!roomId || !ValidDates(start, end)) {
          showMessage("bookingMessage", "Please choose a room and valid dates.", "error");
          return;
        }
        await loadRoomBookedRanges(roomId);
        const conflicts = selectedRoomConflicts(start, end);
        if (conflicts.length > 0) {
            showMessage(
                "bookingMessage",
                "This room is not available for the dates you picked. It is already booked: " +
                formatRanges(conflicts) + ".",
                "error"
            );
            return;
        }

        const formData = new FormData();
        formData.append("room_id", roomId);
        formData.append("check_in_d", start);
        formData.append("check_out_d", end);

        try {
            const response = await fetch("api.php?action=createBooking", {
                method: "POST",
                body: formData
            });
            const data = await response.json();

            if (!data.success) {
                showMessage("bookingMessage", data.message, "error");
                return;
            }

            await loadBookings();
            sessionStorage.removeItem("selected_room_id");
            busyRoomIds = [];
            roomBookedRanges = [];
            bookingForm.reset();
            fillBookingRooms();
            changePrice();
            showMessage("bookingMessage", "Booking created successfully.");

        } catch (error) {
            showMessage("bookingMessage", "Could not reach the server. Please try again.", "error");
        }
    });
}

/* UI-4: Modify or cancel booking */
function searchBookings() {
    const user = CurrentCustomer();
    const searchText = document.getElementById("bookingSearch").value.trim().toLowerCase();
    const bookings = getData("bookings", []);
    const table = document.getElementById("bookingsTable");

    table.innerHTML = "";

    const results = bookings.filter(booking => {
        const isAdmin = user.role === "admin";
        const belongsToUser = booking.user_id === user.user_id;
        const matchesText = String(booking.booking_id).includes(searchText) ||
            String(booking.guest_name || "").toLowerCase().includes(searchText);

        return matchesText && (isAdmin || belongsToUser);
    });

    if (results.length === 0) {
        table.innerHTML = '<tr><td colspan="8">No bookings found.</td></tr>';
        return;
    }

    results.forEach(booking => {
        const room = getRoom(booking.room_id);
        const isCanceled = booking.status === "canceled";
        const canEdit = !isCanceled || user.role === "admin";
        const actionButtons =
            (canEdit ? `<button onclick="editBooking(${booking.booking_id})">Edit</button> ` : "") +
            (!isCanceled ? `<button class="danger-button" onclick="cancelBooking(${booking.booking_id})">Cancel</button>` : "") ||
            "-";
        const row = document.createElement("tr");
        row.innerHTML = `
            <td>${booking.booking_id}</td>
            <td>${escapeHtml(booking.guest_name)}</td>
            <td>${room ? room.room_number : "N/A"}</td>
            <td>${booking.check_in_d}</td>
            <td>${booking.check_out_d}</td>
            <td>${Number(booking.total_price).toFixed(2)} JOD</td>
            <td>${booking.status}</td>
            <td>${actionButtons}</td>
        `;
        table.appendChild(row);
    });

    showMessage("manageMessage", results.length + " booking(s) found.", "success");
}

function editBooking(bookingId) {
    const bookings = getData("bookings", []);
    const booking = bookings.find(item => item.booking_id === bookingId);
    if (!booking) return;

    const user = CurrentCustomer();
    if (user.role !== "admin" && booking.user_id !== user.user_id) return;

    document.getElementById("editBookingId").value = booking.booking_id;
    document.getElementById("editCheckIn").value = booking.check_in_d;
    document.getElementById("editCheckOut").value = booking.check_out_d;
    document.getElementById("editStatus").value = booking.status;
    document.getElementById("editPanel").hidden = false;
}

function closeEdit() {
    document.getElementById("editPanel").hidden = true;
}

async function cancelBooking(bookingId) {
    if (!confirm("Are you sure you want to cancel this booking?")) return;

    const formData = new FormData();
    formData.append("booking_id", bookingId);

    try {
        const response = await fetch("api.php?action=cancelBooking", {
            method: "POST",
            body: formData
        });
        const data = await response.json();

        if (!data.success) {
            showMessage("manageMessage", data.message, "error");
            return;
        }

        await loadBookings();
        showMessage("manageMessage", "Booking canceled.", "success");

    } catch (error) {
        showMessage("manageMessage", "Could not reach the server. Please try again.", "error");
    }
}

const editBookingForm = document.getElementById("editBookingForm");
if (editBookingForm && requireLogin()) {
    editBookingForm.addEventListener("submit", async function(event) {
        event.preventDefault();

        const bookingId = Number(document.getElementById("editBookingId").value);
        const start = document.getElementById("editCheckIn").value;
        const end = document.getElementById("editCheckOut").value;
        const newStatus = document.getElementById("editStatus").value;

        if (!bookingId || !ValidDates(start, end)) {
            showMessage("manageMessage", "Please enter valid dates.", "error");
            return;
        }

        const formData = new FormData();
        formData.append("booking_id", bookingId);
        formData.append("check_in_d", start);
        formData.append("check_out_d", end);
        formData.append("status", newStatus);

        try {
            const response = await fetch("api.php?action=updateBooking", {
                method: "POST",
                body: formData
            });
            const data = await response.json();

            if (!data.success) {
                showMessage("manageMessage", data.message, "error");
                return;
            }

            closeEdit();
            await loadBookings();
            showMessage("manageMessage", "Booking updated successfully.", "success");

        } catch (error) {
            showMessage("manageMessage", "Could not reach the server. Please try again.", "error");
        }
    });
    searchBookings();
}
function resetTypeForm() {
    document.getElementById("typeForm").reset();
    document.getElementById("editTypeId").value = "";
}

async function adminPost(action, fields) {
    const formData = new FormData();
    Object.keys(fields).forEach(key => formData.append(key, fields[key]));

    const response = await fetch("api.php?action=" + action, {
        method: "POST",
        body: formData
    });
    return await response.json();
}

async function reloadRoomData() {
    const response = await fetch("api.php?action=getInitialData");
    const data = await response.json();
    if (!data.success) throw new Error(data.message);

    databaseData.hotel_rooms = data.rooms.map(room => ({
        ...room,
        room_id: Number(room.room_id),
        type_id: Number(room.type_id),
        floor: Number(room.floor)
    }));

    databaseData.room_types = data.room_types.map(type => ({
        ...type,
        type_id: Number(type.type_id),
        base_rate: Number(type.base_rate),
        max_capacity: Number(type.max_capacity)
    }));
}

async function reloadAdminData() {
    await reloadRoomData();
    await loadBookings();
    AdminPage();
    updateReport();
}

function AdminPage() {
    const rooms = getData("hotel_rooms", []);
    const types = getData("room_types", []);
    const bookings = getData("bookings", []);
    const roomTable = document.getElementById("adminRoomsTable");
    const typeTable = document.getElementById("typesTable");

    RoomTypeOptions("addRoomType", false);
    RoomTypeOptions("editRoomType", false);

  document.getElementById("totalRooms").textContent = rooms.length;
 document.getElementById("freeRooms").textContent =
     rooms.filter(room => room.status === "available" || room.status === "reserved").length;
      document.getElementById("occupiedRooms").textContent = rooms.filter(  room => room.status  === "occupied").length;
    document.getElementById("totalBookings").textContent = bookings.length;

    roomTable.innerHTML = "";
    rooms.forEach(room => {
        const type = types.find(item => item.type_id  === room.type_id);
        const row = document.createElement("tr");
     row.innerHTML = `  <td>${escapeHtml (room.room_number)}</td>
            <td>${room.floor} </td>
         <td>${type ?  escapeHtml (type.type_name)  : "N/A"}</td>
        <td>${type ? Number(type.base_rate).toFixed(2) : "0.00"} JOD</td>
            <td>${ escapeHtml (room.status) }</td>
            <td>
                <button onclick="loadRoom(${room.room_id})">Edit</button>
                <button class="danger-button" onclick="deleteRoom(${room.room_id})">Delete</button>
            </td>
        `;
        roomTable.appendChild(row);
    });
    typeTable.innerHTML = "";
    types.forEach(type => {
        const row = document.createElement("tr");
        row.innerHTML = `
       <td>${escapeHtml(type.type_name)}</td>
            <td>${Number(type.base_rate).toFixed(2)} JOD</td>
       <td>${type.max_capacity}</td>
            <td>
                  <button onclick="loadType(${type.type_id})">Edit</button>
               <button class="danger-button" onclick="deleteType(${type.type_id})">Delete</button>
            </td>
        `  ;
          typeTable.appendChild(row);
    });
}
function closeRoomEdit() {
    document.getElementById("editRoomPanel").style.display = "none";
    document.getElementById("editRoomForm").reset();
    document.getElementById("editRoomId").value = "";
    showMessage("editRoomMessage", "", "");
}

// editing rooms
function loadRoom(roomId) {
    const room = getRoom(roomId);
    if (!room) return;

    document.getElementById("editRoomId").value = room.room_id;
    document.getElementById("editRoomTitle").textContent = "Edit Room " + room.room_number;
    document.getElementById("editRoomNumber").value = room.room_number;
    document.getElementById("editRoomFloor").value = room.floor;
    document.getElementById("editRoomType").value = room.type_id;
    // room status automation
    document.getElementById("editRoomStatus").value = room.status === "maintenance" ? "maintenance" : "available";
    showMessage("editRoomMessage", "", "");

    const panel = document.getElementById("editRoomPanel");
    panel.style.display = "block";
    panel.scrollIntoView({ behavior: "smooth", block: "start" });
}
async function deleteRoom(roomId) {
    if (!confirm("Delete this room?")) return;
    try {
        const result = await adminPost("deleteRoom", { room_id: roomId });
       if (!result.success) {
            showMessage("adminMessage", result.message, "error");
       return;
        }
        await reloadAdminData();
    showMessage("adminMessage", "Room deleted.", "success");
    } catch (error) {
      showMessage("adminMessage", "Could not reach the server. Please try again.", "error");
    }


}

function loadType(typeId) {
    const type = getRoomType(typeId);
    if (!type) return;
  document.getElementById("editTypeId").value = type.type_id;
    document.getElementById("typeName").value = type.type_name;  document.getElementById("baseRate").value = type.base_rate;
    document.getElementById("maxCapacity").value = type.max_capacity;
    window.scrollTo(0, document.getElementById("typeForm").offsetTop - 20);

}

async function deleteType(typeId) {
    if (!confirm("Delete this room type?")) return;
       try {
            const result = await adminPost("deleteRoomType", { type_id: typeId });
        if (!result.success) {
               showMessage("adminMessage", result.message, "error");
            return;
        }
           await reloadAdminData();
           showMessage("adminMessage", "Room type deleted.", "success");
    }  catch (error) {
           showMessage("adminMessage", "Could not reach the server. Please try again.", "error");
    }
}


// new rooms feature
const addRoomForm = document.getElementById("addRoomForm");
if (addRoomForm && requireAdmin()) {
    addRoomForm.addEventListener("submit", async function(event) {
        event.preventDefault();

        try {
            const result = await adminPost("addRoom", {
                room_number: document.getElementById("addRoomNumber").value.trim(),
                floor: document.getElementById("addRoomFloor").value,
                type_id: document.getElementById("addRoomType").value,
                status: document.getElementById("addRoomStatus").value
            });

            if (!result.success) {
                showMessage("addRoomMessage", result.message, "error");
             return;
            }
            addRoomForm.reset();
            showMessage("addRoomMessage", "", "");
            await reloadAdminData();
            showMessage("adminMessage", "Room added successfully.", "success");
            window.scrollTo({ top: 0, behavior: "smooth" });
        } catch (error) {
            showMessage("addRoomMessage", "Could not reach the server. Please try again.", "error");
        }
    });
}


const editRoomForm = document.getElementById("editRoomForm");
if (editRoomForm && requireAdmin()) {
    editRoomForm.addEventListener("submit", async function(event) {
        event.preventDefault();

        const roomNumber = document.getElementById("editRoomNumber").value.trim();

        const fields = {
            room_id: document.getElementById("editRoomId").value,
            room_number: roomNumber,
            floor: document.getElementById("editRoomFloor").value,
            type_id: document.getElementById("editRoomType").value,
            status: document.getElementById("editRoomStatus").value
        };

        try {
            let result = await adminPost("updateRoom", fields);

            // admin can cancel active bookings and a confirmation button is there
         
            if (!result.success && result.needs_confirmation) {
                if (!confirm(result.message + "\n\nContinue and cancel those bookings?")) {
                    return;
                }
                fields.cancel_bookings = "1";
                result = await adminPost("updateRoom", fields);
            }

            if (!result.success) {
                showMessage("editRoomMessage", result.message, "error");
                return;
            }

            closeRoomEdit();
            await reloadAdminData();

            let successText = "Room " + roomNumber + " updated successfully.";
            if (result.canceled_bookings > 0) {
                successText += " " + result.canceled_bookings + " booking(s) were canceled.";
            }
            showMessage("adminMessage", successText, "success");
            window.scrollTo({ top: 0, behavior: "smooth" });
        } catch (error) {
            showMessage("editRoomMessage", "Could not reach the server. Please try again.", "error");
        }
    });
}

const typeForm = document.getElementById("typeForm");
if (typeForm && requireAdmin()) {
    typeForm.addEventListener("submit", async function(event) {
        event.preventDefault()
        try {
            const result = await adminPost("saveRoomType", {
         type_id: document.getElementById("editTypeId").value,
                type_name: document.getElementById("typeName").value.trim(),
              base_rate: document.getElementById("baseRate").value,
                   max_capacity: document.getElementById("maxCapacity").value
            });

            if (!result.success) {
                showMessage("adminMessage", result.message, "error");
                return;
            }

            resetTypeForm();
            await reloadAdminData();
            showMessage("adminMessage", "Room type saved successfully.", "success");
        } catch (error) {
            showMessage("adminMessage", "Could not reach the server. Please try again.", "error");
        }
    });
}


async function updateReport() {
    const date = document.getElementById("reportDate").value;
    const summary = document.getElementById("reportResult");
    const table = document.getElementById("reportTable");

    if (!date) {
        summary.textContent = "Please choose a date.";
        if (table) table.innerHTML = "";
        return;
    }

    try {
        const response = await fetch("api.php?action=getOccupancyReport&date=" + encodeURIComponent(date));
        const data = await response.json();

        if (!data.success) {
            summary.textContent = data.message;
            return;
        }

        summary.textContent =
            "Date: " + formatDate(date) +
            " | Occupied rooms: " + data.occupied_rooms +
            " | Free rooms: " + data.free_rooms +
            (data.maintenance_rooms > 0 ? " | Under maintenance: " + data.maintenance_rooms : "") +
            " | Total rooms: " + data.total_rooms;

        if (!table) return;
        table.innerHTML = "";

        if (data.stays.length === 0) {
            table.innerHTML = '<tr><td colspan="7">No rooms are occupied on this date.</td></tr>';
            return;
        }

        data.stays.forEach(stay => {
            const row = document.createElement("tr");
            row.innerHTML = `
                <td>${escapeHtml(stay.room_number)}</td>
                <td>${escapeHtml(stay.type_name)}</td>
                <td>${escapeHtml(stay.guest_name || "N/A")}</td>
                <td>${formatDate(stay.check_in_d)}</td>
                <td>${formatDate(stay.check_out_d)}</td>
                <td>${Number(stay.total_price).toFixed(2)} JOD</td>
                <td>${escapeHtml(stay.status)}</td>
            `;
            table.appendChild(row);
        });

    } catch (error) {
        summary.textContent = "Could not load the report.";
    }
}

if (document.getElementById("adminRoomsTable")) {
    if (requireAdmin()) {
        const now = new Date();
        const pad = number => String(number).padStart(2, "0");
        document.getElementById("reportDate").value =
            now.getFullYear() + "-" + pad(now.getMonth() + 1) + "-" + pad(now.getDate());
        updateReport();
    }
}

async function loadDatabaseData() {
await loadBookings();
    try {

        const response = await fetch("api.php?action=getInitialData");

        if (!response.ok) {
            throw new Error("Server error: " + response.status);
        }

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.message);
        }

       
        databaseData.hotel_rooms = data.rooms.map(room => ({
            ...room,
            room_id: Number(room.room_id),
            type_id: Number(room.type_id),
            floor: Number(room.floor)
        }));

        databaseData.room_types = data.room_types.map(type => ({
            ...type,
            type_id: Number(type.type_id),
            base_rate: Number(type.base_rate),
            max_capacity: Number(type.max_capacity)
        }));

        console.log("Rooms and room types loaded from MySQL!");

        if (document.getElementById("bookingForm") && requireLogin()) {
            setupBookingForm();
        }

        if (document.getElementById("adminRoomsTable") && requireAdmin()) {
            AdminPage();
        }

       
        if (document.getElementById("roomsTable") && requireLogin()) {
            RoomTypeOptions("roomType", true);
            showRooms();
        }

    } catch (error) {

        console.error("Database error:", error);

        showMessage(
            "roomSearchMessage",
            "Could not load rooms from the database.",
            "error"
        );

    }
}

loadDatabaseData();

async function loadBookings() {

    try {

        const response = await fetch("api.php?action=getBookings");

        if (!response.ok) {
            throw new Error("Unable to retrieve bookings.");
        }

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.message);
        }

        databaseData.bookings = data.bookings.map(booking => ({
            ...booking,
            booking_id: Number(booking.booking_id),
            user_id: Number(booking.user_id),
            room_id: Number(booking.room_id),
            total_price: Number(booking.total_price)
        }));

        console.log("Bookings loaded from MySQL!");

        if (document.getElementById("bookingsTable")) {
            searchBookings();
        }

    } catch (error) {

        console.error("Booking error:", error);

        showMessage(
            "manageMessage",
            "Could not load bookings.",
            "error"
        );
    }
}

