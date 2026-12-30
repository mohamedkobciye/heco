<?php
declare(strict_types=1);

/*
 | Database upgrades and example data. Example rows are invented and marked is_demo = 1.
 | They can be deleted under Site content > Delete demo data.
 | v2: customers, meters, monthly bills, payments, requests, expenses, power log, activity log.
 | v3: users can be blocked, last login.
 */
function db_migrate(PDO $pdo): void
{
    $version = fn() => (int)($pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn() ?: 1);
    if ($version() >= 3) {
        return;
    }
    // Two pages opened together must not both run the upgrade
    $pdo->query("SELECT GET_LOCK('heco_migrate', 30)")->fetch();
    try {
        if ($version() < 2) {
            migrate_v2($pdo);
            $pdo->exec("INSERT INTO settings (skey, svalue) VALUES ('schema_version', '2') ON DUPLICATE KEY UPDATE svalue = '2'");
        }
        if ($version() < 3) {
            foreach (['active' => 'TINYINT(1) NOT NULL DEFAULT 1', 'last_login' => 'DATETIME NULL'] as $col => $def) {
                if (!col_exists($pdo, 'users', $col)) {
                    $pdo->exec("ALTER TABLE users ADD COLUMN $col $def");
                }
            }
            $pdo->exec("UPDATE settings SET svalue = '3' WHERE skey = 'schema_version'");
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('heco_migrate')")->fetch();
    }
}

function col_exists(PDO $pdo, string $table, string $col): bool
{
    return (bool)$pdo->query("SHOW COLUMNS FROM `$table` LIKE " . $pdo->quote($col))->fetch();
}

function migrate_v2(PDO $pdo): void
{
    $end = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $id = 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    $demo = 'is_demo TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP';
    $methods = "ENUM('cash','zaad','edahab','bank')";
    $tables = [
        "customers ($id, account_no VARCHAR(20) NOT NULL UNIQUE, full_name VARCHAR(120) NOT NULL, type ENUM('home','shop','company','public') NOT NULL DEFAULT 'home',
            phone VARCHAR(40) NULL, email VARCHAR(150) NULL, area_id INT UNSIGNED NULL, address VARCHAR(200) NULL,
            status ENUM('active','disconnected','closed') NOT NULL DEFAULT 'active', joined_on DATE NOT NULL, notes TEXT NULL, $demo,
            KEY idx_c_name (full_name), CONSTRAINT fk_c_area FOREIGN KEY (area_id) REFERENCES branches(id) ON DELETE SET NULL)",
        "meters ($id, meter_no VARCHAR(40) NOT NULL UNIQUE, customer_id INT UNSIGNED NOT NULL, installed_on DATE NOT NULL, start_reading DECIMAL(12,2) NOT NULL DEFAULT 0,
            status ENUM('active','removed') NOT NULL DEFAULT 'active', removed_on DATE NULL, $demo,
            CONSTRAINT fk_m_customer FOREIGN KEY (customer_id) REFERENCES customers(id))",
        "tariffs (type ENUM('home','shop','company','public') NOT NULL PRIMARY KEY, rate DECIMAL(8,4) NOT NULL, fixed_fee DECIMAL(8,2) NOT NULL DEFAULT 0)",
        // live = 1 for a valid bill, NULL when cancelled, so one meter can have only one valid bill per month
        "bills ($id, bill_no VARCHAR(20) NOT NULL UNIQUE, customer_id INT UNSIGNED NOT NULL, meter_id INT UNSIGNED NOT NULL, period CHAR(7) NOT NULL,
            prev_reading DECIMAL(12,2) NOT NULL, reading DECIMAL(12,2) NOT NULL, units DECIMAL(12,2) NOT NULL, rate DECIMAL(8,4) NOT NULL, fixed_fee DECIMAL(8,2) NOT NULL DEFAULT 0,
            amount DECIMAL(12,2) NOT NULL, issued_on DATE NOT NULL, due_on DATE NOT NULL, live TINYINT(1) NULL DEFAULT 1, void_reason VARCHAR(200) NULL, user_id INT UNSIGNED NULL, $demo,
            UNIQUE KEY uq_meter_period (meter_id, period, live), KEY idx_b_customer (customer_id), KEY idx_b_issued (issued_on), KEY idx_b_period (period),
            CONSTRAINT fk_b_customer FOREIGN KEY (customer_id) REFERENCES customers(id), CONSTRAINT fk_b_meter FOREIGN KEY (meter_id) REFERENCES meters(id))",
        "payments ($id, receipt_no VARCHAR(20) NOT NULL UNIQUE, customer_id INT UNSIGNED NOT NULL, paid_on DATE NOT NULL, amount DECIMAL(12,2) NOT NULL, method $methods NOT NULL DEFAULT 'cash',
            reference VARCHAR(80) NULL, live TINYINT(1) NULL DEFAULT 1, void_reason VARCHAR(200) NULL, user_id INT UNSIGNED NULL, $demo,
            KEY idx_p_customer (customer_id), KEY idx_p_date (paid_on), CONSTRAINT fk_p_customer FOREIGN KEY (customer_id) REFERENCES customers(id))",
        "allocations (payment_id INT UNSIGNED NOT NULL, bill_id INT UNSIGNED NOT NULL, amount DECIMAL(12,2) NOT NULL, PRIMARY KEY (payment_id, bill_id), KEY idx_a_bill (bill_id),
            CONSTRAINT fk_a_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE, CONSTRAINT fk_a_bill FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE CASCADE)",
        "tickets ($id, ticket_no VARCHAR(20) NOT NULL UNIQUE, kind ENUM('fault','connection','complaint','other') NOT NULL DEFAULT 'fault', customer_id INT UNSIGNED NULL,
            name VARCHAR(120) NOT NULL, phone VARCHAR(40) NULL, area_id INT UNSIGNED NULL, address VARCHAR(200) NULL, message TEXT NOT NULL,
            priority ENUM('normal','urgent') NOT NULL DEFAULT 'normal', status ENUM('new','working','done','rejected') NOT NULL DEFAULT 'new', staff_id INT UNSIGNED NULL,
            source ENUM('web','office') NOT NULL DEFAULT 'office', closed_at DATETIME NULL, ip VARCHAR(45) NULL, $demo, KEY idx_t_status (status),
            CONSTRAINT fk_t_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL, CONSTRAINT fk_t_area FOREIGN KEY (area_id) REFERENCES branches(id) ON DELETE SET NULL,
            CONSTRAINT fk_t_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE SET NULL)",
        "ticket_notes ($id, ticket_id INT UNSIGNED NOT NULL, user_name VARCHAR(100) NULL, body VARCHAR(1000) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_tn FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE)",
        "expenses ($id, spent_on DATE NOT NULL, category VARCHAR(60) NOT NULL, description VARCHAR(255) NOT NULL, paid_to VARCHAR(120) NULL, amount DECIMAL(12,2) NOT NULL, $demo, KEY idx_e_date (spent_on))",
        "power_log ($id, log_date DATE NOT NULL, source VARCHAR(20) NOT NULL, kwh DECIMAL(12,2) NOT NULL, fuel_litres DECIMAL(12,2) NULL, notes VARCHAR(255) NULL, $demo, UNIQUE KEY uq_power (log_date, source))",
        "activity ($id, user_name VARCHAR(100) NULL, action VARCHAR(60) NOT NULL, detail VARCHAR(255) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "lookup_fails ($id, ip VARCHAR(45) NOT NULL, tried_at DATETIME NOT NULL, KEY idx_l (ip, tried_at))",
    ];
    foreach ($tables as $t) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS $t$end");
    }
    if (!col_exists($pdo, 'sales', 'customer_id')) {
        $pdo->exec("ALTER TABLE sales ADD COLUMN customer_id INT UNSIGNED NULL AFTER staff_id, ADD COLUMN settled_on DATE NULL AFTER payment_method, ADD COLUMN settled_method $methods NULL AFTER settled_on,
                    ADD CONSTRAINT fk_sales_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL");
    }
    $pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','sales','care') NOT NULL DEFAULT 'admin'");
    $pdo->exec("INSERT IGNORE INTO tariffs (type, rate, fixed_fee) VALUES ('home', 0.73, 0), ('shop', 0.73, 0), ('company', 0.73, 0), ('public', 0, 0)");
    $pdo->exec("INSERT IGNORE INTO settings (skey, svalue) VALUES ('due_days', '15')");

    // Example data only when the example staff are still there and nothing real has been entered yet
    if ((int)$pdo->query('SELECT COUNT(*) FROM staff WHERE is_demo = 1')->fetchColumn() && !(int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn()) {
        $pdo->beginTransaction();
        try {
            seed_demo_v2($pdo);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}

function seed_demo_v2(PDO $pdo): void
{
    mt_srand(2026);
    $pdo->exec('DELETE FROM sales WHERE is_demo = 1');
    $areas = $pdo->query('SELECT id FROM branches WHERE division_id = 1 ORDER BY sort, id')->fetchAll(PDO::FETCH_COLUMN);
    $area = fn() => $areas ? $areas[mt_rand(0, count($areas) - 1)] : null;
    $rates = array_column($pdo->query('SELECT type, rate, fixed_fee FROM tariffs')->fetchAll(), null, 'type');
    $months = [];
    for ($i = 6; $i >= 1; $i--) {
        $months[] = date('Y-m', strtotime(date('Y-m-01') . " -$i months"));
    }
    $cIns = $pdo->prepare('INSERT INTO customers (account_no, full_name, type, phone, area_id, address, status, joined_on, is_demo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)');
    $mIns = $pdo->prepare('INSERT INTO meters (meter_no, customer_id, installed_on, start_reading, is_demo) VALUES (?, ?, ?, ?, 1)');
    $bIns = $pdo->prepare('INSERT INTO bills (bill_no, customer_id, meter_id, period, prev_reading, reading, units, rate, fixed_fee, amount, issued_on, due_on, is_demo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
    $pIns = $pdo->prepare('INSERT INTO payments (receipt_no, customer_id, paid_on, amount, method, is_demo) VALUES (?, ?, ?, ?, ?, 1)');
    $pay = ['cash', 'cash', 'zaad', 'zaad', 'zaad', 'edahab', 'bank'];
    $monthKwh = array_fill_keys($months, 0.0);
    $bn = $pn = 0;
    $custIds = [];
    for ($i = 1; $i <= 60; $i++) {
        $type = $i % 20 === 0 ? 'public' : ($i % 12 === 0 ? 'company' : ($i % 4 === 0 ? 'shop' : 'home'));
        $habit = mt_rand(1, 10); // 1 = hardly ever pays, 2 = pays late, others pay
        $cIns->execute([sprintf('HC-%05d', $i), 'Example customer ' . $i, $type, sprintf('0000000%03d', $i), $area(), 'Example address ' . $i, $habit === 1 ? 'disconnected' : 'active', $months[0] . '-01']);
        $cid = (int)$pdo->lastInsertId();
        $custIds[] = $cid;
        $reading = mt_rand(100, 4000);
        $mIns->execute([sprintf('HM-%05d', 10000 + $i), $cid, $months[0] . '-01', $reading]);
        $mid = (int)$pdo->lastInsertId();
        $base = ['home' => mt_rand(20, 80), 'shop' => mt_rand(70, 250), 'company' => mt_rand(400, 1000), 'public' => mt_rand(100, 300)][$type];
        foreach ($months as $mi => $period) {
            $units = (int)round($base * mt_rand(85, 118) / 100);
            $r = $rates[$type];
            $amount = round($units * (float)$r['rate'] + (float)$r['fixed_fee'], 2);
            $issued = date('Y-m-d', strtotime($period . '-01 +1 month +' . mt_rand(0, 2) . ' days'));
            $issued = min($issued, date('Y-m-d'));
            $bIns->execute([sprintf('BIL-%06d', ++$bn), $cid, $mid, $period, $reading, $reading + $units, $units, $r['rate'], $r['fixed_fee'], $amount, $issued, date('Y-m-d', strtotime($issued . ' +15 days'))]);
            $reading += $units;
            $monthKwh[$period] += $units;
            $pays = $habit === 1 ? $mi === 0 : ($habit === 2 ? $mi < 4 : ($mi < 5 || mt_rand(0, 3) > 0));
            if ($pays && $amount > 0) {
                $on = date('Y-m-d', strtotime($issued . ' +' . mt_rand(1, 16) . ' days'));
                if ($on <= date('Y-m-d')) {
                    $pIns->execute([sprintf('RCP-%06d', ++$pn), $cid, $on, $amount, $pay[mt_rand(0, 6)]]);
                }
            }
        }
    }
    foreach ($custIds as $cid) {
        reallocate($cid, $pdo);
    }

    // Service sales: connections and meters
    $prod = $pdo->query("SELECT id, name, division_id, price FROM products WHERE price > 0 AND (unit IS NULL OR unit <> 'kWh')")->fetchAll();
    $seller = $pdo->query("SELECT id, branch_id FROM staff WHERE is_demo = 1 AND position LIKE 'Billing%'")->fetchAll();
    if ($prod && $seller) {
        $sIns = $pdo->prepare('INSERT INTO sales (invoice_no, sale_date, branch_id, staff_id, customer_name, customer_type, payment_method, subtotal, total, is_demo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
        $iIns = $pdo->prepare('INSERT INTO sale_items (sale_id, product_id, product_name, division_id, qty, unit_price, line_total) VALUES (?, ?, ?, ?, 1, ?, ?)');
        $last = (int)substr((string)$pdo->query("SELECT invoice_no FROM sales WHERE invoice_no LIKE 'INV-%' ORDER BY id DESC LIMIT 1")->fetchColumn(), 4);
        for ($i = 0; $i < 45; $i++) {
            $s = $seller[mt_rand(0, count($seller) - 1)];
            $items = mt_rand(0, 2) ? $prod : [$prod[mt_rand(0, count($prod) - 1)]];
            $sum = array_sum(array_column($items, 'price'));
            $sIns->execute([sprintf('INV-%06d', $last + $i + 1), date('Y-m-d', strtotime('-' . (90 - $i * 2) . ' days')), $s['branch_id'], $s['id'], 'Example new customer ' . ($i + 1),
                mt_rand(0, 3) ? 'home' : 'shop', ['cash', 'zaad', 'zaad', 'edahab', 'credit'][mt_rand(0, 4)], $sum, $sum]);
            $sid = (int)$pdo->lastInsertId();
            foreach ($items as $p) {
                $iIns->execute([$sid, $p['id'], $p['name'], $p['division_id'], $p['price'], $p['price']]);
            }
        }
    }

    // Requests
    $techs = $pdo->query("SELECT id FROM staff WHERE is_demo = 1 AND position IN ('Line Technician','Electrician','Customer Care Officer')")->fetchAll(PDO::FETCH_COLUMN);
    $texts = [['fault', 'The power is off in our house but the neighbours have light.'], ['fault', 'A wire is hanging low near the shop.'], ['connection', 'I would like electricity for a new house.'],
        ['complaint', 'My bill is higher than last month and I want the meter checked.'], ['fault', 'The meter screen is blank.'], ['connection', 'New shop, please connect it.'], ['other', 'How can I pay with ZAAD?']];
    $tIns = $pdo->prepare('INSERT INTO tickets (ticket_no, kind, customer_id, name, phone, area_id, message, priority, status, staff_id, source, created_at, closed_at, is_demo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
    for ($i = 1; $i <= 18; $i++) {
        [$kind, $msg] = $texts[$i % count($texts)];
        $n = mt_rand(1, 60);
        $made = strtotime('-' . (60 - $i * 3) . ' days -' . mt_rand(1, 8) . ' hours');
        $status = $i <= 12 ? 'done' : ($i <= 15 ? 'working' : 'new');
        $tIns->execute([sprintf('REQ-%05d', $i), $kind, $kind === 'connection' ? null : $custIds[$n - 1], $kind === 'connection' ? 'Example visitor ' . $i : 'Example customer ' . $n, null, $area(), $msg,
            $i % 7 === 1 ? 'urgent' : 'normal', $status, $status !== 'new' && $techs ? $techs[mt_rand(0, count($techs) - 1)] : null, mt_rand(0, 1) ? 'web' : 'office',
            date('Y-m-d H:i:s', $made), $status === 'done' ? date('Y-m-d H:i:s', $made + mt_rand(3, 60) * 3600) : null]);
    }

    // Power made each day and what it cost: a little more is generated than billed (losses in the lines)
    $wIns = $pdo->prepare('INSERT INTO power_log (log_date, source, kwh, fuel_litres, is_demo) VALUES (?, ?, ?, ?, 1)');
    $eIns = $pdo->prepare('INSERT INTO expenses (spent_on, category, description, paid_to, amount, is_demo) VALUES (?, ?, ?, ?, ?, 1)');
    foreach ($months as $period) {
        $days = (int)date('t', strtotime($period . '-01'));
        $fuel = 0;
        for ($d = 1; $d <= $days; $d++) {
            $total = $monthKwh[$period] / $days * mt_rand(108, 118) / 100;
            $solar = round($total * mt_rand(16, 24) / 100, 1);
            $litres = round(($total - $solar) * 0.28, 1);
            $fuel += $litres;
            $date = sprintf('%s-%02d', $period, $d);
            $wIns->execute([$date, 'Diesel', round($total - $solar, 1), $litres]);
            $wIns->execute([$date, 'Solar', $solar, null]);
        }
        $eIns->execute([$period . '-28', 'Fuel', 'Diesel for the generators', 'Example supplier', round($fuel * 0.95, 2)]);
        $eIns->execute([$period . '-25', 'Repairs and parts', 'Cable, fuses and transformer oil', 'Example supplier', mt_rand(120, 420)]);
        $eIns->execute([$period . '-05', 'Office', 'Rent, internet and paper', 'Example supplier', mt_rand(80, 160)]);
    }
}
function seed_demo(PDO $pdo): void
{
    $dept = array_column($pdo->query('SELECT id, name FROM departments')->fetchAll(), 'id', 'name');
    $area = array_column($pdo->query('SELECT id, city FROM branches ORDER BY id')->fetchAll(), 'id', 'city');
    $areaIds = array_values($area);
    $people = [
        ['Example Employee 1', 'M', 'Metering and Billing', 0, 'Billing Supervisor', 600],
        ['Example Employee 2', 'F', 'Metering and Billing', 1, 'Billing Officer', 420],
        ['Example Employee 3', 'M', 'Metering and Billing', 2, 'Billing Officer', 420],
        ['Example Employee 4', 'F', 'Customer Care', 0, 'Customer Care Officer', 400],
        ['Example Employee 5', 'M', 'Metering and Billing', 3, 'Meter Reader', 350],
        ['Example Employee 6', 'M', 'Metering and Billing', 4, 'Meter Reader', 350],
        ['Example Employee 7', 'M', 'Generation', 5, 'Generator Operator', 480],
        ['Example Employee 8', 'M', 'Lines and Transformers', 0, 'Line Technician', 460],
        ['Example Employee 9', 'M', 'Repairs', 0, 'Electrician', 450],
        ['Example Employee 10', 'F', 'Finance and Administration', 0, 'Accountant', 550],
    ];
    $ins = $pdo->prepare('INSERT INTO staff (staff_no, full_name, gender, department_id, branch_id, position, hire_date, salary, status, is_demo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
    foreach ($people as $i => [$name, $g, $dep, $a, $pos, $sal]) {
        $ins->execute([sprintf('HEC-%03d', $i + 1), $name, $g, $dept[$dep] ?? null, $areaIds[$a] ?? null, $pos,
            date('Y-m-d', strtotime('-' . (90 + $i * 97) . ' days')), $sal, $i === 8 ? 'leave' : 'active']);
    }
}
