<?php
declare(strict_types=1);

/** Read-only dashboard queries. */
final class InvoiceDashboardPageQueries
{
    public function __construct(private PDO $db) {}

    public function home(): array
    {
        $counts = [
            'customers' => (int)$this->db->query('SELECT COUNT(*) FROM customers WHERE is_active=1')->fetchColumn(),
            'draft' => (int)$this->db->query("SELECT COUNT(*) FROM invoices WHERE state='draft'")->fetchColumn(),
            'issued' => (int)$this->db->query("SELECT COUNT(*) FROM invoices WHERE state='issued' AND doc_type='INV'")->fetchColumn(),
            'unpaid' => (int)$this->db->query("SELECT COUNT(*) FROM invoices i WHERE i.state='issued' AND i.doc_type='INV' AND i.grand_total > COALESCE((SELECT SUM(pa.amount) FROM payment_allocations pa WHERE pa.invoice_id=i.id),0)+COALESCE((SELECT SUM(ca.amount) FROM credit_allocations ca WHERE ca.invoice_id=i.id),0)")->fetchColumn(),
        ];
        $recent = $this->db->query('SELECT i.id,i.doc_type,i.number,i.state,i.grand_total,i.created_at,c.name customer_name FROM invoices i JOIN customers c ON c.id=i.customer_id ORDER BY i.id DESC LIMIT 8')->fetchAll();
        return compact('counts', 'recent');
    }
}
