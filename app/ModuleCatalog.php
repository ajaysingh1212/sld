<?php

namespace App;

class ModuleCatalog
{
    /** @return array<string, array<string, string>> */
    public static function menus(): array
    {
        return [
            'User management' => ['roles' => 'Roles', 'permissions' => 'Permissions', 'users' => 'Users', 'groups' => 'User groups', 'activity' => 'Activity'],
            'Activation' => ['activation' => 'Activation', 'activation-report' => 'Activation report'],
            'Parties' => ['party-groups' => 'Party groups', 'parties' => 'Parties'],
            'Items' => ['item-types' => 'Item types', 'items' => 'Items'],
            'Purchase' => ['purchase' => 'Purchase', 'smart-purchase' => 'Smart purchase', 'purchase-estimate' => 'Purchase estimate', 'purchase-return' => 'Purchase return', 'payout' => 'Payout'],
            'Sales' => ['sales-invoice' => 'Sales invoice', 'sales-return' => 'Sales return', 'credit-notes' => 'Credit notes', 'replacement' => 'Replacement', 'payment-in' => 'Payment in', 'estimate-quotation' => 'Estimate / quotation', 'delivery-challan' => 'Delivery challan', 'special-stocks-out' => 'Special stocks out'],
            'Inventory' => ['current-stocks' => 'Current stocks', 'stocks-history' => 'Stocks history', 'party-stocks-check' => 'Party stocks check', 'replacement-items' => 'Replacement items'],
            'Banking & costing' => ['bank-accounts' => 'Bank accounts', 'cheque-book' => 'Cheque book', 'bank-transactions' => 'Bank transactions', 'bank-report' => 'Bank report', 'cost-centers' => 'Cost centers', 'sub-cost-centers' => 'Sub cost centers'],
            'GST reports' => ['gst-1-sales' => 'GST-1 Sales', 'gst-2-purchase' => 'GST-2 Purchase', 'gst-3-summary' => 'GST-3 Summary'],
            'Party reports' => ['party-statement' => 'Party statement', 'party-profit-loss' => 'Party wise profit and loss', 'all-parties' => 'All parties', 'party-report-item' => 'Party report by item', 'sale-purchase-party' => 'Sale / purchase by party'],
            'Transaction reports' => ['sale-report' => 'Sale report', 'purchase-report' => 'Purchase report', 'day-book' => 'Day book', 'all-transactions' => 'All transactions', 'profit-loss' => 'Profit and loss', 'bill-wise-profit' => 'Bill wise profit', 'ageing-report' => 'Ageing report', 'balance-sheet' => 'Balance sheet', 'return-trace-report' => 'Return trace report', 'sales-target-report' => 'Sales target report'],
        ];
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        return array_merge(...array_values(self::menus()));
    }

    public static function label(string $module): string
    {
        abort_unless(isset(self::all()[$module]), 404);

        return self::all()[$module];
    }

    public static function isReport(string $module): bool
    {
        $menus = self::menus();

        return isset($menus['Inventory'][$module]) || in_array($module, ['bank-report', 'activation-report'], true)
            || isset($menus['GST reports'][$module]) || isset($menus['Party reports'][$module])
            || isset($menus['Transaction reports'][$module]);
    }

    /** @return array<string, int> */
    public static function stockDirections(): array
    {
        return ['replacement' => -1, 'replacement-return-out' => -1, 'replacement-transfer-in' => 1, 'replacement-received' => 1, 'sales-return-out' => -1, 'activation-out' => -1, 'stock-adjustment-in' => 1, 'sales-stock-out' => -1, 'stock-adjustment-out' => -1, 'stock-transfer-in' => 1, 'opening-stock' => 1, 'purchase' => 1, 'smart-purchase' => 1, 'sales-return' => 1, 'purchase-return' => -1, 'sales-invoice' => -1, 'special-stocks-out' => -1];
    }

    public static function isDocument(string $module): bool
    {
        return isset(self::menus()['Purchase'][$module]) || isset(self::menus()['Sales'][$module]);
    }

    /** @return list<string> */
    public static function assignableActions(string $module): array
    {
        if (! isset(self::all()[$module]) || in_array($module, ['roles', 'permissions', 'users', 'groups'], true)) {
            return [];
        }

        if (in_array($module, ['activation', 'special-stocks-out'], true)) {
            return ['view', 'create'];
        }

        return self::isReport($module) || $module === 'activity' ? ['view'] : ['view', 'create', 'edit', 'delete'];
    }

    public static function isAccess(string $module): bool
    {
        return isset(self::menus()['User management'][$module]);
    }
}
