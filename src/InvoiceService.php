<?php
declare(strict_types=1);

namespace Invoice;

use PDO;
use PDOException;

/** Transactional invoice, payment and customer-credit operations. */
final class InvoiceService
{
    public function __construct(private PDO $db, private ?int $actorUserId = null, private array $sellerSnapshot = [])
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    /** Retry only transactions that the database explicitly reports as deadlocked or timed out.
     * The callback must contain database work only; all financial writes remain inside one transaction.
     */
    private function tx(callable $fn): mixed
    {
        $maxAttempts = 3;
        for ($attempt = 1; ; $attempt++) {
            $this->db->beginTransaction();
            try {
                $result = $fn();
                $this->db->commit();
                return $result;
            } catch (\Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                if (!$this->isRetryableTransactionError($e) || $attempt >= $maxAttempts) {
                    throw $e;
                }
                // Small bounded jitter prevents synchronized requests from repeatedly colliding.
                usleep((50_000 * $attempt) + random_int(0, 25_000));
            }
        }
    }

    private function isRetryableTransactionError(\Throwable $error): bool
    {
        if (!$error instanceof PDOException) {
            return false;
        }
        $sqlState = (string)($error->errorInfo[0] ?? $error->getCode());
        $driverCode = (int)($error->errorInfo[1] ?? 0);
        return $sqlState === '40001' || in_array($driverCode, [1205, 1213], true);
    }

    private function normalizeMethod(string $method): string
    {
        $allowed = ['cash','pos','bank_transfer','other'];
        if (!in_array($method, $allowed, true)) throw new InvoiceValidationException('روش پرداخت یا بازپرداخت نامعتبر است.');
        return $method;
    }

    private static function textLength(string $value): int
    {
        if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
        $count = preg_match_all('/./us', $value, $matches);
        return $count === false ? strlen($value) : $count;
    }

    private function validateReason(string $reason, string $label = 'دلیل'): string
    {
        $reason = trim($reason);
        if (self::textLength($reason) > 500) {
            throw new InvoiceValidationException($label . ' نمی‌تواند بیشتر از ۵۰۰ نویسه باشد.');
        }
        return $reason;
    }

    private function validateIdempotencyKey(?string $key): string
    {
        if ($key === null || strlen($key) < 8 || strlen($key) > 80 || !preg_match('/^[A-Za-z0-9._:-]+$/', $key)) {
            throw new InvoiceValidationException('شناسه یکتای عملیات مالی (۸ تا ۸۰ نویسه) الزامی است.');
        }
        return $key;
    }

    private function claimFinancialRequest(string $key, string $action, int $entityId, int $amount): void
    {
        try {
            $this->db->prepare('INSERT INTO financial_requests (idempotency_key,action,entity_id,amount,created_at) VALUES (?,?,?,?,?)')
                ->execute([$key,$action,$entityId,$amount,$this->now()]);
        } catch (PDOException $e) {
            if (($e->errorInfo[0] ?? $e->getCode()) === '23000') {
                throw new InvoiceValidationException('این عملیات مالی قبلاً با همین شناسه یکتا ثبت یا پردازش شده است.');
            }
            throw $e;
        }
    }

    private function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran')))->format('Y-m-d H:i:s');
    }

    private function audit(string $action, string $entity, int $entityId, array $detail = []): void
    {
        $this->db->prepare('INSERT INTO audit_logs (actor_user_id,action,entity,entity_id,detail,created_at) VALUES (?,?,?,?,?,?)')
            ->execute([$this->actorUserId, $action, $entity, $entityId, json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $this->now()]);
    }

    private function lockInvoice(int $id): array
    {
        $st = $this->db->prepare('SELECT * FROM invoices WHERE id=? FOR UPDATE');
        $st->execute([$id]); $row = $st->fetch();
        if (!$row) throw new InvoiceValidationException('فاکتور پیدا نشد.');
        if ($this->actorUserId !== null && $this->actorUserId > 0) {
            $role = $this->db->prepare('SELECT role FROM users WHERE id=? AND is_active=1 LIMIT 1');
            $role->execute([$this->actorUserId]);
            $currentRole = (string)($role->fetchColumn() ?: '');
            if ($currentRole !== 'admin' && (int)($row['owner_user_id'] ?? 0) !== $this->actorUserId) {
                throw new InvoiceValidationException('شما اجازه دسترسی به فاکتور کاربر دیگری را ندارید.');
            }
        }
        return $row;
    }

    /** Lock an existing customer. Inactive customers remain valid for historical financial operations. */
    private function lockCustomer(int $id, bool $requireActive = false): void
    {
        $st = $this->db->prepare('SELECT id,is_active FROM customers WHERE id=? FOR UPDATE');
        $st->execute([$id]);
        $customer = $st->fetch();
        if (!$customer || ($requireActive && (int)$customer['is_active'] !== 1)) {
            throw new InvoiceValidationException($requireActive
                ? 'مشتری پیدا نشد یا غیرفعال است.'
                : 'مشتری پیدا نشد.');
        }
    }

    private function sum(string $sql, array $params = []): int
    {
        $st = $this->db->prepare($sql); $st->execute($params);
        return Money::toInt((string)($st->fetchColumn() ?: '0'));
    }

    private function paidOnInvoice(int $invoiceId): int
    {
        $v = $this->sum('SELECT COALESCE(SUM(amount),0) FROM payment_allocations WHERE invoice_id=?', [$invoiceId]);
        if ($v < 0 || $v > Money::MAX_AMOUNT) throw new InvoiceValidationException('جمع تخصیص پرداخت فاکتور نامعتبر یا بیش از سقف مجاز است.');
        return $v;
    }

    private function creditUsedOnInvoice(int $invoiceId): int
    {
        $v = $this->sum('SELECT COALESCE(SUM(amount),0) FROM credit_allocations WHERE invoice_id=?', [$invoiceId]);
        if ($v < 0 || $v > Money::MAX_AMOUNT) throw new InvoiceValidationException('جمع اعتبار مصرف‌شده نامعتبر یا بیش از سقف مجاز است.');
        return $v;
    }

    public function creditBalance(int $customerId): int
    {
        $v = $this->sum('SELECT COALESCE(SUM(amount),0) FROM credit_ledger WHERE customer_id=?', [$customerId]);
        if ($v < 0 || $v > Money::MAX_AMOUNT) throw new InvoiceValidationException('مانده اعتبار مشتری منفی یا بیش از سقف مجاز است؛ عملیات مالی متوقف شد.');
        return $v;
    }

    /** Available balance of one original credit lot, including linked adjustments. */
    private function creditLotBalance(int $creditEntryId): int
    {
        $v = $this->sum(
            'SELECT COALESCE(SUM(amount),0) FROM credit_ledger WHERE id=? OR source_credit_id=?',
            [$creditEntryId, $creditEntryId]
        );
        if ($v < 0 || $v > Money::MAX_AMOUNT) throw new InvoiceValidationException('مانده منبع اعتبار منفی یا بیش از سقف مجاز شده است.');
        return $v;
    }

    /** Consume credit from oldest available credit lots; must be called with customer row locked. */
    private function consumeCreditLots(int $customerId, int $invoiceId, int $amount): void
    {
        $st = $this->db->prepare("SELECT id FROM credit_ledger WHERE customer_id=? AND source_credit_id IS NULL AND amount>0 ORDER BY created_at,id FOR UPDATE");
        $st->execute([$customerId]);
        $left = $amount;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $entryId) {
            $entryId = (int)$entryId;
            $available = $this->creditLotBalance($entryId);
            if ($available <= 0) continue;
            $take = min($left, $available);
            $this->db->prepare("INSERT INTO credit_ledger (customer_id,amount,reason,invoice_id,source_credit_id,created_at) VALUES (?,?, 'apply_to_invoice',?,?,?)")
                ->execute([$customerId, -$take, $invoiceId, $entryId, $this->now()]);
            $this->db->prepare('INSERT INTO credit_allocations (credit_entry_id,invoice_id,amount,created_at) VALUES (?,?,?,?)')
                ->execute([$entryId, $invoiceId, $take, $this->now()]);
            $left -= $take;
            if ($left === 0) break;
        }
        if ($left !== 0) throw new InvoiceValidationException('اعتبار کافی برای تسویه وجود ندارد.');
    }

    private function insertItems(int $invoiceId, array $inputLines, array $calc): void
    {
        $ins = $this->db->prepare('INSERT INTO invoice_items (invoice_id,sort_order,description,quantity_milli,unit_price,gross,line_discount,net,global_discount_share,final,taxable,tax_rate_bp,tax,total) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($calc['lines'] as $i => $r) {
            $ins->execute([$invoiceId,$i,$r['description'],$r['quantity_milli'],$r['unit_price'],$r['gross'],$r['line_discount'],$r['net'],$r['global_discount_share'],$r['final'],$r['taxable']?1:0,$r['tax_rate_bp'],$r['tax'],$r['total']]);
        }
    }

    public function createDraft(int $customerId, array $lines, int $globalDiscount = 0, int $extraCost = 0, string $type = 'INV', ?string $notes = null): int
    {
        if (!in_array($type, ['INV','PRO','OFF'], true)) throw new InvoiceValidationException('نوع سند نامعتبر است.');
        // Unofficial documents must never carry tax, even when created through the API.
        $calculator = new InvoiceCalculator();
        $lines = $calculator->normalizeLinesForDocumentType($lines, $type);
        $calc = $calculator->calculate($lines, $globalDiscount, $extraCost);
        return $this->tx(function () use ($customerId,$lines,$calc,$type,$notes) {
            $this->lockCustomer($customerId, true);
            $st = $this->db->prepare('SELECT id,name,mobile,national_id,email,address,postal_code,customer_type,company_name,registration_number,economic_code,contact_person FROM customers WHERE id=?');
            $st->execute([$customerId]); $customer = $st->fetch();
            $snapshot = json_encode($customer, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $t = $calc['totals'];
            $ownerId = $this->actorUserId;
            if ($ownerId === null || $ownerId < 1) {
                $ownerId = (int)($this->db->query("SELECT id FROM users WHERE role='admin' AND is_active=1 ORDER BY id LIMIT 1")->fetchColumn() ?: 0);
            }
            if ($ownerId < 1) throw new InvoiceValidationException('برای ثبت فاکتور، مالک کاربری معتبر پیدا نشد.');
            $this->db->prepare('INSERT INTO invoices (owner_user_id,doc_type,customer_id,customer_snapshot,seller_snapshot,global_discount,extra_cost,sum_net,sum_after_discount,sum_tax,grand_total,notes,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$ownerId,$type,$customerId,$snapshot,$this->sellerSnapshot ? json_encode($this->sellerSnapshot, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR) : null,$t['global_discount'],$t['extra_cost'],$t['sum_net'],$t['sum_after_discount'],$t['sum_tax'],$t['grand_total'],$notes,$this->now()]);
            $id = (int)$this->db->lastInsertId();
            $this->insertItems($id,$lines,$calc);
            $this->audit('create_draft','invoice',$id,['doc_type'=>$type,'grand_total'=>$t['grand_total']]);
            return $id;
        });
    }

    public function updateDraft(int $id, array $lines, int $globalDiscount = 0, int $extraCost = 0, ?string $notes = null): void
    {
        $this->tx(function () use ($id,$lines,$globalDiscount,$extraCost,$notes) {
            $inv = $this->lockInvoice($id);
            if ($inv['state'] !== 'draft') throw new InvoiceValidationException('فقط پیش‌نویس قابل ویرایش است.');
            // Enforce document invariants in the domain layer, not only in the browser form.
            $calculator = new InvoiceCalculator();
            $lines = $calculator->normalizeLinesForDocumentType($lines, (string)$inv['doc_type']);
            $calc = $calculator->calculate($lines,$globalDiscount,$extraCost);
            $t = $calc['totals'];
            $this->db->prepare('UPDATE invoices SET global_discount=?,extra_cost=?,sum_net=?,sum_after_discount=?,sum_tax=?,grand_total=?,notes=?,updated_at=? WHERE id=?')
                ->execute([$t['global_discount'],$t['extra_cost'],$t['sum_net'],$t['sum_after_discount'],$t['sum_tax'],$t['grand_total'],$notes,$this->now(),$id]);
            $this->db->prepare('DELETE FROM invoice_items WHERE invoice_id=?')->execute([$id]);
            $this->insertItems($id,$lines,$calc);
            $this->audit('update_draft','invoice',$id,['grand_total'=>$t['grand_total']]);
        });
    }

    public function deleteDraft(int $id): void
    {
        $this->tx(function () use ($id) {
            $inv = $this->lockInvoice($id);
            if ($inv['state'] !== 'draft') throw new InvoiceValidationException('فقط پیش‌نویس قابل حذف است.');
            $this->db->prepare('DELETE FROM invoices WHERE id=?')->execute([$id]);
            $this->audit('delete_draft','invoice',$id);
        });
    }

    /** Convert an issued proforma into a new INV draft. The PRO number is preserved. */
    public function convertProformaToInvoice(int $proformaId): int
    {
        return $this->tx(function () use ($proformaId) {
            $pro = $this->lockInvoice($proformaId);
            if ($pro['doc_type'] !== 'PRO' || $pro['state'] !== 'issued') {
                throw new InvoiceValidationException('فقط پیش‌فاکتور صادرشده قابل تبدیل است.');
            }
            $exists=$this->db->prepare('SELECT id FROM invoices WHERE source_proforma_id=?'); $exists->execute([$proformaId]);
            if ($exists->fetchColumn()) throw new InvoiceValidationException('این پیش‌فاکتور قبلاً به فاکتور تبدیل شده است.');
            $st = $this->db->prepare('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order,id');
            $st->execute([$proformaId]);
            $items = $st->fetchAll();
            $lines = [];
            foreach ($items as $item) {
                $whole = intdiv((int)$item['quantity_milli'], 1000);
                $fraction = (int)$item['quantity_milli'] % 1000;
                $quantity = $fraction === 0 ? (string)$whole : rtrim($whole . '.' . str_pad((string)$fraction, 3, '0', STR_PAD_LEFT), '0');
                $lines[] = [
                    'description' => $item['description'],
                    'quantity' => $quantity,
                    'unit_price' => (int)$item['unit_price'],
                    'line_discount' => (int)$item['line_discount'],
                    'taxable' => (bool)$item['taxable'],
                    'tax_rate_bp' => (int)$item['tax_rate_bp'],
                ];
            }
            $calc = (new InvoiceCalculator())->calculate($lines, (int)$pro['global_discount'], (int)$pro['extra_cost']);
            $t = $calc['totals'];
            $this->db->prepare("INSERT INTO invoices (owner_user_id,doc_type,customer_id,source_proforma_id,customer_snapshot,seller_snapshot,state,global_discount,extra_cost,sum_net,sum_after_discount,sum_tax,grand_total,notes,created_at) VALUES (?,'INV',?,?,?,?,'draft',?,?,?,?,?,?,?,?)")
                ->execute([$pro['owner_user_id'],$pro['customer_id'],$proformaId,$pro['customer_snapshot'],$pro['seller_snapshot'],$t['global_discount'],$t['extra_cost'],$t['sum_net'],$t['sum_after_discount'],$t['sum_tax'],$t['grand_total'],$pro['notes'],$this->now()]);
            $newId = (int)$this->db->lastInsertId();
            $this->insertItems($newId,$lines,$calc);
            $this->audit('convert_proforma','invoice',$newId,['source_proforma_id'=>$proformaId,'source_number'=>$pro['number']]);
            return $newId;
        });
    }

    public function issue(int $id): string
    {
        return $this->tx(function () use ($id) {
            $inv = $this->lockInvoice($id);
            if ($inv['state'] !== 'draft') throw new InvoiceValidationException('فقط پیش‌نویس قابل صدور است.');
            $year = DocumentNumber::jalaliYear(new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran')));
            $this->db->prepare('INSERT IGNORE INTO invoice_sequences (doc_type,jalali_year,last_seq) VALUES (?,?,0)')->execute([$inv['doc_type'],$year]);
            $st = $this->db->prepare('SELECT last_seq FROM invoice_sequences WHERE doc_type=? AND jalali_year=? FOR UPDATE');
            $st->execute([$inv['doc_type'],$year]); $seq = (int)$st->fetchColumn()+1;
            if ($seq > 999999) throw new InvoiceValidationException('ظرفیت شماره‌گذاری این سال تکمیل شده است.');
            $this->db->prepare('UPDATE invoice_sequences SET last_seq=? WHERE doc_type=? AND jalali_year=?')->execute([$seq,$inv['doc_type'],$year]);
            $number = DocumentNumber::format($inv['doc_type'],$year,$seq);
            $this->db->prepare("UPDATE invoices SET state='issued',number=?,issued_at=? WHERE id=?")->execute([$number,$this->now(),$id]);
            $this->audit('issue','invoice',$id,['number'=>$number]);
            return $number;
        });
    }

    /** Full received amount is recorded; only allocated part settles invoice, excess becomes a traceable credit lot. */
    public function pay(int $id, int $amount, string $method = 'cash', ?string $trackingCode = null, ?string $idempotencyKey = null): array
    {
        $amount = Money::parseAmount($amount,'مبلغ دریافتی');
        $method = $this->normalizeMethod($method);
        if ($trackingCode !== null && strlen($trackingCode) > 100) throw new InvoiceValidationException('شماره پیگیری بیش از حد طولانی است.');
        if ($amount <= 0) throw new InvoiceValidationException('مبلغ پرداخت باید بیشتر از صفر باشد.');
        $idempotencyKey = $this->validateIdempotencyKey($idempotencyKey);
        return $this->tx(function () use ($id,$amount,$method,$trackingCode,$idempotencyKey) {
            $inv = $this->lockInvoice($id);
            if ($inv['state']!=='issued' || $inv['doc_type']!=='INV') throw new InvoiceValidationException('فقط فاکتور صادرشده قابل پرداخت است.');
            $this->lockCustomer((int)$inv['customer_id']);
            $this->claimFinancialRequest($idempotencyKey,'pay',$id,$amount);
            $remaining = PaymentStatus::remaining((int)$inv['grand_total'],$this->paidOnInvoice($id),$this->creditUsedOnInvoice($id));
            $allocated = min($remaining,$amount); $excess = $amount-$allocated;
            try {
                $this->db->prepare('INSERT INTO payments (customer_id,invoice_id,amount,method,tracking_code,idempotency_key,created_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$inv['customer_id'],$id,$amount,$method,$trackingCode,$idempotencyKey,$this->now()]);
            } catch (PDOException $e) {
                if (($e->errorInfo[0] ?? $e->getCode()) === '23000') throw new InvoiceValidationException('این درخواست پرداخت قبلاً ثبت شده است.');
                throw $e;
            }
            $paymentId=(int)$this->db->lastInsertId();
            if ($allocated>0) $this->db->prepare("INSERT INTO payment_allocations (payment_id,invoice_id,amount,operation,created_at) VALUES (?,?,?,'allocate',?)")
                ->execute([$paymentId,$id,$allocated,$this->now()]);
            if ($excess>0) $this->db->prepare("INSERT INTO credit_ledger (customer_id,amount,reason,invoice_id,payment_id,created_at) VALUES (?,?,'overpayment',?,?,?)")
                ->execute([$inv['customer_id'],$excess,$id,$paymentId,$this->now()]);
            $this->creditBalance((int)$inv['customer_id']);
            $this->audit('pay','invoice',$id,['payment_id'=>$paymentId,'received'=>$amount,'allocated'=>$allocated,'credit_added'=>$excess]);
            return ['payment_id'=>$paymentId,'received'=>$amount,'allocated'=>$allocated,'credit_added'=>$excess,'remaining'=>$remaining-$allocated];
        });
    }

    public function applyCredit(int $id, int $amount, ?string $idempotencyKey = null): void
    {
        $amount=Money::parseAmount($amount,'مبلغ اعتبار');
        $idempotencyKey=$this->validateIdempotencyKey($idempotencyKey);
        if ($amount<=0) throw new InvoiceValidationException('مبلغ اعتبار باید بیشتر از صفر باشد.');
        $this->tx(function () use ($id,$amount,$idempotencyKey) {
            $inv=$this->lockInvoice($id);
            if ($inv['state']!=='issued'||$inv['doc_type']!=='INV') throw new InvoiceValidationException('فاکتور قابل تسویه نیست.');
            $this->lockCustomer((int)$inv['customer_id']);
            $remaining=PaymentStatus::remaining((int)$inv['grand_total'],$this->paidOnInvoice($id),$this->creditUsedOnInvoice($id));
            if ($amount>$remaining) throw new InvoiceValidationException('اعتبار انتخابی از مانده فاکتور بیشتر است.');
            if ($amount>$this->creditBalance((int)$inv['customer_id'])) throw new InvoiceValidationException('اعتبار مشتری کافی نیست.');
            $this->claimFinancialRequest($idempotencyKey,'apply_credit',$id,$amount);
            $this->consumeCreditLots((int)$inv['customer_id'],$id,$amount);
            $this->audit('apply_credit','invoice',$id,['amount'=>$amount]);
        });
    }

    /** Replace already-applied customer credit with a new cash/card payment. This releases the original credit source lot. */
    public function replaceCreditWithPayment(int $invoiceId, int $amount, string $method='cash', ?string $trackingCode=null, ?string $idempotencyKey=null): int
    {
        $amount=Money::parseAmount($amount,'مبلغ جایگزینی اعتبار');
        $method=$this->normalizeMethod($method);
        $idempotencyKey=$this->validateIdempotencyKey($idempotencyKey);
        if ($trackingCode !== null && strlen($trackingCode)>100) throw new InvoiceValidationException('شماره پیگیری بیش از حد طولانی است.');
        if ($amount<=0) throw new InvoiceValidationException('مبلغ جایگزینی باید بیشتر از صفر باشد.');
        return $this->tx(function () use ($invoiceId,$amount,$method,$trackingCode,$idempotencyKey) {
            $inv=$this->lockInvoice($invoiceId);
            if ($inv['state']!=='issued'||$inv['doc_type']!=='INV') throw new InvoiceValidationException('فقط فاکتور صادرشده قابل تسویه است.');
            $this->lockCustomer((int)$inv['customer_id']);
            if ($amount>$this->creditUsedOnInvoice($invoiceId)) throw new InvoiceValidationException('مبلغ جایگزینی از اعتبار مصرف‌شده در این فاکتور بیشتر است.');
            $this->claimFinancialRequest($idempotencyKey,'replace_credit',$invoiceId,$amount);

            $left=$amount;
            $st=$this->db->prepare('SELECT credit_entry_id,SUM(amount) AS used FROM credit_allocations WHERE invoice_id=? GROUP BY credit_entry_id HAVING SUM(amount)>0 ORDER BY credit_entry_id');
            $st->execute([$invoiceId]);
            foreach ($st->fetchAll() as $row) {
                $source=(int)$row['credit_entry_id']; $used=(int)$row['used'];
                $release=min($left,$used);
                if ($release<=0) continue;
                $this->db->prepare("INSERT INTO credit_ledger (customer_id,amount,reason,invoice_id,source_credit_id,created_at) VALUES (?,?,'credit_replacement',?,?,?)")
                    ->execute([$inv['customer_id'],$release,$invoiceId,$source,$this->now()]);
                $this->db->prepare('INSERT INTO credit_allocations (credit_entry_id,invoice_id,amount,created_at) VALUES (?,?,?,?)')
                    ->execute([$source,$invoiceId,-$release,$this->now()]);
                $left-=$release;
                if ($left===0) break;
            }
            if ($left!==0) throw new InvoiceValidationException('آزادسازی اعتبار برای جایگزینی کامل نشد.');

            try {
                $this->db->prepare('INSERT INTO payments (customer_id,invoice_id,amount,method,tracking_code,idempotency_key,created_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$inv['customer_id'],$invoiceId,$amount,$method,$trackingCode,$idempotencyKey,$this->now()]);
            } catch (PDOException $e) {
                if (($e->errorInfo[0] ?? $e->getCode())==='23000') throw new InvoiceValidationException('این درخواست مالی قبلاً ثبت شده است.');
                throw $e;
            }
            $paymentId=(int)$this->db->lastInsertId();
            $this->db->prepare("INSERT INTO payment_allocations (payment_id,invoice_id,amount,operation,created_at) VALUES (?,?,?,'allocate',?)")
                ->execute([$paymentId,$invoiceId,$amount,$this->now()]);
            $this->creditBalance((int)$inv['customer_id']);
            $this->audit('replace_credit_with_payment','invoice',$invoiceId,['payment_id'=>$paymentId,'amount'=>$amount]);
            return $paymentId;
        });
    }

    /**
     * Cancel invoice. $settlements = [payment_id => ['refund'=>int,'credit'=>int]].
     * Each active allocation must be settled exactly; mixed cash refund + customer credit is supported.
     */
    public function cancel(int $id, string $reason, array $settlements = [], ?string $idempotencyKey = null): void
    {
        $reason = $this->validateReason($reason, 'دلیل ابطال');
        if ($reason === '') throw new InvoiceValidationException('دلیل ابطال الزامی است.');
        // Cancellation is a financial operation: require a stable request key so a browser
        // retry or double-submit cannot create a second settlement attempt.
        $idempotencyKey = $this->validateIdempotencyKey($idempotencyKey);
        $this->tx(function () use ($id,$reason,$settlements,$idempotencyKey) {
            $inv=$this->lockInvoice($id);
            $this->claimFinancialRequest($idempotencyKey, 'cancel_invoice', $id, 0);
            if ($inv['state']!=='issued') throw new InvoiceValidationException('فقط فاکتور صادرشده قابل ابطال است.');
            $this->lockCustomer((int)$inv['customer_id']);
            $usedBeforeCancel=$this->creditUsedOnInvoice($id);

            $st=$this->db->prepare('SELECT payment_id,SUM(amount) AS allocated FROM payment_allocations WHERE invoice_id=? GROUP BY payment_id HAVING SUM(amount)>0');
            $st->execute([$id]); $paymentRows=$st->fetchAll();
            $expectedIds=[];
            foreach ($paymentRows as $row) {
                $pid=(int)$row['payment_id']; $allocated=(int)$row['allocated']; $expectedIds[]=$pid;
                $lockPay=$this->db->prepare('SELECT id FROM payments WHERE id=? FOR UPDATE'); $lockPay->execute([$pid]);
                if (!$lockPay->fetchColumn()) throw new InvoiceValidationException('رکورد پرداخت مرتبط پیدا نشد.');
                $choice=$settlements[$pid]??$settlements[(string)$pid]??null;
                if (!is_array($choice)) throw new InvoiceValidationException("تعیین تکلیف پرداخت شماره $pid الزامی است.");
                $refund=Money::parseAmount($choice['refund']??0,'مبلغ بازپرداخت');
                $credit=Money::parseAmount($choice['credit']??0,'مبلغ تبدیل به اعتبار');
                if ($refund+$credit!==$allocated) throw new InvoiceValidationException("مجموع بازپرداخت و اعتبار پرداخت $pid باید دقیقاً برابر مبلغ تخصیص‌یافته باشد.");
                $this->db->prepare("INSERT INTO payment_allocations (payment_id,invoice_id,amount,operation,created_at) VALUES (?,?,?,'release',?)")
                    ->execute([$pid,$id,-$allocated,$this->now()]);
                if ($refund>0) {
                    $this->db->prepare('INSERT INTO refunds (customer_id,payment_id,invoice_id,amount,method,reason,created_at) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$inv['customer_id'],$pid,$id,$refund,$this->normalizeMethod((string)($choice['method']??'bank_transfer')),$reason,$this->now()]);
                }
                if ($credit>0) {
                    $this->db->prepare("INSERT INTO credit_ledger (customer_id,amount,reason,invoice_id,payment_id,created_at) VALUES (?,?,'cancel_to_credit',?,?,?)")
                        ->execute([$inv['customer_id'],$credit,$id,$pid,$this->now()]);
                }
            }
            foreach ($settlements as $pid=>$choice) {
                if (!is_array($choice) || !in_array((int)$pid,$expectedIds,true)) {
                    throw new InvoiceValidationException('اطلاعات تعیین تکلیف پرداخت نامعتبر یا مربوط به فاکتور دیگری است.');
                }
            }

            // Release every credit lot consumed by this invoice, preserving the original source lot.
            $cs=$this->db->prepare('SELECT credit_entry_id,SUM(amount) AS used FROM credit_allocations WHERE invoice_id=? GROUP BY credit_entry_id HAVING SUM(amount)>0');
            $cs->execute([$id]);
            foreach ($cs->fetchAll() as $row) {
                $source=(int)$row['credit_entry_id']; $used=(int)$row['used'];
                $this->db->prepare("INSERT INTO credit_ledger (customer_id,amount,reason,invoice_id,source_credit_id,created_at) VALUES (?,?,'cancel_return_credit',?,?,?)")
                    ->execute([$inv['customer_id'],$used,$id,$source,$this->now()]);
                $this->db->prepare('INSERT INTO credit_allocations (credit_entry_id,invoice_id,amount,created_at) VALUES (?,?,?,?)')
                    ->execute([$source,$id,-$used,$this->now()]);
            }
            $this->creditBalance((int)$inv['customer_id']);
            $this->db->prepare("UPDATE invoices SET state='cancelled',cancelled_at=?,cancellation_reason=? WHERE id=?")
                ->execute([$this->now(),$reason,$id]);
            $this->audit('cancel','invoice',$id,['reason'=>$reason,'settlements'=>$settlements,'credit_returned'=>$usedBeforeCancel]);
        });
    }

    /** Refund customer credit in cash/bank; oldest credit lots are consumed first. */
    public function refundCredit(int $customerId, int $amount, string $method='bank_transfer', string $reason='', ?string $idempotencyKey=null): void
    {
        $amount=Money::parseAmount($amount,'مبلغ بازپرداخت');
        $idempotencyKey=$this->validateIdempotencyKey($idempotencyKey);
        $method=$this->normalizeMethod($method);
        $reason=$this->validateReason($reason, 'شرح بازپرداخت');
        if ($amount<=0) throw new InvoiceValidationException('مبلغ بازپرداخت باید بیشتر از صفر باشد.');
        $this->tx(function () use ($customerId,$amount,$method,$reason,$idempotencyKey) {
            $this->lockCustomer($customerId);
            if ($amount>$this->creditBalance($customerId)) throw new InvoiceValidationException('مبلغ بازپرداخت از اعتبار موجود بیشتر است.');
            $this->claimFinancialRequest($idempotencyKey,'refund_credit',$customerId,$amount);
            $left=$amount;
            $st=$this->db->prepare('SELECT id FROM credit_ledger WHERE customer_id=? AND source_credit_id IS NULL AND amount>0 ORDER BY created_at,id FOR UPDATE');
            $st->execute([$customerId]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $entryId) {
                $entryId=(int)$entryId; $available=$this->creditLotBalance($entryId); if ($available<=0) continue;
                $take=min($left,$available);
                $this->db->prepare("INSERT INTO credit_ledger (customer_id,amount,reason,source_credit_id,created_at) VALUES (?,?,'refund',?,?)")
                    ->execute([$customerId,-$take,$entryId,$this->now()]);
                $left-=$take; if ($left===0) break;
            }
            if ($left!==0) throw new InvoiceValidationException('تخصیص اعتبار برای بازپرداخت کامل نشد.');
            $this->db->prepare('INSERT INTO refunds (customer_id,amount,method,reason,created_at) VALUES (?,?,?,?,?)')
                ->execute([$customerId,$amount,$method,$reason,$this->now()]);
            $this->audit('refund','customer',$customerId,['amount'=>$amount,'method'=>$method,'reason'=>$reason]);
        });
    }

    /** Reverse a payment only up to the amount still available in its invoice allocation and unspent credit lots. */
    public function reversePayment(int $paymentId, int $amount, string $method='bank_transfer', string $reason='', ?string $idempotencyKey=null): void
    {
        $amount=Money::parseAmount($amount,'مبلغ برگشت پرداخت');
        $idempotencyKey=$this->validateIdempotencyKey($idempotencyKey);
        $method=$this->normalizeMethod($method);
        $reason=$this->validateReason($reason, 'شرح برگشت پرداخت');
        if ($amount<=0) throw new InvoiceValidationException('مبلغ برگشت باید بیشتر از صفر باشد.');
        $this->tx(function () use ($paymentId,$amount,$method,$reason,$idempotencyKey) {
            // Preserve the global lock order used by pay/cancel: invoice -> customer -> payment.
            $peek=$this->db->prepare('SELECT invoice_id FROM payments WHERE id=?'); $peek->execute([$paymentId]);
            $originInvoice=$peek->fetchColumn();
            if ($originInvoice !== false && $originInvoice !== null) $this->lockInvoice((int)$originInvoice);
            $stCustomer=$this->db->prepare('SELECT customer_id FROM payments WHERE id=?'); $stCustomer->execute([$paymentId]);
            $customerValue=$stCustomer->fetchColumn();
            if (!$customerValue) throw new InvoiceValidationException('پرداخت پیدا نشد.');
            $customerId=(int)$customerValue; $this->lockCustomer($customerId);
            $st=$this->db->prepare('SELECT * FROM payments WHERE id=? FOR UPDATE'); $st->execute([$paymentId]); $payment=$st->fetch();
            if (!$payment) throw new InvoiceValidationException('پرداخت پیدا نشد.');
            $already=$this->sum('SELECT COALESCE(SUM(amount),0) FROM refunds WHERE payment_id=?',[$paymentId]);
            if ($already+$amount>(int)$payment['amount']) throw new InvoiceValidationException('مجموع برگشت‌ها از مبلغ پرداخت بیشتر می‌شود.');
            $this->claimFinancialRequest($idempotencyKey,'reverse_payment',$paymentId,$amount);

            // First reverse unspent credit lots originating from this payment.
            $left=$amount;
            $lots=$this->db->prepare('SELECT id FROM credit_ledger WHERE payment_id=? AND source_credit_id IS NULL AND amount>0 ORDER BY created_at,id FOR UPDATE');
            $lots->execute([$paymentId]);
            foreach ($lots->fetchAll(PDO::FETCH_COLUMN) as $entryId) {
                $entryId=(int)$entryId; $available=$this->creditLotBalance($entryId); if ($available<=0) continue;
                $take=min($left,$available);
                $this->db->prepare("INSERT INTO credit_ledger (customer_id,amount,reason,payment_id,source_credit_id,created_at) VALUES (?,?,'payment_reversal',?,?,?)")
                    ->execute([$customerId,-$take,$paymentId,$entryId,$this->now()]);
                $left-=$take; if ($left===0) break;
            }

            // Then release still-active invoice allocations from this payment.
            if ($left>0) {
                $a=$this->db->prepare('SELECT invoice_id,SUM(amount) AS allocated FROM payment_allocations WHERE payment_id=? GROUP BY invoice_id HAVING SUM(amount)>0');
                $a->execute([$paymentId]);
                foreach ($a->fetchAll() as $row) {
                    $allocated=(int)$row['allocated']; $take=min($left,$allocated);
                    $this->db->prepare("INSERT INTO payment_allocations (payment_id,invoice_id,amount,operation,created_at) VALUES (?,?,?,'reverse',?)")
                        ->execute([$paymentId,$row['invoice_id'],-$take,$this->now()]);
                    $left-=$take; if ($left===0) break;
                }
            }
            if ($left!==0) throw new InvoiceValidationException('بخشی از این پرداخت قبلاً به اعتبار مصرف‌شده یا عملیات دیگری تخصیص یافته و قابل برگشت نیست. ابتدا آن اعتبار را آزاد کنید.');
            $this->db->prepare('INSERT INTO refunds (customer_id,payment_id,invoice_id,amount,method,reason,created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$customerId,$paymentId,$payment['invoice_id'],$amount,$method,$reason,$this->now()]);
            $this->audit('reverse_payment','payment',$paymentId,['amount'=>$amount,'method'=>$method,'reason'=>$reason]);
        });
    }

    public function status(int $id): array
    {
        $inv = $this->lockInvoice($id);
        $paid=$this->paidOnInvoice($id); $used=$this->creditUsedOnInvoice($id);
        if ($inv['state']==='cancelled') return ['state'=>'cancelled','doc_type'=>$inv['doc_type'],'grand_total'=>(int)$inv['grand_total'],'remaining'=>0,'status'=>'cancelled','paid'=>0,'credit_used'=>0];
        return ['state'=>$inv['state'],'doc_type'=>$inv['doc_type'],'grand_total'=>(int)$inv['grand_total'],'remaining'=>PaymentStatus::remaining((int)$inv['grand_total'],$paid,$used),'status'=>PaymentStatus::status((int)$inv['grand_total'],$paid,$used),'paid'=>$paid,'credit_used'=>$used];
    }
}
