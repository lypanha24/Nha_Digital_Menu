# Sauber Digital Menu (Pure PHP + MySQL)

ប្រព័ន្ធ **QR Digital Menu & Real-Time Service Alert** សម្រាប់ហាងកាហ្វេ និងភោជនីយដ្ឋាន សរសេរដោយ **Pure PHP + MySQL (PDO) + HTML/CSS/JavaScript** (មិនបាច់ Install Framework ឬ Composer)។

## មុខងារសំខាន់ៗ
- **Customer Mobile Menu (Scan QR)**: Scan QR តាមតុ, មើល Menu ២ ភាសា (ខ្មែរ/English), ស្វែងរក, ជ្រើស S/M/L ស្ករ ទឹកកក និង Topping តាមមុខទំនិញ, កុម្ម៉ង់, តាមដានស្ថានភាព Order Live និងចុច **ហៅបុគ្គលិក / សុំគិតលុយ**។
- **Service Live Alert Dashboard (`service/index.php`)**: បើកលើ Tablet ឬ PC នៅតុ Service ឆែក Order ថ្មីរាល់ 3 វិនាទី លោតសំឡេងរោទិ៍ (**Web Audio Alert**) និងកាតក្រហមភ្លឹបភ្លែតពេលភ្ញៀវហៅបុគ្គលិក។
- **Admin Panel (`admin/login.php`)**: ផ្ទាំងសង្ខេបការលក់ប្រចាំថ្ងៃ, បន្ថែម/លុប Menu & Upload រូបភាព, បិទ/បើកទំនិញអស់ស្តុក, និង **បង្កើត/Print QR Code តាមតុ** ដោយស្វ័យប្រវត្តិ។

## របៀបដំឡើង និង Run (XAMPP / Laragon)
1. ចម្លង Folder `Sauber Digital Menu` ទៅដាក់ក្នុង `C:\xampp\htdocs\sauber-menu` (ឬ `C:\laragon\www\sauber-menu`)។
2. បើក **Apache** និង **MySQL** ក្នុង XAMPP / Laragon។
3. ចូល **phpMyAdmin** → Import ឯកសារ `database/sauber_menu.sql` (វានឹងបង្កើត Database `sauber_digital_menu` និងទិន្នន័យគំរូស្វ័យប្រវត្តិ)។
4. បើ MySQL របស់អ្នកមាន Password សូមកែក្នុង `config/db.php`។
5. សាកបើកក្នុង Browser៖
   - **ទំព័រភ្ញៀវ (Customer)**: ចូល Admin → តុ & QR Code → សាកបើក ឬ Scan QR របស់តុ។
   - **ទំព័រ Service Alert**: `http://localhost/sauber-menu/service/index.php` *(ចុចប៊ូតុង "បើកសំឡេង Alert" ១ ដង)*
   - **ទំព័រ Admin**: `http://localhost/sauber-menu/admin/login.php` *(Existing default accounts must change the password on first login.)*

## Phase 1 upgrade
- Existing database: import database/phase1_migration.sql once (safe to repeat).
- Configure PUBLIC_BASE_URL in config/local.php for LAN QR links. Use the host IP and URL-encoded path.
- For a fresh empty admins table set INITIAL_ADMIN_PASSWORD in config/local.php before opening login. Existing default-password users must change it on login.
- Service dashboard requires authenticated owner/staff. Keep Apache and MySQL running.

## Phase 2
On an existing XAMPP MariaDB database, apply database/phase2_migration.sql after Phase 1. Fresh installs use database/sauber_menu.sql.
Sign in again after upgrading. Owners manage menu items, categories, tables and accounts at admin/users.php. Staff use service/index.php.
New or reset passwords are temporary. Account changes revoke existing sessions. Deactivate accounts to preserve records.

## Phase 3 — Customer Menu
- សម្រាប់ Database ដែលមានស្រាប់ Import ឯកសារ database/phase3_migration.sql បន្ទាប់ពី Phase 1 និង Phase 2។ ការដំឡើងថ្មីប្រើ database/sauber_menu.sql។
- Customer Menu មានទម្រង់ Mobile App, ភាសាខ្មែរ/អង់គ្លេស, ស្វែងរក, កន្ត្រកបែងចែកតាមជម្រើសទំនិញ, និងការតាមដានស្ថានភាព Order។
- ក្នុង Admin → Menu Management, បើកជម្រើសភេសជ្ជៈរួចកំណត់តម្លៃបន្ថែម/បញ្ចុះតម្លៃទំហំ S/L និង Topping។ ទំហំ M ប្រើតម្លៃដើម។ ទិន្នន័យគំរូនៃ Phase 3 ចាប់ផ្ដើមជាមួយតម្លៃបន្ថែម $0.00។
- ទំព័រ Order History បង្ហាញការកម្ម៉ង់របស់ Browser នេះនៅតុដែលកំពុងប្រើក្នុងរយៈពេល 30 ថ្ងៃ និងការកម្ម៉ង់មិនទាន់ទូទាត់។ អាចបោះពុម្ពវិក្កយបត្ររួម។ ប្រវត្តិចាស់ដែលមិនមានលេខសម្គាល់ភ្ញៀវនៅតែអាចតាមដានតាមតំណ Order Status ដើម។

## Phase 4 — Service Dashboard & Kitchen Display
- Database ដែលមានស្រាប់៖ Import database/phase4_migration.sql បន្ទាប់ពី Phase 3។ ការដំឡើងថ្មីប្រើ database/sauber_menu.sql ដដែល។
- Service Dashboard: service/index.php ចូលដោយគណនី Owner ឬ Staff។ បង្ហាញការកម្ម៉ង់តាមតុ ច្រោះតាមស្ថានភាព និងសំណើសេវាកម្មពីភ្ញៀវ។
- តុត្រូវបានសម្គាល់ដោយស្វ័យប្រវត្តិថាកំពុងប្រើពេលមានកម្ម៉ង់ ឬសំណើពីភ្ញៀវ។ បុគ្គលិកអាចសម្គាល់តុមានភ្ញៀវមុនកម្ម៉ង់ ហើយចុចសម្គាល់ទំនេរបន្ទាប់ពីបញ្ចប់ Order និងសំណើទាំងអស់។ តុដែលបានទូទាត់នៅតែមានស្ថានភាពកំពុងប្រើរហូតដល់បុគ្គលិកសម្គាល់ទំនេរ។
- Kitchen Display: service/kitchen.php បង្ហាញកម្ម៉ង់ថ្មី កំពុងរៀបចំ និងរួចរាល់តាមលំដាប់ពេលកម្ម៉ង់។ Kitchen ទទួលកម្ម៉ង់ និងសម្គាល់រួចរាល់ ខណៈ Service បន្តបម្រើ និងទូទាត់។ អាចចុច Print ក្នុងកម្ម៉ង់ ដើម្បីបោះពុម្ព Kitchen Ticket ដោយប្រើ Printer របស់ Browser។
- ចុចបើកសំឡេងមួយដងនៅលើអេក្រង់នីមួយៗក្រោយបើក Dashboard។ សំឡេងរោទ៍រៀងរាល់ 8 វិនាទីនៅពេលមានកម្ម៉ង់មិនទាន់ទទួល ឬសំណើមិនទាន់ដោះស្រាយ (Service)។ ពេល Server ដាច់ការតភ្ជាប់ Dashboard បង្ហាញ Offline និងរក្សាទិន្នន័យចុងក្រោយ រួចភ្ជាប់ឡើងវិញដោយស្វ័យប្រវត្តិ។

## QR table access security
- Existing databases: apply database/qr_access_migration.sql; fresh installs use database/sauber_menu.sql. Opening the owner QR management page securely generates any missing table keys.
- Print the new QR cards for every table. Previous QR cards containing only a table code no longer grant ordering access.
- Customer scans bind the browser session to the exact active table and remove the QR key from the visible URL. Menu, history, order submission and service requests check the binding at the server. Table release invalidates the old visit's session.
- Owners can rotate a table QR key from QR management if it has been copied or exposed; replace the printed card after rotation. Existing QR images or links containing the correct key can still be reused until rotated, so a static QR does not establish physical presence.
- Individual order status links remain available with their existing order code.

## Phase 5 — Cashier, Payment and Receipt
- Import database/phase5_migration.sql after the previous migrations. Fresh installs use database/sauber_menu.sql. PHP BCMath is used for exact proportional discount allocation (enabled in the XAMPP installation).
- Owner and Staff can open cashier/index.php. All outstanding orders on a selected table are combined; they must all be SERVED before checkout. Service's former Paid action now opens Cashier.
- Select a fixed USD or percentage discount, enter the store's KHR-per-USD exchange rate, choose Cash or KHQR and USD or KHR. KHR is rounded to the nearest whole riel. Cash change is computed in the selected tender currency.
- The initial exchange rate is 4,000 KHR per USD as an editable default; subsequent bills default to the last recorded rate. It is a store-entered rate, not a market feed.
- KHQR is recorded manually: the cashier must verify the payment in their banking application and enter a unique transfer reference. No bank API integration is configured.
- Successful checkout creates an immutable receipt, allocates the discount across orders, marks those orders paid and resolves outstanding request-bill alerts. The table stays occupied until staff marks it free.
- Receipt print layout targets an 80 mm thermal printer. Select the appropriate paper width in the browser/printer settings. Reprint from Cashier's recent receipts or Admin sales.
- Owner reports at admin/sales.php show daily and monthly gross, discounts, net revenue and payment breakdown. Legacy paid orders are included at their original recorded total without double counting.

- Cashier receipt includes a direct PNG download in addition to the print option. Authenticated staff pages share live order/service notifications; pending alerts stay visible until accepted or resolved. Sound can be enabled from the alert panel or Service controls.

## Phase 6
Apply database/phase6_migration.sql. Owner Settings controls shop name, receipt contact/footer, default KHR rate and optional QR base URL. Sales supports date ranges, CSV, daily revenue and top items. Owner Backup downloads a consistent SQL snapshot; restore into a separate database through phpMyAdmin. Keep backups private (contain QR credentials and account hashes). Menu image uploads are files and should be copied separately.

## Clean URLs (Apache)
Use /menu, /history, /order, /admin/login, /admin/dashboard, /service/dashboard, /service/kitchen, /cashier/dashboard, and /cashier/receipt. Legacy .php page URLs redirect with their original query parameters. QR credentials and API authorization are unchanged. Apache mod_rewrite and AllowOverride All must be enabled. If the installation directory changes, update RewriteBase in the root .htaccess to the new URL path.

Theme color: apply database/theme_migration.sql on existing installations. Owner can select a theme or restore the original palette in System Settings. The app derives readable button shades and retains semantic status colors and monochrome print layouts.

Display mode: apply database/display_mode_migration.sql to existing databases. Owner settings controls Default, Light or Dark globally. The mode is independent of the store accent; print and saved receipts remain readable on white paper.
