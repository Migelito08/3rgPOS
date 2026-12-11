<?php
// ============================================================
//  Business logic helpers (stock, totals, DB lookups)
// ============================================================

/** Crisp Lucide-style inline SVG icons (matches UI mockups) */
function ic(string $name, int $size = 16): string
{
    $p = [
        'pos'      => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M2 20h20M7 16v4M17 16v4M7 8h4M7 12h2"/>',
        'dash'     => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'box'      => '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5M12 22V12"/>',
        'bars'     => '<path d="M18 20V10M12 20V4M6 20v-6"/>',
        'users'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user'     => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'userplus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6M23 11h-6"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'cart'     => '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
        'barcode'  => '<path d="M3 5v14M8 5v14M12 5v14M17 5v14M21 5v14"/>',
        'search'   => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'plusc'    => '<circle cx="12" cy="12" r="10"/><path d="M12 8v8M8 12h8"/>',
        'refresh'  => '<path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/>',
        'receipt'  => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8M8 11h8M8 15h5"/>',
        'cash'     => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
        'trend'    => '<polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>',
        'wallet'   => '<path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/>',
        'alert'    => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4M12 17h.01"/>',
        'save'     => '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>',
        'sliders'  => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'tag'      => '<path d="M12 2H2v10l9.29 9.29a1 1 0 0 0 1.41 0l6.59-6.59a1 1 0 0 0 0-1.41Z"/><circle cx="7" cy="7" r="1"/>',
        'printer'  => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'percent'  => '<line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
        'file'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'clear'    => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>',
        'arrowl'   => '<line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>',
        'lock'     => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'chev'     => '<polyline points="6 9 12 15 18 9"/>',
    ];
    $d = $p[$name] ?? '';
    return '<svg class="svg-ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

function payment_methods(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (all("SELECT code, label FROM payment_methods WHERE active = 1 ORDER BY sort_order, code") as $r) {
            $cache[$r['code']] = $r['label'];
        }
    }
    return $cache;
}

function adjust_types(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (all("SELECT code, label FROM adjustment_types ORDER BY sort_order, code") as $r) {
            $cache[$r['code']] = $r['label'];
        }
    }
    return $cache;
}

function customer_types(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (all("SELECT code, label FROM customer_types ORDER BY sort_order, code") as $r) {
            $cache[$r['code']] = $r['label'];
        }
    }
    return $cache;
}

function pm_label(?string $m): string
{
    $all = payment_methods();
    return $all[$m] ?? ucfirst((string)$m);
}

function post(string $k, $d = '')
{
    $v = $_POST[$k] ?? $d;
    return is_string($v) ? trim($v) : $v;
}
function get(string $k, $d = '')
{
    $v = $_GET[$k] ?? $d;
    return is_string($v) ? trim($v) : $v;
}
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}
function null_if_empty($v)
{
    return ($v === '' || $v === null) ? null : $v;
}

/** Ref number generator, e.g. ref_no('OR-', 15, 8) => OR-00000015 */
function ref_no(string $prefix, int $id, int $pad = 6): string
{
    return $prefix . str_pad((string)$id, $pad, '0', STR_PAD_LEFT);
}

/**
 * Record a stock movement (MUST be inside a DB transaction).
 * $delta is in BASE units (negative = deduct).
 */
function stock_move(int $productId, float $delta, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null, float $costValue = 0): ?float
{
    $p = one("SELECT id, stock_qty, is_service FROM products WHERE id = ? FOR UPDATE", [$productId]);
    if (!$p || (int)$p['is_service'] === 1) return null;
    $delta = round($delta, 3);
    $new = round((float)$p['stock_qty'] + $delta, 3);
    q("UPDATE products SET stock_qty = ? WHERE id = ?", [$new, $productId]);
    q("INSERT INTO stock_movements (product_id, type, qty, balance_after, cost_value, ref_type, ref_id, note, user_id) VALUES (?,?,?,?,?,?,?,?,?)",
        [$productId, $type, $delta, $new, round($costValue, 2), $refType, $refId, $note, uid()]);
    return $new;
}

/** Get units of a product, base unit first */
function product_units(int $productId): array
{
    return all("SELECT * FROM product_units WHERE product_id = ? ORDER BY factor ASC, id ASC", [$productId]);
}

/** UOM breakdown: 2600 sheets => "1 Box + 100 sheet" */
function stock_breakdown(float $qty, array $units, string $baseUnit): string
{
    if (abs($qty) < 0.0005) return '0 ' . $baseUnit;
    $neg = $qty < 0;
    $left = abs($qty);
    usort($units, fn($a, $b) => (float)$b['factor'] <=> (float)$a['factor']);
    $parts = [];
    foreach ($units as $u) {
        $f = (float)$u['factor'];
        if ($f <= 1) continue;
        $n = floor(($left + 0.0001) / $f);
        if ($n >= 1) {
            $parts[] = num($n) . ' ' . $u['unit_name'];
            $left = round($left - $n * $f, 3);
        }
    }
    if ($left > 0.0005 || !$parts) $parts[] = num($left) . ' ' . $baseUnit;
    return ($neg ? '-' : '') . implode(' + ', $parts);
}

/**
 * Compute transaction totals (PH VAT-inclusive pricing).
 */
function calc_totals(array $lines, string $dtype, float $dval): array
{
    $vr = (float)setting('vat_rate', '12') / 100;
    $sr = (float)setting('senior_discount', '20') / 100;
    $gross = 0; $gv = 0; $ge = 0;
    foreach ($lines as $l) {
        $gross += $l['line_total'];
        if ($l['vat_status'] === 'vatable') $gv += $l['line_total']; else $ge += $l['line_total'];
    }
    $gross = round($gross, 2);
    $r = ['subtotal' => $gross, 'discount' => 0.0, 'vatable' => 0.0, 'exempt' => 0.0, 'vat' => 0.0, 'total' => 0.0, 'less_vat' => 0.0];

    if ($dtype === 'senior' || $dtype === 'pwd') {
        $net = round($gv / (1 + $vr) + $ge, 2);
        $disc = round($net * $sr, 2);
        $r['less_vat'] = round($gross - $net, 2);
        $r['discount'] = $disc;
        $r['exempt'] = round($net - $disc, 2);
        $r['total'] = round($net - $disc, 2);
        return $r;
    }
    $disc = 0;
    if ($dtype === 'percent') $disc = round($gross * max(0, min(100, $dval)) / 100, 2);
    if ($dtype === 'amount') $disc = round(max(0, min($gross, $dval)), 2);
    $ratio = $gross > 0 ? (1 - $disc / $gross) : 1;
    $vatIncl = round($gv * $ratio, 2);
    $r['discount'] = $disc;
    $r['vatable'] = round($vatIncl / (1 + $vr), 2);
    $r['vat'] = round($vatIncl - $r['vatable'], 2);
    $r['total'] = round($gross - $disc, 2);
    $r['exempt'] = round($r['total'] - $vatIncl, 2);
    return $r;
}

function low_stock_count(): int
{
    return (int)val("SELECT COUNT(*) FROM products WHERE active = 1 AND is_service = 0 AND stock_qty <= reorder_level");
}

function category_list(): array
{
    return all("SELECT id, name FROM categories ORDER BY name");
}

function products_for_js(bool $withCost = false): array
{
    $prods = all("SELECT id, sku, name, brand, base_unit, stock_qty, cost_price FROM products
                  WHERE active = 1 AND is_service = 0 ORDER BY name");
    $units = [];
    foreach (all("SELECT id, product_id, unit_name, factor FROM product_units ORDER BY factor") as $u) {
        $units[$u['product_id']][] = ['id' => (int)$u['id'], 'name' => $u['unit_name'], 'factor' => (float)$u['factor']];
    }
    $out = [];
    foreach ($prods as $p) {
        $out[] = [
            'id' => (int)$p['id'], 'sku' => $p['sku'], 'name' => $p['name'] . ($p['brand'] ? ' (' . $p['brand'] . ')' : ''),
            'base_unit' => $p['base_unit'], 'stock' => (float)$p['stock_qty'],
            'cost' => $withCost ? (float)$p['cost_price'] : 0,
            'units' => $units[$p['id']] ?? [],
        ];
    }
    return $out;
}
