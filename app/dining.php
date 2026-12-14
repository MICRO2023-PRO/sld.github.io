<?php
function kornerstoneMenu(): array
{
    return require __DIR__ . '/kornerstone-menu.php';
}

function diningOrderToken($value): string
{
    ensure(is_string($value) && preg_match('/^[0-9a-f]{32}$/D', $value), 'Invalid order link.');
    return $value;
}

function diningDestination(?string $roomNumber): string
{
    return $roomNumber === null ? 'Counter pickup' : 'Deliver to room ' . $roomNumber;
}

function kornerstoneAddons(): array
{
    return [
        'oat-milk' => ['name' => 'Oat milk', 'price' => 15],
        '22-oz' => ['name' => '22 oz upsize', 'price' => 10],
    ];
}

function kornerstoneChoices(array $menu): array
{
    $choices = [];
    foreach ($menu as $section => $groups) {
        foreach ($groups as $items) {
            foreach ($items as $name => $price) {
                $variants = is_array($price) ? $price : ['' => $price];
                foreach ($variants as $kind => $amount) {
                    $choice = $kind === '' ? $name : $name . ' (' . $kind . ')';
                    $choices[$choice] = ['price' => $amount, 'addons' => $section === 'Drinks'];
                }
            }
        }
    }
    return $choices;
}

function diningOrderItems($payload): array
{
    $choices = kornerstoneChoices(kornerstoneMenu());
    $addonCatalog = kornerstoneAddons();
    $error = 'Choose between 1 and 25 items from the menu before placing your order.';
    ensure(is_string($payload) && strlen($payload) <= 25000, $error);
    $lines = json_decode($payload, true);
    ensure(is_array($lines) && array_is_list($lines) && count($lines) >= 1 && count($lines) <= 25, $error);
    $items = [];
    foreach ($lines as $line) {
        ensure(is_array($line), $error);
        $choice = $line['choice'] ?? null;
        ensure(is_string($choice) && ($choice === 'other' || isset($choices[$choice])), $error);
        $addonKeys = $line['addons'] ?? [];
        ensure(
            is_array($addonKeys) && array_is_list($addonKeys) &&
                count($addonKeys) <= count($addonCatalog) &&
                (!$addonKeys || ($choices[$choice]['addons'] ?? false)),
            'Choose add-ons for a drink from the menu.',
        );
        $addons = [];
        foreach ($addonKeys as $key) {
            ensure(is_string($key) && isset($addonCatalog[$key]) && !isset($addons[$key]), 'Invalid drink add-on.');
            $addons[$key] = $addonCatalog[$key];
        }
        $items[] = [
            'name' => $choice === 'other' ? field($line['name'] ?? '') : $choice,
            'count' => numberInput($line['count'] ?? 0, 1, 99),
            'details' => field($line['details'] ?? '', 100, false),
            'price' => $choices[$choice]['price'] ?? null,
            'addons' => array_values($addons),
        ];
    }
    return $items;
}

function diningLinePrice(array $line): ?int
{
    if ($line['price'] === null) {
        return null;
    }
    return $line['count'] * ($line['price'] + array_sum(array_column($line['addons'] ?? [], 'price')));
}
