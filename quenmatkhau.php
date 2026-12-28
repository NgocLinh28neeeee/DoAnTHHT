<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// ========================================
// QUEN MAT KHAU BANG MA OTP (HE THONG GIA DINH)
// Web chua co may chu email nen ma OTP hien ngay tren man hinh.
//
// true:  hien ma OTP tren man hinh, CHI khi mo web bang localhost
// false: tat, khach phai cho Admin cap lien ket dat lai mat khau
//
// Khi dua web len mang that: doi thanh false, vi ai biet email
// cua nguoi khac cung xem duoc ma va doi duoc mat khau cua ho.
// ========================================

const HIEN_OTP_DEMO = true;

const OTP_SECONDS = 300;    // Ma co hieu luc 5 phut
const OTP_MAX_TRIES = 5;    // Nhap sai 5 lan thi phai lam lai tu dau

$otpDemo = HIEN_OTP_DEMO && in_array(
    $_SERVER['REMOTE_ADDR'] ?? '',
    ['127.0.0.1', '::1'],
    true
);

// Ma dang cho nhap, gan voi dung trinh duyet da yeu cau
$otp = $otpDemo ? ($_SESSION['reset_otp'] ?? null) : null;

// Het han, hoac bam "Quen mat khau" lai tu trang dang nhap: lam tu dau
$fromLogin = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH)
    === url('frontend/dang_nhap/login.php');

if ($otp && $_SERVER['REQUEST_METHOD'] !== 'POST' &&
    ($otp['expires'] <= time() || $fromLogin)) {

    unset($_SESSION['reset_otp']);
    $otp = null;
}

// Tao 6 chu so ngau nhien, khac voi ma vua dung
function newOtpCode($old = '')
{
    do {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    } while ($code === $old);

    return $code;
}

// Kiem tra mat khau moi, dung chung cho OTP va lien ket
function newPasswordFromForm()
{
    $new = (string) ($_POST['new_password'] ?? '');

    if (mb_strlen($new) < 8 || strlen($new) > 72) {
        throw new DomainException('Mật khẩu phải từ 8 ký tự đến 72 byte.');
    }

    if ($new !== (string) ($_POST['confirm_password'] ?? '')) {
        throw new DomainException('Mật khẩu xác nhận không khớp.');
    }

    return password_hash($new, PASSWORD_DEFAULT);
}

$token = getStr('token');
$reset = null;

if ($token !== '') {

    $reset = preg_match('/^[a-f0-9]{64}$/', $token)
        ? dbRow(
            "SELECT r.id, r.user_id FROM password_resets r
             JOIN users u ON u.id = r.user_id AND u.status = 1
             WHERE r.token_hash = ? AND r.status = 'issued' AND r.expires_at > ?",
            [hash('sha256', $token), time()]
        )
        : null;

    if (!$reset) {
        abortPage(404, 'Liên kết không đúng, đã dùng hoặc đã hết hạn.');
    }
}

$done = false;    // true khi da doi xong mat khau

handlePost(function ($action) use ($reset, $otpDemo, $otp, &$done) {

    // ---- Tao ma OTP moi (gui lan dau hoac gui lai) ----

    if ($otpDemo && ($action === 'request' || ($action === 'resend' && $otp))) {

        $user = dbRow(
            "SELECT id, email FROM users WHERE email = ? AND status = 1",
            [$action === 'resend' ? $otp['email'] : postText('email')]
        );

        if (!$user) {
            throw new DomainException(
                'Email này chưa đăng ký tài khoản hoặc tài khoản đang bị khóa. '
                . 'Hãy nhập đúng email bạn đã đăng ký.'
            );
        }

        $_SESSION['reset_otp'] = [
            'user_id' => (int) $user['id'],
            'email' => $user['email'],
            'code' => newOtpCode(),
            'expires' => time() + OTP_SECONDS,
            'tries' => 0,
            'verified' => false
        ];

        return $action === 'resend' ? 'Đã tạo mã OTP mới.' : 'Đã tạo mã OTP.';
    }

    // ---- Het thoi gian thi lam lai tu dau ----

    if (in_array($action, ['otp_check', 'otp_reset'], true) &&
        (!$otp || $otp['expires'] <= time())) {

        unset($_SESSION['reset_otp']);
        throw new DomainException('Đã hết thời gian. Hãy lấy mã OTP mới.');
    }

    // ---- Buoc 2: kiem tra ma OTP ----

    if ($action === 'otp_check') {

        if (!hash_equals($otp['code'], postText('otp'))) {

            $left = OTP_MAX_TRIES - (++$_SESSION['reset_otp']['tries']);

            if ($left <= 0) {
                unset($_SESSION['reset_otp']);
                throw new DomainException(
                    'Bạn đã nhập sai quá nhiều lần. Hãy nhập email để làm lại.'
                );
            }

            // Moi ma chi dung mot lan: nhap sai la doi sang ma khac
            $_SESSION['reset_otp']['code'] = newOtpCode($otp['code']);
            $_SESSION['reset_otp']['expires'] = time() + OTP_SECONDS;

            throw new DomainException(
                'Mã OTP không đúng nên đã bị hủy. Hãy nhập mã mới bên dưới, '
                . 'bạn còn ' . $left . ' lần thử.'
            );
        }

        // Dung ma: mo buoc dat mat khau, cho them 5 phut de nhap
        $_SESSION['reset_otp']['verified'] = true;
        $_SESSION['reset_otp']['expires'] = time() + OTP_SECONDS;

        return 'Mã OTP chính xác. Hãy đặt mật khẩu mới.';
    }

    // ---- Buoc 3: dat mat khau moi, chi khi da qua buoc 2 ----

    if ($action === 'otp_reset') {

        if (empty($otp['verified'])) {
            throw new DomainException('Hãy xác nhận mã OTP trước.');
        }

        $hash = newPasswordFromForm();

        if (!dbVal(
            "SELECT id FROM users WHERE id = ? AND status = 1 FOR UPDATE",
            [$otp['user_id']]
        )) {
            unset($_SESSION['reset_otp']);
            throw new DomainException('Tài khoản không còn hoạt động.');
        }

        dbRun(
            "UPDATE users SET password = ? WHERE id = ?",
            [$hash, $otp['user_id']]
        );

        // Huy cac yeu cau va lien ket cu cua tai khoan nay
        dbRun(
            "UPDATE password_resets SET status = 'cancelled', token_hash = NULL
             WHERE user_id = ? AND status IN ('requested', 'issued')",
            [$otp['user_id']]
        );

        audit('user_reset_otp', 'user#' . $otp['user_id'], $otp['email']);

        unset($_SESSION['reset_otp']);

        $done = true;

        return 'Đã đặt lại mật khẩu. Hãy đăng nhập bằng mật khẩu mới.';
    }

    // ---- Cach cu: cho Admin cap lien ket ----

    if ($action === 'request') {

        $id = dbVal(
            "SELECT id FROM users WHERE email = ? AND status = 1",
            [postText('email')]
        );

        if ($id && !dbVal(
            "SELECT id FROM password_resets
             WHERE user_id = ? AND status = 'requested'",
            [(int) $id]
        )) {
            dbRun(
                "INSERT INTO password_resets (user_id) VALUES (?)",
                [(int) $id]
            );
        }

        // Cung mot cau tra loi de khong lo email nao co tai khoan
        return 'Nếu email có tài khoản, yêu cầu đã được gửi. '
            . 'Quản trị viên sẽ liên hệ để cấp liên kết đặt lại mật khẩu.';
    }

    if ($action === 'reset' && $reset) {

        $hash = newPasswordFromForm();

        // Lien ket chi dung duoc mot lan
        if (dbRun(
            "UPDATE password_resets SET status = 'used', token_hash = NULL
             WHERE id = ? AND status = 'issued'",
            [(int) $reset['id']]
        ) !== 1) {
            throw new DomainException('Liên kết đã được sử dụng.');
        }

        dbRun(
            "UPDATE users SET password = ? WHERE id = ?",
            [$hash, (int) $reset['user_id']]
        );

        $done = true;

        return 'Đã đặt lại mật khẩu. Hãy đăng nhập bằng mật khẩu mới.';
    }

    return null;

}, function () use ($token, &$done) {

    $failed = ($_SESSION['shop_message']['error'] ?? false) && $token !== '';

    // Doi xong mat khau: ve trang dang nhap va hien thong bao o do
    if ($done && !($_SESSION['shop_message']['error'] ?? false)) {

        $_SESSION['success_message'] = $_SESSION['shop_message']['text'] ?? '';

        unset(
            $_SESSION['shop_message'],
            $_SESSION['user_id'],
            $_SESSION['password_mark']
        );

        return 'frontend/dang_nhap/login.php';
    }

    return 'frontend/dang_nhap/quenmatkhau.php' . ($failed ? '?token=' . $token : '');
});

pageStart($reset || !empty($otp['verified'])
    ? 'Đặt mật khẩu mới'
    : ($otp ? 'Xác nhận mã OTP' : 'Quên mật khẩu'));
?>

<section class="manage-panel narrow-panel">

    <form method="POST">

        <?= csrfField() ?>

        <?php if ($reset): ?>

            <div class="form-group">
                <label for="new_password">Mật khẩu mới</label>
                <input type="password" name="new_password" id="new_password"
                       minlength="8" autocomplete="new-password" required>
            </div>
            <div class="form-group">
                <label for="confirm_password">Nhập lại mật khẩu mới</label>
                <input type="password" name="confirm_password" id="confirm_password"
                       autocomplete="new-password" required>
            </div>
            <button class="btn btn-primary" name="action" value="reset">Đặt lại mật khẩu</button>

        <?php elseif ($otp && !empty($otp['verified'])): ?>

            <!-- BUOC 3: DAT MAT KHAU MOI -->

            <p>Tài khoản: <strong><?= e($otp['email']) ?></strong></p>

            <div class="form-group">
                <label for="new_password">Mật khẩu mới (từ 8 ký tự)</label>
                <input type="password" name="new_password" id="new_password"
                       minlength="8" autocomplete="new-password" required autofocus>
            </div>
            <div class="form-group">
                <label for="confirm_password">Nhập lại mật khẩu mới</label>
                <input type="password" name="confirm_password" id="confirm_password"
                       autocomplete="new-password" required>
            </div>

            <div class="otp-buttons">
                <button class="btn btn-primary" name="action" value="otp_reset">Đặt lại mật khẩu</button>
            </div>

        <?php elseif ($otp): ?>

            <!-- BUOC 2: XAC NHAN MA OTP -->

            <!-- HOP THU MO PHONG: noi hien ma OTP -->

            <div class="otp-mail">
                <small>Email mô phỏng gửi tới <?= e($otp['email']) ?></small>
                <p>Mã OTP đặt lại mật khẩu của bạn là</p>
                <strong id="otpCode"><?= e($otp['code']) ?></strong>
                <p id="otpTimer" data-seconds="<?= max(0, $otp['expires'] - time()) ?>">
                    Mã có hiệu lực trong 5 phút.
                </p>
            </div>

            <div class="form-group">
                <label for="otp">Mã OTP</label>
                <input name="otp" id="otp" inputmode="numeric"
                       pattern="[0-9]{6}" maxlength="6"
                       title="Nhập đủ 6 chữ số"
                       autocomplete="one-time-code" required autofocus>
            </div>
            <div class="otp-buttons">
                <button class="btn btn-primary" name="action" value="otp_check">Xác nhận mã</button>
                <button class="btn btn-outline" name="action" value="resend" formnovalidate>Lấy mã mới</button>
            </div>

        <?php else: ?>

            <p>
                <?= $otpDemo
                    ? 'Nhập đúng email bạn đã đăng ký tài khoản. Mã OTP chỉ gửi tới email đó.'
                    : 'Nhập email đăng ký. Quản trị viên sẽ xác minh rồi cấp liên kết đặt lại mật khẩu.' ?>
            </p>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" name="email" id="email" maxlength="150" required>
            </div>
            <button class="btn btn-primary" name="action" value="request">
                <?= $otpDemo ? 'Nhận mã OTP' : 'Gửi yêu cầu' ?></button>

        <?php endif; ?>

    </form>

    <a class="continue-shopping" href="<?= url('frontend/dang_nhap/login.php') ?>">Về trang đăng nhập</a>

</section>

<style>
.otp-mail { margin-bottom: 22px; padding: 20px; background: var(--butter-light); border: 2px dashed #E3C96B; border-radius: 16px; text-align: center; }
.otp-mail small { display: block; margin-bottom: 10px; color: var(--muted); overflow-wrap: anywhere; }
.otp-mail strong { display: block; margin: 4px 0; font-family: var(--font-display); font-size: 42px; letter-spacing: .16em; line-height: 1.25; text-indent: .16em; }
.otp-mail p { font-size: 14px; }
.narrow-panel form > p { margin-bottom: 18px; overflow-wrap: anywhere; }
.otp-buttons { display: flex; flex-wrap: wrap; gap: 8px; }
.otp-buttons .btn { flex: 1 1 auto; }
</style>

<script>
// Dem nguoc thoi gian con lai cua ma OTP
(function () {

    const timer = document.getElementById('otpTimer');

    if (!timer) return;

    const end = Date.now() + Number(timer.dataset.seconds) * 1000;

    function tick() {

        const left = Math.max(0, Math.ceil((end - Date.now()) / 1000));

        timer.textContent = left > 0
            ? 'Còn hiệu lực ' + Math.floor(left / 60) + ':'
                + String(left % 60).padStart(2, '0')
            : 'Mã đã hết hạn, hãy bấm “Lấy mã mới”.';

        if (left > 0) setTimeout(tick, 500);
    }

    tick();
})();
</script>

<?php pageEnd(); ?>