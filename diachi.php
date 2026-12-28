<?php

// ========================================
// SO DIA CHI NHAN HANG
// Dung chung cho trang Dat hang va trang Tai khoan
// ========================================

// Dia chi da luu cua khach, dia chi mac dinh dung dau
function savedAddresses($userId)
{
    return dbAll(
        "SELECT * FROM addresses WHERE user_id = ?
         ORDER BY is_default DESC, id DESC",
        [(int) $userId]
    );
}

// Danh sach tinh va phuong xa: ['Thành phố Hải Phòng' => ['Phường Lê Chân', ...]]
function wardList()
{
    static $list = null;

    if ($list === null) {
        $list = json_decode((string) file_get_contents(
            ROOT . '/frontend/js/tinh_xa.json'
        ), true) ?: [];
    }

    return $list;
}

function checkReceiver($name, $phone, $address)
{
    if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
        throw new DomainException('Họ tên người nhận không hợp lệ.');
    }

    if (vnPhone($phone) === '') {
        throw new DomainException(PHONE_ERROR);
    }

    if (mb_strlen($address) < 5 || mb_strlen($address) > 255) {
        throw new DomainException('Vui lòng nhập địa chỉ nhận hàng hợp lệ.');
    }
}

// Noi dung khach vua gui tu form dia chi
function postedAddress()
{
    return [
        'id' => postInt('addr_id'),
        'receiver_name' => postText('addr_name'),
        // Sai dinh dang thi giu nguyen chu da nhap de khach sua
        'phone' => vnPhone(postText('addr_phone')) ?: postText('addr_phone'),
        'province' => postText('addr_province'),
        'ward' => postText('addr_ward'),
        'detail' => trim(preg_replace('/\s+/u', ' ', postText('addr_detail')), ' ,'),
        'kind' => in_array(postText('addr_kind'), ['home', 'office'], true)
            ? postText('addr_kind') : '',
        'is_default' => postText('addr_default') === '1' ? 1 : 0
    ];
}

// Them hoac sua dia chi, tra ve dong vua luu. Goi ben trong giao dich.
function saveAddress($userId, array $a)
{
    // Tinh va phuong xa phai co that trong danh sach
    if (!in_array($a['ward'], wardList()[$a['province']] ?? [], true)) {
        throw new DomainException('Vui lòng chọn Tỉnh/Thành phố và Phường/Xã.');
    }

    if (mb_strlen($a['detail']) < 2) {
        throw new DomainException('Vui lòng nhập địa chỉ cụ thể.');
    }

    $address = $a['detail'] . ', ' . $a['ward'] . ', ' . $a['province'];

    if (mb_strlen($address) > 255) {
        throw new DomainException('Địa chỉ cụ thể quá dài.');
    }

    checkReceiver($a['receiver_name'], $a['phone'], $address);

    // Khoa tai khoan de hai yeu cau cung luc khong luu trung
    dbVal("SELECT id FROM users WHERE id = ? FOR UPDATE", [$userId]);

    $saved = array_column(savedAddresses($userId), null, 'id');
    $id = (int) $a['id'];

    // Chi sua duoc dia chi cua chinh minh
    if ($id > 0 && !isset($saved[$id])) {
        throw new DomainException('Không tìm thấy địa chỉ của bạn.');
    }

    // Them mot dia chi giong het dia chi da co thi dung lai dia chi do
    if ($id < 1) {
        foreach ($saved as $s) {
            if ($s['receiver_name'] === $a['receiver_name'] &&
                $s['phone'] === $a['phone'] && $s['address'] === $address) {
                $id = (int) $s['id'];
            }
        }
    }

    $values = [
        $a['receiver_name'], $a['phone'], $address,
        $a['province'], $a['ward'], $a['detail'], $a['kind'] ?: null
    ];

    if ($id > 0) {

        dbRun(
            "UPDATE addresses SET receiver_name = ?, phone = ?, address = ?,
                province = ?, ward = ?, detail = ?, kind = ?
             WHERE id = ? AND user_id = ?",
            array_merge($values, [$id, $userId])
        );

    } else {

        if (count($saved) >= 10) {
            throw new DomainException('Mỗi tài khoản lưu tối đa 10 địa chỉ.');
        }

        dbRun(
            "INSERT INTO addresses (receiver_name, phone, address, province,
                ward, detail, kind, user_id, is_default)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)",
            array_merge($values, [$userId])
        );

        $id = (int) $GLOBALS['conn']->insert_id;
    }

    // Dia chi dau tien luon la mac dinh
    if ($a['is_default'] || !in_array(1, array_map('intval',
        array_column($saved, 'is_default')), true)) {

        dbRun(
            "UPDATE addresses SET is_default = (id = ?) WHERE user_id = ?",
            [$id, $userId]
        );
    }

    return dbRow("SELECT * FROM addresses WHERE id = ?", [$id]);
}

// Du lieu cua mot dia chi cho form. Dia chi luu kieu cu (mot dong chu)
// thi tach thu tinh, phuong xa; khong tach duoc thi khach tu chon.
function addressParts(array $a)
{
    $a['detail'] = $a['detail'] ?? '';

    if (empty($a['province']) && $a['detail'] === '' && !empty($a['address'])) {

        $parts = array_map('trim', explode(',', $a['address']));

        $same = function ($full, $text) {
            return mb_strtolower($full) === mb_strtolower($text)
                || mb_strtolower(preg_replace(
                    '/^(Thành phố|Tỉnh|Phường|Xã|Đặc khu) /u', '', $full
                )) === mb_strtolower(preg_replace('/^(TP\.?|Tỉnh|Thành phố|Phường|Xã|P\.?) */iu', '', $text));
        };

        foreach (wardList() as $province => $wards) {

            if (count($parts) > 1 && $same($province, end($parts))) {

                $a['province'] = $province;
                array_pop($parts);

                foreach ($wards as $ward) {
                    if (count($parts) > 1 && $same($ward, end($parts))) {
                        $a['ward'] = $ward;
                        array_pop($parts);
                        break;
                    }
                }

                break;
            }
        }

        $a['detail'] = implode(', ', $parts);
    }

    return [
        'id' => (int) ($a['id'] ?? 0),
        'name' => $a['receiver_name'] ?? '',
        'phone' => $a['phone'] ?? '',
        'province' => $a['province'] ?? '',
        'ward' => $a['ward'] ?? '',
        'detail' => $a['detail'],
        'kind' => $a['kind'] ?? '',
        'default' => (int) ($a['is_default'] ?? 0)
    ];
}

function addressKind($kind)
{
    return ['home' => 'Nhà riêng', 'office' => 'Văn phòng'][$kind] ?? '';
}

// Cac o nhap cua form dia chi. $lockDefault: dia chi nay bat buoc la mac dinh
function addressFields(array $a, $lockDefault = false)
{
    $v = addressParts($a);
    $area = implode(', ', array_filter([$v['province'], $v['ward']]));
    ?>

    <div class="addr-form" id="addressForm"
         data-list="<?= e(url('frontend/js/tinh_xa.json')) ?>">

        <input type="hidden" name="addr_id" value="<?= $v['id'] ?>">
        <input type="hidden" name="addr_province" value="<?= e($v['province']) ?>">
        <input type="hidden" name="addr_ward" value="<?= e($v['ward']) ?>">

        <div class="addr-field">
            <label for="addrName">Họ và tên</label>
            <input name="addr_name" id="addrName" maxlength="150"
                   autocomplete="name" value="<?= e($v['name']) ?>">
        </div>

        <div class="addr-field">
            <label for="addrPhone">Số điện thoại</label>
            <input type="tel" name="addr_phone" id="addrPhone" maxlength="20"
                   autocomplete="tel" value="<?= e($v['phone']) ?>">
        </div>

        <!-- CHON TINH, ROI CHON PHUONG XA -->

        <div class="addr-field addr-wide addr-area">

            <label for="addrArea">Tỉnh/Thành phố, Phường/Xã</label>

            <input id="addrArea" autocomplete="off" role="combobox"
                   aria-expanded="false" aria-controls="addrPicker"
                   value="<?= e($area) ?>">

            <i class="fa-solid fa-caret-down"></i>

            <div class="addr-picker" id="addrPicker" hidden>

                <div class="addr-tabs">
                    <button type="button" data-tab="province">Tỉnh/Thành phố</button>
                    <button type="button" data-tab="ward">Phường/Xã</button>
                </div>

                <div class="addr-options" translate="no"></div>

                <p hidden>Không tìm thấy địa điểm phù hợp.</p>

            </div>

        </div>

        <div class="addr-field addr-wide">
            <label for="addrDetail">Địa chỉ cụ thể</label>
            <textarea name="addr_detail" id="addrDetail" rows="2" maxlength="150"
                      placeholder="Số nhà, tên đường, tòa nhà"><?= e($v['detail']) ?></textarea>
        </div>

        <!-- BAN DO: hien khi da nhap du dia chi, can co mang -->

        <div class="addr-map addr-wide" hidden>
            <iframe title="Bản đồ" referrerpolicy="no-referrer"
                    sandbox="allow-scripts allow-same-origin allow-popups"></iframe>
        </div>

        <div class="addr-kinds addr-wide" role="radiogroup" aria-labelledby="addrKind">

            <p id="addrKind">Loại địa chỉ:</p>

            <?php foreach (['home', 'office'] as $kind): ?>
                <label>
                    <input type="radio" name="addr_kind" value="<?= $kind ?>"
                           <?= $v['kind'] === $kind ? 'checked' : '' ?>>
                    <span><?= addressKind($kind) ?></span>
                </label>
            <?php endforeach; ?>

        </div>

        <label class="addr-default addr-wide">
            <input type="checkbox" name="addr_default" value="1"
                   <?= $v['default'] || $lockDefault ? 'checked' : '' ?>
                   <?= $v['default'] || $lockDefault ? 'disabled' : '' ?>>
            <span>Đặt làm địa chỉ mặc định</span>
        </label>

        <p class="addr-error addr-wide" role="alert" hidden></p>

    </div>

    <?php
}

// Goi mot lan, sau form
function addressScript()
{
    ?>
<script>
window.addressForm = (function () {

    const box = document.getElementById('addressForm');
    const field = function (name) {
        return box.querySelector('[name="addr_' + name + '"]');
    };

    const area = document.getElementById('addrArea');
    const picker = document.getElementById('addrPicker');
    const options = picker.querySelector('.addr-options');
    const empty = picker.querySelector('p');
    const tabs = picker.querySelectorAll('[data-tab]');
    const map = box.querySelector('.addr-map');
    const error = box.querySelector('.addr-error');

    let list = null;
    let tab = 'province';
    let mapTimer = 0;

    // Bo dau de go "hai phong" van tim ra "Hải Phòng"
    function plain(text) {
        return text.toLowerCase().replace(/đ/g, 'd')
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }

    function areaText() {
        return [field('province').value, field('ward').value]
            .filter(Boolean).join(', ');
    }

    // ----- Bang chon tinh va phuong xa -----

    function draw() {

        if (!list) return;

        const province = field('province').value;
        const current = field(tab).value;
        const word = plain(area.value.trim());

        const names = (tab === 'province' ? Object.keys(list) : list[province] || [])
            .filter(function (name) {
                return plain(name).includes(word);
            });

        tabs.forEach(function (button) {
            button.classList.toggle('is-on', button.dataset.tab === tab);
            button.disabled = button.dataset.tab === 'ward' && !province;
        });

        options.replaceChildren(...names.map(function (name) {

            const button = document.createElement('button');

            button.type = 'button';
            button.textContent = name;
            button.classList.toggle('is-on', name === current);

            return button;
        }));

        empty.hidden = names.length > 0;

        const on = options.querySelector('.is-on');

        options.scrollTop = on ? on.offsetTop - 60 : 0;
    }

    function openPicker() {

        if (!picker.hidden) return;

        picker.hidden = false;
        area.setAttribute('aria-expanded', 'true');
        area.placeholder = areaText();
        area.value = '';
        tab = field('province').value ? 'ward' : 'province';

        if (list) {
            draw();
            return;
        }

        fetch(box.dataset.list).then(function (response) {
            return response.json();
        }).then(function (data) {
            list = data;
            draw();
        }).catch(function () {
            showError('Không tải được danh sách tỉnh, thành phố. Hãy tải lại trang.');
        });
    }

    function closePicker() {

        if (picker.hidden) return;

        picker.hidden = true;
        area.setAttribute('aria-expanded', 'false');
        area.placeholder = '';
        area.value = areaText();
    }

    area.addEventListener('focus', openPicker);
    area.addEventListener('click', openPicker);
    area.addEventListener('input', draw);

    picker.addEventListener('click', function (event) {

        const button = event.target.closest('button');

        if (!button || button.disabled) return;

        if (button.dataset.tab) {

            tab = button.dataset.tab;
            area.value = '';
            draw();
            return;
        }

        field(tab).value = button.textContent;
        showError('');

        if (tab === 'province') {

            // Doi tinh thi phai chon lai phuong xa
            field('ward').value = '';
            area.placeholder = areaText();
            area.value = '';
            tab = 'ward';
            draw();
            area.focus();

        } else {

            closePicker();
            document.getElementById('addrDetail').focus();
            showMap();
        }
    });

    document.addEventListener('pointerdown', function (event) {
        if (!event.target.closest('.addr-area')) closePicker();
    });

    box.querySelector('.addr-area').addEventListener('focusout', function (event) {
        if (event.relatedTarget && !this.contains(event.relatedTarget)) closePicker();
    });

    box.addEventListener('keydown', function (event) {

        if (event.key === 'Escape' && !picker.hidden) {
            event.preventDefault();
            event.stopPropagation();
            closePicker();
        }

        // Enter trong o tim: chon ket qua dau tien
        if (event.key === 'Enter' && event.target === area) {
            event.preventDefault();
            event.stopPropagation();
            if (!picker.hidden && options.firstElementChild) {
                options.firstElementChild.click();
            }
        }
    });

    // ----- Ban do -----

    function showMap() {

        const detail = field('detail').value.trim();
        const ready = detail.length > 1 && field('ward').value;

        map.hidden = !ready;

        if (!ready) return;

        const link = 'https://maps.google.com/maps?output=embed&hl=vi&z=16&q='
            + encodeURIComponent([detail, field('ward').value,
                field('province').value].join(', '));

        const frame = map.querySelector('iframe');

        // Khung dang an thi chua tai ban do
        if (frame.getAttribute('src') !== link && box.offsetParent) frame.src = link;
    }

    field('detail').addEventListener('input', function () {
        clearTimeout(mapTimer);
        mapTimer = setTimeout(showMap, 900);
    });

    // ----- Kiem tra truoc khi gui (may chu van kiem tra lai) -----

    function showError(text, target) {

        error.textContent = text;
        error.hidden = !text;

        if (text) error.scrollIntoView({ block: 'nearest' });
        if (target) target.focus();
    }

    function valid() {

        if (field('name').value.trim().length < 2) {
            showError('Vui lòng nhập họ và tên.', field('name'));
        } else if (!window.vnPhone(field('phone').value)) {
            showError('Số điện thoại không đúng định dạng Việt Nam. Ví dụ: 0912345678.', field('phone'));
        } else if (!field('province').value || !field('ward').value) {
            showError('Vui lòng chọn Tỉnh/Thành phố và Phường/Xã.');
        } else if (field('detail').value.trim().length < 2) {
            showError('Vui lòng nhập địa chỉ cụ thể.', field('detail'));
        } else {
            showError('');
            return true;
        }

        return false;
    }

    // Bao ngay khi roi o so dien thoai
    field('phone').addEventListener('blur', function () {
        if (this.value.trim() && !window.vnPhone(this.value)) {
            showError('Số điện thoại không đúng định dạng Việt Nam. Ví dụ: 0912345678.');
        } else {
            showError('');
        }
    });

    // Dua mot dia chi vao form
    function fill(data, lockDefault) {

        ['id', 'name', 'phone', 'province', 'ward', 'detail'].forEach(function (key) {
            field(key).value = data[key] || (key === 'id' ? 0 : '');
        });

        box.querySelectorAll('[name="addr_kind"]').forEach(function (radio) {
            radio.checked = radio.value === data.kind;
        });

        const locked = Boolean(data.default) || lockDefault;

        field('default').checked = locked;
        field('default').disabled = locked;

        area.value = areaText();
        showError('');
        showMap();
    }

    showMap();

    return { fill: fill, valid: valid, showMap: showMap, showError: showError };

})();
</script>
    <?php
}