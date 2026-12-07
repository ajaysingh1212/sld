<?php

namespace App;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class DataTable
{
    public const PAGE_SIZES = [10, 25, 50, 100];

    /** @param list<string> $sortColumns
     * @return array{search: string, sort: string, direction: 'asc'|'desc', per_page: int, page: int}
     */
    public static function filters(Request $request, array $sortColumns, string $defaultSort = 'name', string $defaultDirection = 'asc'): array
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', Rule::in($sortColumns)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZES)],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);

        return [
            'search' => $data['search'] ?? '',
            'sort' => $data['sort'] ?? $defaultSort,
            'direction' => ($data['direction'] ?? $defaultDirection) === 'desc' ? 'desc' : 'asc',
            'per_page' => (int) ($data['per_page'] ?? 10),
            'page' => (int) ($data['page'] ?? 1),
        ];
    }
}
