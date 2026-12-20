<?php
declare(strict_types=1);

function toppingCatalog(): array
{
    return [
        'shot' => ['km' => 'កាហ្វេបន្ថែម', 'en' => 'Extra espresso shot'],
        'pearls' => ['km' => 'គ្រាប់តាព្យូកា', 'en' => 'Tapioca pearls'],
        'jelly' => ['km' => 'ចាហួយ', 'en' => 'Jelly'],
    ];
}

function customizationConfig(?string $json): array
{
    $decoded = json_decode($json ?? '', true);
    return is_array($decoded) && !empty($decoded['enabled']) ? $decoded : [];
}

function optionChoice(string $id, string $km, string $en, int $delta = 0): array
{
    return ['id' => $id, 'name_km' => $km, 'name_en' => $en, 'price_delta_cents' => $delta];
}

function menuOptionGroups(?string $json): array
{
    $config = customizationConfig($json);
    if (!$config) return [];
    $groups = [
        ['id' => 'size', 'name_km' => 'ទំហំ', 'name_en' => 'Size', 'multiple' => false, 'default' => 'M',
            'choices' => [
                optionChoice('S', 'តូច (S)', 'Small (S)', (int)($config['small_delta_cents'] ?? 0)),
                optionChoice('M', 'មធ្យម (M)', 'Medium (M)'),
                optionChoice('L', 'ធំ (L)', 'Large (L)', (int)($config['large_delta_cents'] ?? 0)),
            ]],
        ['id' => 'sugar', 'name_km' => 'ស្ករ', 'name_en' => 'Sugar', 'multiple' => false, 'default' => '100',
            'choices' => array_map(static fn($amount) => optionChoice((string)$amount, $amount . '%', $amount . '%'), [0, 25, 50, 75, 100])],
        ['id' => 'ice', 'name_km' => 'ទឹកកក', 'name_en' => 'Ice', 'multiple' => false, 'default' => 'normal',
            'choices' => [
                optionChoice('none', 'អត់ទឹកកក', 'No ice'),
                optionChoice('less', 'តិច', 'Less ice'),
                optionChoice('normal', 'ធម្មតា', 'Regular ice'),
                optionChoice('extra', 'ច្រើន', 'Extra ice'),
            ]],
    ];
    $toppings = [];
    foreach (toppingCatalog() as $id => $label) {
        if (isset($config['toppings'][$id])) {
            $toppings[] = optionChoice($id, $label['km'], $label['en'], (int)$config['toppings'][$id]);
        }
    }
    if ($toppings) {
        $groups[] = ['id' => 'toppings', 'name_km' => 'បន្ថែម', 'name_en' => 'Toppings', 'multiple' => true,
            'default' => [], 'choices' => $toppings];
    }
    return $groups;
}

/** Resolve only the server's available choices and store a bilingual price snapshot. */
function resolveMenuOptions(array $groups, $selection): array
{
    if (!is_array($selection)) throw new RuntimeException('ជម្រើសមិនត្រឹមត្រូវ');
    foreach (array_keys($selection) as $key) {
        if (!in_array($key, array_column($groups, 'id'), true)) {
            throw new RuntimeException('ជម្រើសមិនមានទៀតទេ សូម Refresh Menu');
        }
    }
    $snapshot = [];
    $extraCents = 0;
    foreach ($groups as $group) {
        $value = $selection[$group['id']] ?? $group['default'];
        if ($group['multiple']) {
            if (!is_array($value) || !array_is_list($value)) throw new RuntimeException('ជម្រើសមិនត្រឹមត្រូវ');
            $selected = $value;
        } else {
            $selected = [$value];
        }
        foreach ($selected as $choiceId) {
            if (!is_string($choiceId) || !in_array($choiceId, array_column($group['choices'], 'id'), true)) {
                throw new RuntimeException('ជម្រើសមិនមានទៀតទេ សូម Refresh Menu');
            }
        }
        if (count($selected) !== count(array_unique($selected))) throw new RuntimeException('ជម្រើសស្ទួន');
        foreach ($group['choices'] as $choice) {
            if (!in_array($choice['id'], $selected, true)) continue;
            $extraCents += $choice['price_delta_cents'];
            $snapshot[] = [
                'group_km' => $group['name_km'],
                'group_en' => $group['name_en'],
                'name_km' => $choice['name_km'],
                'name_en' => $choice['name_en'],
                'price_delta_cents' => $choice['price_delta_cents'],
            ];
        }
    }
    return ['extra_cents' => $extraCents, 'snapshot' => $snapshot];
}

function orderOptionSnapshot(?string $json): array
{
    $decoded = json_decode($json ?? '', true);
    return is_array($decoded) ? $decoded : [];
}

function customizationAdjustment($value, bool $allowNegative = false): int
{
    if (!is_string($value) || !preg_match('/^-?\\d{1,8}(\\.\\d{1,2})?$/D', trim($value))) {
        throw new DomainException(staffT('តម្លៃជម្រើសមិនត្រឹមត្រូវ។'));
    }
    $cents = (int)round((float)$value * 100);
    if (!$allowNegative && $cents < 0) throw new DomainException(staffT('តម្លៃ Topping ត្រូវតែសូន្យ ឬវិជ្ជមាន។'));
    return $cents;
}

function customizationFromForm(array $post, int $baseCents): string
{
    if (!isset($post['drink_options'])) return '{}';
    $small = customizationAdjustment($post['small_delta'] ?? '0', true);
    $large = customizationAdjustment($post['large_delta'] ?? '0', true);
    if ($baseCents + min($small, 0) < 0 || $baseCents + min($large, 0) < 0) {
        throw new DomainException(staffT('តម្លៃក្រោយកែទំហំមិនអាចតិចជាងសូន្យ។'));
    }
    $enabled = $post['topping_enabled'] ?? [];
    $prices = $post['topping_price'] ?? [];
    if (!is_array($enabled) || !is_array($prices)) throw new DomainException(staffT('ជម្រើស Topping មិនត្រឹមត្រូវ។'));
    $toppings = [];
    foreach (toppingCatalog() as $id => $label) {
        if (isset($enabled[$id])) $toppings[$id] = customizationAdjustment($prices[$id] ?? '0');
    }
    if ($baseCents + max(0, $small, $large) + array_sum($toppings) > 9999999999) {
        throw new DomainException(staffT('តម្លៃជម្រើសលើសកំណត់។'));
    }
    return json_encode(['enabled'=>true, 'small_delta_cents'=>$small, 'large_delta_cents'=>$large, 'toppings'=>$toppings]);
}
