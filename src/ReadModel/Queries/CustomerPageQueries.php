<?php
declare(strict_types=1);

/** Read-only queries used by the customer management page. */
final class InvoiceCustomerPageQueries
{
    public function __construct(private PDO $db, private int $actorUserId = 0, private bool $isAdmin = false) {}

    public function load(array $query): array
    {
        $q = trim((string)($query['q'] ?? ''));
        $typeFilter = (string)($query['type'] ?? 'all');
        $where = ['1=1'];
        $args = [];

        if ($q !== '') {
            $where[] = '(name LIKE ? OR mobile LIKE ? OR national_id LIKE ? OR company_name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($args, $like, $like, $like, $like);
        }

        if (in_array($typeFilter, ['individual', 'company'], true)) {
            $where[] = 'customer_type=?';
            $args[] = $typeFilter;
        }

        $whereSql = implode(' AND ', $where);
        $count = $this->db->prepare('SELECT COUNT(*) FROM customers c WHERE ' . $whereSql);
        $count->execute($args);
        $pagination = InvoicePagination::fromQuery($query, (int)$count->fetchColumn());

        $invoiceScope = $this->isAdmin ? '' : ' AND i.owner_user_id=' . (int)$this->actorUserId;
        $sql = 'SELECT c.*, '
            . '(SELECT COUNT(*) FROM invoices i WHERE i.customer_id=c.id' . $invoiceScope . ') invoice_count, '
            . '(SELECT COALESCE(SUM(i.grand_total),0) FROM invoices i WHERE i.customer_id=c.id AND i.state=\'issued\'' . $invoiceScope . ') total_billed '
            . 'FROM customers c WHERE ' . $whereSql
            . ' ORDER BY c.id DESC LIMIT ' . $pagination['perPage'] . ' OFFSET ' . $pagination['offset'];

        $st = $this->db->prepare($sql);
        $st->execute($args);

        return ['q' => $q, 'typeFilter' => $typeFilter, 'customers' => $st->fetchAll()] + $pagination;
    }
}
