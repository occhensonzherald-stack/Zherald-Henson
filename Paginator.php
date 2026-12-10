<?php
declare(strict_types=1);

namespace App\Helpers;

/** Page numbers for long lists. Reads ?p= from the URL. */
final class Paginator
{
    public int $current;
    public int $pages;
    public int $offset;

    public function __construct(public int $total, public int $perPage = 25)
    {
        $this->pages   = max(1, (int) ceil($total / $perPage));
        $this->current = min(max(1, (int) ($_GET['p'] ?? 1)), $this->pages);
        $this->offset  = ($this->current - 1) * $perPage;
    }
}
