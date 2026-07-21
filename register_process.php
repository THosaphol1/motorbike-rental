<?php
require_once 'config/db.php';
require_once 'includes/lang.php';
require_once 'includes/account_verification.php';

ensureAccountVerificationColumns($conn);

function redirectRegister(string $message, bool $success = false): void
{
    $key = $success ? 'success' : 'error';
    header('Location: register.php?' . $key . '=' . urlencode($message));
    exit;
}

function uploadRegisterDocument(array $file, string $prefix): ?string
{
    if (!isset($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }

    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed, true)) {
        return null;
    }

    $dir = __DIR__ . '/uploads/accounts';
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    $filename = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target = $dir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        return null;
    }

    return 'uploads/accounts/' . $filename;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: register.php');
    exit;
}

$first_name = trim($_POST['first_name'] ?? '');
$last_name = trim($_POST['last_name'] ?? '');
$full_name = trim($first_name . ' ' . $last_name);
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$phone = trim($_POST['phone'] ?? '');
$address = trim($_POST['address'] ?? '');
$customer_type = ($_POST['customer_type'] ?? 'thai') === 'foreigner' ? 'foreigner' : 'thai';

if ($full_name === '' || $email === '' || $password === '' || $phone === '') {
    redirectRegister('กรุณากรอกข้อมูลให้ครบ');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    redirectRegister('รูปแบบอีเมลไม่ถูกต้อง');
}

if (strlen($password) < 6) {
    redirectRegister('รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร');
}

$id_card_image = uploadRegisterDocument($_FILES['id_card_image'] ?? [], $customer_type === 'foreigner' ? 'passport' : 'idcard');
$license_image = uploadRegisterDocument($_FILES['license_image'] ?? [], $customer_type === 'foreigner' ? 'idp_license' : 'license');

if (!$id_card_image || !$license_image) {
    redirectRegister('กรุณาอัปโหลดเอกสารให้ครบ และรองรับเฉพาะไฟล์ jpg, png, webp หรือ pdf');
}

$check = $conn->prepare('SELECT id FROM accounts WHERE email = ? LIMIT 1');
$check->execute([$email]);
if ($check->fetch(PDO::FETCH_ASSOC)) {
    redirectRegister('อีเมลนี้ถูกใช้งานแล้ว');
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$note = $customer_type === 'foreigner'
    ? 'เปิดใช้งานอัตโนมัติ กรุณานำ Passport, ใบขับขี่ประเทศต้นทาง และ IDP ตัวจริงมาในวันรับรถ'
    : 'เปิดใช้งานอัตโนมัติ กรุณานำบัตรประชาชนและใบขับขี่ตัวจริงมาในวันรับรถ';

$stmt = $conn->prepare("
    INSERT INTO accounts
    (role, username, full_name, phone, email, password, customer_type, address, id_card_image, license_image, verify_status, verify_note, verified_at)
    VALUES
    ('user', NULL, ?, ?, ?, ?, ?, ?, ?, ?, 'approved', ?, NOW())
");

$stmt->execute([
    $full_name,
    $phone,
    $email,
    $hash,
    $customer_type,
    $address,
    $id_card_image,
    $license_image,
    $note
]);

$message = currentLang() === 'en'
    ? 'Registration completed. You can log in and book a motorbike immediately.'
    : 'สมัครสมาชิกสำเร็จ สามารถเข้าสู่ระบบและจองรถได้ทันที';

header('Location: login.php?notice=' . urlencode($message));
exit;
?>
