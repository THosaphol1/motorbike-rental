<?php
require_once 'includes/lang.php';
$page_title = 'สมัครสมาชิก | ระบบเช่ามอเตอร์ไซค์';

$lang = currentLang();

$content = [
    'th' => [
        'title' => 'สมัครสมาชิก',
        'subtitle' => 'สร้างบัญชีสำหรับจองรถมอเตอร์ไซค์ออนไลน์',
        'language_label' => 'ภาษา',
        'customer_type' => 'ประเภทลูกค้า',
        'thai_customer' => 'ลูกค้าคนไทย',
        'foreign_customer' => 'Foreign customer / ลูกค้าต่างชาติ',
        'foreign_note_title' => 'สำหรับลูกค้าต่างชาติ',
        'foreign_note' => 'กรุณากรอกชื่อให้ตรงกับ Passport และเตรียม Passport ตัวจริง, ใบขับขี่ประเทศต้นทาง และใบขับขี่สากล (IDP) ตอนมารับรถหน้าร้าน',
        'first_name' => 'ชื่อ',
        'last_name' => 'นามสกุล',
        'email' => 'อีเมล',
        'password' => 'รหัสผ่าน',
        'phone' => 'เบอร์โทรศัพท์',
        'address' => 'ที่อยู่',
        'citizen_card' => 'บัตรประชาชน / Passport',
        'driver_license' => 'ใบขับขี่ / International Driving Permit',
        'citizen_help' => 'คนไทย: อัปโหลดบัตรประชาชน | ต่างชาติ: อัปโหลดหน้า Passport',
        'license_help' => 'คนไทย: อัปโหลดใบขับขี่ | ต่างชาติ: อัปโหลดใบขับขี่หรือ IDP',
        'submit' => 'สมัครสมาชิก',
        'login_text' => 'มีบัญชีอยู่แล้ว?',
        'login_link' => 'เข้าสู่ระบบ',
        'placeholder_first' => 'กรอกชื่อ',
        'placeholder_last' => 'กรอกนามสกุล',
        'placeholder_email' => 'example@email.com',
        'placeholder_password' => 'อย่างน้อย 6 ตัวอักษร',
        'placeholder_phone' => 'เบอร์โทร หรือ WhatsApp / Line',
        'placeholder_address' => 'ที่อยู่หรือที่พักในไทย',
    ],
    'en' => [
        'title' => 'Create Account',
        'subtitle' => 'Register an account to book a motorbike online',
        'language_label' => 'Language',
        'customer_type' => 'Customer Type',
        'thai_customer' => 'Thai customer',
        'foreign_customer' => 'Foreign customer',
        'foreign_note_title' => 'For foreign customers',
        'foreign_note' => 'Please use the same name as your passport. Bring your original passport, home-country driving license, and International Driving Permit (IDP) when picking up the bike.',
        'first_name' => 'First Name',
        'last_name' => 'Last Name',
        'email' => 'Email',
        'password' => 'Password',
        'phone' => 'Phone / WhatsApp / Line',
        'address' => 'Address in Thailand / Hotel',
        'citizen_card' => 'Passport / National ID',
        'driver_license' => 'Driving License / International Driving Permit',
        'citizen_help' => 'Thai customers: upload Thai ID card | Foreign customers: upload passport page',
        'license_help' => 'Thai customers: upload motorcycle license | Foreign customers: upload driving license or IDP',
        'submit' => 'Create Account',
        'login_text' => 'Already have an account?',
        'login_link' => 'Login',
        'placeholder_first' => 'Enter first name',
        'placeholder_last' => 'Enter last name',
        'placeholder_email' => 'example@email.com',
        'placeholder_password' => 'At least 6 characters',
        'placeholder_phone' => 'Phone, WhatsApp, or Line',
        'placeholder_address' => 'Address or hotel in Thailand',
    ],
];

$c = $content[$lang];

include 'includes/header.php';
?>

<section class="auth-page register-language-page auth-modern-page register-modern-page">
    <div class="auth-card register-card-wide auth-modern-card register-modern-card">
        <div class="auth-logo-block">
            <div class="auth-logo-mark">M</div>
            <div>
                <strong>MotoRent</strong>
                <span><?php echo $lang === 'en' ? 'Create your rental account' : 'สร้างบัญชีสำหรับเช่ารถ'; ?></span>
            </div>
        </div>
        <div class="auth-head">
            <div>
                <span class="eyebrow"><?php echo $lang === 'en' ? 'Register' : 'Register'; ?></span>
                <h1><?php echo htmlspecialchars($c['title']); ?></h1>
                <p class="meta"><?php echo htmlspecialchars($c['subtitle']); ?></p>
            </div>

            <div class="register-language-card">
                <span><?php echo htmlspecialchars($c['language_label']); ?></span>
                <a class="<?php echo $lang === 'th' ? 'active' : ''; ?>" href="<?php echo langUrl('th'); ?>">ไทย</a>
                <a class="<?php echo $lang === 'en' ? 'active' : ''; ?>" href="<?php echo langUrl('en'); ?>">English</a>
            </div>
        </div>

        <?php if (isset($_GET['error'])): ?>
            <div class="alert error"><?php echo htmlspecialchars($_GET['error']); ?></div>
        <?php endif; ?>

        <?php if (isset($_GET['success'])): ?>
            <div class="alert success"><?php echo htmlspecialchars($_GET['success']); ?></div>
        <?php endif; ?>

        <form action="register_process.php" method="post" enctype="multipart/form-data" class="form-grid register-form-grid" accept-charset="UTF-8">
            <input type="hidden" name="customer_type" id="customer_type_hidden" value="<?php echo $lang === 'en' ? 'foreigner' : 'thai'; ?>">

            <div class="field full">
                <label><?php echo htmlspecialchars($c['customer_type']); ?></label>
                <div class="customer-type-switch">
                    <button type="button" class="customer-type-btn active" data-type="thai"><?php echo htmlspecialchars($c['thai_customer']); ?></button>
                    <button type="button" class="customer-type-btn" data-type="foreigner"><?php echo htmlspecialchars($c['foreign_customer']); ?></button>
                </div>
            </div>

            <div class="field full foreign-register-note" id="foreign_register_note">
                <strong><?php echo htmlspecialchars($c['foreign_note_title']); ?></strong>
                <p><?php echo htmlspecialchars($c['foreign_note']); ?></p>
            </div>

            <div class="field">
                <label for="first_name"><?php echo htmlspecialchars($c['first_name']); ?></label>
                <input type="text" id="first_name" name="first_name" placeholder="<?php echo htmlspecialchars($c['placeholder_first']); ?>" required>
            </div>

            <div class="field">
                <label for="last_name"><?php echo htmlspecialchars($c['last_name']); ?></label>
                <input type="text" id="last_name" name="last_name" placeholder="<?php echo htmlspecialchars($c['placeholder_last']); ?>" required>
            </div>

            <div class="field">
                <label for="email"><?php echo htmlspecialchars($c['email']); ?></label>
                <input type="email" id="email" name="email" placeholder="<?php echo htmlspecialchars($c['placeholder_email']); ?>" required>
            </div>

            <div class="field">
                <label for="password"><?php echo htmlspecialchars($c['password']); ?></label>
                <input type="password" id="password" name="password" placeholder="<?php echo htmlspecialchars($c['placeholder_password']); ?>" minlength="6" required>
            </div>

            <div class="field">
                <label for="phone"><?php echo htmlspecialchars($c['phone']); ?></label>
                <input type="text" id="phone" name="phone" placeholder="<?php echo htmlspecialchars($c['placeholder_phone']); ?>" required>
            </div>

            <div class="field">
                <label for="address"><?php echo htmlspecialchars($c['address']); ?></label>
                <input type="text" id="address" name="address" placeholder="<?php echo htmlspecialchars($c['placeholder_address']); ?>">
            </div>

            <div class="field">
                <label for="id_card_image"><?php echo htmlspecialchars($c['citizen_card']); ?></label>
                <input type="file" id="id_card_image" name="id_card_image" accept="image/png,image/jpeg,image/webp" required>
                <small><?php echo htmlspecialchars($c['citizen_help']); ?></small>
            </div>

            <div class="field">
                <label for="license_image"><?php echo htmlspecialchars($c['driver_license']); ?></label>
                <input type="file" id="license_image" name="license_image" accept="image/png,image/jpeg,image/webp" required>
                <small><?php echo htmlspecialchars($c['license_help']); ?></small>
            </div>

            <div class="actions full top-space">
                <button type="submit" class="btn auth-main-btn"><?php echo htmlspecialchars($c['submit']); ?></button>
                <a class="btn secondary border auth-secondary-btn" href="login.php"><?php echo htmlspecialchars($c['login_link']); ?></a>
            </div>
        </form>
    </div>
</section>

<script>
const typeButtons = document.querySelectorAll('.customer-type-btn');
const typeHidden = document.getElementById('customer_type_hidden');
const foreignNote = document.getElementById('foreign_register_note');

function setCustomerType(type) {
    typeHidden.value = type;

    typeButtons.forEach(btn => {
        btn.classList.toggle('active', btn.dataset.type === type);
    });

    foreignNote.style.display = type === 'foreigner' ? 'block' : 'none';
}

typeButtons.forEach(btn => {
    btn.addEventListener('click', () => setCustomerType(btn.dataset.type));
});

setCustomerType('<?php echo $lang === 'en' ? 'foreigner' : 'thai'; ?>');
</script>

<?php include 'includes/footer.php'; ?>
