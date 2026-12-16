# Sauber Digital Menu (Pure PHP + MySQL)

ប្រព័ន្ធ **QR Digital Menu & Real-Time Service Alert** សម្រាប់ហាងកាហ្វេ និងភោជនីយដ្ឋាន សរសេរដោយ **Pure PHP + MySQL (PDO) + HTML/CSS/JavaScript** (មិនបាច់ Install Framework ឬ Composer)។

## មុខងារសំខាន់ៗ
- **Customer Mobile Menu (`index.php?table=T01`)**: Scan QR តាមតុ, មើល Menu ២ ភាសា (ខ្មែរ/English), ស្វែងរក, បញ្ជាក់កំណត់ចំណាំ (ស្ករ/ទឹកកក), កុម្ម៉ង់, តាមដានស្ថានភាព Order Live និងចុច **ហៅបុគ្គលិក / សុំគិតលុយ**។
- **Service Live Alert Dashboard (`service/index.php`)**: បើកលើ Tablet ឬ PC នៅតុ Service ឆែក Order ថ្មីរាល់ 3 វិនាទី លោតសំឡេងរោទិ៍ (**Web Audio Alert**) និងកាតក្រហមភ្លឹបភ្លែតពេលភ្ញៀវហៅបុគ្គលិក។
- **Admin Panel (`admin/login.php`)**: ផ្ទាំងសង្ខេបការលក់ប្រចាំថ្ងៃ, បន្ថែម/លុប Menu & Upload រូបភាព, បិទ/បើកទំនិញអស់ស្តុក, និង **បង្កើត/Print QR Code តាមតុ** ដោយស្វ័យប្រវត្តិ។

## របៀបដំឡើង និង Run (XAMPP / Laragon)
1. ចម្លង Folder `Sauber Digital Menu` ទៅដាក់ក្នុង `C:\xampp\htdocs\sauber-menu` (ឬ `C:\laragon\www\sauber-menu`)។
2. បើក **Apache** និង **MySQL** ក្នុង XAMPP / Laragon។
3. ចូល **phpMyAdmin** → Import ឯកសារ `database/sauber_menu.sql` (វានឹងបង្កើត Database `sauber_digital_menu` និងទិន្នន័យគំរូស្វ័យប្រវត្តិ)។
4. បើ MySQL របស់អ្នកមាន Password សូមកែក្នុង `config/db.php`។
5. សាកបើកក្នុង Browser៖
   - **ទំព័រភ្ញៀវ (Customer)**: `http://localhost/sauber-menu/index.php?table=T01`
   - **ទំព័រ Service Alert**: `http://localhost/sauber-menu/service/index.php` *(ចុចប៊ូតុង "បើកសំឡេង Alert" ១ ដង)*
   - **ទំព័រ Admin**: `http://localhost/sauber-menu/admin/login.php` *(Default: `admin` / `admin123`)*
