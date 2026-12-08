document.addEventListener('DOMContentLoaded', function () {

    // ==========================================
    // 1. NUT QUAY LAI DAU TRANG
    // ==========================================

    const backTop = document.getElementById('backTop');

    if (backTop) {

        function updateBackTop() {

            backTop.hidden = window.scrollY <= 350;

        }

        window.addEventListener(
            'scroll',
            updateBackTop,
            { passive: true }
        );

        updateBackTop();

        backTop.addEventListener('click', function () {

            const reduceMotion = window.matchMedia(
                '(prefers-reduced-motion: reduce)'
            ).matches;

            window.scrollTo({

                top: 0,

                behavior: reduceMotion ? 'auto' : 'smooth'

            });

        });

    }


    // ==========================================
    // 2. AN HIEN MAT KHAU
    // ==========================================

    document.querySelectorAll('.toggle-password')
        .forEach(function (button) {

            button.addEventListener('click', function () {

                const target = button.dataset.target;

                const input = document.getElementById(target);

                const icon = button.querySelector('i');

                if (!input) return;

                if (input.type === 'password') {

                    input.type = 'text';

                    button.setAttribute(
                        'aria-label',
                        'Ẩn mật khẩu'
                    );

                    if (icon) {

                        icon.classList.remove('fa-eye');

                        icon.classList.add('fa-eye-slash');

                    }

                } else {

                    input.type = 'password';

                    button.setAttribute(
                        'aria-label',
                        'Hiện mật khẩu'
                    );

                    if (icon) {

                        icon.classList.remove('fa-eye-slash');

                        icon.classList.add('fa-eye');

                    }

                }

            });

        });


    // ==========================================
    // 3. XEM TRUOC ANH SAN PHAM
    // ==========================================

    const productImageInput = document.getElementById(
        'productImageInput'
    );

    const imagePreview = document.getElementById(
        'imagePreview'
    );

    if (productImageInput && imagePreview) {

        const originalImage =
            imagePreview.getAttribute('src');

        let previewUrl = null;

        productImageInput.addEventListener(
            'change',
            function () {

                const file = this.files[0];

                // Giai phong anh xem truoc cu

                if (previewUrl) {

                    URL.revokeObjectURL(previewUrl);

                    previewUrl = null;

                }

                // Khoi phuc anh cu neu chua chon anh

                if (!file) {

                    if (originalImage) {

                        imagePreview.src = originalImage;

                        imagePreview.hidden = false;

                    } else {

                        imagePreview.removeAttribute('src');

                        imagePreview.hidden = true;

                    }

                    return;

                }

                // Dinh dang anh duoc chap nhan

                const allowed = [

                    'image/jpeg',

                    'image/png',

                    'image/webp'

                ];

                // Kiem tra dinh dang va dung luong

                if (

                    !allowed.includes(file.type) ||

                    file.size > 5 * 1024 * 1024

                ) {

                    alert(
                        'Chỉ chọn ảnh JPG, PNG, WEBP tối đa 5 MB.'
                    );

                    this.value = '';

                    this.dispatchEvent(
                        new Event('change')
                    );

                    return;

                }

                // Hien thi anh moi

                previewUrl = URL.createObjectURL(file);

                imagePreview.src = previewUrl;

                imagePreview.hidden = false;

            }
        );

    }


    // ==========================================
    // 4. TU DONG CAP NHAT GIO HANG
    // ==========================================

    function autoUpdateCart(input) {

        // Tim form cua san pham trong gio hang

        const form = input.closest('.cart-item-form');

        // Khong tu dong gui form o trang chi tiet

        if (!form) return;

        // Tim nut cap nhat so luong

        const updateButton = form.querySelector(
            'button[name="action"][value="update"]'
        );

        if (!updateButton) return;

        // Kiem tra so luong hop le

        if (!input.checkValidity()) return;

        // Khong gui neu so luong khong thay doi

        if (input.value === input.defaultValue) return;

        // Ngan gui form nhieu lan

        if (form.dataset.submitting === '1') return;

        form.dataset.submitting = '1';

        // Tu dong gui yeu cau cap nhat den PHP

        form.requestSubmit(updateButton);

    }


    // ==========================================
    // 5. HAM KIEM TRA SO LUONG
    // ==========================================

    function normalizeQuantity(input, value) {

        const min = Number(input.min) || 1;

        const max = input.max !== ''
            ? Number(input.max)
            : 999;

        let quantity = Math.trunc(
            Number(value) || min
        );

        quantity = Math.max(
            min,
            Math.min(max, quantity)
        );

        return quantity;

    }


    // ==========================================
    // 6. TANG GIAM SO LUONG SAN PHAM
    // ==========================================

    document.querySelectorAll('.quantity-control')
        .forEach(function (control) {

            const input = control.querySelector(
                'input[type="number"]'
            );

            if (!input) return;

            const form = input.closest('.cart-item-form');

            // ----------------------------------
            // XU LY KHI NHAN NUT + HOAC -
            // ----------------------------------

            control.querySelectorAll('button[data-step]')
                .forEach(function (button) {

                    button.addEventListener(
                        'click',
                        function () {

                            // Khong xu ly khi dang cap nhat

                            if (
                                form &&
                                form.dataset.submitting === '1'
                            ) {

                                return;

                            }

                            // Lay gia tri tang hoac giam

                            const step = Number(
                                button.dataset.step
                            );

                            // Lay so luong hien tai

                            let quantity = normalizeQuantity(
                                input,
                                input.value
                            );

                            // Tang hoac giam so luong

                            quantity += step;

                            // Kiem tra gioi han

                            quantity = normalizeQuantity(
                                input,
                                quantity
                            );

                            // Cap nhat o nhap so luong

                            input.value = quantity;

                            // Phat su kien thay doi

                            input.dispatchEvent(

                                new Event('input', {

                                    bubbles: true

                                })

                            );

                            // Tu dong cap nhat gio hang

                            autoUpdateCart(input);

                        }
                    );

                });


            // ----------------------------------
            // XU LY KHI NHAP SO LUONG TRUC TIEP
            // ----------------------------------

            input.addEventListener(
                'change',
                function () {

                    input.value = normalizeQuantity(

                        input,

                        input.value

                    );

                    // Cap nhat thanh tien trang chi tiet

                    input.dispatchEvent(

                        new Event('input', {

                            bubbles: true

                        })

                    );

                    // Tu dong cap nhat gio hang

                    autoUpdateCart(input);

                }
            );


            // ----------------------------------
            // XU LY KHI NHAN ENTER
            // ----------------------------------

            input.addEventListener(
                'keydown',
                function (event) {

                    if (
                        event.key === 'Enter' &&
                        form
                    ) {

                        event.preventDefault();

                        input.value = normalizeQuantity(
                            input,
                            input.value
                        );

                        autoUpdateCart(input);

                    }

                }
            );


            // ----------------------------------
            // AN NUT CAP NHAT THU CONG
            // ----------------------------------

            if (form) {

                const updateButton = form.querySelector(
                    'button[name="action"][value="update"]'
                );

                if (updateButton) {

                    updateButton.style.display = 'none';

                }

            }

        });


    // ==========================================
    // 7. TU DONG TINH TIEN TRANG CHI TIET
    // ==========================================

    const buyQuantity = document.getElementById(
        'buyQuantity'
    );

    const purchaseTotal = document.getElementById(
        'purchaseTotal'
    );

    if (buyQuantity && purchaseTotal) {

        function updatePurchaseTotal() {

            // Lay don gia san pham

            const price = Number(
                purchaseTotal.dataset.price
            );

            // Lay so luong hop le

            const quantity = normalizeQuantity(

                buyQuantity,

                buyQuantity.value

            );

            // Tinh thanh tien

            const total = price * quantity;

            // Dinh dang tien Viet Nam

            purchaseTotal.textContent =

                new Intl.NumberFormat('vi-VN')
                    .format(total) + ' ₫';

        }

        // Tinh lai tien khi thay doi so luong

        buyQuantity.addEventListener(

            'input',

            updatePurchaseTotal

        );

        updatePurchaseTotal();

    }


    // ==========================================
    // 8. TAO MA QR THANH TOAN DEMO
    // ==========================================

    const paymentQR = document.getElementById(
        'paymentQR'
    );

    if (paymentQR) {

        if (typeof QRCode !== 'undefined') {

            new QRCode(paymentQR, {

                text: paymentQR.dataset.qr,

                width: 200,

                height: 200,

                colorDark: '#183C3A',

                colorLight: '#ffffff',

                correctLevel: QRCode.CorrectLevel.M

            });

        } else {

            paymentQR.textContent =
                'Không tải được thư viện QR.';

        }

    }


    // ==========================================
    // 9. DONG HO DEM NGUOC THANH TOAN
    // ==========================================

    const paymentCountdown = document.getElementById(
        'paymentCountdown'
    );

    if (paymentCountdown) {

        // Thoi diem het han thanh toan

        let deadline = Date.now()

            + Number(
                paymentCountdown.dataset.remaining
            ) * 1000;

        let checking = false;


        // ----------------------------------
        // HIEN THI DONG HO DEM NGUOC
        // ----------------------------------

        function renderCountdown() {

            const seconds = Math.max(

                0,

                Math.ceil(
                    (deadline - Date.now()) / 1000
                )

            );

            const minutes = Math.floor(
                seconds / 60
            );

            const remainder = seconds % 60;

            paymentCountdown.textContent =

                String(minutes).padStart(2, '0')

                + ':'

                + String(remainder).padStart(2, '0');

        }


        // ======================================
        // 10. KIEM TRA TRANG THAI THANH TOAN
        // ======================================

        async function checkPaymentStatus() {

            // Khong gui nhieu yeu cau cung luc

            if (checking) return;

            checking = true;

            try {

                // Gui yeu cau den may chu PHP

                const response = await fetch(

                    paymentCountdown.dataset.statusUrl,

                    {

                        cache: 'no-store',

                        credentials: 'same-origin'

                    }

                );

                if (!response.ok) return;

                // Nhan ket qua JSON

                const result = await response.json();

                // Tai lai trang khi giao dich ket thuc

                if (result.status !== 'pending') {

                    window.location.reload();

                    return;

                }

                // Dong bo thoi gian voi may chu

                deadline = Date.now()

                    + Number(result.remaining) * 1000;

                renderCountdown();

            } catch (error) {

                console.warn(

                    'Chưa thể kiểm tra trạng thái.',

                    error

                );

            } finally {

                checking = false;

            }

        }


        // Hien thi dong ho ngay khi mo trang

        renderCountdown();

        // Cap nhat dong ho moi giay

        setInterval(renderCountdown, 1000);

        // Kiem tra thanh toan moi 5 giay

        setInterval(checkPaymentStatus, 5000);

    }

});