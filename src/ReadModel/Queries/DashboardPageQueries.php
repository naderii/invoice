<?php
declare(strict_types=1);

/** Read-only dashboard queries, scoped to the signed-in user's documents. */
final class InvoiceDashboardPageQueries
{
    public function __construct(private PDO $db, private int $actorUserId = 0, private bool $isAdmin = false) {}

    public function home(): array
    {
        $scope = $this->isAdmin ? '' : ' AND owner_user_id=?';
        $args = $this->isAdmin ? [] : [$this->actorUserId];
        $count = function(string $sql) use ($args): int { $st=$this->db->prepare($sql); $st->execute($args); return (int)$st->fetchColumn(); };
        $counts = [
            'customers' => (int)$this->db->query('SELECT COUNT(*) FROM customers WHERE is_active=1')->fetchColumn(),
            'draft' => $count("SELECT COUNT(*) FROM invoices WHERE state='draft'".$scope),
            'issued' => $count("SELECT COUNT(*) FROM invoices WHERE state='issued' AND doc_type='INV'".$scope),
            'unpaid' => $count("SELECT COUNT(*) FROM invoices i WHERE i.state='issued' AND i.doc_type='INV' AND i.grand_total > COALESCE((SELECT SUM(pa.amount) FROM payment_allocations pa WHERE pa.invoice_id=i.id),0)+COALESCE((SELECT SUM(ca.amount) FROM credit_allocations ca WHERE ca.invoice_id=i.id),0)".($this->isAdmin ? '' : ' AND i.owner_user_id=?')),
        ];
        $sql='SELECT i.id,i.doc_type,i.number,i.state,i.grand_total,i.created_at,c.name customer_name FROM invoices i JOIN customers c ON c.id=i.customer_id'.($this->isAdmin ? '' : ' WHERE i.owner_user_id=?').' ORDER BY i.id DESC LIMIT 8';
        $st=$this->db->prepare($sql); $st->execute($args); $recent=$st->fetchAll();
        return compact('counts', 'recent');
    }
}
