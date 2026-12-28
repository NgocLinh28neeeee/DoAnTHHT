<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// ========================================
// CHINH SACH BAN HANG
// Noi dung nhap o Admin > Cau hinh, trang nay tu trinh bay:
//   dong "1. Ten muc"  -> tieu de cua mot muc
//   dong "- noi dung"  -> mot y trong danh sach
//   dong khac          -> doan van
// ========================================

$sections = [];
$intro = [];

// Moi muc: ['number' => so, 'title' => ten, 'blocks' => [[la y, noi dung], ...]]
foreach (preg_split('/\R/u', setting('policy')) as $line) {

    $line = trim($line);

    if ($line === '') {
        continue;
    }

    if (preg_match('/^(\d{1,2})[.)](?:\s+(.+))?$/u', $line, $match)) {
        $sections[] = ['number' => $match[1], 'title' => $match[2] ?? '', 'blocks' => []];
        continue;
    }

    // Chi go "7." roi xuong dong: dong ngan ngay sau la ten muc
    $last = count($sections) - 1;

    if ($last >= 0 && $sections[$last]['title'] === '' && !$sections[$last]['blocks'] &&
        mb_strlen($line) <= 60 && !preg_match('/^[-–•*+]/u', $line)) {
        $sections[$last]['title'] = $line;
        continue;
    }

    $isItem = preg_match('/^[-–•*+]\s*(.+)$/u', $line, $match) === 1;
    $block = [$isItem, $isItem ? $match[1] : $line];

    if ($sections) {
        $sections[count($sections) - 1]['blocks'][] = $block;
    } else {
        $intro[] = $block;
    }
}

// Muc chua dat ten thi tam goi la "Muc 7"
foreach ($sections as $n => $s) {
    if ($s['title'] === '') {
        $sections[$n]['title'] = 'Mục ' . $s['number'];
    }
}

// In cac y va doan van
function printPolicy(array $blocks)
{
    $open = false;

    foreach ($blocks as [$isItem, $text]) {

        if ($isItem !== $open) {
            echo $isItem ? '<ul>' : '</ul>';
            $open = $isItem;
        }

        echo $isItem ? '<li>' . e($text) . '</li>' : '<p>' . e($text) . '</p>';
    }

    echo $open ? '</ul>' : '';
}

pageStart('Chính sách bán hàng', 'Quy định áp dụng khi mua và bán hàng trên website.');
?>

<div class="policy-layout<?= $sections ? '' : ' is-plain' ?>">

    <?php if ($sections): ?>
        <nav class="policy-menu" aria-label="Các mục của chính sách">
            <?php foreach ($sections as $n => $s): ?>
                <a href="#muc-<?= $n + 1 ?>"><b><?= e($s['number']) ?></b> <span><?= e($s['title']) ?></span></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <div class="manage-panel policy-text">

        <?php if ($intro): ?>
            <div class="policy-intro"><?php printPolicy($intro); ?></div>
        <?php elseif (!$sections): ?>
            <p>Chính sách đang được cập nhật.</p>
        <?php endif; ?>

        <?php foreach ($sections as $n => $s): ?>
            <section id="muc-<?= $n + 1 ?>">
                <h2><b><?= e($s['number']) ?></b> <span><?= e($s['title']) ?></span></h2>
                <?php printPolicy($s['blocks']); ?>
            </section>
        <?php endforeach; ?>

        <p class="policy-help">
            Còn thắc mắc?
            <a href="<?= e(url('frontend/shopping/yeucau.php?hotro=1')) ?>">Gửi yêu cầu hỗ trợ</a>
        </p>

    </div>

</div>

<?php pageEnd(); ?>