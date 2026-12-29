<?php
declare(strict_types=1);

/** Streams the issued invoice report as an Excel-compatible UTF-8 CSV file. */
final class InvoiceReportCsvExporter
{
    public function __construct(private PDO $db, private int $actorUserId = 0, private bool $isAdmin = false) {}

    /** Prefixes formula-leading text so spreadsheet applications treat it as text. */
    public static function safeTextCell(mixed $value): string
    {
        $text = (string)$value;
        return preg_match('/^[=+@\\-]/', $text) === 1 ? "'" . $text : $text;
    }

    public function export(string $rangeStart, string $rangeEnd, string $reportFrom, string $reportTo): never
    {
        $sql = "SELECT i.number,i.doc_type,i.state,i.issued_at,c.name customer_name,i.grand_total,
            COALESCE((SELECT SUM(pa.amount) FROM payment_allocations pa WHERE pa.invoice_id=i.id),0)
            + COALESCE((SELECT SUM(ca.amount) FROM credit_allocations ca WHERE ca.invoice_id=i.id),0) settled
            FROM invoices i JOIN customers c ON c.id=i.customer_id
            WHERE i.state='issued' AND i.doc_type IN ('INV','OFF') AND i.issued_at>=? AND i.issued_at<?' . ($this->isAdmin ? '' : ' AND i.owner_user_id=?') . '
            ORDER BY i.issued_at DESC,i.id DESC";
        $statement = $this->db->prepare($sql);
        $statement->execute($this->isAdmin ? [$rangeStart, $rangeEnd] : [$rangeStart, $rangeEnd, $this->actorUserId]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="invoice-report-' . $reportFrom . '-' . $reportTo . '.csv"');
        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new RuntimeException('امکان ایجاد خروجی CSV وجود ندارد.');
        }

        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['شماره سند','نوع','وضعیت','تاریخ صدور','مشتری','مبلغ کل (تومان)','تسویه‌شده (تومان)','مانده (تومان)'], ',', '"', '');
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $settled = (int)$row['settled'];
            fputcsv($output, [
                self::safeTextCell($row['number'] ?? ''),
                $row['doc_type'] === 'OFF' ? 'غیررسمی' : 'رسمی',
                'صادرشده',
                $row['issued_at'],
                self::safeTextCell($row['customer_name'] ?? ''),
                (int)$row['grand_total'],
                $settled,
                max(0, (int)$row['grand_total'] - $settled),
            ], ',', '"', '');
        }
        fclose($output);
        exit;
    }
}
