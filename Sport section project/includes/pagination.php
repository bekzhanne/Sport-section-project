<?php
// Page-number helpers shared by every paginated list (catalog, news, admin news).

function total_pages(int $total, int $perPage): int
{
    return $perPage > 0 ? (int) ceil($total / $perPage) : 0;
}

/**
 * Renders a <nav> with previous/next and numbered links. $query holds the other GET parameters
 * (filters) so they are kept when the page changes. $extraClass adds a modifier class to the <nav>
 * (news.php uses "news-pagination"). Nothing is rendered for a single page.
 */
function render_pagination(int $page, int $totalPages, array $query = [], string $baseUrl = '', string $extraClass = '', string $pageParam = 'page'): string
{
    if ($totalPages <= 1) {
        return '';
    }

    $link = static function (int $target) use ($query, $baseUrl, $pageParam): string {
        $params = array_filter(
            array_merge($query, [$pageParam => $target > 1 ? $target : null]),
            static fn ($value): bool => $value !== null && $value !== '' && $value !== false
        );

        return $baseUrl . ($params ? '?' . http_build_query($params) : '');
    };

    // Window of page numbers around the current page, plus first/last with ellipses.
    $numbers = array_unique(array_merge([1], range(max(1, $page - 2), min($totalPages, $page + 2)), [$totalPages]));
    sort($numbers);

    $html = '<nav class="pagination' . ($extraClass !== '' ? ' ' . e($extraClass) : '') . '" aria-label="Pagination">';
    $html .= $page > 1
        ? '<a class="pagination-link" href="' . e($link($page - 1)) . '" data-page="' . ($page - 1) . '" rel="prev">← Prev</a>'
        : '<span class="pagination-link is-disabled" aria-hidden="true">← Prev</span>';

    $previous = 0;
    foreach ($numbers as $number) {
        if ($number - $previous > 1) {
            $html .= '<span class="pagination-gap" aria-hidden="true">…</span>';
        }
        $html .= $number === $page
            ? '<span class="pagination-link is-current" aria-current="page">' . $number . '</span>'
            : '<a class="pagination-link" href="' . e($link($number)) . '" data-page="' . $number . '">' . $number . '</a>';
        $previous = $number;
    }

    $html .= $page < $totalPages
        ? '<a class="pagination-link" href="' . e($link($page + 1)) . '" data-page="' . ($page + 1) . '" rel="next">Next →</a>'
        : '<span class="pagination-link is-disabled" aria-hidden="true">Next →</span>';

    return $html . '</nav>';
}

// Reads ?page= for server-rendered lists; anything invalid falls back to page 1.
function query_page(): int
{
    $page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return $page ?: 1;
}
