# Sauber Digital Menu (Pure PHP + MySQL)

ប្រព័ន្ធ **QR Digital Menu, Live Kitchen/Service Display, Cashier POS & Admin Panel** សម្រាប់ហាងកាហ្វេ និងភោជនីយដ្ឋាន សរសេរដោយ **Pure PHP 8+ + MySQL/MariaDB (PDO) + HTML/CSS/JavaScript** (មិនបាច់ Install Framework, Composer ឬ Node.js ទេ)។

---

## ✨ មុខងារសំខាន់ៗ (Key Features)

### 1. Customer Mobile Menu (អេក្រង់ភ្ញៀវ Scan QR)
- **QR Table Binding Security**: ភ្ញៀវ Scan QR Code តាមតុ ទើបមានសិទ្ធិកម្ម៉ង់ (លាក់ QR Key ចេញពី URL ស្វ័យប្រវត្តិ និងផុតសុពលភាពពេលបុគ្គលិកសម្គាល់តុទំនេរ ឬប្ដូរ QR Key)។
- **Modern Mobile App UX**:
  - ប្ដូរភាសា **ខ្មែរ / English** និង **Light / Dark Mode** ភ្លាមៗ។
  - **Auto-Slide Popular Carousel** សម្រាប់មុខទំនិញពេញនិយម, **Sticky Search + Category Bar** និងប៊ូតុង `✕` សម្អាតការស្វែងរក។
  - ជម្រើសភេសជ្ជៈ **Size (S/M/L), Sugar, Ice, Toppings** តាមមុខទំនិញនីមួយៗ។
  - បង្ហាញចំនួនក្នុងកន្ត្រក & ប៊ូតុង **`− / +`** ផ្ទាល់លើកាតទំនិញ, ចលនា **`+1` Arc** ចូលកន្ត្រក, ប៊ូតុង **`សម្អាតទាំងអស់ (Clear All)`** (2-tap confirm) និងលុបតាមមុខទំនិញនីមួយៗ។
  - បង្ហាញតម្លៃទាំង **USD (`$`)** និង **ប្រាក់រៀល (`៛`)** តាមអត្រាប្ដូរប្រាក់របស់ហាង។
  - **Live Active Order Banner** នៅលើទំព័រ Menu + ទំព័រតាមដានស្ថានភាព Order Live 5 ដំណាក់កាល + ប្រវត្តិ Order 30 ថ្ងៃ និងហៅសេវាកម្ម (ហៅបុគ្គលិក, សុំគិតលុយ, សុំទឹក)។

### 2. Service Dashboard & Kitchen Display
- **Service Dashboard (`/service/dashboard`)**: គ្រប់គ្រងស្ថានភាពតុ (ទំនេរ / កំពុងប្រើ), តាមដាន Order តាមតុ, ដោះស្រាយសំណើភ្ញៀវ និងបន្លឺសំឡេងរោទិ៍ (**Web Audio Alert**) រៀងរាល់ 8 វិនាទីពេលមានកម្ម៉ង់ ឬសំណើថ្មី។
- **Kitchen Display (`/service/kitchen`)**: បង្ហាញ Order តាមជួរ (`New` → `Preparing` → `Ready`) តាមលំដាប់មុន-ក្រោយ និងអាច Print **Kitchen Ticket** (`/service/ticket?id=...`)។

### 3. Cashier & Receipt (`/cashier/dashboard`)
- បូកសរុប Order មិនទាន់ទូទាត់ទាំងអស់ក្នុងតុតែមួយ (ទាមទារឱ្យ Order ទាំងអស់មានស្ថានភាព `SERVED` ជាមុន)។
- គាំទ្រ **Discount** (ភាគរយ `%` ឬជា `$`), អត្រាប្ដូរប្រាក់ **KHR/USD**, ការទូទាត់ **Cash / KHQR** (ជា USD ឬ KHR) និងគណនាប្រាក់អាប់ស្វ័យប្រវត្តិដោយប្រើ PHP `bcmath`។
- បោះពុម្ពវិក្កយបត្រ **80mm Thermal Printer** ឬទាញយកវិក្កយបត្រជា **រូបភាព PNG** ផ្ទាល់។

### 4. Admin Panel (`/admin/dashboard`)
- គ្រប់គ្រង **Menu Items** (Upload រូបភាព + លុបរូបចាស់ស្វ័យប្រវត្តិ + កំណត់ Drink Customization), **Categories** (Lucide Icon Picker), **Tables & QR Codes** (Print / Save PNG / Rotate QR Key), និង **User Accounts** (`Owner` / `Staff`)។
- **Sales Report (`/admin/sales`)**: របាយការណ៍លក់ប្រចាំថ្ងៃ/ខែ/តាមរយៈពេល, តារាងទំនិញលក់ដាច់ និង Export **CSV**។
- **System Settings (`/admin/settings`)**: កែឈ្មោះហាង, Logo, ពណ៌ Theme Color, Display Mode (`Default`, `Light`, `Dark`), អត្រាប្ដូរប្រាក់ និង QR Base URL។
- **Database Backup (`/admin/backup`)**: ទាញយកឯកសារ Backup `.sql` ដោយផ្ទាល់។

---

## 🛠️ តម្រូវការប្រព័ន្ធ (Requirements)

- **XAMPP** ឬ **Laragon** (Apache + MySQL/MariaDB)
- **PHP 8.1+** ជាមួយ Extensions: `pdo_mysql`, `bcmath`, `mbstring`, `fileinfo` (មានស្រាប់ក្នុង XAMPP)
- Apache បើក `mod_rewrite` និង `AllowOverride All` (សម្រាប់ Clean URLs)

---

## 🚀 របៀបដំឡើង និងប្រើប្រាស់ (Quick Start Setup)

### ជំហានទី ១៖ ទាញយក Project
Clone ឬចម្លង Folder Project ទៅដាក់ក្នុង `htdocs` របស់ XAMPP ឧទាហរណ៍៖
```text
C:\xampp\htdocs\Degital Menu
```
> **ចំណាំសំខាន់ (Folder Name & `.htaccess`)**៖
> ប្រសិនបើអ្នកដាក់ឈ្មោះ Folder ផ្សេង (ឧ. `C:\xampp\htdocs\sauber-menu`) សូមបើកឯកសារ `.htaccess` នៅជាន់លើបង្អស់ រួចកែបន្ទាត់ទី 3 ឱ្យត្រូវតាមឈ្មោះ Folder របស់អ្នក៖
> ```apache
> RewriteBase "/sauber-menu/"
> ```

### ជំហានទី ២៖ បើក XAMPP និង Import Database
1. បើក **Apache** និង **MySQL** ក្នុង XAMPP Control Panel។
2. ចូល **phpMyAdmin** (`http://localhost/phpmyadmin`) → ចុច **Import** → ជ្រើសឯកសារ `database/sauber_menu.sql` → ចុច **Go**។
   - វានឹងបង្កើត Database ឈ្មោះ `sauber_digital_menu` ព្រមទាំងតុ និង Menu គំរូដោយស្វ័យប្រវត្តិ។
3. ប្រសិនបើ MySQL របស់អ្នកមាន Password សូមកែ `DB_USER` / `DB_PASS` ក្នុង `config/db.php`។

### ជំហានទី ៣៖ បង្កើតឯកសារ `config/local.php` (សំខាន់សម្រាប់ដំឡើងថ្មី!)
ឯកសារ `config/local.php` ត្រូវបានដាក់ក្នុង `.gitignore` (មិន Upload ចូល Git ដើម្បីសុវត្ថិភាព)។ សូមបង្កើតឯកសារ `config/local.php` ហើយបញ្ចូលកូដខាងក្រោម៖

```php
<?php
// 1. កំណត់លេខ IP LAN របស់ម៉ាស៊ីន Server (សម្រាប់ឱ្យទូរសព្ទភ្ញៀវក្នុង Wi-Fi តែមួយ Scan QR បើកបាន)
// បើឈ្មោះ Folder មានដកឃ្លា សូមប្រើ %20 ជំនួសដកឃ្លា
define('PUBLIC_BASE_URL', 'http://192.168.1.100/Degital%20Menu');

// 2. កំណត់ពាក្យសម្ងាត់ដំបូងសម្រាប់គណនី 'admin' (ត្រូវមានយ៉ាងតិច 12 តួអក្សរ)
// ប្រើតែពេល Database ថ្មីមិនទាន់មានគណនីក្នុងតារាង admins ប៉ុណ្ណោះ (អាចលុបបន្ទាត់នេះចោលវិញក្រោយចូលបាន)
define('INITIAL_ADMIN_PASSWORD', 'SauberAdmin@2026');
```
> វិធីមើលលេខ IPv4 របស់ម៉ាស៊ីន Windows៖ បើក Command Prompt រួចវាយ `ipconfig`។

### ជំហានទី ៤៖ ចូលប្រព័ន្ធ Admin លើកដំបូង
1. បើក Browser ទៅកាន់៖ `http://localhost/Degital%20Menu/admin/login`
2. ចូលដោយប្រើ Username: **`admin`** និង Password ដែលបានកំណត់ក្នុង `INITIAL_ADMIN_PASSWORD`។
3. ចូល **តុ & QR Code** (`/admin/tables-qr`) ដើម្បីឱ្យប្រព័ន្ធបង្កើត QR Key ស្វ័យប្រវត្តិ រួចចុច **សាកបើក** ឬ **Print / Save QR** ដើម្បីឱ្យភ្ញៀវ Scan កុម្ម៉ង់!

---

## 🔗 តំណភ្ជាប់សំខាន់ៗ (Clean URLs & Roles)

| ផ្នែកការងារ | URL (Clean URL) | សិទ្ធិប្រើប្រាស់ (Role) |
| :--- | :--- | :--- |
| **Customer Menu** | `/menu?table=T01&key=<qr_token>` | ភ្ញៀវ (Scan QR ពីទំព័រ Admin QR) |
| **Order History** | `/history?table=T01` | ភ្ញៀវ (ក្នុង Browser Session តុនោះ) |
| **Order Status** | `/order?code=SB-...` | ភ្ញៀវ (តាមលេខកូដ Order) |
| **Admin / Staff Login** | `/admin/login` | Public |
| **Admin Dashboard** | `/admin/dashboard` | `owner` តែប៉ុណ្ណោះ |
| **Menu / Categories / QR** | `/admin/menu`, `/admin/categories`, `/admin/tables-qr` | `owner` តែប៉ុណ្ណោះ |
| **Sales / Settings / Backup** | `/admin/sales`, `/admin/settings`, `/admin/backup` | `owner` តែប៉ុណ្ណោះ |
| **User Management** | `/admin/users` | `owner` តែប៉ុណ្ណោះ |
| **Service Dashboard** | `/service/dashboard` | `owner` និង `staff` |
| **Kitchen Display** | `/service/kitchen` | `owner` និង `staff` |
| **Cashier POS** | `/cashier/dashboard` | `owner` និង `staff` |

---

## 🎨 Display Mode & Theme Settings

ក្នុង **Admin → ការកំណត់ប្រព័ន្ធ (`/admin/settings`)** ម្ចាស់ហាងអាចកំណត់៖
- **Theme Color**: ពណ៌គោលរបស់ហាង (ប្រព័ន្ធគណនា Contrast ស្វ័យប្រវត្តិឱ្យអក្សរពណ៌សអានច្បាស់ជានិច្ច)។
- **Display Mode**:
  - `Default`: ផ្ទៃភ្លឺសម្រាប់ Menu/Admin/Cashier និងផ្ទៃងងឹតសម្រាប់ Service/Kitchen។
  - `Light Mode`: ផ្ទៃភ្លឺគ្រប់ទំព័រទាំងអស់។
  - `Dark Mode`: ផ្ទៃងងឹតគ្រប់ទំព័រទាំងអស់ (មិនប៉ះពាល់ដល់ក្រដាស Print/Receipt ទេ)។

---

## 🗄️ ការ Upgrade Database ចាស់ (Migrations)

- **សម្រាប់ការដំឡើងថ្មី (Fresh Install)**៖ Import តែឯកសារ `database/sauber_menu.sql` **មួយគត់** គឺគ្រប់គ្រាន់ហើយ (មាន Table និង Column គ្រប់ទាំងអស់)។
- **សម្រាប់អ្នកមាន Database ចាស់ស្រាប់**៖ អាច Import ឯកសារ Migration តាមលំដាប់ខាងក្រោម៖
  1. `database/phase1_migration.sql`
  2. `database/phase2_migration.sql`
  3. `database/phase3_migration.sql`
  4. `database/phase4_migration.sql`
  5. `database/qr_access_migration.sql`
  6. `database/phase5_migration.sql`
  7. `database/phase6_migration.sql`
  8. `database/theme_migration.sql`
  9. `database/display_mode_migration.sql`
  10. `database/logo_migration.sql`
  11. `database/category_icon_catalog_migration.sql`

---

## 🔒 សុវត្ថិភាព និងការដោះស្រាយបញ្ហា (Security & Troubleshooting)

- **ភ្ញៀវ Scan QR អត់ចូល / ជាប់ "សូម Scan QR Code លើតុ"**៖ ត្រូវប្រាកដថាប្រើ QR ថ្មីដែលបង្កើតពី `/admin/tables-qr` (មាន `&key=...`) ហើយទូរសព្ទ និងម៉ាស៊ីន Server ស្ថិតក្នុង Wi-Fi តែមួយ ព្រមទាំង Windows Firewall អនុញ្ញាត Port `80`។
- **បើក URL ជាប់ 404 Not Found**៖ ពិនិត្យមើលបន្ទាត់ `RewriteBase` ក្នុង `.htaccess` ឱ្យត្រូវនឹងឈ្មោះ Folder ក្នុង `htdocs` និងប្រាកដថា Apache `mod_rewrite` ត្រូវបានបើក។
- **ចូល `/admin/login` លោតសារ `INITIAL_ADMIN_PASSWORD`**៖ បន្ថែម `define('INITIAL_ADMIN_PASSWORD', '...');` (12–72 តួអក្សរ) ក្នុង `config/local.php`។
- **Backup ទិន្នន័យ**៖ ឯកសារ Backup `.sql` មានផ្ទុក QR Keys និង Password Hashes — សូមរក្សាទុកក្នុងកន្លែងសុវត្ថិភាព។ រូបភាពដែល Upload ស្ថិតក្នុង Folder `uploads/` ត្រូវចម្លងរក្សាទុកផ្សេងពី Database។
