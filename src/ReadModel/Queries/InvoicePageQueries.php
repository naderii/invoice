<?php
declare(strict_types=1);

use Invoice\InvoiceService;

/** Read-only invoice list/detail and editor page queries. */
final class InvoicePageQueries
{
    public function __construct(private PDO $db, private InvoiceService $service, private array $config = [], private int $actorUserId = 0, private bool $isAdmin = false) {}

    public function newInvoice(): array
    {
        $customers = $this->db->query('SELECT id,name,mobile,national_id,company_name,economic_code FROM customers WHERE is_active=1 ORDER BY name')->fetchAll();
        $invoiceCatalog = $this->db->query("SELECT id,item_type,name,sku,unit,sale_price FROM catalog_items WHERE is_active=1 ORDER BY item_type,name")->fetchAll();
        return compact('customers', 'invoiceCatalog');
    }

    public function editInvoice(array $query): array
    {
        $id = (int)($query['id'] ?? 0);
        $st = $this->db->prepare('SELECT i.*,c.name customer_name FROM invoices i JOIN customers c ON c.id=i.customer_id WHERE i.id=?' . ($this->isAdmin ? '' : ' AND i.owner_user_id=?'));
        $st->execute($this->isAdmin ? [$id] : [$id,$this->actorUserId]); $editInv = $st->fetch();
        if (!$editInv || $editInv['state'] !== 'draft') return compact('id', 'editInv') + ['editItems' => [], 'invoiceCatalog' => []];
        $it = $this->db->prepare('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order,id');
        $it->execute([$id]); $editItems = $it->fetchAll();
        $invoiceCatalog = $this->db->query("SELECT id,item_type,name,sku,unit,sale_price FROM catalog_items WHERE is_active=1 ORDER BY item_type,name")->fetchAll();
        return compact('id', 'editInv', 'editItems', 'invoiceCatalog');
    }

    public function invoices(array $query): array
    {
        $state = (string)($query['state'] ?? '');
        $allowed = ['draft', 'issued', 'cancelled'];
        if (!in_array($state, $allowed, true)) $state = '';
        $q = trim((string)($query['q'] ?? ''));
        $where = [];
        $args = [];
        if (!$this->isAdmin) { $where[] = 'i.owner_user_id=?'; $args[] = $this->actorUserId; }
        if ($state !== '') { $where[] = 'i.state=?'; $args[] = $state; }
        if ($q !== '') {
            $where[] = '(i.number LIKE ? OR c.name LIKE ? OR CAST(i.id AS CHAR) LIKE ?)';
            $like = '%' . $q . '%';
            array_push($args, $like, $like, $like);
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $count = $this->db->prepare('SELECT COUNT(*) FROM invoices i JOIN customers c ON c.id=i.customer_id' . $whereSql);
        $count->execute($args);
        $pagination = InvoicePagination::fromQuery($query, (int)$count->fetchColumn());
        $sql = 'SELECT i.id,i.doc_type,i.number,i.state,i.grand_total,i.created_at,c.name customer_name FROM invoices i JOIN customers c ON c.id=i.customer_id'
            . $whereSql . ' ORDER BY i.id DESC LIMIT ' . $pagination['perPage'] . ' OFFSET ' . $pagination['offset'];
        $st = $this->db->prepare($sql);
        $st->execute($args);
        $rows = $st->fetchAll();
        return compact('state', 'q', 'rows') + $pagination;
    }

    public function invoice(array $query): array
    {
        $id = (int)($query['id'] ?? 0);
        $st = $this->db->prepare('SELECT i.*,c.name customer_name,c.mobile customer_mobile,c.national_id customer_national_id,c.address customer_address FROM invoices i JOIN customers c ON c.id=i.customer_id WHERE i.id=?' . ($this->isAdmin ? '' : ' AND i.owner_user_id=?'));
        $st->execute($this->isAdmin ? [$id] : [$id,$this->actorUserId]); $inv = $st->fetch();
        if (!$inv) return compact('id', 'inv') + ['items' => [], 'status' => [], 'customerCredit' => 0, 'snap' => [], 'payments' => [], 'template' => 'classic', 'templateClass' => 'tpl-classic', 'docLabel' => ''];
        $customerSnap = json_decode((string)($inv['customer_snapshot'] ?? ''), true) ?: [];
        $it = $this->db->prepare('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order,id'); $it->execute([$id]); $items = $it->fetchAll();
        $status = $this->service->status($id);
        $customerCredit = ($inv['state'] === 'issued' && $inv['doc_type'] === 'INV') ? $this->service->creditBalance((int)$inv['customer_id']) : 0;
        $snap = json_decode((string)$inv['seller_snapshot'], true) ?: ($this->config['seller'] ?? []);
        $p = $this->db->prepare('SELECT p.id,p.amount,p.method,p.tracking_code,p.created_at,COALESCE(SUM(pa.amount),0) allocated FROM payments p LEFT JOIN payment_allocations pa ON pa.payment_id=p.id WHERE p.invoice_id=? GROUP BY p.id ORDER BY p.id');
        $p->execute([$id]); $payments = $p->fetchAll();
        $template = (string)($query['template'] ?? 'classic');
        if (!in_array($template, ['classic', 'modern', 'minimal'], true)) $template = 'classic';
        $templateClass = ['classic' => 'tpl-classic', 'modern' => 'tpl-modern', 'minimal' => 'tpl-minimal'][$template];
        $docLabel = $inv['doc_type'] === 'PRO' ? 'پیش‌فاکتور' : ($inv['doc_type'] === 'OFF' ? 'فاکتور غیررسمی' : 'فاکتور رسمی');
        return compact('id', 'inv', 'customerSnap', 'items', 'status', 'customerCredit', 'snap', 'payments', 'template', 'templateClass', 'docLabel');
    }
}
