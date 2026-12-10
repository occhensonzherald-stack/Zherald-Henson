<?php
declare(strict_types=1);

namespace App\Helpers;

use App\Core\Session;
use App\Models\Transaction;

/**
 * Small reusable HTML pieces shared by every page (status chips, tables, pager, charts).
 * Every method returns already-escaped HTML, so views can echo the result directly.
 */
final class Ui
{
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    public static function csrf(): string
    {
        return '<input type="hidden" name="_token" value="' . self::e(Session::csrfToken()) . '">';
    }

    public static function money(float|string|int|null $amount): string
    {
        return self::e(MoneyFormatter::format((float) $amount));
    }

    // ---------------------------------------------------------------- icons (Lucide, ISC licence; inline SVG, no network request)

    /** @var array<string,string> icon name => inner SVG markup (24x24 grid, 2px stroke) */
    private const ICONS = [
        // navigation
        'layout-dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
        'receipt'          => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/>',
        'plus-circle'      => '<circle cx="12" cy="12" r="10"/><path d="M8 12h8"/><path d="M12 8v8"/>',
        'wallet'           => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'banknote'         => '<rect width="20" height="12" x="2" y="6" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
        'undo'             => '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"/>',
        'users'            => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'bar-chart'        => '<path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/>',
        'tag'              => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
        'user-cog'         => '<circle cx="18" cy="15" r="3"/><circle cx="9" cy="7" r="4"/><path d="M10 15H6a4 4 0 0 0-4 4v2"/><path d="m21.7 16.4-.9-.3M15.2 13.9l-.9-.3M16.6 18.7l.3-.9M19.1 12.2l.3-.9M19.6 18.7l-.4-1M16.8 12.3l-.4-1M14.3 16.6l1-.4M20.7 13.8l1-.4"/>',
        'settings'         => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'clipboard-list'   => '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4M12 16h4M8 11h.01M8 16h.01"/>',
        'user'             => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'log-out'          => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        'hand-coins'       => '<path d="M11 15h2a2 2 0 1 0 0-4h-3c-.6 0-1.1.2-1.4.6L3 16"/><path d="m7 21 1.6-1.4c.3-.4.8-.6 1.4-.6h4c1.1 0 2.1-.4 2.8-1.2l4.6-4.4a2 2 0 0 0-2.75-2.91l-4.2 3.9"/><path d="m2 16 6 6"/><circle cx="16" cy="9" r="2.9"/><circle cx="6" cy="5" r="3"/>',
        'history'          => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
        // washing services
        'car'              => '<path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/>',
        'car-front'        => '<path d="m21 8-2 2-1.5-3.7A2 2 0 0 0 15.646 5H8.4a2 2 0 0 0-1.903 1.257L5 10 3 8"/><path d="M7 14h.01M17 14h.01"/><rect width="18" height="8" x="3" y="10" rx="2"/><path d="M5 18v2M19 18v2"/>',
        'spray-can'        => '<path d="M3 3h.01M7 5h.01M11 7h.01M3 7h.01M7 9h.01M3 11h.01"/><rect width="4" height="4" x="15" y="5"/><path d="m19 9 2 2v10c0 .6-.4 1-1 1h-6c-.6 0-1-.4-1-1V11l2-2"/><path d="m13 14 8-2M13 19l8-2"/>',
        'droplets'         => '<path d="M7 16.3c2.2 0 4-1.83 4-4.05 0-1.16-.57-2.26-1.71-3.19S7.29 6.75 7 5.3c-.29 1.45-1.14 2.84-2.29 3.76S3 11.1 3 12.25c0 2.22 1.8 4.05 4 4.05z"/><path d="M12.56 6.6A10.97 10.97 0 0 0 14 3.02c.5 2.5 2 4.9 4 6.5s3 3.5 3 5.5a6.98 6.98 0 0 1-11.91 4.97"/>',
        'star'             => '<path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/>',
        'cog'              => '<path d="M12 20a8 8 0 1 0 0-16 8 8 0 0 0 0 16Z"/><path d="M12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z"/><path d="M12 2v2M12 22v-2M17 20.66l-1-1.73M11 10.27 7 3.34M20.66 17l-1.73-1M3.34 7l1.73 1M14 12h8M2 12h2M20.66 7l-1.73 1M3.34 17l1.73-1M17 3.34l-1 1.73M11 13.73l-4 6.93"/>',
        'armchair'         => '<path d="M19 9V6a2 2 0 0 0-2-2H7a2 2 0 0 0-2 2v3"/><path d="M3 16a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-5a2 2 0 0 0-4 0v1.5a.5.5 0 0 1-.5.5h-9a.5.5 0 0 1-.5-.5V11a2 2 0 0 0-4 0z"/><path d="M5 18v2M19 18v2"/>',
        'brush'            => '<path d="m9.06 11.9 8.07-8.06a2.85 2.85 0 1 1 4.03 4.03l-8.06 8.08"/><path d="M7.07 14.94c-1.66 0-3 1.35-3 3.02 0 1.33-2.5 1.52-2 2.02 1.08 1.1 2.49 2.02 4 2.02 2.2 0 4-1.8 4-4.04a3.01 3.01 0 0 0-3-3.02z"/>',
        'shield-check'     => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'sun'              => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2m-7.07-2.93 1.41-1.41m11.32-11.32 1.41-1.41M2 12h2M20 12h2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41"/>',
        'wrench'           => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
    ];

    /** Inline SVG icon. Decorative by default (aria-hidden); the visible text beside it carries the meaning. */
    public static function icon(string $name, string $class = 'icon'): string
    {
        $paths = self::ICONS[$name] ?? self::ICONS['car'];
        return '<svg class="' . self::e($class) . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" '
             . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
    }

    /** Icon for a washing service. Matches on the service key first, then on words in its name, so newly added services still get a sensible icon. */
    public static function serviceIcon(string $key, string $name = ''): string
    {
        static $byKey = [
            'pkg_basic'         => 'droplets',
            'pkg_premium'       => 'star',
            'engine_wash'       => 'cog',
            'under_wash'        => 'car-front',
            'interior_dressing' => 'armchair',
            'bac_to_zero'       => 'spray-can',
            'hand_wax'          => 'shield-check',
            'liquid_wax'        => 'brush',
        ];
        if (isset($byKey[$key])) {
            return self::icon($byKey[$key], 'icon icon-service');
        }
        $n = strtolower($name);
        $icon = 'car';
        foreach (['engine' => 'cog', 'under' => 'car-front', 'interior' => 'armchair', 'wax' => 'shield-check', 'polish' => 'star',
                  'premium' => 'star', 'wash' => 'droplets', 'shine' => 'sun', 'repair' => 'wrench'] as $word => $candidate) {
            if (str_contains($n, $word)) {
                $icon = $candidate;
                break;
            }
        }
        return self::icon($icon, 'icon icon-service');
    }

    /** Sidebar icon for each navigation key (shared by all three roles). */
    public static function navIcon(string $key): string
    {
        static $map = [
            'home' => 'layout-dashboard', 'transactions' => 'receipt', 'new' => 'plus-circle', 'payments' => 'wallet',
            'queue' => 'banknote', 'history' => 'history', 'remittances' => 'hand-coins', 'remittance' => 'hand-coins',
'customers' => 'users', 'reports' => 'bar-chart', 'services' => 'tag', 'users' => 'user-cog',
            'settings' => 'settings', 'logs' => 'clipboard-list', 'account' => 'user',
        ];
        return self::icon($map[$key] ?? 'layout-dashboard', 'icon icon-nav');
    }

    // ---------------------------------------------------------------- status chips (one visual language everywhere)

    /** tone: success | error | warning | info | neutral */
    public static function chip(string $tone, string $label): string
    {
        return '<span class="chip chip-' . self::e($tone) . '">' . self::e($label) . '</span>';
    }

    public static function txnStatus(string $status): string
    {
        $tone = match ($status) {
            Transaction::STATUS_COMPLETED  => 'success',
            Transaction::STATUS_PROCESSING => 'info',
            Transaction::STATUS_PENDING    => 'warning',
            default                        => 'neutral',
        };
        return self::chip($tone, Transaction::statusLabel($status));
    }

    public static function payStatus(string $status): string
    {
        $tone = match ($status) {
            Transaction::PAY_PAID    => 'success',
            Transaction::PAY_UNPAID  => 'warning',
            'failed'                 => 'error',
            default                  => 'neutral',
        };
        return self::chip($tone, Transaction::paymentLabel($status));
    }

    public static function releaseStatus(string $status): string
    {
        $tone = match ($status) {
            Transaction::REL_DONE => 'success',
            default               => 'neutral',
        };
        return self::chip($tone, Transaction::releaseLabel($status));
    }

    public static function arrangement(string $arrangement): string
    {
        return self::chip('neutral', Transaction::arrangementLabel($arrangement));
    }

    public static function remittanceStatus(string $status): string
    {
        $tone = ['verified' => 'success', 'submitted' => 'info', 'pending' => 'warning', 'rejected' => 'error'][$status] ?? 'neutral';
        return self::chip($tone, ucfirst($status));
    }

    public static function method(string $method): string
    {
        return '<span class="chip chip-method chip-method-' . self::e($method === 'cash' ? 'cash' : 'ewallet') . '">'
             . self::e($method === 'cash' ? 'Cash' : 'E-Wallet') . '</span>';
    }

    public static function paymentRowStatus(string $status): string
    {
        return $status === 'verified' ? self::chip('success', 'Verified') : self::chip('error', 'Rejected');
    }

    // ---------------------------------------------------------------- components

    /** Summary card. $tone colours the left edge: neutral | success | warning | error | info. */
    public static function stat(string $label, string $valueHtml, string $note = '', string $tone = 'neutral'): string
    {
        return '<section class="stat stat-' . self::e($tone) . '"><span class="stat-label">' . self::e($label) . '</span>'
             . '<strong class="stat-value">' . $valueHtml . '</strong>'
             . ($note !== '' ? '<span class="stat-note">' . self::e($note) . '</span>' : '') . '</section>';
    }

    public static function empty(string $message, string $actionHtml = ''): string
    {
        return '<div class="empty"><p>' . self::e($message) . '</p>' . $actionHtml . '</div>';
    }

    /**
     * Responsive table. On phones every row becomes a labelled card, so nothing scrolls sideways.
     *
     * @param array<int,array{label:string,render:callable,class?:string}> $columns render(array $row): string of HTML
     * @param iterable<array<string,mixed>> $rows
     */
    public static function table(array $columns, iterable $rows, string $emptyMessage = 'Nothing to show yet.'): string
    {
        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($columns as $col) {
                $class = isset($col['class']) ? ' class="' . self::e($col['class']) . '"' : '';
                $body .= '<td' . $class . ' data-label="' . self::e($col['label']) . '">' . ($col['render'])($row) . '</td>';
            }
            $body .= '</tr>';
        }
        if ($body === '') {
            return self::empty($emptyMessage);
        }
        $head = '';
        foreach ($columns as $col) {
            $class = isset($col['class']) ? ' class="' . self::e($col['class']) . '"' : '';
            $head .= '<th' . $class . '>' . self::e($col['label']) . '</th>';
        }
        return '<div class="table-wrap"><table class="table responsive"><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table></div>';
    }

    /** Query string for the current page with some values replaced (used by filters and pagers). */
    public static function query(array $replace = [], array $drop = []): string
    {
        $q = array_diff_key(array_replace($_GET, $replace), array_flip($drop));
        return '?' . http_build_query($q);
    }

    public static function pager(Paginator $p): string
    {
        if ($p->pages <= 1) {
            return '<p class="muted small">' . (int) $p->total . ' record' . ($p->total === 1 ? '' : 's') . '</p>';
        }
        $html = '<nav class="pager" aria-label="Pages">';
        $html .= $p->current > 1
            ? '<a class="btn btn-ghost btn-sm" href="' . self::e(self::query(['p' => $p->current - 1])) . '">&larr; Newer</a>'
            : '<span class="btn btn-ghost btn-sm is-disabled">&larr; Newer</span>';
        $html .= '<span class="muted small">Page ' . $p->current . ' of ' . $p->pages . ' · ' . (int) $p->total . ' records</span>';
        $html .= $p->current < $p->pages
            ? '<a class="btn btn-ghost btn-sm" href="' . self::e(self::query(['p' => $p->current + 1])) . '">Older &rarr;</a>'
            : '<span class="btn btn-ghost btn-sm is-disabled">Older &rarr;</span>';
        return $html . '</nav>';
    }

    /**
     * Grouped bar chart (Sales vs Collections) drawn as inline SVG. No library needed.
     * @param array<int,array{label:string,sales:float,collections:float}> $rows
     */
    public static function barChart(array $rows, string $title): string
    {
        if ($rows === []) {
            return self::empty('No data for this period.');
        }
        $rows = array_slice($rows, -24);
        $max = 1.0;
        foreach ($rows as $r) {
            $max = max($max, $r['sales'], $r['collections']);
        }
        $step = 60;
        $w = max(320, count($rows) * $step + 50);
        $h = 220;
        $base = $h - 40;
        $plot = $base - 12;
        $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" class="chart" role="img" aria-label="' . self::e($title) . '" preserveAspectRatio="xMinYMid meet">';
        $svg .= '<line x1="40" y1="' . $base . '" x2="' . $w . '" y2="' . $base . '" class="chart-axis"/>';
        $svg .= '<text x="0" y="22" class="chart-tick">' . self::e(number_format($max)) . '</text><text x="0" y="' . $base . '" class="chart-tick">0</text>';
        foreach (array_values($rows) as $i => $r) {
            $x = 48 + $i * $step;
            $hs = (int) round($r['sales'] / $max * $plot);
            $hc = (int) round($r['collections'] / $max * $plot);
            $svg .= '<rect x="' . $x . '" y="' . ($base - $hs) . '" width="20" height="' . $hs . '" class="chart-sales"><title>Sales '
                  . self::e(MoneyFormatter::format($r['sales'])) . '</title></rect>';
            $svg .= '<rect x="' . ($x + 22) . '" y="' . ($base - $hc) . '" width="20" height="' . $hc . '" class="chart-coll"><title>Collections '
                  . self::e(MoneyFormatter::format($r['collections'])) . '</title></rect>';
            $svg .= '<text x="' . ($x + 21) . '" y="' . ($base + 16) . '" text-anchor="middle" class="chart-label">' . self::e(self::shortLabel($r['label'])) . '</text>';
        }
        $svg .= '</svg>';
        return '<div class="chart-wrap">' . $svg . '<p class="chart-legend"><span class="key key-sales"></span> Sales (billed) '
             . '<span class="key key-coll"></span> Collections (verified payments)</p></div>';
    }

    private static function shortLabel(string $label): string
    {
        if (preg_match('/^\d{4}-(\d{2})-(\d{2})$/', $label, $m)) {
            return $m[1] . '/' . $m[2];
        }
        return $label;
    }

    /** Horizontal bars for a ranked list (popular services). @param array<int,array{label:string,value:float}> $rows */
    public static function rankBars(array $rows): string
    {
        if ($rows === []) {
            return self::empty('No data for this period.');
        }
        $max = max(1.0, ...array_column($rows, 'value'));
        $html = '<ul class="rank">';
        foreach ($rows as $r) {
            $html .= '<li><span class="rank-label">' . self::e($r['label']) . '</span>'
                   . '<span class="rank-bar"><i style="width:' . max(2, (int) round($r['value'] / $max * 100)) . '%"></i></span>'
                   . '<span class="rank-val">' . self::e($r['text']) . '</span></li>';
        }
        return $html . '</ul>';
    }
}
