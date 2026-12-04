<?php
declare(strict_types=1);

/** Read-only queries used by the catalog management page. */
final class InvoiceCatalogPageQueries
{
    public function __construct(private PDO $db) {}

    public function load(array $query): array
    {
        $tab = (string)($query['type'] ?? 'product');
        if (!in_array($tab, ['product', 'service'], true)) $tab = 'product';
        $q = trim((string)($query['q'] ?? ''));
        $editId = (int)($query['edit'] ?? 0);
        $editItem = null;
        if ($editId > 0) {
            $edit = $this->db->prepare('SELECT * FROM catalog_items WHERE id=?');
            $edit->execute([$editId]);
            $editItem = $edit->fetch() ?: null;
        }

        $where = 'item_type=? AND (?=\'\' OR name LIKE ? OR sku LIKE ? OR category LIKE ?)';
        $like = '%' . $q . '%';
        $args = [$tab, $q, $like, $like, $like];
        $count = $this->db->prepare('SELECT COUNT(*) FROM catalog_items WHERE ' . $where);
        $count->execute($args);
        $pagination = InvoicePagination::fromQuery($query, (int)$count->fetchColumn());
        $sql = 'SELECT * FROM catalog_items WHERE ' . $where
            . ' ORDER BY id DESC LIMIT ' . $pagination['perPage'] . ' OFFSET ' . $pagination['offset'];
        $st = $this->db->prepare($sql);
        $st->execute($args);
        return compact('tab', 'q', 'editId', 'editItem') + ['items' => $st->fetchAll()] + $pagination;
    }
}
