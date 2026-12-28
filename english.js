// ==========================================
// BAN DICH TIENG ANH CHO TRANG MUA HANG
//
// Them cau moi: 'cau tieng Viet': 'cau tieng Anh'
// So trong cau viet la {n}. Vi du: 'Đã bán {n}': '{n} sold'
// Ten va mo ta san pham do nguoi ban nhap nen giu nguyen.
// ==========================================

(function () {

    const words = {

        // ----- Dau trang, chan trang -----
        'Mua sắm trực tuyến': 'Online shopping',
        'Trở thành người bán': 'Become a seller',
        'Kênh người bán': 'Seller centre',
        'Quản trị hệ thống': 'Administration',
        'Khuyến mãi': 'Deals',
        'Miễn phí giao hàng đơn từ {n} ₫': 'Free delivery on orders from {n} ₫',
        'Thông báo': 'Notifications',
        'Thông báo mới nhận': 'Latest notifications',
        'Chưa có thông báo nào.': 'No notifications yet.',
        'Đăng nhập để xem thông báo': 'Log in to see your notifications',
        'Hỗ trợ': 'Help',
        'Ngôn ngữ': 'Language',
        'Đăng ký': 'Sign up',
        'Đăng nhập': 'Log in',
        'Đăng xuất': 'Log out',
        'Bạn đang tìm sản phẩm gì?': 'What are you looking for?',
        'Tìm kiếm sản phẩm': 'Search products',
        'Tìm kiếm': 'Search',
        'Trang chủ': 'Home',
        'Yêu thích': 'Favourites',
        'Đơn hàng': 'Orders',
        'và {n} sản phẩm khác': 'and {n} more',
        'Giỏ hàng': 'Cart',
        'Tài khoản': 'Account',
        'Quản lý': 'Manage',
        'Không gian mua sắm trực tuyến hiện đại, mang đến những lựa chọn đa dạng dành cho cuộc sống của bạn.': 'A modern online store with something for every part of your life.',
        'Khám phá': 'Explore',
        'Tất cả sản phẩm': 'All products',
        'Danh mục sản phẩm': 'Categories',
        'Danh mục': 'Categories',
        'Xem tất cả sản phẩm': 'See all products',
        'Mua sắm': 'Shopping',
        'Ưu đãi hôm nay': 'Today’s deals',
        'Sản phẩm nổi bật': 'Featured products',
        'Về chúng tôi': 'About us',
        'Website bán hàng trực tuyến tích hợp thanh toán tự động.': 'An online store with automated payment.',
        'Đồ án tích hợp hệ thống': 'Systems integration project',
        'Chính sách bán hàng': 'Store policies',
        'Chính sách đang được cập nhật.': 'Our policies are being updated.',
        'Quay lại đầu trang': 'Back to top',

        // ----- Danh muc co san -----
        'Công nghệ': 'Technology',
        'Thời trang': 'Fashion',
        'Mỹ phẩm': 'Beauty',
        'Phụ kiện': 'Accessories',
        'Gia dụng': 'Household',
        'Văn phòng phẩm': 'Stationery',
        'Thể thao': 'Sports',
        'Đời sống': 'Lifestyle',

        // ----- Bo loc va danh sach san pham -----
        'Bộ lọc': 'Filters',
        'Bộ lọc tìm kiếm': 'Search filters',
        'Theo danh mục': 'Category',
        'Thêm': 'More',
        'Cửa hàng': 'Shop',
        'Khoảng giá': 'Price range',
        'Từ': 'From',
        'Đến': 'To',
        'Giá từ': 'Price from',
        'Giá đến': 'Price to',
        'Áp dụng': 'Apply',
        'Đánh giá': 'Rating',
        'Tất cả': 'All',
        '{n} sao': '{n} stars',
        'Từ {n} sao': '{n} stars and up',
        '{n} trên {n} sao': '{n} out of {n} stars',
        'Ưu đãi và tình trạng': 'Offers and availability',
        'Đang giảm giá': 'On sale',
        'Nổi bật': 'Featured',
        'Còn hàng': 'In stock',
        'Hết hàng': 'Sold out',
        'hết hàng': 'sold out',
        'Xóa tất cả': 'Clear all',
        'Hàng đang giảm giá': 'On sale now',
        'Sống theo cách bạn.': 'Live your way.',
        'Đang': 'Now',
        'giảm đến {n}%': 'up to {n}% off',
        ', săn món bạn thích trước khi hết hàng.': ', get your favourites before they sell out.',
        'Những món đồ xinh cho góc nhỏ, tủ đồ và mỗi ngày của bạn.': 'Lovely things for your home, your wardrobe and every day.',
        'Chọn sản phẩm trên banner': 'Choose a banner product',
        'Gợi ý dành cho bạn': 'Recommended for you',
        '{n} sản phẩm': '{n} products',
        'Sắp xếp theo': 'Sort by',
        'Sắp xếp theo giá hoặc tên': 'Sort by price or name',
        'Liên quan': 'Relevance',
        'Mới nhất': 'Newest',
        'Bán chạy': 'Best selling',
        'Giá': 'Price',
        'Giá: thấp đến cao': 'Price: low to high',
        'Giá: cao đến thấp': 'Price: high to low',
        'Tên: A đến Z': 'Name: A to Z',
        'Trang trước': 'Previous page',
        'Trang sau': 'Next page',
        'Trang {n}': 'Page {n}',
        'Đã bán {n}': '{n} sold',
        'Đang cập nhật ảnh': 'Photo coming soon',
        'Chưa có ảnh': 'No photo',
        'Thêm vào giỏ': 'Add to cart',
        'Kết quả tìm kiếm cho từ khóa': 'Search results for',
        'Không tìm thấy sản phẩm': 'No products found',
        'Hãy thử từ khóa khác hoặc bỏ bớt điều kiện lọc.': 'Try another keyword or remove some filters.',
        'Sản phẩm ưu đãi': 'Products on sale',
        'Sản phẩm phù hợp': 'Matching products',
        'Sản phẩm': 'Products',

        // ----- Chi tiet san pham, cua hang -----
        'Mã sản phẩm: SP{n}': 'Product code: SP{n}',
        'Chưa có đánh giá': 'No reviews yet',
        'Tiết kiệm {n}%': 'Save {n}%',
        'Số lượng trong kho: {n}': 'In stock: {n}',
        'Mô tả sản phẩm': 'Description',
        'Giá và tình trạng sản phẩm được cập nhật từ hệ thống.': 'Price and availability are updated by the system.',
        'Vui lòng đăng nhập tài khoản khách hàng để mua sản phẩm và lưu vào yêu thích.': 'Please log in with a customer account to buy and save favourites.',
        'Tài khoản quản trị không dùng để mua hàng.': 'Administrator accounts cannot buy.',
        'Đây là sản phẩm của shop bạn.': 'This is a product from your shop.',
        'Sửa sản phẩm': 'Edit product',
        'Đây là sản phẩm của shop bạn, không thể tự mua.': 'This is your own product, so you cannot buy it.',
        'Khách hàng và người bán': 'Customer and seller',
        'Khách hàng': 'Customer',
        'Quản trị viên': 'Administrator',
        'Đăng nhập để mua hàng': 'Log in to buy',
        'Tiếp tục mua sắm': 'Continue shopping',
        'Tiếp tục mua sắm →': 'Continue shopping →',
        'Đánh giá từ khách hàng': 'Customer reviews',
        'Sản phẩm chưa có đánh giá nào.': 'This product has no reviews yet.',
        'Phân loại': 'Options',
        'Số lượng': 'Quantity',
        'Giảm số lượng': 'Decrease quantity',
        'Tăng số lượng': 'Increase quantity',
        'Tạm tính:': 'Subtotal:',
        'Tạm tính': 'Subtotal',
        'Thêm vào giỏ hàng': 'Add to cart',
        'Mua ngay': 'Buy now',
        'Thêm vào yêu thích': 'Add to favourites',
        'Đã yêu thích': 'In your favourites',
        'Viết đánh giá': 'Write a review',
        'Sản phẩm hiện đã hết hàng.': 'This product is sold out.',
        'Phản hồi của người bán': 'Seller’s reply',
        'Báo cáo đánh giá này': 'Report this review',
        'Lý do': 'Reason',
        'Gửi báo cáo': 'Send report',
        'Cửa hàng chưa có mô tả.': 'This shop has no description yet.',
        'sản phẩm đang bán': 'products for sale',
        'Địa chỉ:': 'Address:',
        'Điện thoại:': 'Phone:',

        // ----- Dang nhap, dang ky, quen mat khau -----
        'Chào mừng trở lại.': 'Welcome back.',
        'Tiếp tục khám phá những sản phẩm phù hợp với phong cách của bạn.': 'Pick up where you left off and find what suits you.',
        'Vui lòng nhập thông tin tài khoản.': 'Please enter your account details.',
        'Địa chỉ email': 'Email address',
        'Mật khẩu': 'Password',
        'Nhập mật khẩu': 'Enter your password',
        'Hiện mật khẩu': 'Show password',
        'Ẩn mật khẩu': 'Hide password',
        'Quên mật khẩu?': 'Forgot your password?',
        'Quên mật khẩu': 'Forgot password',
        'Chưa có tài khoản?': 'No account yet?',
        'Đăng ký ngay': 'Sign up now',
        'Quay về trang chủ': 'Back to home',
        'Bắt đầu trải nghiệm mua sắm mới.': 'Start a new way to shop.',
        'Khám phá những sản phẩm dành riêng cho phong cách sống của bạn.': 'Discover products made for your lifestyle.',
        'Bộ sưu tập Mint': 'Mint collection',
        'Tạo tài khoản': 'Create an account',
        'Họ và tên': 'Full name',
        'Nhập họ và tên': 'Enter your full name',
        'Ít nhất {n} ký tự': 'At least {n} characters',
        'Xác nhận mật khẩu': 'Confirm password',
        'Nhập lại mật khẩu': 'Re-enter your password',
        'Đăng ký tài khoản': 'Create account',
        'Đã có tài khoản?': 'Already have an account?',
        'Nhập đúng email bạn đã đăng ký tài khoản. Mã OTP chỉ gửi tới email đó.': 'Enter the email you signed up with. The OTP is only sent to that address.',
        'Nhập email đăng ký. Quản trị viên sẽ xác minh rồi cấp liên kết đặt lại mật khẩu.': 'Enter your email. An administrator will verify it and issue a reset link.',
        'Gửi yêu cầu': 'Send request',
        'Nhận mã OTP': 'Get OTP',
        'Về trang đăng nhập': 'Back to log in',
        'Xác nhận mã OTP': 'Confirm OTP',
        'Mã OTP đặt lại mật khẩu của bạn là': 'Your password reset code is',
        'Mã có hiệu lực trong {n} phút.': 'This code is valid for {n} minutes.',
        'Còn hiệu lực {n}': 'Valid for {n}',
        'Mã đã hết hạn, hãy bấm “Lấy mã mới”.': 'This code has expired. Press “Get a new code”.',
        'Mã OTP': 'OTP code',
        'Nhập đủ {n} chữ số': 'Enter all {n} digits',
        'Xác nhận mã': 'Confirm code',
        'Lấy mã mới': 'Get a new code',
        'Đặt mật khẩu mới': 'Set a new password',
        'Tài khoản:': 'Account:',
        'Mật khẩu mới (từ {n} ký tự)': 'New password (at least {n} characters)',
        'Nhập lại mật khẩu mới': 'Re-enter new password',
        'Đặt lại mật khẩu': 'Reset password',
        'Đã tạo mã OTP.': 'Your OTP is ready.',
        'Đã tạo mã OTP mới.': 'A new OTP is ready.',
        'Mã OTP chính xác. Hãy đặt mật khẩu mới.': 'Code confirmed. Please set a new password.',
        'Mã OTP không đúng nên đã bị hủy. Hãy nhập mã mới bên dưới, bạn còn {n} lần thử.': 'Wrong code, so it was cancelled. Enter the new code below. {n} attempts left.',
        'Bạn đã nhập sai quá nhiều lần. Hãy nhập email để làm lại.': 'Too many wrong attempts. Enter your email to start again.',
        'Đã hết thời gian. Hãy lấy mã OTP mới.': 'Time is up. Please get a new OTP.',
        'Hãy xác nhận mã OTP trước.': 'Please confirm the OTP first.',
        'Email này chưa đăng ký tài khoản hoặc tài khoản đang bị khóa. Hãy nhập đúng email bạn đã đăng ký.': 'This email has no account, or the account is locked. Enter the email you signed up with.',
        'Đã đặt lại mật khẩu. Hãy đăng nhập bằng mật khẩu mới.': 'Password reset. Please log in with your new password.',
        'Vui lòng nhập email và mật khẩu hợp lệ.': 'Please enter a valid email and password.',
        'Tài khoản của bạn đã bị khóa.': 'Your account is locked.',
        'Email hoặc mật khẩu không chính xác.': 'Incorrect email or password.',
        'Đăng ký thành công! Vui lòng đăng nhập.': 'Account created! Please log in.',
        'Email này đã được sử dụng.': 'This email is already in use.',
        'Địa chỉ email không hợp lệ.': 'Invalid email address.',
        'Mật khẩu xác nhận không khớp.': 'The passwords do not match.',
        'Mật khẩu phải từ {n} ký tự đến {n} byte.': 'The password must be {n} characters to {n} bytes long.',
        'Mật khẩu phải có ít nhất {n} ký tự và không quá {n} byte.': 'The password must be at least {n} characters and at most {n} bytes.',
        'Mật khẩu mới phải có ít nhất {n} ký tự và không quá {n} byte.': 'The new password must be at least {n} characters and at most {n} bytes.',
        'Họ tên phải có từ {n} đến {n} ký tự.': 'The full name must be {n} to {n} characters.',

        // ----- Gio hang -----
        'Giỏ hàng của tôi': 'My cart',
        'Giỏ hàng của bạn': 'Your cart',
        'Đặt hàng': 'Checkout',
        'Hoàn tất': 'Done',
        '{n} sản phẩm theo số lượng': '{n} items',
        'Mã: SP{n}': 'Code: SP{n}',
        'Cập nhật': 'Update',
        'Xóa': 'Remove',
        'Thành tiền': 'Total',
        'Tóm tắt giỏ hàng': 'Cart summary',
        'Tạm tính hợp lệ': 'Valid subtotal',
        'Phí vận chuyển': 'Shipping',
        'Tính khi đặt hàng': 'Calculated at checkout',
        'Tổng tiền hàng': 'Items total',
        'Tiến hành đặt hàng': 'Go to checkout',
        'Giá và số lượng sẽ được kiểm tra lại khi xác nhận đặt hàng.': 'Price and quantity are checked again when you place the order.',
        'Giỏ hàng đang trống': 'Your cart is empty',
        'Hãy khám phá những sản phẩm dành riêng cho bạn.': 'Explore products picked for you.',
        'Khám phá sản phẩm': 'Explore products',
        'Chưa tính vào tổng': 'Not included in total',
        'Sản phẩm không còn khả dụng hoặc số lượng vượt tồn kho.': 'This product is unavailable or the quantity exceeds stock.',
        'Vui lòng cập nhật hoặc xóa sản phẩm không còn khả dụng.': 'Please update or remove unavailable products.',
        'Kiểm tra lại giỏ hàng': 'Review your cart',
        'Xóa sản phẩm khỏi giỏ hàng?': 'Remove this product from your cart?',
        'Đã thêm sản phẩm vào giỏ hàng.': 'Added to your cart.',
        'Đã xóa sản phẩm khỏi giỏ hàng.': 'Removed from your cart.',
        'Đã cập nhật số lượng.': 'Quantity updated.',
        'Vui lòng chọn phân loại sản phẩm.': 'Please choose an option.',
        'Sản phẩm đã hết hàng.': 'This product is sold out.',
        'Sản phẩm không còn được kinh doanh.': 'This product is no longer sold.',
        'Số lượng phải từ {n} đến {n}.': 'The quantity must be between {n} and {n}.',
        'Số lượng trong giỏ vượt quá tồn kho.': 'The quantity in your cart exceeds stock.',
        'Mỗi sản phẩm tối đa {n} đơn vị trong giỏ.': 'You can add up to {n} units of each product.',
        'Không thể cập nhật giỏ hàng.': 'Could not update your cart.',

        // ----- Dat hang -----
        'Thông tin đặt hàng': 'Checkout',
        'Thông tin nhận hàng': 'Delivery details',
        'Địa chỉ đã lưu': 'Saved addresses',
        'Họ và tên người nhận': 'Recipient’s full name',
        'Số điện thoại': 'Phone number',
        'Địa chỉ giao hàng': 'Delivery address',
        'Ghi chú': 'Note',
        'Ghi chú cho đơn hàng...': 'Note for this order...',
        'Phương thức vận chuyển': 'Shipping method',
        'Giao tiêu chuẩn': 'Standard delivery',
        'Giao nhanh': 'Express delivery',
        'Phương thức thanh toán': 'Payment method',
        'Thanh toán khi nhận hàng': 'Cash on delivery',
        'Thanh toán COD.': 'Pay when you receive the order.',
        'Thanh toán QR Demo': 'QR payment (demo)',
        'Tóm tắt đơn hàng': 'Order summary',
        'SL: {n}': 'Qty: {n}',
        'Mã giảm giá': 'Voucher code',
        'Nhập mã giảm giá': 'Enter a voucher code',
        'Xem voucher của tôi': 'See my vouchers',
        'Giảm giá': 'Discount',
        'Tổng thanh toán': 'Total to pay',
        'Xác nhận đặt hàng': 'Place order',
        'Vui lòng kiểm tra thông tin nhận hàng trước khi xác nhận.': 'Please check the delivery details before you confirm.',
        'Chưa thể đặt hàng': 'Cannot place the order yet',
        'Vui lòng kiểm tra lại giỏ hàng.': 'Please check your cart.',
        'Quay lại giỏ hàng': 'Back to cart',
        'Họ tên người nhận không hợp lệ.': 'Invalid recipient name.',
        'Số điện thoại không hợp lệ.': 'Invalid phone number.',
        'Vui lòng nhập địa chỉ nhận hàng hợp lệ.': 'Please enter a valid delivery address.',
        'Mã giảm giá không tồn tại hoặc đã bị khóa.': 'This voucher does not exist or is disabled.',
        'Mã giảm giá chưa có hiệu lực hoặc đã hết hạn.': 'This voucher is not active yet or has expired.',
        'Mã giảm giá đã hết lượt sử dụng.': 'This voucher has been used up.',
        'Mã giảm giá này chỉ dùng cho sản phẩm của cửa hàng phát hành.': 'This voucher only works for products from the shop that issued it.',
        'Thông tin đơn hàng đã thay đổi. Vui lòng kiểm tra tổng tiền và xác nhận lại.': 'The order has changed. Please check the total and confirm again.',
        'Giỏ hàng của bạn đang trống.': 'Your cart is empty.',

        // ----- Don hang -----
        'Đơn hàng của tôi': 'My orders',
        'Lịch sử đơn hàng': 'Order history',
        'Tìm mã đơn hàng...': 'Search by order code...',
        'Tất cả trạng thái': 'All statuses',
        'Chờ xác nhận': 'Awaiting confirmation',
        'Đã xác nhận': 'Confirmed',
        'Đang giao hàng': 'Out for delivery',
        'Đã giao, chờ xác nhận': 'Delivered, please confirm',
        'Đã nhận hàng': 'Received',
        'Hoàn thành': 'Completed',
        'Đã hủy': 'Cancelled',
        'Mã đơn': 'Order code',
        'Ngày đặt': 'Order date',
        'Tổng tiền': 'Total',
        'Thanh toán': 'Payment',
        'Trạng thái': 'Status',
        'Chi tiết': 'Details',
        'Xem đơn': 'View order',
        'Chưa thanh toán': 'Unpaid',
        'Đã thanh toán': 'Paid',
        'Thanh toán thất bại': 'Payment failed',
        'Chưa có đơn hàng phù hợp.': 'No matching orders.',
        '← Danh sách đơn hàng': '← All orders',
        'Sản phẩm đã đặt': 'Items ordered',
        'Tiến độ giao hàng': 'Delivery progress',
        'Chưa có mã vận đơn': 'No tracking code yet',
        'Đã nhận được hàng': 'I have received it',
        'Bạn đã nhận đủ hàng và hàng không có vấn đề?': 'Have you received everything in good condition?',
        'Đánh giá sản phẩm': 'Review products',
        'Trả hàng / hoàn tiền': 'Return / refund',
        'Thông tin thanh toán': 'Payment details',
        'Phương thức': 'Method',
        'Tiền hàng': 'Items',
        'Trực tuyến': 'Online',
        'Hệ thống': 'Store',
        'Xem giao dịch': 'View transaction',
        'Tiếp tục thanh toán': 'Continue to payment',
        'Đổi trả hoặc cần hỗ trợ': 'Return or get help',
        'Yêu cầu hủy đơn': 'Request cancellation',
        'Xem yêu cầu của đơn này': 'See requests for this order',
        'Hủy đơn hàng': 'Cancel order',
        'Bạn có chắc chắn muốn hủy đơn hàng?': 'Are you sure you want to cancel this order?',
        'Cảm ơn bạn đã xác nhận. Bạn có thể đánh giá sản phẩm ngay bây giờ.': 'Thank you for confirming. You can review the products now.',
        'Cập nhật đơn hàng thành công.': 'Order updated.',
        'Đơn hàng không còn đủ điều kiện hủy.': 'This order can no longer be cancelled.',
        'Người bán đã xử lý đơn. Vui lòng gửi yêu cầu hủy.': 'The seller is already processing this order. Please send a cancellation request.',

        // ----- Yeu cau ho tro -----
        'Yêu cầu hỗ trợ': 'Support requests',
        'Hủy đơn, đổi trả hoàn tiền và hỗ trợ thanh toán.': 'Cancellations, returns, refunds and payment help.',
        'Để gửi yêu cầu mới, mở một đơn trong': 'To send a new request, open an order in',
        '. Đơn chưa giao thì hủy được, đơn đã giao đến nơi thì đổi trả được.': '. Orders not yet shipped can be cancelled; delivered orders can be returned.',
        'Đơn này hiện chưa gửi được yêu cầu mới. Đơn chưa giao thì hủy được, đơn đã giao đến nơi thì đổi trả được.': 'You cannot send a new request for this order right now. Orders not yet shipped can be cancelled; delivered orders can be returned.',
        'Yêu cầu đã gửi': 'Requests sent',
        'Yêu cầu': 'Request',
        'Số tiền hoàn': 'Refund amount',
        'Hủy đơn': 'Cancellation',
        'Đổi trả / hoàn tiền': 'Return / refund',
        'Hỗ trợ thanh toán': 'Payment help',
        'Toàn bộ đơn': 'Whole order',
        'Chờ xử lý': 'Pending',
        'Đã duyệt, chờ hoàn tiền': 'Approved, refund pending',
        'Đã hoàn tiền': 'Refunded',
        'Đã giải quyết': 'Resolved',
        'Từ chối': 'Rejected',
        'Bạn cần gì?': 'What do you need?',
        'Áp dụng cho': 'Applies to',
        'Chọn cửa hàng chỉ dùng cho yêu cầu đổi trả.': 'Choosing a shop only applies to returns.',
        'Bạn chưa gửi yêu cầu nào.': 'You have not sent any requests.',
        'Đã gửi yêu cầu. Chúng tôi sẽ phản hồi tại trang này.': 'Request sent. We will reply on this page.',
        'Đơn này đã có yêu cầu đang hoặc đã xử lý.': 'This order already has a request.',
        'Lý do phải từ {n} đến {n} ký tự.': 'The reason must be {n} to {n} characters.',
        'Chỉ đổi trả hàng đã giao trong vòng {n} ngày.': 'Only items delivered within the last {n} days can be returned.',

        // ----- Tai khoan, dia chi -----
        'Tài khoản của tôi': 'My account',
        'Customer': 'Customer',
        'Đăng ký bán hàng': 'Sell with us',
        'Sản phẩm yêu thích': 'Favourites',
        'Đánh giá của tôi': 'My reviews',
        'Voucher của tôi': 'My vouchers',
        'Địa chỉ nhận hàng': 'Delivery addresses',
        'Lịch sử thanh toán': 'Payment history',
        'Thông tin cá nhân': 'Personal details',
        'Đổi mật khẩu': 'Change password',
        'Hồ sơ của tôi': 'My profile',
        'Quản lý thông tin tài khoản của bạn.': 'Manage your account details.',
        'Địa chỉ': 'Address',
        'Lưu thay đổi': 'Save changes',
        'Cập nhật mật khẩu bảo vệ tài khoản.': 'Update the password that protects your account.',
        'Mật khẩu hiện tại': 'Current password',
        'Mật khẩu mới': 'New password',
        'Xác nhận mật khẩu mới': 'Confirm new password',
        'Cập nhật thông tin thành công.': 'Details updated.',
        'Đổi mật khẩu thành công.': 'Password changed.',
        'Mật khẩu hiện tại không chính xác.': 'The current password is incorrect.',
        'Địa chỉ mặc định được điền sẵn khi đặt hàng.': 'Your default address is filled in at checkout.',
        'Thêm địa chỉ': 'Add an address',
        'Sửa địa chỉ': 'Edit address',
        'Họ tên người nhận': 'Recipient’s name',
        'Lưu địa chỉ': 'Save address',
        'Mặc định': 'Default',
        'Đặt mặc định': 'Make default',
        'Sửa': 'Edit',
        'Xóa địa chỉ này?': 'Delete this address?',
        'Đã lưu địa chỉ.': 'Address saved.',
        'Đã đổi địa chỉ mặc định.': 'Default address changed.',
        'Đã xóa địa chỉ.': 'Address deleted.',

        // ----- Dang ky ban hang -----
        'Tạo cửa hàng, quản lý sản phẩm và phát triển hoạt động bán hàng trực tuyến.': 'Open a shop, manage products and grow your online sales.',
        'Đăng ký trở thành người bán': 'Apply to become a seller',
        'Họ và tên chủ cửa hàng': 'Shop owner’s full name',
        'Tên cửa hàng': 'Shop name',
        'Mô tả cửa hàng': 'Shop description',
        'Yêu cầu sẽ được quản trị viên xem xét trước khi cấp quyền Seller.': 'An administrator reviews each application before granting seller access.',
        'Gửi yêu cầu đăng ký': 'Send application',
        'Đang chờ xét duyệt': 'Under review',
        'Đã được phê duyệt': 'Approved',
        'Yêu cầu bị từ chối': 'Application rejected',
        'Bạn có thể quay lại trang này để kiểm tra kết quả xét duyệt. Được duyệt thì trang này tự mở Kênh người bán.': 'Come back to this page to check the result. Once approved, it opens the Seller centre.',
        'Đã gửi yêu cầu. Vui lòng chờ Admin xét duyệt.': 'Application sent. Please wait for review.',

        // ----- Yeu thich, danh gia, voucher -----
        '{n} sản phẩm đã lưu': '{n} saved products',
        'Khám phá thêm →': 'Explore more →',
        'Bỏ yêu thích': 'Remove from favourites',
        'Xem chi tiết →': 'View details →',
        'Chưa có sản phẩm yêu thích': 'No favourites yet',
        'Lưu lại những sản phẩm bạn quan tâm để dễ dàng tìm kiếm sau này.': 'Save products you like so you can find them later.',
        'Khám phá ngay': 'Explore now',
        'Ngừng kinh doanh': 'Discontinued',
        'Đã lưu sản phẩm vào danh sách yêu thích.': 'Saved to your favourites.',
        'Đã bỏ yêu thích sản phẩm.': 'Removed from your favourites.',
        'Sản phẩm bạn đã mua và nhận hàng.': 'Products you have bought and received.',
        'Số sao': 'Stars',
        'Nhận xét': 'Comment',
        'Gửi đánh giá': 'Submit review',
        'Cập nhật đánh giá': 'Update review',
        'Xóa đánh giá này?': 'Delete this review?',
        'Đã lưu đánh giá. Cảm ơn bạn!': 'Review saved. Thank you!',
        'Đã xóa đánh giá.': 'Review deleted.',
        'Nhận xét phải từ {n} đến {n} ký tự.': 'The comment must be {n} to {n} characters.',
        'Chưa có sản phẩm để đánh giá': 'Nothing to review yet',
        'Mở đơn hàng và bấm “Đã nhận được hàng” để bắt đầu đánh giá.': 'Open an order and press “I have received it” to start reviewing.',
        'Đã gửi báo cáo tới quản trị viên.': 'Report sent to the administrator.',
        'Lưu mã để dùng nhanh khi đặt hàng.': 'Save a code to use it quickly at checkout.',
        'Giảm {n}%': '{n}% off',
        'Giảm {n} ₫': '{n} ₫ off',
        'Đơn từ {n} ₫ , tối đa {n} ₫.': 'Orders from {n} ₫, up to {n} ₫ off.',
        'Đơn từ {n} ₫ .': 'Orders from {n} ₫.',
        'Đơn từ {n} ₫, tối đa {n} ₫.': 'Orders from {n} ₫, up to {n} ₫ off.',
        'Đơn từ {n} ₫.': 'Orders from {n} ₫.',
        'Dùng cho mọi cửa hàng.': 'Valid in every shop.',
        'Hết hạn {n}-{n}-{n}.': 'Expires {n}-{n}-{n}.',
        'Lưu mã': 'Save code',
        'Bỏ lưu': 'Unsave',
        'Hiện chưa có voucher nào': 'No vouchers right now',
        'Đã lưu voucher. Bạn chọn mã này khi đặt hàng nhé.': 'Voucher saved. Choose it at checkout.',
        'Đã bỏ lưu voucher.': 'Voucher removed.',

        // ----- Thanh toan -----
        'Các giao dịch trực tuyến của bạn.': 'Your online transactions.',
        'Bạn chưa có giao dịch trực tuyến nào.': 'You have no online transactions yet.',
        'Số tiền': 'Amount',
        'Thời điểm thanh toán': 'Paid at',
        'Hoàn tiền': 'Refund',
        'Không': 'No',
        'Xem': 'View',
        'Chờ thanh toán': 'Awaiting payment',
        'Giao dịch thất bại': 'Transaction failed',
        'Đã hủy thanh toán': 'Payment cancelled',
        'Đã hết hạn': 'Expired',
        'Thanh toán trực tuyến': 'Online payment',
        'Thanh toán đơn hàng': 'Pay for your order',
        'Xem chi tiết đơn hàng': 'View order details',
        'Thông tin giao dịch': 'Transaction details',
        'Mã đơn hàng': 'Order code',
        'Mã yêu cầu thanh toán': 'Payment request ID',
        'Cổng thanh toán': 'Payment gateway',
        'Mã giao dịch': 'Transaction ID',
        'Thời điểm xác nhận': 'Confirmed at',
        'Kiểm tra trạng thái': 'Check status',
        'Báo lỗi thanh toán': 'Report a payment problem',
        'Quay lại đơn hàng': 'Back to order',
        'Thời gian còn lại': 'Time left',
        'Quét mã để thanh toán': 'Scan to pay',
        'Cho điện thoại dùng chung Wi-Fi với máy tính này.': 'Connect your phone to the same Wi-Fi as this computer.',
        'Mở camera điện thoại và quét mã QR.': 'Open your phone camera and scan the QR code.',
        'Xác nhận chuyển tiền trên trang ngân hàng vừa mở.': 'Confirm the transfer on the bank page that opens.',
        'Máy tính chưa vào mạng nên điện thoại chưa quét được. Hãy bật Wi-Fi rồi tải lại trang.': 'This computer is offline, so your phone cannot scan yet. Turn on Wi-Fi and reload.',
        'Mở ngân hàng trên máy này': 'Open the bank on this computer',
        'Hủy thanh toán và hủy đơn hàng này?': 'Cancel the payment and this order?',
        'Thanh toán thành công!': 'Payment successful!',
        'Đơn hàng đã được ghi nhận thanh toán và chuyển tới người bán.': 'Your payment is recorded and the order has gone to the seller.',
        'Ngân hàng Demo': 'Demo Bank',
        'Ngân hàng giả định dùng cho đồ án, không trừ tiền thật.': 'A fictional bank for a school project. No real money is taken.',
        'Chuyển khoản bằng mã QR': 'Bank transfer by QR code',
        'Quét mã bằng điện thoại và xác nhận trên Ngân hàng Demo.': 'Scan with your phone and confirm in Demo Bank.',
        'Hủy thanh toán': 'Cancel payment',
        'Giao dịch đã kết thúc': 'Transaction ended',
        'Đơn hàng đã hủy. Hệ thống đã hoàn lại tồn kho.': 'The order was cancelled and stock was restored.',
        'Đặt lại đơn hàng': 'Order again',
        'Đã đưa sản phẩm trở lại giỏ hàng. Vui lòng kiểm tra giá và số lượng.': 'The products are back in your cart. Please check prices and quantities.',

        // ----- Trang bao loi -----
        'Bạn cần đăng nhập': 'Please log in',
        'Vui lòng đăng nhập để tiếp tục.': 'Please log in to continue.',
        'Không có quyền truy cập': 'Access denied',
        'Bạn không có quyền truy cập trang này.': 'You do not have permission to view this page.',
        'Về trang chính': 'Go to home page',
        'Không tìm thấy trang': 'Page not found',
        'Không tìm thấy sản phẩm.': 'Product not found.',
        'Không tìm thấy đơn hàng.': 'Order not found.',
        'Yêu cầu không hợp lệ': 'Invalid request',
        'Yêu cầu không hợp lệ.': 'Invalid request.',
        'Có lỗi xảy ra': 'Something went wrong',
        'Thao tác không hợp lệ.': 'Invalid action.',
        'Không thể thực hiện thao tác. Vui lòng thử lại.': 'Could not complete the action. Please try again.',

        // ----- Vi dien tu -----
        'Ví của tôi': 'My wallet',
        'Nhận tiền hoàn và dùng để trả cho đơn hàng sau.': 'Receive refunds and use them on your next order.',
        'Số dư': 'Balance',
        'Số dư:': 'Balance:',
        'Trừ thẳng vào số dư ví khi đặt hàng.': 'Taken from your wallet balance when you order.',
        'Ví mô phỏng, chỉ dùng trên website này, không phải tiền thật.': 'A demo wallet for this website only, not real money.',
        'Lịch sử giao dịch': 'Transactions',
        'Chưa có giao dịch nào. Khi yêu cầu hoàn tiền được duyệt, tiền sẽ vào ví này.': 'No transactions yet. Approved refunds will be added to this wallet.',
        'Nếu được duyệt, tiền đã thanh toán sẽ hoàn vào ví của bạn trên website.': 'If approved, the amount you paid will be refunded to your wallet on this website.',
        'Xem ví': 'View wallet',
        'Đã vào ví': 'Added to wallet',
        'Số dư ví không đủ.': 'Not enough wallet balance.',

        // ----- So dia chi -----
        'Số điện thoại không đúng định dạng Việt Nam. Ví dụ: {n}.': 'Not a valid Vietnamese phone number. Example: {n}.',
        'Địa chỉ của tôi': 'My addresses',
        'Thêm địa chỉ mới': 'Add new address',
        'Địa chỉ mới': 'New address',
        'Chỉnh sửa địa chỉ': 'Edit address',
        'Đóng': 'Close',
        'Bạn chưa có địa chỉ nhận hàng.': 'You have no delivery address yet.',
        'Tỉnh/Thành phố, Phường/Xã': 'Province/City, Ward/Commune',
        'Tỉnh/Thành phố': 'Province/City',
        'Phường/Xã': 'Ward/Commune',
        'Địa chỉ cụ thể': 'Street address',
        'Số nhà, tên đường, tòa nhà': 'House number, street, building',
        'Không tìm thấy địa điểm phù hợp.': 'No matching place found.',
        'Bản đồ': 'Map',
        'Loại địa chỉ:': 'Address type:',
        'Nhà riêng': 'Home',
        'Văn phòng': 'Office',
        'Đặt làm địa chỉ mặc định': 'Set as default address',
        'Vui lòng nhập họ và tên.': 'Please enter a full name.',
        'Vui lòng chọn Tỉnh/Thành phố và Phường/Xã.': 'Please choose a province/city and a ward/commune.',
        'Vui lòng nhập địa chỉ cụ thể.': 'Please enter the street address.',
        'Không tải được danh sách tỉnh, thành phố. Hãy tải lại trang.': 'Could not load the list of provinces. Please reload the page.',
        'Địa chỉ cụ thể quá dài.': 'The street address is too long.',

        // ----- Bo loc -----
        'Nơi bán': 'Ships from',
        'Thương hiệu': 'Brand',
        'Tình trạng': 'Condition',
        'Mới': 'New',
        'Đã sử dụng': 'Used',
        '₫ Từ': '₫ From',
        '₫ Đến': '₫ To',
        'trở lên': 'and up',
        'Dịch vụ và khuyến mãi': 'Services and offers',
        'Miễn phí vận chuyển': 'Free shipping',
        'Hàng có sẵn': 'In stock',

        // ----- Trang dat hang -----
        'Chỉ cần nhập một lần, lần sau địa chỉ tự điền sẵn.': 'Enter it once and it will be filled in next time.',
        'Mỗi tài khoản lưu tối đa 10 địa chỉ.': 'Each account can save up to 10 addresses.',
        'Thay đổi': 'Change',
        'Chọn địa chỉ': 'Choose an address',
        'Lời nhắn': 'Message',
        'Lưu ý cho người bán': 'Note for the seller',
        'Phân loại:': 'Option:',
        'Tổng số tiền ({n} sản phẩm):': 'Order total ({n} items):',
        'Voucher giảm giá': 'Voucher discount',
        'Trả tiền mặt cho người giao khi nhận hàng.': 'Pay the courier in cash on delivery.',
        'Nhấn “Đặt hàng” nghĩa là bạn đồng ý với': 'By placing this order you agree to our',

        // ----- Chi tiet san pham, gio hang, bang voucher -----
        'Đã bán': 'Sold',
        'Giá sau voucher': 'Price with voucher',
        'khi nhập mã': 'with code',
        'Vận chuyển': 'Shipping',
        'Miễn phí giao tiêu chuẩn': 'Free standard delivery',
        'Phí giao tiêu chuẩn {n} ₫': 'Standard delivery {n} ₫',
        'An tâm mua sắm': 'Shop with confidence',
        'Đổi trả trong {n} ngày': '{n}-day returns',
        'Còn {n} sản phẩm': '{n} in stock',
        'Vui lòng chọn phân loại hàng': 'Please choose an option',
        'Chi tiết sản phẩm': 'Product details',
        'Mã sản phẩm': 'Product code',
        'Kho': 'Stock',
        'Ảnh trước': 'Previous photo',
        'Ảnh sau': 'Next photo',
        'Ảnh {n}': 'Photo {n}',
        'đánh giá': 'reviews',
        'Xem shop': 'View shop',
        'Đơn giá': 'Unit price',
        'Thao tác': 'Actions',
        'Sản phẩm đã hết hàng hoặc ngừng bán.': 'This product is sold out or no longer available.',
        'Chỉ còn {n} sản phẩm. Hãy giảm số lượng.': 'Only {n} left. Please reduce the quantity.',
        'Tìm sản phẩm tương tự': 'Find similar products',
        'Phân loại hàng': 'Option',
        'Chọn phân loại': 'Choose an option',
        'Xem tất cả voucher của shop': 'See all vouchers from this shop',
        'Chọn voucher ở bước đặt hàng.': 'Choose a voucher at checkout.',
        'Chọn tất cả ({n})': 'Select all ({n})',
        'Xóa mục đã chọn': 'Remove selected',
        'Tổng cộng ({n} sản phẩm):': 'Total ({n} items):',
        'Mua hàng': 'Check out',
        'Chọn tất cả sản phẩm': 'Select all products',
        'Xóa các sản phẩm đã chọn?': 'Remove the selected products?',
        'Đã xóa các sản phẩm đã chọn.': 'Selected products removed.',
        'Bạn chưa chọn sản phẩm nào.': 'You have not selected any products.',
        'Bạn chưa chọn sản phẩm nào để mua.': 'You have not selected any products to buy.',
        'Đã đổi phân loại.': 'Option changed.',
        'Phân loại không hợp lệ.': 'Invalid option.',
        'Phân loại này không đủ hàng cho số lượng đang chọn.': 'This option does not have enough stock for the chosen quantity.',
        'Chọn hoặc nhập mã': 'Choose or enter a code',
        'Chọn voucher': 'Choose a voucher',
        'Mã voucher': 'Voucher code',
        'Có thể chọn {n} voucher': 'You can use {n} voucher',
        'Hiện chưa có voucher nào cho đơn hàng này.': 'There are no vouchers for this order right now.',
        'Toàn sàn': 'All shops',
        'Còn {n} lượt': '{n} left',
        'Giảm {n} ₫ cho đơn này': 'Saves {n} ₫ on this order',
        'Không dùng voucher': 'No voucher',
        'Trở lại': 'Back',
        'Đồng ý': 'Apply',
        'Đã lưu': 'Saved',
        'Mọi đơn hàng.': 'Any order.',
        'Mọi đơn hàng, tối đa {n} ₫.': 'Any order, up to {n} ₫ off.',
        'HSD: {n}/{n}/{n}': 'Expires {n}/{n}/{n}',

        // ----- Trang chinh sach -----
        'Quy định áp dụng khi mua và bán hàng trên website.': 'The rules for buying and selling on this site.',
        'Còn thắc mắc?': 'Still have a question?',

        // ----- Trang ho tro -----
        'Xem tình trạng và mã vận đơn': 'Check status and tracking code',
        'Xem tiền hoàn và lịch sử ví': 'See refunds and wallet history',
        'Quy định mua bán của website': 'Rules for buying and selling here',
        'Câu hỏi thường gặp': 'Frequently asked questions',
        'Đơn hàng và giao hàng': 'Orders and delivery',
        'Làm sao xem đơn hàng của tôi đang ở đâu?': 'Where is my order?',
        'Vào Đơn hàng của tôi, bấm Xem đơn. Khi người bán đã bàn giao, bạn sẽ thấy đơn vị vận chuyển và mã vận đơn.': 'Go to My orders and open the order. Once the seller has handed it over, you will see the carrier and tracking code.',
        'Phí giao hàng là bao nhiêu?': 'How much is delivery?',
        'Giao tiêu chuẩn {n} ₫, giao nhanh {n} ₫. Đơn từ {n} ₫ được miễn phí giao tiêu chuẩn.': 'Standard delivery {n} ₫, express {n} ₫. Standard delivery is free on orders from {n} ₫.',
        'Tôi muốn hủy đơn thì làm thế nào?': 'How do I cancel an order?',
        'Mở đơn hàng rồi bấm nút hủy. Chỉ hủy được khi đơn chưa giao cho đơn vị vận chuyển.': 'Open the order and use the cancel button. You can only cancel before it is handed to the carrier.',
        'Đổi trả và hoàn tiền': 'Returns and refunds',
        'Tôi được đổi trả trong bao lâu?': 'How long do I have to return an item?',
        'Trong {n} ngày kể từ khi hàng được giao đến nơi. Mở đơn hàng rồi bấm Đổi trả hoặc cần hỗ trợ.': 'Within {n} days of delivery. Open the order and choose the return or help button.',
        'Tiền hoàn về đâu?': 'Where does my refund go?',
        'Khi yêu cầu được duyệt, tiền đã thanh toán được hoàn vào ví của bạn trên website. Bạn dùng ví để trả cho đơn sau.': 'Once your request is approved, the amount you paid goes to your wallet on this site. You can use it for your next order.',
        'Tôi quên mật khẩu thì làm sao?': 'What if I forget my password?',
        'Ở trang Đăng nhập, bấm Quên mật khẩu, nhập email đã đăng ký rồi làm theo hướng dẫn.': 'On the login page, choose the forgotten password link, enter your registered email and follow the steps.',
        'Làm sao thêm hoặc sửa địa chỉ nhận hàng?': 'How do I add or edit a delivery address?',
        'Bấm vào tên của bạn ở góc trên, chọn mục Địa chỉ. Bạn có thể lưu nhiều địa chỉ và chọn khi đặt hàng.': 'Click your name at the top and choose Address. You can save several and pick one at checkout.',
        'Tôi muốn bán hàng thì đăng ký ở đâu?': 'How do I start selling?',
        'Bấm Trở thành người bán ở góc trên bên trái và gửi thông tin cửa hàng. Quản trị viên duyệt xong là bạn bán được, vẫn mua hàng như bình thường.': 'Click Become a seller at the top left and send your shop details. Once approved you can sell, and still shop as usual.',
        'Liên hệ': 'Contact',
        'Thông tin liên hệ đang được cập nhật.': 'Contact details are being updated.',
        'Tìm câu trả lời nhanh hoặc gửi yêu cầu cho chúng tôi.': 'Find a quick answer or send us a request.',
        'Theo dõi hủy đơn, đổi trả, hỗ trợ': 'Follow cancellations, returns and help',
        'Bạn cần giúp gì?': 'What do you need help with?',
        'Chọn vấn đề và viết lý do, chúng tôi sẽ trả lời ngay trên trang này.': 'Choose a topic and tell us why. We will answer on this page.',

        // ----- Can ho tro -----
        'Cần hỗ trợ': 'I need help',
        'Bạn cần hỗ trợ về việc gì?': 'What is it about?',
        'Chọn vấn đề': 'Choose a topic',
        'Đơn hàng, giao hàng': 'Orders, delivery',
        'Thanh toán, ví': 'Payment, wallet',
        'Sản phẩm, cửa hàng': 'Products, shops',
        'Tài khoản, mật khẩu': 'Account, password',
        'Bán hàng': 'Selling',
        'Lỗi website': 'Website problem',
        'Vấn đề khác': 'Something else',
        'Lý do khác': 'Another reason',
        'Muốn đổi địa chỉ hoặc số điện thoại nhận hàng': 'Change the delivery address or phone',
        'Muốn đổi sản phẩm, màu hoặc size': 'Change the product, colour or size',
        'Đặt nhầm hoặc trùng đơn': 'Ordered by mistake or twice',
        'Tìm thấy giá tốt hơn ở nơi khác': 'Found a better price elsewhere',
        'Không còn nhu cầu mua': 'No longer needed',
        'Hàng bị lỗi hoặc hư hỏng': 'Faulty or damaged',
        'Giao sai sản phẩm, màu hoặc size': 'Wrong product, colour or size',
        'Thiếu hàng hoặc phụ kiện': 'Missing items or parts',
        'Hàng khác với mô tả': 'Different from the description',
        'Nghi ngờ hàng giả, hàng nhái': 'Suspected counterfeit',
        'Không vừa hoặc không phù hợp': 'Does not fit or suit me',
        'Đã chuyển tiền nhưng đơn chưa cập nhật': 'Paid but the order is not updated',
        'Chuyển sai số tiền': 'Sent the wrong amount',
        'Bị trừ tiền hai lần': 'Charged twice',
        'Không mở được trang thanh toán': 'Payment page does not open',
        'Mô tả rõ vấn đề bạn gặp': 'Describe the problem',
        'Không gắn đơn hàng': 'No order',
        'Hãy chọn vấn đề bạn cần hỗ trợ.': 'Choose what you need help with.',
        'Gửi yêu cầu hỗ trợ': 'Send a support request'
    };

    // Cau co ten rieng o giua: phan ten duoc giu nguyen
    const patterns = [
        [/^Thanh toán đơn (.+)$/, 'Payment for order $1'],
        [/^Hoàn tiền đơn (.+)$/, 'Refund for order $1'],
        [/^Ví (?!của|mô|dụ|điện)(.{1,60})$/, '$1 wallet'],
        [/^Đăng ký để bắt đầu mua sắm cùng (.+)\.$/, 'Sign up to start shopping with $1.'],
        [/^Bắt đầu kinh doanh cùng (.+)\.$/, 'Start your business with $1.'],
        [/^Chọn tất cả của (.+)$/, 'Select all from $1'],
        [/^Chọn (.+)$/, 'Select $1'],
        [/^(.+) \(hết hàng\)$/, '$1 (sold out)'],
        [/^Thêm (.+) vào giỏ$/, 'Add $1 to cart'],
        [/^Gửi yêu cầu cho đơn (.+)$/, 'Send a request for order $1'],
        [/^Hàng của (.+)$/, 'Items from $1'],
        [/^Chỉ dùng cho (.+)$/, 'Only for $1'],
        [/^Giảm giá ([A-Z0-9_-]+)$/, 'Discount $1'],
        [/^Mã: (.+)$/, 'Code: $1'],
        [/^Mã sản phẩm: (.+)$/, 'Product code: $1'],
        [/^Quản trị viên: (.+)$/, 'Administrator: $1'],
        [/^Người bán: (.+)$/, 'Seller: $1'],
        [/^Đánh giá đã bị ẩn: (.+)$/, 'Review hidden: $1'],
        [/^Email mô phỏng gửi tới (.+)$/, 'Simulated email to $1'],
        [/^Đặt hàng thành công! Mã đơn: (.+)$/, 'Order placed! Order code: $1'],
        [/^Đơn hàng tối thiểu phải đạt (.+)$/, 'The minimum order is $1'],
        [/^Sản phẩm (.+) không còn khả dụng hoặc không đủ tồn kho\.$/, '$1 is unavailable or out of stock.'],
        [/^([\d,.]+) \((\d+) đánh giá\)$/, '$1 ($2 reviews)'],
        [/^Đơn (\S+) đã được xác nhận$/, 'Order $1 has been confirmed'],
        [/^Đơn (\S+) đang được giao$/, 'Order $1 is on its way'],
        [/^Đơn (\S+) đã giao tới bạn\. .+$/, 'Order $1 was delivered. Please press “I have received it”'],
        [/^Đơn (\S+) đã hủy$/, 'Order $1 was cancelled'],
        [/^Đã thanh toán (.+) cho đơn (\S+)$/, 'Paid $1 for order $2'],
        [/^Người bán đã trả lời đánh giá: (.+)$/, 'The seller replied to your review: $1']
    ];

    const number = /\d+(?:[.,:]\d+)*/g;

    function lookUp(text) {

        const key = text.replace(number, '{n}');

        if (!Object.prototype.hasOwnProperty.call(words, key)) return null;

        const numbers = text.match(number) || [];
        let i = 0;

        return words[key].replace(/\{n\}/g, function () {
            return numbers[i++];
        });
    }

    function translate(raw) {

        const text = raw.replace(/\s+/g, ' ').trim();

        if (text === '') return raw;

        let result = lookUp(text);

        // Duong dan dau trang: "/ Gio hang"
        if (result === null && text.startsWith('/ ')) {
            result = lookUp(text.slice(2));
            result = result === null ? null : '/ ' + result;
        }

        // Tieu de the trinh duyet: "Dang nhap | qlbanhang"
        if (result === null && text.includes(' | ')) {
            const parts = text.split(' | ');
            const title = lookUp(parts[0]);
            result = title === null ? null : [title].concat(parts.slice(1)).join(' | ');
        }

        if (result === null) {

            // Thong bao xu ly yeu cau: "Huy don DH1: Da hoan tien"
            const request = text.match(/^(.+) (DH\S+): (.+)$/);

            if (request && lookUp(request[1]) && lookUp(request[3])) {
                result = lookUp(request[1]) + ' for order '
                    + request[2] + ': ' + lookUp(request[3]);
            }
        }

        if (result === null) {
            for (const [pattern, english] of patterns) {
                if (pattern.test(text)) {
                    result = text.replace(pattern, english);
                    break;
                }
            }
        }

        if (result === null) return raw;

        // Giu khoang trang hai dau
        return raw.match(/^\s*/)[0] + result + raw.match(/\s*$/)[0];
    }

    const attributes = ['placeholder', 'aria-label', 'title', 'alt'];

    function translateText(node) {

        const parent = node.parentElement;

        // Khong dich noi dung do nguoi dung tu nhap
        if (!parent || parent.closest(
            'script, style, textarea, [translate="no"], .product-info h3, .review > p, .review blockquote'
        )) {
            return;
        }

        const next = translate(node.data);

        if (next !== node.data) node.data = next;
    }

    function translateTree(root) {

        if (root.nodeType === Node.TEXT_NODE) {
            translateText(root);
            return;
        }

        if (root.nodeType !== Node.ELEMENT_NODE) return;

        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);

        while (walker.nextNode()) translateText(walker.currentNode);

        [root].concat(Array.from(root.querySelectorAll('*')))
            .forEach(function (element) {
                attributes.forEach(function (name) {
                    if (element.hasAttribute(name)) {
                        const old = element.getAttribute(name);
                        const next = translate(old);
                        if (next !== old) element.setAttribute(name, next);
                    }
                });
            });

        // Tag "Noi bat" nam trong ten san pham
        root.querySelectorAll('.hot-tag').forEach(function (tag) {
            tag.textContent = translate(tag.textContent);
        });
    }

    // Hop thoai xac nhan va canh bao
    ['confirm', 'alert'].forEach(function (name) {
        const original = window[name].bind(window);
        window[name] = function (message) {
            return original(translate(String(message)));
        };
    });

    // An trang trong tich tac de khong thay chu tieng Viet nhay qua
    const page = document.documentElement;

    page.style.visibility = 'hidden';

    function show() {
        page.style.visibility = '';
    }

    setTimeout(show, 3000);

    document.addEventListener('DOMContentLoaded', function () {

        document.title = translate(document.title);

        try {
            translateTree(document.body);
        } finally {
            show();
        }

        // Dich ca chu thay doi sau do, vi du dong ho dem nguoc
        new MutationObserver(function (changes) {
            changes.forEach(function (change) {
                if (change.type === 'characterData') {
                    translateText(change.target);
                } else {
                    change.addedNodes.forEach(translateTree);
                }
            });
        }).observe(document.body, {
            childList: true,
            characterData: true,
            subtree: true
        });
    });

})();