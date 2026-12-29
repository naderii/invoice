<?php
declare(strict_types=1);

/** Read-only financial report queries. */
final class InvoiceReportPageQueries
{
    public function __construct(private PDO $db, private int $actorUserId = 0, private bool $isAdmin = false) {}

    public function reports(string $rangeStart, string $rangeEnd): array
    {
        $baseWhere = "i.state='issued' AND i.doc_type='INV' AND i.issued_at>=? AND i.issued_at<?" . ($this->isAdmin ? '' : ' AND i.owner_user_id=?');
        $baseArgs = $this->isAdmin ? [$rangeStart,$rangeEnd] : [$rangeStart,$rangeEnd,$this->actorUserId];
        $st = $this->db->prepare("SELECT COUNT(*) docs,COALESCE(SUM(i.grand_total),0) sales FROM invoices i WHERE $baseWhere");
        $st->execute($baseArgs);
        $salesSummary = $st->fetch() ?: ['docs' => 0, 'sales' => 0];

        $offWhere = "i.state='issued' AND i.doc_type='OFF' AND i.issued_at>=? AND i.issued_at<?" . ($this->isAdmin ? '' : ' AND i.owner_user_id=?');
        $st = $this->db->prepare("SELECT COUNT(*) docs,COALESCE(SUM(i.grand_total),0) amount FROM invoices i WHERE $offWhere");
        $st->execute($baseArgs);
        $offSummary = $st->fetch() ?: ['docs' => 0, 'amount' => 0];

        $st = $this->db->prepare("SELECT COALESCE(SUM(pa.amount),0) paid FROM payment_allocations pa JOIN invoices i ON i.id=pa.invoice_id WHERE $baseWhere");
        $st->execute($baseArgs);
        $allocatedPayments = (int)$st->fetchColumn();

        $st = $this->db->prepare("SELECT COALESCE(SUM(ca.amount),0) credit FROM credit_allocations ca JOIN invoices i ON i.id=ca.invoice_id WHERE $baseWhere");
        $st->execute($baseArgs);
        $allocatedCredit = (int)$st->fetchColumn();
        $settledTotal = $allocatedPayments + $allocatedCredit;
        $remainingTotal = max(0, (int)$salesSummary['sales'] - $settledTotal);

        $st = $this->db->prepare("SELECT DATE_FORMAT(i.issued_at,'%Y-%m') ym,COUNT(*) docs,COALESCE(SUM(i.grand_total),0) amount FROM invoices i WHERE $baseWhere GROUP BY DATE_FORMAT(i.issued_at,'%Y-%m') ORDER BY ym");
        $st->execute($baseArgs);
        $monthly = $st->fetchAll();
        $maxMonth = max(array_map(static fn($r) => (int)$r['amount'], $monthly) ?: [1]);

        $st = $this->db->prepare("SELECT c.id,c.name,COUNT(i.id) docs,COALESCE(SUM(i.grand_total),0) amount FROM invoices i JOIN customers c ON c.id=i.customer_id WHERE $baseWhere GROUP BY c.id,c.name ORDER BY amount DESC LIMIT 8");
        $st->execute($baseArgs);
        $topCustomers = $st->fetchAll();

        $st = $this->db->prepare("SELECT i.id,i.number,c.name customer_name,i.grand_total,i.issued_at, GREATEST(0,i.grand_total-COALESCE((SELECT SUM(pa.amount) FROM payment_allocations pa WHERE pa.invoice_id=i.id),0)-COALESCE((SELECT SUM(ca.amount) FROM credit_allocations ca WHERE ca.invoice_id=i.id),0)) remaining FROM invoices i JOIN customers c ON c.id=i.customer_id WHERE $baseWhere HAVING remaining>0 ORDER BY remaining DESC LIMIT 12");
        $st->execute($baseArgs);
        $debtors = $st->fetchAll();

        $proWhere = "state='issued' AND doc_type='PRO' AND issued_at>=? AND issued_at<?" . ($this->isAdmin ? '' : ' AND owner_user_id=?');
        $st = $this->db->prepare("SELECT COUNT(*) FROM invoices WHERE $proWhere");
        $st->execute($baseArgs);
        $proformaCount = (int)$st->fetchColumn();

        return compact('salesSummary', 'offSummary', 'allocatedPayments', 'allocatedCredit', 'settledTotal', 'remainingTotal', 'monthly', 'maxMonth', 'topCustomers', 'debtors', 'proformaCount');
    }
}
