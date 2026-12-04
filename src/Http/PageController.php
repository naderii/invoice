<?php
declare(strict_types=1);

/** Builds the GET page context and delegates read-only data loading. */
final class InvoicePageController
{
    public function __construct(private InvoicePageDataLoader $dataLoader) {}

    public function prepare(array $query): array
    {
        $page = (string)($query['page'] ?? 'home');
        $timezone = new DateTimeZone('Asia/Tehran');
        $today = (new DateTimeImmutable('today', $timezone))->format('Y-m-d');
        $monthStart = (new DateTimeImmutable('first day of this month', $timezone))->format('Y-m-d');
        $from = (string)($query['from'] ?? $monthStart);
        $to = (string)($query['to'] ?? $today);
        $validDate = static function (string $value): bool {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            return $date !== false && $date->format('Y-m-d') === $value;
        };
        if (!$validDate($from)) $from = $monthStart;
        if (!$validDate($to)) $to = $today;
        if ($from > $to) [$from, $to] = [$to, $from];
        $rangeStart = $from . ' 00:00:00';
        $rangeEnd = (new DateTimeImmutable($to, $timezone))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        return [
            'page' => $page,
            'reportFrom' => $from,
            'reportTo' => $to,
            'rangeStart' => $rangeStart,
            'rangeEnd' => $rangeEnd,
        ];
    }

    public function load(array $context, array $query): array
    {
        return $this->dataLoader->load(
            (string)$context['page'],
            $query,
            (string)$context['rangeStart'],
            (string)$context['rangeEnd']
        );
    }
}
