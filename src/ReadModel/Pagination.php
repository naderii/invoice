<?php
declare(strict_types=1);

/** Safe, bounded pagination values for read-only list pages. */
final class InvoicePagination
{
    public static function fromQuery(array $query, int $total, int $perPage = 25): array
    {
        $page = filter_var($query['page_no'] ?? 1, FILTER_VALIDATE_INT);
        $page = $page === false || $page < 1 ? 1 : $page;
        $perPage = max(1, min(100, $perPage));
        $pages = max(1, (int)ceil(max(0, $total) / $perPage));
        $page = min($page, $pages);
        return ['pageNo' => $page, 'perPage' => $perPage, 'totalRows' => max(0, $total), 'totalPages' => $pages, 'offset' => ($page - 1) * $perPage];
    }
}
