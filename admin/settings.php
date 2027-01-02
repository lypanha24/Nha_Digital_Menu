<?php
declare(strict_types=1);
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../config/helpers.php';
require_once __DIR__.'/../config/telegram.php';
requireAdminAuth();
header('Cache-Control: no-store');
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyCsrf();
    $section = $_POST['settings_section'] ?? 'shop';
    try {
        if ($section === 'telegram') {
            $pdo = getDB();
            ensureTelegramSettingsTable($pdo);
            $currentTg = telegramSettings($pdo);
            $enabled = isset($_POST['telegram_enabled']) ? 1 : 0;
            $clearToken = isset($_POST['telegram_clear_token']);
            $rawToken = is_string($_POST['telegram_bot_token'] ?? null) ? trim($_POST['telegram_bot_token']) : '';
            $chatId = is_string($_POST['telegram_chat_id'] ?? null) ? trim($_POST['telegram_chat_id']) : '';
            $finalToken = $clearToken ? '' : ($rawToken !== '' ? $rawToken : $currentTg['bot_token']);

            if ($finalToken !== '' && !preg_match('/^[0-9]{5,20}:[A-Za-z0-9_-]{20,120}$/', $finalToken)) {
                throw new DomainException(staffT('ទម្រង់ Telegram Bot Token មិនត្រឹមត្រូវទេ។'));
            }
            if ($chatId !== '' && !preg_match('/^-?[0-9]{4,30}$/', $chatId)) {
                throw new DomainException(staffT('ទម្រង់ Telegram Chat ID មិនត្រឹមត្រូវទេ (ឧ. -1001234567890)។'));
            }
            if ($enabled === 1 && ($finalToken === '' || $chatId === '')) {
                throw new DomainException(staffT('សូមបញ្ចូល Telegram Bot Token និង Chat ID ជាមុនសិន។'));
            }

            $notifyOrders = isset($_POST['telegram_notify_orders']) ? 1 : 0;
            $notifyAlerts = isset($_POST['telegram_notify_alerts']) ? 1 : 0;
            $notifyPayments = isset($_POST['telegram_notify_payments']) ? 1 : 0;

            $stmt = $pdo->prepare(
                'UPDATE telegram_settings
                 SET enabled = ?, bot_token = ?, chat_id = ?, notify_orders = ?, notify_alerts = ?, notify_payments = ?
                 WHERE id = 1'
            );
            $stmt->execute([$enabled, $finalToken, $chatId, $notifyOrders, $notifyAlerts, $notifyPayments]);
            $_SESSION['notice'] = staffT('បានរក្សាទុកការកំណត់ Telegram Bot រួចរាល់។');
            header('Location: settings', true, 303); exit;
        }
        $values=[];
        foreach (['shop_name'=>120,'phone'=>80,'address'=>255,'receipt_footer'=>200,'public_base_url'=>500] as $key=>$max) {
            $value=$_POST[$key]??'';
            if(!is_string($value)||mb_strlen(trim($value))>$max) throw new DomainException(staffT('ព័ត៌មានមិនត្រឹមត្រូវ។'));
            $values[$key]=trim($value);
        }
        if(!$values['shop_name']) throw new DomainException(staffT('សូមបញ្ចូលឈ្មោះហាង។'));
        $url=$values['public_base_url'];
        if($url!=='') {
            $parts=parse_url($url);
            if(!filter_var($url,FILTER_VALIDATE_URL)||!$parts||!in_array($parts['scheme']??'', ['http','https'],true)||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])) throw new DomainException(staffT('សូមបញ្ចូល URL HTTP/HTTPS ត្រឹមត្រូវ។'));
        }
        $raw=$_POST['exchange_rate']??'';
        $rate=$raw===''?null:filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if($rate===false) throw new DomainException(staffT('អត្រាប្តូរប្រាក់មិនត្រឹមត្រូវ។'));
        $theme=$_POST['theme_color']??'';
        if(!is_string($theme)||!preg_match('/^#[0-9a-fA-F]{6}$/D',$theme)) throw new DomainException(staffT('សូមជ្រើសពណ៌ត្រឹមត្រូវ។'));
        $theme=isset($_POST['reset_theme'])?null:strtolower($theme);
        $mode=$_POST['display_mode']??'';
        if(!in_array($mode,['default','light','dark'],true)) throw new DomainException(staffT('សូមជ្រើស Light ឬ Dark Mode ត្រឹមត្រូវ។'));
        $file=$_FILES['shop_logo']??null;
        $logo=null;$mime=null;
        if($file && $file['error']!==UPLOAD_ERR_NO_FILE) {
            $info=$file['error']===UPLOAD_ERR_OK && $file['size']<=5242880 ? @getimagesize($file['tmp_name']) : false;
            if(!$info || !in_array($info['mime'],['image/png','image/jpeg','image/webp'],true) || $info[0]>4096 || $info[1]>4096 || $info[0]*$info[1]>12000000) throw new DomainException(staffT('សូមប្រើ PNG, JPG ឬ WebP ទំហំមិនលើស 5 MB និង 4096 px។'));
            $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            if($mime!==$info['mime']) throw new DomainException(staffT('ប្រភេទរូបភាពមិនត្រឹមត្រូវ។'));
            $extensions=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
            $logo='uploads/brand_'.bin2hex(random_bytes(16)).'.'.$extensions[$mime];
            if(!move_uploaded_file($file['tmp_name'],dirname(__DIR__).'/'.$logo)) throw new DomainException(staffT('មិនអាចរក្សាទុក Logo បាន។'));
        }
        $oldLogo=(string)(systemSettings()['logo_path']??'');
        $resetLogo=(int)isset($_POST['reset_logo']);
        $stmt=getDB()->prepare('UPDATE system_settings SET shop_name=?,phone=?,address=?,receipt_footer=?,public_base_url=?,exchange_rate=?,theme_color=?,display_mode=?,logo_path=CASE WHEN ? IS NOT NULL THEN ? WHEN ?=1 THEN NULL ELSE logo_path END,logo_mime=CASE WHEN ? IS NOT NULL THEN ? WHEN ?=1 THEN NULL ELSE logo_mime END WHERE id=1');
        $stmt->execute([...array_values($values),$rate,$theme,$mode,$logo,$logo,$resetLogo,$mime,$mime,$resetLogo]);
        if (($logo!==null || $resetLogo===1) && $oldLogo!=='' && $oldLogo!==$logo && preg_match('~^uploads/brand_[a-f0-9]{32}\.(png|jpg|webp)$~D',$oldLogo) && is_file(dirname(__DIR__).'/'.$oldLogo)) {
            @unlink(dirname(__DIR__).'/'.$oldLogo);
        }
        $_SESSION['notice']=staffT('បានរក្សាទុកការកំណត់។');
        header('Location: settings',true,303); exit;
    } catch(DomainException $ex){$error=$ex->getMessage();}
}
$s=systemSettings();$tg=telegramSettings();$notice=$_SESSION['notice']??'';unset($_SESSION['notice']);
?>
<!doctype html><html lang="km"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e(staffL("ការកំណត់ប្រព័ន្ធ", "System Settings")) ?></title><?php include __DIR__.'/_styles.php'; ?></head>
<body class="admin-app"><?php include __DIR__ . "/_toolbar.php"; ?>
<div class="admin-layout"><?php include __DIR__.'/_sidebar.php'; ?><main class="admin-content">

<h1 style="font-size:22px;font-weight:800;margin-bottom:16px"><?= e(staffL("ការកំណត់ប្រព័ន្ធ", "System Settings")) ?></h1>
<?php if($notice): ?><p class="alert alert-success"><?= e($notice) ?></p><?php endif; ?><?php if($error): ?><p class="alert alert-danger"><?= e($error) ?></p><?php endif; ?>
<div class="panel-card" style="max-width:800px"><h2 style="font-size:17px"><?= e(staffT("ព័ត៌មានហាង និងវិក្កយបត្រ")) ?></h2>
<form method="post" enctype="multipart/form-data" class="admin-modal-form"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
<div class="logo-setting" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;padding:14px;background:var(--admin-surface,#f4f6f9);border:1px solid var(--admin-border,#e2e8f0);border-radius:12px">
<img id="shopLogoPreview" src="<?= e(brandIconUrl('../')) ?>" alt="Logo" style="width:100px;height:100px;object-fit:contain;background:white;border-radius:12px;padding:8px">
<div style="flex:1;min-width:180px"><label for="shopLogo"><?= e(staffT("Logo ហាង")) ?></label><input id="shopLogo" class="form-control" type="file" name="shop_logo" accept="image/png,image/jpeg,image/webp"><small>PNG / JPG / WebP · 5 MB</small><label><input type="checkbox" name="reset_logo" value="1"> <?= e(staffT("ប្រើ Logo ដើមវិញ")) ?></label></div></div>
<label for="displayMode"><?= e(staffT("របៀបបង្ហាញ / Display Mode")) ?><select id="displayMode" name="display_mode" class="form-select"><?php foreach (['default'=>staffT('Default (ពណ៌ផ្ទៃដើម)'),'light'=>'Light Mode','dark'=>'Dark Mode'] as $mode=>$label): ?><option value="<?= e($mode) ?>" <?= $s['display_mode']===$mode?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<div class="theme-setting" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;padding:14px;border:1px solid var(--admin-border,#e2e8f0);border-radius:12px">
<div><label for="themeColor"><?= e(staffT("ពណ៌ Theme ហាង")) ?></label><input type="color" id="themeColor" name="theme_color" value="<?= e($s['theme_color'] ?? '#482116') ?>" style="display:block;width:78px;height:48px;border:1px solid #ddd;border-radius:8px;padding:4px;cursor:pointer"></div>
<div style="flex:1;min-width:170px"><strong id="themeHex"><?= e(strtoupper($s['theme_color'] ?? '#482116')) ?></strong><p style="font-size:12px;margin:5px 0"><?= e(staffT("ពណ៌នេះប្រើលើ Menu, Admin, Service, Kitchen, Cashier និង Receipt។")) ?></p><label><input type="checkbox" name="reset_theme" value="1" <?= !$s['theme_color']?'checked':'' ?>> <?= e(staffT("ប្រើពណ៌ដើមវិញ")) ?></label></div>
<div id="themePreview" style="border-radius:10px;padding:12px 22px;background:<?= e($s['theme_color'] ?? '#482116') ?>;color:white;font-weight:700">Preview</div></div>
<?php foreach(['shop_name'=>staffT('ឈ្មោះហាង'),'phone'=>staffT('លេខទូរសព្ទ'),'address'=>staffT('អាសយដ្ឋាន'),'receipt_footer'=>staffT('សារខាងក្រោមវិក្កយបត្រ'),'public_base_url'=>staffT('URL សម្រាប់ QR Code')] as $key=>$label): ?>
<label><?= e($label) ?><input class="form-control" name="<?= e($key) ?>" value="<?= e($s[$key]) ?>" <?= $key==='shop_name'?'required':'' ?>></label><?php endforeach; ?>
<p class="modal-hint"><?= e(staffT("URL ទទេប្រើការកំណត់ XAMPP ចាស់។ បើ URL ផ្លាស់ប្ដូរ សូមបោះពុម្ព QR ថ្មី។")) ?></p>
<label><?= e(staffT("អត្រា KHR / USD លំនាំដើម")) ?><input class="form-control" type="number" name="exchange_rate" min="1" max="100000" value="<?= e((string)$s['exchange_rate']) ?>" placeholder="<?= e(staffT("ប្រើអត្រាវិក្កយបត្រចុងក្រោយ")) ?>"></label>
<button class="btn btn-primary" type="submit" data-ui-icon="save"><?= e(staffT("រក្សាទុក")) ?></button></form></div>

<div class="panel-card" style="max-width:800px;margin-top:20px" id="telegramSettingsCard">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:10px">
    <h2 style="font-size:17px;margin:0">🤖 <?= e(staffT("ការជូនដំណឹងតាម Telegram Bot")) ?></h2>
    <span class="badge <?= $tg['enabled'] ? 'bg-success' : 'bg-secondary' ?>"><?= $tg['enabled'] ? staffT('កំពុងបើក') : staffT('បានបិទ') ?></span>
  </div>
  <p class="modal-hint" style="margin-bottom:14px"><?= e(staffT("ផ្ញើដំណឹងស្វ័យប្រវត្តិទៅ Group ឬ Chat Telegram ពេលមាន Order ថ្មី សំណើភ្ញៀវ ឬការទូទាត់។")) ?></p>
  <form method="post" class="admin-modal-form" id="telegramForm">
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="settings_section" value="telegram">
    <label style="display:flex;align-items:center;gap:8px;font-weight:700;cursor:pointer">
      <input type="checkbox" name="telegram_enabled" value="1" <?= $tg['enabled'] ? 'checked' : '' ?>>
      <span><?= e(staffT("បើកការផ្ញើដំណឹងទៅ Telegram")) ?></span>
    </label>
    <label>
      <?= e(staffT("Telegram Bot Token")) ?>
      <input class="form-control" id="tgBotToken" type="password" name="telegram_bot_token" autocomplete="off"
             placeholder="<?= $tg['bot_token'] !== '' ? e(staffT('•••••••• (បានរក្សាទុក — ទុកទទេបើមិនប្ដូរ)')) : '123456789:ABCdefGHIjklMNOpqrsTUVwxyz' ?>">
    </label>
    <?php if ($tg['bot_token'] !== ''): ?>
    <label style="display:flex;align-items:center;gap:8px;font-size:12.5px;margin-top:-6px">
      <input type="checkbox" name="telegram_clear_token" value="1">
      <span><?= e(staffT("លុប Bot Token ដែលបានរក្សាទុក")) ?></span>
    </label>
    <?php endif; ?>
    <label>
      <?= e(staffT("Telegram Chat ID / Group ID")) ?>
      <input class="form-control" id="tgChatId" type="text" name="telegram_chat_id" value="<?= e($tg['chat_id']) ?>" placeholder="-1001234567890">
    </label>
    <div style="display:flex;flex-wrap:wrap;gap:14px;padding:10px 12px;border:1px solid var(--admin-border,#e2e8f0);border-radius:10px">
      <label style="display:inline-flex;align-items:center;gap:6px;margin:0;cursor:pointer"><input type="checkbox" name="telegram_notify_orders" value="1" <?= $tg['notify_orders'] ? 'checked' : '' ?>> 🛎 <?= e(staffT("កម្ម៉ង់ថ្មី (New Order)")) ?></label>
      <label style="display:inline-flex;align-items:center;gap:6px;margin:0;cursor:pointer"><input type="checkbox" name="telegram_notify_alerts" value="1" <?= $tg['notify_alerts'] ? 'checked' : '' ?>> 🔔 <?= e(staffT("សំណើភ្ញៀវ / សុំគិតលុយ")) ?></label>
      <label style="display:inline-flex;align-items:center;gap:6px;margin:0;cursor:pointer"><input type="checkbox" name="telegram_notify_payments" value="1" <?= $tg['notify_payments'] ? 'checked' : '' ?>> 💵 <?= e(staffT("ការទូទាត់ Cashier")) ?></label>
    </div>
    <p class="modal-hint" style="margin:0;line-height:1.6">
      💡 <?= e(staffT("របៀបយក៖ បង្កើត Bot ជាមួយ @BotFather ដើម្បីបាន Token រួចបញ្ចូល Bot ទៅ Group ហាង និងប្រើ @RawDataBot ឬ @userinfobot ដើម្បីមើល Chat ID។")) ?>
    </p>
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
      <button class="btn btn-primary" type="submit" data-ui-icon="save"><?= e(staffT("រក្សាទុក Telegram")) ?></button>
      <button class="btn btn-outline-primary" type="button" id="tgTestBtn">📨 <?= e(staffT("សាកផ្ញើសារ Telegram")) ?></button>
    </div>
    <p id="tgTestStatus" style="margin:4px 0 0;font-size:13px;font-weight:700" hidden></p>
  </form>
</div>
</main></div><script>document.getElementById('shopLogo').addEventListener('change',event=>{const file=event.target.files[0];if(file){const preview=document.getElementById('shopLogoPreview');if(preview.dataset.objectUrl)URL.revokeObjectURL(preview.dataset.objectUrl);const url=URL.createObjectURL(file);preview.dataset.objectUrl=url;preview.src=url;document.querySelector('[name=reset_logo]').checked=false;}});document.getElementById("themeColor").addEventListener("input",event=>{const color=event.target.value;document.getElementById("themeHex").textContent=color.toUpperCase();const preview=document.getElementById("themePreview");preview.style.background=color;const rgb=color.slice(1).match(/../g).map(v=>parseInt(v,16)/255).map(v=>v<=0.04045?v/12.92:((v+0.055)/1.055)**2.4);preview.style.color=(0.2126*rgb[0]+0.7152*rgb[1]+0.0722*rgb[2]>0.179)?"#111":"#fff";document.querySelector("[name=reset_theme]").checked=false;});document.getElementById("themeColor").dispatchEvent(new Event("input"));document.querySelector("[name=reset_theme]").checked=<?= $s['theme_color']?'false':'true' ?>;
document.getElementById('tgTestBtn')?.addEventListener('click', async () => {
  const btn = document.getElementById('tgTestBtn');
  const status = document.getElementById('tgTestStatus');
  btn.disabled = true;
  status.hidden = false;
  status.style.color = '';
  status.textContent = <?= json_encode(staffT('កំពុងផ្ញើសារសាកល្បងទៅ Telegram...'), JSON_UNESCAPED_UNICODE) ?>;
  try {
    const res = await fetch('../api/test_telegram.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': <?= json_encode(csrfToken()) ?> },
      body: JSON.stringify({
        bot_token: document.getElementById('tgBotToken').value.trim(),
        chat_id: document.getElementById('tgChatId').value.trim()
      })
    });
    const data = await res.json();
    status.style.color = data.success ? '#16a34a' : '#dc2626';
    status.textContent = data.message || (data.success ? 'OK' : 'Error');
  } catch (e) {
    status.style.color = '#dc2626';
    status.textContent = e.message;
  } finally {
    btn.disabled = false;
  }
});
</script></body></html>
