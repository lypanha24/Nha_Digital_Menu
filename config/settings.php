<?php
declare(strict_types=1);
require_once __DIR__."/staff_language.php";

function systemSettings(): array
{
    static $settings = null;
    if ($settings === null) {
        $settings = getDB()->query('SELECT id,shop_name,phone,address,receipt_footer,exchange_rate,public_base_url,theme_color,display_mode,SHA2(logo_path,256) AS logo_version FROM system_settings WHERE id=1')->fetch();
    }
    return $settings;
}

function shopName(): string
{
    return systemSettings()['shop_name'];
}

function shopExchangeRate(?PDO $pdo = null): int
{
    $configured = (int)(systemSettings()['exchange_rate'] ?? 0);
    if ($configured > 0) return $configured;
    $last = (int)(($pdo ?? getDB())->query('SELECT exchange_rate FROM payments ORDER BY id DESC LIMIT 1')->fetchColumn() ?: 0);
    return $last > 0 ? $last : 4000;
}


function shopThemeAssets(string $prefix = '', bool $customer = false, bool $defaultDark = false): void
{
    $color=systemSettings()['theme_color'];
    $mode=systemSettings()['display_mode'];
    if ($customer) {
        $defaultMode=$mode==='dark'?'dark':'light';
        echo '<script>(()=>{let mode='.json_encode($defaultMode).';try{const saved=localStorage.getItem("sauber_customer_mode");if(saved==="light"||saved==="dark")mode=saved;}catch{}document.documentElement.dataset.shopMode=mode;})();</script>';
    } else {
        $resolvedMode=($mode==='dark'||($mode==='default'&&$defaultDark))?'dark':'light';
        echo '<script>(()=>{let mode='.json_encode($resolvedMode).';document.documentElement.dataset.shopDefaultMode=mode;try{const saved=localStorage.getItem("sauber_staff_mode");if(saved==="light"||saved==="dark")mode=saved;}catch{}if(mode==="light"||mode==="dark")document.documentElement.dataset.shopMode=mode;})();</script>';
    }
    if (is_string($color)&&preg_match('/^#[0-9a-fA-F]{6}$/D',$color)) {
    // Use a contrast-safe shade of the chosen hue for white-text buttons.
    $rgb=sscanf($color,'#%02x%02x%02x');
    $primary=$rgb;
    while (true) {
        $linear=array_map(static fn($v)=>($v/255<=0.04045)?$v/255/12.92:(($v/255+0.055)/1.055)**2.4,$primary);
        if (1.05/(0.2126*$linear[0]+0.7152*$linear[1]+0.0722*$linear[2]+0.05)>=4.5) break;
        $primary=array_map(static fn($v)=>(int)floor($v*0.94),$primary);
    }
    $safe=sprintf('#%02x%02x%02x',...$primary);
    $dark=sprintf('#%02x%02x%02x',...array_map(static fn($v)=>(int)round($v*0.75),$primary));
    ?>
    <style>:root{--shop-theme:<?= e($color) ?>;--shop-primary:<?= e($safe) ?>;--shop-dark:<?= e($dark) ?>}</style>
    <link rel="stylesheet" href="<?= e($prefix.'assets/css/shop-theme.css?v='.filemtime(dirname(__DIR__).'/assets/css/shop-theme.css')) ?>">
    <?php
    }
    ?><link rel="stylesheet" href="<?= e($prefix.'assets/css/shop-mode.css?v='.filemtime(dirname(__DIR__).'/assets/css/shop-mode.css')) ?>"><?php
    ?><link rel="stylesheet" href="<?= e($prefix."assets/css/lucide-ui.css?v=".filemtime(dirname(__DIR__)."/assets/css/lucide-ui.css")) ?>"><?php
    if (!$customer) {
        ?><link rel="stylesheet" href="<?= e($prefix."assets/css/staff-motion.css?v=".filemtime(dirname(__DIR__)."/assets/css/staff-motion.css")) ?>"><?php
        ?><script>window.staffLanguage=<?= json_encode(staffLanguage()) ?>;window.staffTranslations=<?= json_encode(staffTranslations(), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?>;window.staffT=function(label){return window.staffLanguage==="en"?(window.staffTranslations[label.trim()]?label.replace(label.trim(),window.staffTranslations[label.trim()]):label):label;};document.documentElement.lang=window.staffLanguage;</script>
        <script src="<?= e($prefix."assets/js/staff-language.js?v=".filemtime(dirname(__DIR__)."/assets/js/staff-language.js")) ?>" defer></script><?php
        ?><script src="<?= e($prefix.'assets/js/staff-mode.js?v='.filemtime(dirname(__DIR__).'/assets/js/staff-mode.js')) ?>" defer></script><?php
    }
}
