<?php
declare(strict_types=1);

use Invoice\InvoiceService;

/** Read-only query layer for page rendering. It never mutates application data. */
final class InvoicePageDataLoader
{
    private InvoiceCustomerPageQueries $customerQueries;
    private InvoiceCatalogPageQueries $catalogQueries;
    private InvoiceDashboardPageQueries $dashboardQueries;
    private InvoiceReportPageQueries $reportQueries;
    private InvoicePageQueries $invoiceQueries;
    private InvoiceUsersPageQueries $usersQueries;

    public function __construct(private PDO $db, private InvoiceService $service, private array $config = [], private array $companyProfile = [], private int $actorUserId = 0, private bool $isAdmin = false)
    {
        $this->customerQueries = new InvoiceCustomerPageQueries($db, $actorUserId, $isAdmin);
        $this->catalogQueries = new InvoiceCatalogPageQueries($db);
        $this->dashboardQueries = new InvoiceDashboardPageQueries($db, $actorUserId, $isAdmin);
        $this->reportQueries = new InvoiceReportPageQueries($db, $actorUserId, $isAdmin);
        $this->invoiceQueries = new InvoicePageQueries($db, $service, $config, $actorUserId, $isAdmin);
        $this->usersQueries = new InvoiceUsersPageQueries($db);
    }

    public function load(string $page, array $query, string $rangeStart, string $rangeEnd): array
    {
        return match ($page) {
            'home' => $this->dashboardQueries->home(),
            'reports' => $this->reportQueries->reports($rangeStart, $rangeEnd),
            'customers' => $this->customers($query),
            'catalog' => $this->catalog($query),
            'settings' => $this->settings(),
            'system' => $this->system(),
            'users' => $this->users(),
            'new' => $this->invoiceQueries->newInvoice(),
            'edit' => $this->invoiceQueries->editInvoice($query),
            'invoices' => $this->invoiceQueries->invoices($query),
            'invoice' => $this->invoiceQueries->invoice($query),
            default => [],
        };
    }

    private function customers(array $query): array
    {
        return $this->customerQueries->load($query);
    }

    private function catalog(array $query): array
    {
        return $this->catalogQueries->load($query);
    }

    private function settings(): array
    {
        return ['sp' => $this->companyProfile];
    }

    private function system(): array
    {
        require_once app_private_dir() . '/src/Sms/SmsSettings.php';
        return ['sms' => InvoiceSmsSettings::load($this->db, (array)($this->config['sms'] ?? []))];
    }

    private function users(): array
    {
        return $this->usersQueries->load();
    }


}
