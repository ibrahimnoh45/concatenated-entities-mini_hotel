<?php
session_start();
require "db.php";

date_default_timezone_set("Asia/Amman");
header("Content-Type: application/json; charset=UTF-8");
//api.php have rooms operations 
$action = $_GET['action'] ?? '';

$allowedStatuses = ['reserved', 'confirmed', 'completed', 'canceled'];

$DEBUG = true;
class ApiError extends Exception {}

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function requireLoginApi() {
    if (!isset($_SESSION['user_id'])) {
        respond(["success" => false, "message" => "Please log in first."], 401);
    }
}

function requireAdminApi() {
    requireLoginApi();
    if (($_SESSION['role'] ?? '') !== 'admin') {
        respond(["success" => false, "message" => "Admin access required."], 403);
    }

}
function readRoomInput($conn, $roomId = 0) {
$number = trim($_POST['room_number'] ?? '');
     $floor  = trim($_POST['floor'] ?? '');
   $typeId = (int)($_POST['type_id'] ?? 0);     $status = $_POST['status'] ?? 'available';

    if ($number === '' || mb_strlen($number) > 10) {
           throw new ApiError("Room number is required (up to 10 characters).", 400);
    }
    if (!ctype_digit($floor)) {
     throw new ApiError("Floor must be a whole number, 0 or higher.", 400);
    }
    if (!in_array($status, ['available', 'maintenance'], true)) {
     throw new ApiError("Invalid room status.", 400);
    }


$stmt = $conn->prepare("SELECT type_id FROM room_types WHERE type_id = ?");
 $stmt->bind_param("i", $typeId);
   $stmt->execute();
 $stmt->store_result();
   $typeExists = $stmt->num_rows > 0;
   $stmt->close();
    if (!$typeExists) {
        throw new ApiError("Please choose a valid room type.", 400);
    }

    
    $stmt = $conn->prepare("SELECT room_id FROM rooms WHERE room_number = ? AND room_id <> ?");
    $stmt->bind_param("si", $number, $roomId);
 $stmt->execute();  $stmt->store_result(); $duplicate = $stmt->num_rows > 0;
    $stmt->close();
    if ($duplicate) {
        throw new ApiError("Room number " . $number . " already exists.", 409);
    }

    return [$number, (int)$floor, $typeId, $status];
}

function requirePost() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        respond(["success" => false, "message" => "POST request required."], 405);
    }
}

function validDate($d) {
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}
function countNights($start, $end) {
    return (new DateTime($start))->diff(new DateTime($end))->days;
}

function hasConflict($conn, $roomId, $start, $end, $ignoreBookingId = 0) {
    $stmt = $conn->prepare(
        "SELECT booking_id from bookings
         where room_id = ? and status <>'canceled' and booking_id<> ? and ? <check_out_d and ? > check_in_d  LIMIT 1");
    $stmt->bind_param("iiss", $roomId, $ignoreBookingId, $start, $end);  $stmt->execute();
    $stmt->store_result();
    $conflict = $stmt->num_rows > 0;
        $stmt->close(); return $conflict;
}

// expenses per night
function nightlyRate($conn, $roomId) {
    $stmt = $conn->prepare(
        "SELECT t.base_rate
         from rooms r join room_types t ON r.type_id = t.type_id
         where r.room_id = ?"
    );
    $stmt->bind_param("i"  , $roomId);$stmt->execute ();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close(); return $row ? (float)$row['base_rate'] : null;
}
function assertStatusSaved($conn, $bookingId, $expected) {
    $stmt = $conn->prepare("SELECT status FROM bookings WHERE booking_id = ?"); $stmt->bind_param("i", $bookingId);
    $stmt->execute();  $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || $row['status'] !== $expected) {
        throw new ApiError(
            "The status '$expected' was not saved. The bookings.status column in the database " .
            "doesn't allow it. Run the ALTER TABLE from the setup steps in phpMyAdmin.",
            500
        );
    } 
}   

$bookableStatuses = ['available', 'reserved', 'occupied'];
// getting room data and status synch
function syncRoomStatuses($conn, $roomId = 0) {
    $today = date('Y-m-d');
    $stmt = $conn->prepare(
        "UPDATE rooms r
         set r.status = case
             when exists (select 1 from bookings b
                          where b.room_id = r.room_id
                            and b.status in ('reserved','confirmed')
                            and b.check_in_d <= ? and b.check_out_d > ?) then 'occupied'
             when exists (select 1 from bookings b
                          where b.room_id = r.room_id
                            and b.status in ('reserved','confirmed')
                            and b.check_in_d > ?) then 'reserved'
             else 'available'
         end
         where r.status in ('available','reserved','occupied')
           and (? = 0 or r.room_id = ?)"
      );
    $stmt->bind_param("sssii", $today, $today, $today, $roomId, $roomId);
 $stmt->execute();
    $stmt->close();
}

try {
    switch ($action) {
        case "getInitialData":
            syncRoomStatuses($conn);

            $roomsResult = $conn->query(
                "SELECT room_id, type_id, room_number, floor, status FROM rooms"
            );
            $typesResult = $conn->query(
                "SELECT type_id, type_name, base_rate, max_capacity FROM room_types"
            );
         $rooms = [];  $types = [];
            while ($row = $roomsResult->fetch_assoc()) { $rooms[] = $row; }
            while ($row = $typesResult->fetch_assoc()) { $types[] = $row; }

            respond([
                "success" => true , "rooms" => $rooms, "room_types" => $types
            ]);
            break;

        case "getBookings":
            requireLoginApi();

          
            $userId = $_SESSION['user_id'];

            $role = $_SESSION['role'];

            if ($role === "admin") {
                $stmt = $conn->prepare(
                    "SELECT b.*, u.full_name AS guest_name
                     FROM bookings b
                     LEFT JOIN users u ON b.user_id = u.user_id
                     ORDER BY b.booking_id DESC"
                );
            } else {
                $stmt = $conn->prepare(
                    "SELECT b.*, u.full_name AS guest_name
                     FROM bookings b
                     LEFT JOIN users u ON b.user_id = u.user_id
                     WHERE b.user_id = ?
                     ORDER BY b.booking_id DESC"
                );
                $stmt->bind_param("i", $userId);
            }

            $stmt->execute();
            $result = $stmt->get_result();
            $bookings = [];
            while ($row = $result->fetch_assoc()) { $bookings[] = $row; }
            $stmt->close();

            respond(["success" => true, "bookings" => $bookings]);
            break;

        case "getBusyRooms":

            requireLoginApi();

            $start = $_GET['check_in_d'] ?? '';
            $end   = $_GET['check_out_d'] ?? '';

            if (!validDate($start) || !validDate($end) || $end <= $start) {
                respond(["success" => false, "message" => "Please enter valid dates."], 400);
            }

            // bookings status and details
            $stmt = $conn->prepare(
                "SELECT DISTINCT room_id FROM bookings
                 WHERE status <> 'canceled'
                   AND ? < check_out_d AND ? > check_in_d"
            );
            $stmt->bind_param("ss", $start, $end);
            $stmt->execute();
            $result = $stmt->get_result();
            $busy = [];
            while ($row = $result->fetch_assoc()) { $busy[] = (int)$row['room_id']; }
            $stmt->close();

            respond(["success" => true, "busy_room_ids" => $busy]);
            break;


        case "getRoomBookings":

            requireLoginApi();

            $roomId = (int)($_GET['room_id'] ?? 0);
            $today  = date('Y-m-d');

            
            $stmt = $conn->prepare(
                "SELECT check_in_d, check_out_d FROM bookings
                 WHERE room_id = ?
                   AND status <> 'canceled' AND check_out_d >= ? ORDER BY check_in_d"
            );
            $stmt->bind_param("is", $roomId, $today);
            $stmt->execute();
            $result = $stmt->get_result();
            $booked = [];
            while ($row = $result->fetch_assoc()) { $booked[] = $row; }
            $stmt->close();

            respond(["success" => true, "booked" => $booked]);
            break;


        case "createBooking":

            requireLoginApi();
            requirePost();

            $userId = (int)$_SESSION['user_id'];
            $roomId = (int)($_POST['room_id'] ?? 0);
            $start  = $_POST['check_in_d'] ?? '';
            $end    = $_POST['check_out_d'] ?? '';

            if ($roomId <= 0 || !validDate($start) || !validDate($end)) {
                throw new ApiError("Please choose a room and valid dates.", 400);
            }
            if ($end <= $start) {
                throw new ApiError("Check-out must be after check-in.", 400);
            }
            if ($start < date('Y-m-d')) {
                throw new ApiError("Check-in date cannot be in the past.", 400);
            }

            $conn->begin_transaction();

            // booking occupied rooms locker
            $stmt = $conn->prepare("SELECT status FROM rooms WHERE room_id = ? FOR UPDATE");
            $stmt->bind_param("i", $roomId);
            $stmt->execute();
            $room = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$room) {
                throw new ApiError("Room not found.", 404);
            }
            if (!in_array($room['status'], $bookableStatuses, true)) {
                throw new ApiError("This room is not available for booking.", 409);
            }
            if (hasConflict($conn, $roomId, $start, $end)) {
                throw new ApiError(" alert: this room is already booked for these dates.", 409);
            }

            $rate = nightlyRate($conn, $roomId);
            if ($rate === null) {
                throw new ApiError("Room type not found.", 404);
            }

            $total = round(countNights($start, $end) * $rate, 2);
            $status = 'reserved';

            $stmt = $conn->prepare(
                "INSERT into bookings (user_id, room_id, check_in_d, check_out_d, total_price, status)
                 values (?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("iissds", $userId, $roomId, $start, $end, $total, $status);
            $stmt->execute();
            $newId = $conn->insert_id;
            $stmt->close();

            assertStatusSaved($conn, $newId, $status);
            syncRoomStatuses($conn, $roomId);

            $conn->commit();

            respond([
                "success" => true,
                "booking_id" => $newId,
                "total_price" => $total
            ]);
            break;


        case "updateBooking":

            requireLoginApi();
            requirePost();

            $userId    = (int)$_SESSION['user_id'];
            $isAdmin   = ($_SESSION['role'] === 'admin');
            $bookingId = (int)($_POST['booking_id'] ?? 0);
            $start     = $_POST['check_in_d'] ?? '';
            $end       = $_POST['check_out_d'] ?? '';
            $newStatus = $_POST['status'] ?? '';

            if ($bookingId <= 0 || !validDate($start) || !validDate($end)) {
                throw new ApiError("Please enter valid dates.", 400);
            }
            if ($end <= $start) {
                throw new ApiError("Check-out must be after check-in.", 400);
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare(
                "SELECT user_id, room_id, status FROM bookings WHERE booking_id = ? FOR UPDATE"
            );
            $stmt->bind_param("i", $bookingId);
            $stmt->execute();
            $booking = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$booking) {
                throw new ApiError("Booking not found.", 404);
            }
            if (!$isAdmin && (int)$booking['user_id'] !== $userId) {
                throw new ApiError("You can only change your own bookings.", 403);
            }

            $roomId = (int)$booking['room_id'];

            if ($isAdmin) {
                if (!in_array($newStatus, $allowedStatuses, true)) {
                    throw new ApiError("Invalid booking status.", 400);
                }
            } else {
               
                if ($booking['status'] === 'canceled') {
                    throw new ApiError("A canceled booking can't be edited.", 400);
                }
                
                $newStatus = ($newStatus === 'canceled') ? 'canceled' : $booking['status'];
            }

           
            $stmt = $conn->prepare("SELECT room_id FROM rooms WHERE room_id = ? FOR UPDATE");
            $stmt->bind_param("i", $roomId);
            $stmt->execute();
            $stmt->close();

            if ($newStatus !== 'canceled' && hasConflict($conn, $roomId, $start, $end, $bookingId)) {
                throw new ApiError("These dates conflict with another booking.", 409);
            }

            $rate = nightlyRate($conn, $roomId);
            if ($rate === null) {
                throw new ApiError("Room type not found.", 404);
            }
            $total = round(countNights($start, $end) * $rate, 2);

            $stmt = $conn->prepare(
                "UPDATE bookings
                 SET check_in_d = ?, check_out_d = ?, total_price = ?, status = ?
                 WHERE booking_id = ?"
            );
            $stmt->bind_param("ssdsi", $start, $end, $total, $newStatus, $bookingId);
            $stmt->execute();
            $stmt->close();

            assertStatusSaved($conn, $bookingId, $newStatus);
        syncRoomStatuses($conn, $roomId);

            $conn->commit();

            respond(["success" => true, "total_price" => $total]);
            break;
        case "cancelBooking":
            requireLoginApi();
            requirePost();

     $userId    = (int)$_SESSION['user_id'];
        $isAdmin   = ($_SESSION['role'] === 'admin');
         $bookingId = (int)($_POST['booking_id'] ?? 0);

            $stmt = $conn->prepare("SELECT user_id, room_id from bookings where booking_id = ?"); $stmt->bind_param("i", $bookingId);
        $stmt->execute(); $booking = $stmt->get_result()->fetch_assoc();$stmt->close();

            if (!$booking) {
                throw new ApiError("Booking not found.", 404);
            }// sabotage fix
            if (!$isAdmin && (int)$booking['user_id'] !== $userId) {
                throw new ApiError("You can only cancel your own bookings.", 403);
            }

            $stmt = $conn->prepare("UPDATE bookings SET status = 'canceled' where booking_id = ?");
            $stmt->bind_param("i", $bookingId);        $stmt->execute();
      $stmt->close();

            assertStatusSaved($conn, $bookingId, 'canceled');
            syncRoomStatuses($conn, (int)$booking['room_id']);

            respond(["success" => true]);
            break;


        case "getOccupancyReport":

            requireAdminApi();

            $date = $_GET['date'] ?? '';
            if (!validDate($date)) {
                respond(["success" => false, "message" => "Please choose a valid date."], 400);
            }
            $stmt = $conn->prepare(
                "SELECT b.booking_id, b.room_id, r.room_number, t.type_name,
                        u.full_name as guest_name, b.check_in_d, b.check_out_d,
                        b.total_price, b.status
         from bookings b
             join rooms r ON b.room_id = r.room_id JOIN room_types t ON r.type_id = t.type_id left join users u on b.user_id = u.user_id
                 where b.status <> 'canceled'  and b.check_in_d <= ?  and b.check_out_d > ?  order by r.room_number"
            );
               $stmt->bind_param("ss", $date, $date);
            $stmt->execute();
        $result = $stmt->get_result();
        $stays = [];
         $occupiedIds = [];
            while ($row = $result->fetch_assoc()) {
                $stays[] = $row;
                $occupiedIds[(int)$row['room_id']] = true;
            }
            $stmt->close();

                $totalRooms = 0; $maintenanceRooms = 0;
            $roomsResult = $conn->query("SELECT room_id, status FROM rooms");
               while ($row = $roomsResult->fetch_assoc()) {
                   $totalRooms++;
                if   ($row['status'] === 'maintenance' && !isset($occupiedIds[(int)$row['room_id']])) {
            $maintenanceRooms++; }
            }
            $occupiedRooms = count($occupiedIds);
            respond([
                "success" => true,
                "total_rooms" => $totalRooms,
                "occupied_rooms" => $occupiedRooms,
                "maintenance_rooms" => $maintenanceRooms,
                "free_rooms" => max(0, $totalRooms - $occupiedRooms - $maintenanceRooms),
                "stays" => $stays]);
            break;


        case "addRoom":

         requireAdminApi();
          requirePost();

            [$number, $floor, $typeId, $status] = readRoomInput($conn, 0);
            $stmt = $conn->prepare(
"INSERT into rooms (type_id, room_number, floor, status) values (?, ?, ?, ?)"
            );
            $stmt->bind_param("isis", $typeId, $number, $floor, $status);   $stmt->execute();
    $roomId = $conn->insert_id;   $stmt->close();

            syncRoomStatuses($conn, $roomId);

            respond(["success" => true, "room_id" => $roomId]);
            break;
        case "updateRoom":
           
           requireAdminApi(); requirePost();

            $roomId = (int)($_POST['room_id'] ?? 0);
          $stmt = $conn->prepare("SELECT room_id from rooms where room_id = ?");
            $stmt->bind_param("i", $roomId); $stmt->execute();
            $stmt->store_result();
            $roomExists = $stmt->num_rows > 0; $stmt->close();
            if (!$roomExists) {
                throw new ApiError("Room not found. Reload the page and try again.", 404);
            }

                       [$number, $floor, $typeId, $status] = readRoomInput($conn, $roomId);

            $cancelBookings = ($_POST['cancel_bookings'] ?? '') === '1';
     $activeCount = 0;
         $canceledCount = 0;
              $today = date('Y-m-d');

            // admin status editing buttons  , + cancelling room's occupiancy if edited 
            if ($status === 'available') {
                $stmt = $conn->prepare(
                    "SELECT COUNT(*) as c from bookings
                     where room_id = ? and status IN ('reserved','confirmed') and check_out_d > ?"  );

                 $stmt->bind_param("is", $roomId, $today);$stmt->execute();
               $activeCount = (int)$stmt->get_result()->fetch_assoc()['c'];
                $stmt->close();

                if ($activeCount > 0 && !$cancelBookings) {
                    respond([
                        "success" => false,
                        "needs_confirmation" => true,
                        "message" => "Room " . $number . " has " . $activeCount .
                                     " active booking(s). Setting it to Available will cancel them."
                ], 409);
                }
            }
            $conn->begin_transaction();

            if ($status === 'available' && $activeCount > 0) {
                $stmt = $conn->prepare(
                    "UPDATE bookings SET status = 'canceled'
                     WHERE room_id = ? AND status IN ('reserved','confirmed') AND check_out_d > ?"
                );
                $stmt->bind_param("is", $roomId, $today);
                $stmt->execute();
                $canceledCount = $stmt->affected_rows;
                $stmt->close();
            }

            $stmt = $conn->prepare(
                "UPDATE rooms SET type_id = ?, room_number = ?, floor = ?, status = ? WHERE room_id = ?"
            );
            $stmt->bind_param("isisi", $typeId, $number, $floor, $status, $roomId);
            $stmt->execute();
            $stmt->close();

            
            syncRoomStatuses($conn, $roomId);

            // clearency in successful and failure operations
            $stmt = $conn->prepare("SELECT room_number, floor, type_id, status FROM rooms WHERE room_id = ?");
            $stmt->bind_param("i", $roomId);
            $stmt->execute();
            $saved = $stmt->get_result()->fetch_assoc();
            $stmt->close();

                    if (!$saved || $saved['room_number'] !== $number || (int)$saved['floor'] !== $floor
                     || (int)$saved['type_id'] !== $typeId    || $saved['status'] !== $status) 
                     {
                throw new ApiError("The changes were not saved. Please try again.", 500);
            }

            $conn->commit();
            respond(["success" => true, "room" => $saved, "canceled_bookings" => $canceledCount]);

        case "deleteRoom":

         requireAdminApi(); requirePost();

           $roomId = (int)($_POST['room_id'] ?? 0);

         $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM bookings WHERE room_id = ?");
            $stmt->bind_param("i", $roomId); $stmt->execute();
            $count = (int)$stmt->get_result()->fetch_assoc()['c'];
            $stmt->close();

            if ($count > 0) {
                throw new ApiError("This room has bookings, so it can't be deleted. Set it to Maintenance instead.", 409);
            }

 $stmt = $conn->prepare("DELETE FROM rooms WHERE room_id = ?");
            $stmt->bind_param("i", $roomId);
     $stmt->execute();
      $stmt->close();

            respond(["success" => true]);
            break;

        case "saveRoomType":

            requireAdminApi();requirePost();

            $typeId   = (int)($_POST['type_id'] ?? 0);
            $name     = trim($_POST['type_name'] ?? '');
            $rate     = $_POST['base_rate'] ?? '';
            $capacity = trim($_POST['max_capacity'] ?? '');

            if ($name === '' || mb_strlen($name) > 50) {
                throw new ApiError("Type name is required (up to 50 characters).", 400);
            }
            if (!is_numeric($rate) || (float)$rate < 0) {
                throw new ApiError("Base rate must be a number, 0 or higher.", 400);
            }
            if (!ctype_digit($capacity) || (int)$capacity < 1) {
                throw new ApiError("Max capacity must be a whole number, 1 or higher.", 400);
            }
            $rate = round((float)$rate, 2);
            $capacity = (int)$capacity;
            if ($typeId > 0) {
                $stmt = $conn->prepare(
                    "UPDATE room_types SET type_name = ?, base_rate = ?, max_capacity = ? WHERE type_id = ?"
                );
  $stmt->bind_param("sdii", $name, $rate, $capacity, $typeId);
        $stmt->execute();
          $stmt->close();
            } else {
                $stmt = $conn->prepare(
                    "INSERT INTO room_types (type_name, base_rate, max_capacity) VALUES (?, ?, ?)"  );
          $stmt->bind_param("sdi", $name, $rate, $capacity);
          $stmt->execute();
     $typeId = $conn->insert_id;
          $stmt->close();
            }
         respond(["success" => true, "type_id" => $typeId]);
           break;
     case  "deleteRoomType":

        requireAdminApi(); requirePost();
            $typeId = (int)($_POST['type_id'] ?? 0);
     $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM rooms WHERE type_id = ?");
        $stmt->bind_param("i", $typeId);
    $stmt->execute();
      $count = (int)$stmt->get_result()->fetch_assoc()['c'];
         $stmt->close();

            if ($count > 0) {
             throw new ApiError("This room type is used by a room, so it can't be deleted.", 409);
            }
     $stmt = $conn->prepare("DELETE FROM room_types WHERE type_id = ?");
    $stmt->bind_param("i", $typeId);
         $stmt->execute();
     $stmt->close();

            respond(["success" => true]);
            break;
        default:
            respond(["success" => false, "message" => "Invalid API action."], 400);
    }
    // try line 160
} catch (ApiError $e) {
    $conn->rollback();
             respond(["success" => false, "message" => $e->getMessage()], $e->getCode() ?: 400);
} catch (Exception $e) {
 $conn->rollback();
     respond([
     "success" => false,
           "message" => "Database operation failed." . ($DEBUG ? " (" . $e->getMessage() . ")" : "")
    ], 500);
}
      $conn->close();
