<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

pageStart('Chính sách bán hàng');
?>

<section class="manage-panel">
    <p><?= nl2br(e(setting('policy', 'Chính sách đang được cập nhật.'))) ?></p>
</section>

<?php pageEnd(); ?>
