# HECO — student project (PHP & MySQL)

A presentation website about Horn Electricity Company (HECO) in Burco, with an admin panel.
**This is not the official HECO website.** The company's page is https://www.facebook.com/HornElectricityCompany/

## Install on XAMPP
1. Keep the folder inside `C:\xampp\htdocs\`. Any folder name works, for example `heco`.
2. Start **Apache** and **MySQL** in XAMPP.
3. Open the folder in the browser. The `heco_site` database, content and example data are created the first time.
4. Admin: `/admin`, user `admin`, password `heco12345`. Change it straight away under **My password**.

## Admin panel
| Page | What it does |
|---|---|
| Customers | Accounts, meters, balance, statement, disconnect and reconnect |
| Meter readings | Type the readings of a month. Each one becomes a bill |
| Bills | List, print one or many, cancel a wrong bill (admin) |
| Payments | Receive money, print receipts, cancel a mistake (admin). The oldest bill is paid first |
| Unpaid accounts | Who owes money and how late it is |
| Service sales | Connections, meters and other work paid once |
| Requests | Faults, connections and complaints from the website or the office |
| Reports | Summary, billing, collections, unpaid, sales, expenses, energy, customers, requests. Excel (CSV) and print |
| Expenses, Power log, Prices | Money out, electricity made, price per kWh |
| Activity | Who changed what |

Users are managed under **Users** (admin only): add, change role, new password, block.

Roles: **Admin** (everything), **Billing** (customers, bills, payments, sales, reports), **Customer care** (customers and requests).

Public pages: `my-account.php` (balance and bills) and `request.php` (requests).
Customers, bills, staff and prices are invented examples. Remove them under **Site content > Delete example data**, and enter the real prices under **Prices**.

## Hosting
1. Create a database and user, then upload the folder.
2. Open `/setup.php` in the browser, or in the hosting terminal, inside the folder, run `php config/setup.php DATABASE_NAME DATABASE_USER`.
   Both ask for the database password and a new admin password, and close after use. Tables and example data are created by itself.
3. Without a terminal, copy `config/db_config.sample.php` to `config/db_config.php` and fill in the details.

Online, the password `heco12345` does not work. To change the admin password later: `php config/set-password.php`
