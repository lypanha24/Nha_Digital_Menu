<?php
declare(strict_types=1);

function staffLanguage(): string
{
    return ($_COOKIE['sauber_staff_lang'] ?? '') === 'en' ? 'en' : 'km';
}

function staffTranslations(): array
{
    static $translations = null;
    return $translations ??= json_decode(file_get_contents(__DIR__.'/staff-translations.json'), true, 512, JSON_THROW_ON_ERROR);
}

function staffT(string $label): string
{
    if (staffLanguage() !== 'en') return $label;
    $trimmed = trim($label);
    $translation = staffTranslations()[$trimmed] ?? null;
    return $translation === null ? $label : str_replace($trimmed, $translation, $label);
}


function staffL(string $khmer, string $english): string
{
    return staffLanguage() === 'en' ? $english : $khmer;
}

function staffName(?string $khmer, ?string $english): string
{
    return staffLanguage() === 'en' ? ($english ?: $khmer ?? '') : ($khmer ?: $english ?? '');
}


function staffIcon(string $name, string $class = ''): string
{
    return '<svg class="lucide-icon '.e($class).'" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><use href="../assets/vendor/lucide/icons.svg#'.e($name).'"></use></svg>';
}


function categoryIconCatalog(): array
{
    static $catalog = null;
    return $catalog ??= json_decode(
        file_get_contents(dirname(__DIR__).'/assets/vendor/lucide/catalog.json'),
        true, 512, JSON_THROW_ON_ERROR
    );
}

function categoryIcons(): array
{
    return array_map(static fn(array $icon): string => $icon['label'], categoryIconCatalog()['icons']);
}

function categoryIconLabel(string $name): string
{
    $icon = categoryIconCatalog()['icons'][$name] ?? null;
    if (!$icon) return staffL('ផ្សេងៗ', 'Other');
    return staffL($icon['khmer'] ?: $icon['label'], $icon['label']);
}

function categoryIconSvg(string $name, string $class = ''): string
{
    return '<svg class="lucide-icon '.e($class).'" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><use href="../assets/vendor/lucide/catalog.svg#'.e(categoryIconName($name)).'"></use></svg>';
}

function categoryIconName(string $value): string
{
    $catalog = categoryIconCatalog();
    if (isset($catalog['icons'][$value])) return $value;
    if (isset($catalog['aliases'][$value])) return $catalog['aliases'][$value];
    $legacy = ['☕'=>'coffee','🧋'=>'cup-soda','🍹'=>'cup-soda','🍵'=>'coffee',
        '🍛'=>'utensils','🍽️'=>'utensils','🍽'=>'utensils','🥐'=>'croissant','🍰'=>'cake-slice',
        '🍕'=>'pizza','🍦'=>'ice-cream-cone','🥗'=>'salad','🥪'=>'sandwich','🍷'=>'wine','🍺'=>'beer','💧'=>'glass-water'];
    return $legacy[$value] ?? 'folder-tree';
}
