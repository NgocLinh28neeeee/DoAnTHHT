
CREATE DATABASE IF NOT EXISTS qlbanhang
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE qlbanhang;

-- Bảng tài khoản
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fullname VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    address VARCHAR(255),
    role ENUM('customer','seller','admin')
        NOT NULL DEFAULT 'customer',
    status TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Bảng danh mục
CREATE TABLE categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(150) NOT NULL UNIQUE,
    status TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;

-- Bảng sản phẩm
CREATE TABLE products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    seller_id INT UNSIGNED DEFAULT NULL,
    sku VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(255) NOT NULL,
    price DECIMAL(14,0) UNSIGNED NOT NULL,
    old_price DECIMAL(14,0) UNSIGNED DEFAULT NULL,
    stock INT UNSIGNED DEFAULT 0,
    image VARCHAR(255),
    description TEXT,
    featured TINYINT(1) DEFAULT 0,
    status TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (category_id)
        REFERENCES categories(id),

    FOREIGN KEY (seller_id)
        REFERENCES users(id),

    INDEX idx_name (name)
) ENGINE=InnoDB;

-- Thêm danh mục mẫu
INSERT INTO categories (id, name, slug) VALUES
(1, 'Công nghệ', 'cong-nghe'),
(2, 'Thời trang', 'thoi-trang'),
(3, 'Mỹ phẩm', 'my-pham'),
(4, 'Phụ kiện', 'phu-kien'),
(5, 'Gia dụng', 'gia-dung'),
(6, 'Văn phòng phẩm', 'van-phong-pham'),
(7, 'Thể thao', 'the-thao'),
(8, 'Đời sống', 'doi-song');

-- Thêm sản phẩm mẫu
INSERT INTO products
(category_id, sku, name, price, old_price,
stock, image, description, featured)
VALUES
(1, 'SP001', 'Tai nghe Bluetooth Studio',
590000, 790000, 35, 'headphone.jpg',
'Tai nghe không dây thiết kế hiện đại.', 1),

(1, 'SP002', 'Bàn phím cơ Wireless',
850000, 1090000, 20, 'keyboard.jpg',
'Bàn phím không dây tiện lợi.', 1),

(2, 'SP003', 'Áo thun Cotton Premium',
199000, 259000, 80, 'shirt.jpg',
'Áo thun chất liệu cotton mềm mại.', 1),

(4, 'SP004', 'Túi xách Minimal',
349000, 459000, 40, 'bag.jpg',
'Túi xách phong cách hiện đại.', 1),

(3, 'SP005', 'Bộ chăm sóc da Daily Care',
459000, 599000, 25, 'skincare.jpg',
'Bộ sản phẩm chăm sóc da.', 1),

(5, 'SP006', 'Bình giữ nhiệt 500ml',
229000, 299000, 60, 'bottle.jpg',
'Bình giữ nhiệt tiện dụng.', 1),

(4, 'SP007', 'Đồng hồ Classic',
690000, 890000, 15, 'watch.jpg',
'Đồng hồ phong cách thanh lịch.', 1),

(6, 'SP008', 'Sổ tay Creative Notebook',
89000, 119000, 100, 'notebook.jpg',
'Sổ tay học tập và làm việc.', 1);
