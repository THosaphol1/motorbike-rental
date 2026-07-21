<?php
$page_title = 'ปฏิทินวันว่าง | ระบบเช่ามอเตอร์ไซค์';
require_once __DIR__ . '/config/db.php';
/** @var PDO $conn */

$bike_id = isset($_GET['bike_id']) ? (int) $_GET['bike_id'] : 0;
$month = isset($_GET['month']) ? (int) $_GET['month'] : (int) date('n');
$year = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');

if ($month < 1 || $month > 12) {
    $month = (int) date('n');
}

$bike_stmt = $conn->prepare('SELECT * FROM bikes WHERE id = ?');
$bike_stmt->execute([$bike_id]);
$bike = $bike_stmt->fetch(PDO::FETCH_ASSOC);

$bookings = [];
if ($bike) {
    $month_start = sprintf('%04d-%02d-01', $year, $month);
    $month_end = date('Y-m-t', strtotime($month_start));
    $booking_stmt = $conn->prepare("SELECT * FROM bookings WHERE bike_id = ? AND booking_status IN ('pending','approved') AND start_date <= ? AND end_date >= ? ORDER BY start_date");
    $booking_stmt->execute([$bike_id, $month_end, $month_start]);
    $bookings = $booking_stmt->fetchAll(PDO::FETCH_ASSOC);
}

function dayStatus(string $date, array $bookings, array $bike): string
{
    if (($bike['status'] ?? '') === 'maintenance') {
        return 'maintenance';
    }

    $status = 'available';
    foreach ($bookings as $booking) {
        if ($booking['start_date'] <= $date && $booking['end_date'] >= $date) {
            if ($booking['booking_status'] === 'approved') {
                return 'booked';
            }
            if ($booking['booking_status'] === 'pending') {
                $status = 'pending';
            }
        }
    }
    return $status;
}

function statusText(string $status): string
{
    $map = [
        'available' => 'ว่าง',
        'pending' => 'รอยืนยัน',
        'booked' => 'ถูกจองแล้ว',
        'maintenance' => 'ไม่พร้อมให้เช่า'
    ];
    return $map[$status] ?? $status;
}

$booked_ranges = array_map(function ($booking) {
    return [
        'start' => $booking['start_date'],
        'end' => $booking['end_date'],
        'status' => $booking['booking_status']
    ];
}, $bookings);
$booked_ranges_json = json_encode($booked_ranges);
$prev = strtotime(sprintf('%04d-%02d-01 -1 month', $year, $month));
$next = strtotime(sprintf('%04d-%02d-01 +1 month', $year, $month));
include 'includes/header.php';
?>
<section class="section calendar-page">
    <?php if (!$bike): ?>
        <div class="alert error">ไม่พบข้อมูลรถ</div>
    <?php else: ?>
        <div class="section-title">
            <div>
                <h2>ปฏิทินวันว่าง: <?php echo htmlspecialchars($bike['name']); ?></h2>
                <p class="meta">สี <?php echo htmlspecialchars($bike['color'] ?: '-'); ?> | ทะเบียน <?php echo htmlspecialchars($bike['license_plate']); ?> | <?php echo number_format($bike['price_per_day']); ?> บาท/วัน</p>
            </div>
            <a class="btn secondary border" href="bikes.php">กลับไปรายการรถ</a>
        </div>

        <?php if ($bike['status'] === 'maintenance'): ?>
            <div class="alert error">รถคันนี้อยู่ในสถานะซ่อมบำรุง จึงยังไม่สามารถจองได้ในขณะนี้</div>
        <?php endif; ?>

        <div class="calendar-toolbar">
            <a class="btn secondary border" href="bike_calendar.php?bike_id=<?php echo $bike_id; ?>&month=<?php echo date('n', $prev); ?>&year=<?php echo date('Y', $prev); ?>">เดือนก่อน</a>
            <h3><?php echo date('F Y', strtotime(sprintf('%04d-%02d-01', $year, $month))); ?></h3>
            <a class="btn secondary border" href="bike_calendar.php?bike_id=<?php echo $bike_id; ?>&month=<?php echo date('n', $next); ?>&year=<?php echo date('Y', $next); ?>">เดือนถัดไป</a>
        </div>

        <div class="calendar-legend">
            <span><i class="dot available"></i> สีเขียว = ว่าง สามารถจองได้</span>
            <span><i class="dot pending"></i> สีเหลือง = มีคนจองแล้ว รอแอดมินยืนยัน</span>
            <span><i class="dot booked"></i> สีแดง = ถูกจอง/อนุมัติแล้ว</span>
            <span><i class="dot maintenance"></i> สีเทา = รถไม่พร้อมให้เช่า</span>
        </div>

        <div class="calendar-panel">
            <div class="calendar-grid calendar-weekdays">
                <div>อา.</div><div>จ.</div><div>อ.</div><div>พ.</div><div>พฤ.</div><div>ศ.</div><div>ส.</div>
            </div>
            <div class="calendar-grid">
                <?php
                $first_day = strtotime(sprintf('%04d-%02d-01', $year, $month));
                $days_in_month = (int) date('t', $first_day);
                $start_weekday = (int) date('w', $first_day);

                for ($i = 0; $i < $start_weekday; $i++): ?>
                    <div class="calendar-day empty"></div>
                <?php endfor; ?>

                <?php for ($day = 1; $day <= $days_in_month; $day++): ?>
                    <?php
                    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                    $status = dayStatus($date, $bookings, $bike);
                    ?>
                    <button class="calendar-day <?php echo $status; ?>" type="button" data-date="<?php echo $date; ?>" data-status="<?php echo $status; ?>" <?php echo $status === 'available' ? '' : 'disabled'; ?>>
                        <strong><?php echo $day; ?></strong>
                        <span><?php echo statusText($status); ?></span>
                    </button>
                <?php endfor; ?>
            </div>
        </div>

        <div class="two-column top-space">
            <div class="table-panel">
                <h3>ช่วงวันที่มีการจอง</h3>
                <table>
                    <thead><tr><th>ช่วงวันที่</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        <?php if (count($bookings) === 0): ?>
                            <tr><td colspan="2">เดือนนี้ยังไม่มีรายการจอง</td></tr>
                        <?php endif; ?>
                        <?php foreach ($bookings as $booking): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($booking['start_date']); ?> ถึง <?php echo htmlspecialchars($booking['end_date']); ?></td>
                                <td><span class="badge <?php echo htmlspecialchars($booking['booking_status']); ?>"><?php echo htmlspecialchars($booking['booking_status']); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="info-panel">
                <h3>จองจากปฏิทิน</h3>
                <p>คลิกวันที่สีเขียวในปฏิทินเพื่อเลือกวันรับรถและวันคืนรถ หากช่วงวันที่ทับกับรายการจองเดิม ระบบจะแจ้งเตือนก่อนจอง</p>
                <?php if ($bike['status'] === 'available'): ?>
                    <form class="calendar-booking-form" id="calendarBookingForm" action="booking.php" method="get" accept-charset="UTF-8">
                        <input type="hidden" name="bike_id" value="<?php echo $bike_id; ?>">
                        <div class="field">
                            <label for="calendar_start_date">วันที่รับรถ</label>
                            <input type="date" id="calendar_start_date" name="start_date" required>
                        </div>
                        <div class="field">
                            <label for="calendar_end_date">วันที่คืนรถ</label>
                            <input type="date" id="calendar_end_date" name="end_date" required>
                        </div>
                        <div class="alert error calendar-warning" id="calendarWarning" hidden></div>
                        <button class="btn full-button" type="submit">ไปหน้าจองรถ</button>
                    </form>
                <?php else: ?>
                    <div class="alert error">รถคันนี้ไม่พร้อมให้เช่า เพราะอยู่ในสถานะ <?php echo htmlspecialchars($bike['status']); ?></div>
                    <button class="btn disabled" type="button" disabled>รถยังไม่พร้อมให้เช่า</button>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const bookedRanges = <?php echo $booked_ranges_json ?: '[]'; ?>;
    const startInput = document.getElementById('calendar_start_date');
    const endInput = document.getElementById('calendar_end_date');
    const warning = document.getElementById('calendarWarning');
    const form = document.getElementById('calendarBookingForm');
    const availableDays = document.querySelectorAll('.calendar-day.available[data-date]');

    function overlapsBooked(start, end) {
        return bookedRanges.some(function (range) {
            return range.start <= end && range.end >= start;
        });
    }

    function showWarning(text) {
        if (!warning) return;
        warning.textContent = text;
        warning.hidden = !text;
    }

    function validateDates() {
        if (!startInput || !endInput || !startInput.value || !endInput.value) {
            showWarning('');
            return true;
        }

        if (endInput.value < startInput.value) {
            showWarning('วันที่คืนรถต้องไม่ก่อนวันที่รับรถ');
            return false;
        }

        if (overlapsBooked(startInput.value, endInput.value)) {
            showWarning('ช่วงวันที่เลือกทับกับรายการจองเดิม กรุณาเลือกวันที่สีเขียวช่วงอื่น');
            return false;
        }

        showWarning('');
        return true;
    }

    availableDays.forEach(function (dayButton) {
        dayButton.addEventListener('click', function () {
            const selectedDate = dayButton.dataset.date;
            if (!startInput || !endInput) return;

            if (!startInput.value || (startInput.value && endInput.value)) {
                startInput.value = selectedDate;
                endInput.value = selectedDate;
            } else if (selectedDate < startInput.value) {
                endInput.value = startInput.value;
                startInput.value = selectedDate;
            } else {
                endInput.value = selectedDate;
            }
            validateDates();
        });
    });

    if (startInput) startInput.addEventListener('change', validateDates);
    if (endInput) endInput.addEventListener('change', validateDates);
    if (form) {
        form.addEventListener('submit', function (event) {
            if (!validateDates()) {
                event.preventDefault();
            }
        });
    }
});
</script>
<?php include 'includes/footer.php'; ?>
