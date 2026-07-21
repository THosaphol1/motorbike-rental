<?php
require_once 'includes/lang.php';
$page_title = 'เลือกรถตามรุ่น | ระบบเช่ามอเตอร์ไซค์';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/image_helper.php';
/** @var PDO $conn */

$name = isset($_GET['name']) ? trim($_GET['name']) : '';
$brand = isset($_GET['brand']) ? trim($_GET['brand']) : '';
$type = isset($_GET['type']) ? trim($_GET['type']) : '';
$start_date = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$end_date = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';
$error = '';
$today = date('Y-m-d');

if ($start_date !== '' && $end_date !== '' && strtotime($end_date) < strtotime($start_date)) {
    $error = currentLang() === 'en' ? 'Return date cannot be earlier than pickup date.' : 'วันที่คืนรถต้องไม่ก่อนวันที่รับรถ';
}

$stmt = $conn->prepare('SELECT * FROM bikes WHERE name = ? AND brand = ? AND bike_type = ? ORDER BY status, color, license_plate');
$stmt->execute([$name, $brand, $type]);
$bikes = $stmt->fetchAll(PDO::FETCH_ASSOC);

function hasDateConflict(PDO $conn, int $bike_id, string $start_date, string $end_date): bool
{
    if ($start_date === '' || $end_date === '') {
        return false;
    }

    $stmt = $conn->prepare("SELECT COUNT(*) FROM bookings WHERE bike_id = ? AND booking_status IN ('pending','approved') AND start_date <= ? AND end_date >= ?");
    $stmt->execute([$bike_id, $end_date, $start_date]);
    return (int) $stmt->fetchColumn() > 0;
}


function unitDayStatus(PDO $conn, array $bike, string $date): array
{
    if (($bike['status'] ?? '') === 'maintenance') {
        return ['maintenance', 'ซ่อม'];
    }

    if (($bike['status'] ?? '') !== 'available') {
        return ['booked', 'ไม่ว่าง'];
    }

    $stmt = $conn->prepare("SELECT booking_status FROM bookings WHERE bike_id = ? AND booking_status IN ('pending','approved') AND start_date <= ? AND end_date >= ? ORDER BY FIELD(booking_status, 'approved', 'pending') LIMIT 1");
    $stmt->execute([(int) $bike['id'], $date, $date]);
    $booking_status = $stmt->fetchColumn();

    if ($booking_status === 'approved') {
        return ['booked', 'ถูกจอง'];
    }

    if ($booking_status === 'pending') {
        return ['pending', 'รอยืนยัน'];
    }

    return ['available', 'ว่าง'];
}

function bikeStatusLabel(array $bike, bool $has_conflict): array
{
    if ($bike['status'] === 'maintenance') {
        return ['maintenance', 'ส่งซ่อมบำรุง', 'รถคันนี้ยังไม่พร้อมให้เช่า'];
    }

    if ($has_conflict) {
        return ['rented', 'ถูกจองในช่วงนี้', 'ช่วงวันที่นี้ถูกจองแล้ว'];
    }

    if ($bike['status'] === 'rented') {
        return ['rented', 'กำลังถูกเช่า', 'รถคันนี้ยังไม่พร้อมให้เช่า'];
    }

    return ['available', 'ว่าง', 'พร้อมจอง'];
}

$has_date_range = $start_date !== '' && $end_date !== '' && !$error;
$available_count = 0;
$rented_count = 0;
$maintenance_count = 0;
$unit_states = [];

foreach ($bikes as $bike) {
    $has_conflict = $has_date_range ? hasDateConflict($conn, (int) $bike['id'], $start_date, $end_date) : false;
    $unit_states[(int) $bike['id']] = $has_conflict;

    if ($bike['status'] === 'maintenance') {
        $maintenance_count++;
    } elseif ($bike['status'] === 'rented') {
        $rented_count++;
    }

    if ($bike['status'] === 'available' && !$has_conflict) {
        $available_count++;
    }
}

include 'includes/header.php';
?>
<section class="section bike-model-page">
    <div class="section-title">
        <div>
            <h2><?php echo htmlspecialchars($name); ?></h2>
            <p class="meta"><?php echo htmlspecialchars($brand); ?> | <?php echo htmlspecialchars($type); ?></p>
        </div>
        <a class="btn secondary border" href="bikes.php?type=<?php echo urlencode($type); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>"><?php echo currentLang() === 'en' ? 'Back to Models' : 'กลับไปรายการรุ่น'; ?></a>
    </div>

    <?php if ($error): ?><div class="alert error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <?php if (count($bikes) === 0): ?>
        <div class="alert error">ไม่พบข้อมูลรถรุ่นนี้</div>
    <?php else: ?>
        <form class="filter-bar" method="get" accept-charset="UTF-8">
            <input type="hidden" name="name" value="<?php echo htmlspecialchars($name); ?>">
            <input type="hidden" name="brand" value="<?php echo htmlspecialchars($brand); ?>">
            <input type="hidden" name="type" value="<?php echo htmlspecialchars($type); ?>">
            <label for="start_date"><?php echo currentLang() === 'en' ? 'Pickup Date' : 'วันที่รับรถ'; ?></label>
            <input type="date" name="start_date" id="start_date" min="<?php echo $today; ?>" value="<?php echo htmlspecialchars($start_date); ?>">
            <label for="end_date"><?php echo currentLang() === 'en' ? 'Return Date' : 'วันที่คืนรถ'; ?></label>
            <input type="date" name="end_date" id="end_date" min="<?php echo $start_date ?: $today; ?>" value="<?php echo htmlspecialchars($end_date); ?>">
            <button class="btn" type="submit"><?php echo currentLang() === 'en' ? 'Check Available Bikes' : 'เช็กคันที่ว่าง'; ?></button>
        </form>

        <div class="info-panel inventory-header compact-summary">
            <strong><?php echo currentLang() === 'en' ? 'This model has ' . count($bikes) . ' bike(s)' : 'รุ่นนี้มีทั้งหมด ' . count($bikes) . ' คัน'; ?></strong>
            <span><?php echo currentLang() === 'en' ? 'Available ' . $available_count . ' | Rented ' . $rented_count . ' | Maintenance ' . $maintenance_count : 'ว่าง ' . $available_count . ' | กำลังถูกเช่า ' . $rented_count . ' | ส่งซ่อมบำรุง ' . $maintenance_count; ?></span>
            <?php if ($has_date_range): ?>
                <span class="meta"><?php echo currentLang() === 'en' ? 'Checking dates ' . htmlspecialchars($start_date) . ' to ' . htmlspecialchars($end_date) : 'กำลังเช็กวันที่ ' . htmlspecialchars($start_date) . ' ถึง ' . htmlspecialchars($end_date); ?></span>
            <?php else: ?>
                <span class="meta">เลือกวันที่รับ-คืนรถเพื่อให้ระบบเช็กคันที่ว่างตรงช่วงเวลาจริง</span>
            <?php endif; ?>
        </div>

        <div class="grid unit-grid">
            <?php foreach ($bikes as $bike): ?>
                <?php
                $has_conflict = $unit_states[(int) $bike['id']] ?? false;
                [$status_class, $status_text, $reason] = bikeStatusLabel($bike, $has_conflict);
                $can_book = $bike['status'] === 'available' && !$has_conflict;
                $booking_url = 'booking.php?bike_id=' . urlencode($bike['id']);
                if ($has_date_range) {
                    $booking_url .= '&start_date=' . urlencode($start_date) . '&end_date=' . urlencode($end_date);
                }
                ?>
                <article class="card">
                    <img class="bike-img" src="<?php echo htmlspecialchars(bikeImageUrl($bike['image_url'])); ?>" alt="<?php echo htmlspecialchars($bike['name']); ?>" onerror="this.onerror=null;this.src='assets/img/bike-placeholder.svg';">
                    <div class="card-body">
                        <h3 class="bike-title"><?php echo htmlspecialchars($bike['name']); ?></h3>
                        <p class="meta">สี: <?php echo htmlspecialchars($bike['color'] ?: '-'); ?></p>
                        <p class="meta">ทะเบียน: <?php echo htmlspecialchars($bike['license_plate']); ?></p>
                        <p class="price"><?php echo number_format($bike['price_per_day']); ?> บาท/วัน</p>
                        <span class="badge <?php echo $status_class; ?>"><?php echo htmlspecialchars($status_text); ?></span>
                        <p class="meta"><?php echo htmlspecialchars($reason); ?></p>

                        <div class="mini-availability">
                            <strong>สถานะ 4 วันข้างหน้า</strong>
                            <div class="mini-availability-grid">
                                <?php for ($i = 0; $i < 4; $i++): ?>
                                    <?php
                                    $date = date('Y-m-d', strtotime('+' . $i . ' day'));
                                    [$day_status, $day_text] = unitDayStatus($conn, $bike, $date);
                                    $calendar_url = 'bike_calendar.php?bike_id=' . urlencode($bike['id']) . '&month=' . date('n', strtotime($date)) . '&year=' . date('Y', strtotime($date));
                                    ?>
                                    <a class="mini-day <?php echo $day_status; ?>" href="<?php echo htmlspecialchars($calendar_url); ?>">
                                        <span><?php echo date('j', strtotime($date)); ?></span>
                                        <small><?php echo htmlspecialchars($day_text); ?></small>
                                    </a>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <div class="actions top-space">
                            <?php if ($can_book): ?>
                                <a class="btn" href="<?php echo htmlspecialchars($booking_url); ?>"><?php echo currentLang() === 'en' ? 'Start Booking' : 'เริ่มจองคันนี้'; ?></a>
                            <?php else: ?>
                                <span class="btn disabled"><?php echo currentLang() === 'en' ? 'Cannot Book' : 'จองไม่ได้'; ?></span>
                            <?php endif; ?>
                            <a class="btn secondary border" href="bike_calendar.php?bike_id=<?php echo urlencode($bike['id']); ?>"><?php echo currentLang() === 'en' ? 'View Availability Calendar' : 'ดูปฏิทินวันว่าง'; ?></a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php include 'includes/footer.php'; ?>
