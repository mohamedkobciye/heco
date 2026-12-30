-- HECO student project: tables + content. Runs by itself the first time the site opens.
CREATE TABLE settings (skey VARCHAR(60) NOT NULL PRIMARY KEY, svalue TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE users (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, username VARCHAR(50) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, role ENUM('admin','sales') NOT NULL DEFAULT 'admin', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE divisions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(20) NOT NULL UNIQUE COMMENT 'supply / power', name VARCHAR(100) NOT NULL, title VARCHAR(120) NOT NULL, founded SMALLINT UNSIGNED NOT NULL, description TEXT NULL, icon VARCHAR(10) NOT NULL DEFAULT '', image VARCHAR(255) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE branches (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, division_id INT UNSIGNED NOT NULL, city VARCHAR(80) NOT NULL COMMENT 'office or service area', country VARCHAR(80) NULL, sort INT NOT NULL DEFAULT 0, CONSTRAINT fk_branch_div FOREIGN KEY (division_id) REFERENCES divisions(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE departments (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL UNIQUE, icon VARCHAR(10) NOT NULL DEFAULT '', sort INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE products (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, division_id INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL UNIQUE, note VARCHAR(255) NULL, category VARCHAR(60) NULL, price DECIMAL(10,2) NULL COMMENT 'example price (USD)', unit VARCHAR(30) NULL, image VARCHAR(255) NULL, sort INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_product_div FOREIGN KEY (division_id) REFERENCES divisions(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE milestones (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, year VARCHAR(20) NOT NULL, title VARCHAR(150) NOT NULL, body VARCHAR(500) NULL, sort INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE news (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, news_date DATE NULL, title VARCHAR(200) NOT NULL, body VARCHAR(600) NULL, link VARCHAR(255) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE challenges (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(150) NOT NULL, body VARCHAR(500) NULL, icon VARCHAR(10) NOT NULL DEFAULT '', sort INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE sources (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(200) NOT NULL, link VARCHAR(500) NOT NULL, used_for VARCHAR(255) NULL, sort INT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE messages (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, phone VARCHAR(50) NULL, email VARCHAR(150) NULL, message TEXT NOT NULL, is_read TINYINT(1) NOT NULL DEFAULT 0, ip VARCHAR(45) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE staff (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, staff_no VARCHAR(20) NOT NULL UNIQUE, full_name VARCHAR(120) NOT NULL, gender ENUM('M','F') NOT NULL DEFAULT 'M', phone VARCHAR(40) NULL, email VARCHAR(150) NULL, department_id INT UNSIGNED NULL, branch_id INT UNSIGNED NULL, position VARCHAR(100) NULL, hire_date DATE NULL, salary DECIMAL(10,2) NULL, status ENUM('active','leave','left') NOT NULL DEFAULT 'active', address VARCHAR(200) NULL, photo VARCHAR(255) NULL, notes TEXT NULL, is_demo TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_staff_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL, CONSTRAINT fk_staff_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE sales (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, invoice_no VARCHAR(20) NOT NULL UNIQUE, sale_date DATE NOT NULL, branch_id INT UNSIGNED NULL, staff_id INT UNSIGNED NULL, customer_name VARCHAR(120) NULL, customer_phone VARCHAR(40) NULL, customer_type ENUM('home','shop','company','public') NOT NULL DEFAULT 'home', payment_method ENUM('cash','zaad','edahab','bank','credit') NOT NULL DEFAULT 'cash', subtotal DECIMAL(12,2) NOT NULL DEFAULT 0, discount DECIMAL(12,2) NOT NULL DEFAULT 0, total DECIMAL(12,2) NOT NULL DEFAULT 0, notes VARCHAR(500) NULL, user_id INT UNSIGNED NULL, is_demo TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_sales_date (sale_date), CONSTRAINT fk_sales_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL, CONSTRAINT fk_sales_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE sale_items (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, sale_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NULL, product_name VARCHAR(120) NOT NULL, division_id INT UNSIGNED NULL, qty DECIMAL(10,2) NOT NULL, unit_price DECIMAL(10,2) NOT NULL, line_total DECIMAL(12,2) NOT NULL, CONSTRAINT fk_si_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE, CONSTRAINT fk_si_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO divisions (id, slug, name, title, founded, description, icon, image) VALUES
(1, 'supply', 'Supply and Customers', 'Bringing power to homes and businesses', 2014, 'HECO owns its own distribution network in Burco. This side connects new customers, reads meters, sends bills, repairs faults and answers customers.', '🏠', 'img/home-power.svg'),
(2, 'power', 'Power Generation', 'Making the electricity', 2014, 'Diesel generators carry most of the load. Solar panels work with them during the day, so less fuel is burned.', '⚡', 'img/solar.svg');

INSERT INTO branches (division_id, city, country, sort) VALUES
(1, 'Head office, Sheekh Bashiir', 'Burco', 1), (1, 'Tuurta', 'Burco', 2), (1, 'Jarmalka', 'Burco', 3), (1, 'Saleebaan Kulul', 'Burco', 4), (1, 'Cabdi Aw-Xirsi', 'Burco', 5), (2, 'Power station', 'Burco', 1);

INSERT INTO departments (name, icon, sort) VALUES
('Generation', '⚡', 1), ('Lines and Transformers', '🔌', 2), ('Metering and Billing', '🧾', 3), ('Customer Care', '🎧', 4), ('Repairs', '🛠️', 5), ('Finance and Administration', '📁', 6);

INSERT INTO products (division_id, name, note, category, price, unit, image, sort) VALUES
(1, 'Electricity for homes', 'Power for lights, fridges, fans and phones at home.', 'Supply', 0.73, 'kWh', 'img/home-power.svg', 1),
(1, 'Electricity for businesses', 'Power for shops, offices, hotels and workshops.', 'Supply', 0.73, 'kWh', 'img/business-power.svg', 2),
(1, 'New connection', 'A line from the pole to a new house or business.', 'Connection', 50.00, 'connection', 'img/connection.svg', 3),
(1, 'Electricity meter', 'Counts the units used, so the bill matches the use.', 'Connection', 35.00, 'meter', 'img/meter.svg', 4),
(1, 'Repairs and maintenance', 'Fixing faults and upgrading lines and transformers.', 'Service', NULL, NULL, 'img/repairs.svg', 5),
(1, 'Public lighting', 'Free light for streets, mosques, police stations and the general hospital (2020 agreement).', 'Community', NULL, NULL, 'img/street-light.svg', 6),
(1, 'Customer care', 'Questions, complaints and help with bills.', 'Service', NULL, NULL, 'img/support.svg', 7),
(2, 'Diesel generators', 'The main source of power, but the fuel is imported.', 'Main source', NULL, NULL, 'img/diesel.svg', 8),
(2, 'Solar power', '1 MW built first, then 500 kWp added with ESRES support.', 'Renewable', NULL, NULL, 'img/solar.svg', 9),
(2, 'Wind power', '450 kW was planned in a 2016 report. We could not confirm that it was built.', 'Planned', NULL, NULL, 'img/wind.svg', 10);

INSERT INTO milestones (year, title, body, sort) VALUES
('Before 2014', 'Several small companies', 'Burco had several private electricity suppliers, each with its own generators and lines.', 1),
('2014', 'HECO is founded', 'The local suppliers joined together as Horn Electricity Company.', 2),
('2016', 'Solar joins diesel', 'A survey lists 6 MW of capacity, 22,200 customers and 150 employees, with 1 MW of solar being installed.', 3),
('2020', 'Lower price agreed', 'The Ministry of Energy and HECO agreed to cut the price per unit from $0.79 to $0.63. ESRES support added 500 kWp of solar.', 4),
('2026', 'Best taxpayer award', 'HECO reported that the Ministry of Finance honoured it as the best taxpayer of the year.', 5);

INSERT INTO news (news_date, title, body, link) VALUES
('2026-12-23', 'Short planned power cut for maintenance', 'HECO apologised to customers in Tuurta, Jarmalka, Saleebaan Kulul and Cabdi Aw-Xirsi for a 30-minute cut, from 1:00 to 1:30 pm, while the line was repaired and upgraded.', 'https://www.facebook.com/HornElectricityCompany/'),
('2026-12-21', 'HECO honoured as best taxpayer of 2026', 'The company shared that the Ministry of Finance gave it the award for the best taxpayer of the year.', 'https://www.facebook.com/HornElectricityCompany/'),
('2026-12-06', 'Staff trained in customer care', 'The manager of HECO opened a training course on customer care and good communication with customers.', 'https://www.facebook.com/HornElectricityCompany/');

INSERT INTO challenges (title, body, icon, sort) VALUES
('The price of electricity', 'Power in Burco costs far more than in many countries. In 2020 residents complained about high bills and a lower price was agreed.', '💵', 1),
('Imported diesel', 'Most of the electricity comes from diesel. When fuel prices rise, making electricity costs more.', '🛢️', 2),
('The evening rush', 'Everyone needs light at the same time, from about 7 to 9 pm, and that is after the solar panels stop working.', '🌙', 3),
('Power cuts', 'Repairs and upgrades sometimes mean switching off an area for a while.', '🔧', 4);

INSERT INTO sources (title, link, used_for, sort) VALUES
('HECO on Facebook', 'https://www.facebook.com/HornElectricityCompany/', 'Logo, address, opening hours and news', 1),
('Powering Progress II (2016), Shuraako', 'https://rise.esmap.org/sites/default/files/library/somalia/Electricity%20Access/Somalia_PoweringProgressII-DIGITAL_2016.pdf', 'Founding year, capacity, customers, employees, wind plan', 2),
('Horn Tribune, May 2020', 'https://horntribune.com/2020/05/13/somaliland-ministry-of-energy-and-heco-reach-agreement-on-the-reduction-the-price-of-electricity-in-burao/', '2020 price agreement, free public lighting, first solar plant', 3),
('Ministry of Energy and Minerals, 2020', 'https://moem-sl.com/somaliland-ministry-of-energy-and-heco-reach-agreement-on-the-reduction-the-price-of-electricity-in-burao/', 'ESRES support and the extra 500 kWp of solar', 4),
('ESRES Complementary Studies (2017)', 'https://rise.esmap.org/sites/default/files/library/somalia/Electricity%20Access/Somalia_ESRES_Complementary_Studies_2017.pdf', 'Evening peak from 7 to 9 pm', 5),
('Dawan, August 2022', 'https://wargeyskadawan.com/2022/08/03/nuxurka-heshiis-dhexmaray-xukuumadda-somaliland-iyo-shirkadaha-adeegga-korontada/', 'The $0.73 price used as an example in the billing demo', 6);

INSERT INTO settings (skey, svalue) VALUES
('site_name', 'HECO'), ('hero_eyebrow', 'Horn Electricity Company · Burco'), ('hero_title', 'The power behind'), ('hero_title_accent', 'Burco''s lights'),
('hero_text', 'HECO makes electricity and brings it to homes, shops and streets in Burco. This student project explains how it works, from the generator to the meter.'),
('stat_capacity', '6'), ('stat_customers', '22200'), ('stat_employees', '150'), ('stat_solar', '1.5'), ('stat_note', 'Capacity, customers and employees are from a 2016 survey. Solar is from 2020 reports. HECO may be larger today.'),
('address', 'Afgooye Street, Sheekh Bashiir District, Burco'), ('hours', 'Open 24 hours'), ('hq', 'Burco'),
('peak_text', 'A 2017 study found that Burco uses the most electricity between 7 and 9 in the evening. Families are home, lights are on and shops are still open.'),
('network_text', 'Electricity cannot be stored easily in a city network, so it must be made at the same moment that people use it.'),
('challenge_intro', 'Supplying a whole city from a private company is not easy. These are the main difficulties we found.'),
('whatsapp', ''), ('phone', ''), ('facebook', 'https://www.facebook.com/HornElectricityCompany/'), ('schema_version', '1');
