<?php

declare(strict_types=1);

namespace PrestoWorld\Modules\Ecommerce\Storage\Pos;

use PrestoWorld\Modules\Ecommerce\Contracts\ProductRepositoryInterface;
use PrestoWorld\Modules\Ecommerce\Storage\AbstractRepository;
use Cycle\Database\Query\SelectQuery;

final class ProductRepository extends AbstractRepository implements ProductRepositoryInterface
{
    public function search(string $businessId, array $filters, int $offset, int $size, array $sort = []): array
    {
        [$column, $direction] = $this->ordering($sort);

        $query = $this->applyFilters(
            $this->db->select('*')->from($this->table('products')),
            $businessId,
            $filters,
        );

        $items = $query->orderBy($column, $direction)->offset($offset)->limit($size)->run()->fetchAll();

        $total = $this->applyFilters(
            $this->db->select('*')->from($this->table('products')),
            $businessId,
            $filters,
        )->count();

        return [
            'items' => $this->rows($items),
            'total' => $total,
        ];
    }

    public function find(string $businessId, string $externalId): ?array
    {
        $row = $this->db->select('*')->from($this->table('products'))
            ->where('business_id', $businessId)
            ->where('external_id', $externalId)
            ->run()->fetch();

        return $row === false ? null : $this->decoded($row);
    }

    public function save(string $businessId, array $data): array
    {
        $externalId = (string) ($data['external_id'] ?? $data['id']);
        $now = time();

        $values = [
            'business_id' => $businessId,
            'external_id' => $externalId,
            'sku' => (string) ($data['sku'] ?? ''),
            'name' => (string) ($data['name'] ?? ''),
            'price' => (int) ($data['price'] ?? 0),
            'stock' => (int) ($data['stock'] ?? 0),
            'payload' => $this->encode($data['payload'] ?? $data),
            'created_at' => (int) ($data['created_at'] ?? $now),
            'updated_at' => (int) ($data['updated_at'] ?? $now),
        ];

        // Slug — only set when the caller provides it.
        if (array_key_exists('slug', $data)) {
            $values['slug'] = (string) ($data['slug'] ?? '');
        }

        // Catalog partition fields — only set when the caller provides them so
        // Ecommerce-only callers keep their existing rows untouched. The site
        // catalog (BookPress) filters by subsite_id, so crawler imports must
        // tag rows with it or they will not appear in the dashboard.
        if (array_key_exists('source', $data)) {
            $values['source'] = (string) ($data['source'] ?? 'manual');
        }
        if (array_key_exists('store_id', $data)) {
            $storeId = (string) ($data['store_id'] ?? '');
            $values['store_id'] = $storeId !== '' ? $storeId : null;
        }
        if (array_key_exists('subsite_id', $data)) {
            $subsiteId = (string) ($data['subsite_id'] ?? '');
            $values['subsite_id'] = $subsiteId !== '' ? $subsiteId : null;
        }

        // Soft-delete flag — only when the caller sets it explicitly
        // (e.g. a Nhanh extension marked the item) and the column exists.
        // Absent preserves the stored value, so inventory/order syncs
        // never revive or hide a product as a side effect.
        if (array_key_exists('is_deleted', $data) && $this->hasColumn($this->table('products'), 'is_deleted')) {
            $values['is_deleted'] = (int) ((bool) $data['is_deleted']);
        }

        $existing = $this->db->select('id')->from($this->table('products'))
            ->where('business_id', $businessId)
            ->where('external_id', $externalId)
            ->run()->fetch();

        if ($existing === false) {
            $result = $this->db->insert($this->table('products'))->values($values)->run();
            $values['id'] = (int) $result;
        } else {
            $existing = (array) $existing;
            $id = $this->int($existing, 'id');
            $this->db->update($this->table('products'), $values, ['id' => $id])->run();
            $values['id'] = $id;
        }

        $values['payload'] = $this->decode($values['payload']);

        return $values;
    }

    private function applyFilters(SelectQuery $query, string $businessId, array $filters): SelectQuery
    {
        $query->where('business_id', $businessId);

        if (isset($filters['keyword']) && is_string($filters['keyword']) && $filters['keyword'] !== '') {
            $keyword = $filters['keyword'];
            $query->where(fn (SelectQuery $q) => $q
                ->where('name', 'LIKE', '%' . $keyword . '%')
                ->orWhere('sku', 'LIKE', '%' . $keyword . '%')
                ->orWhere('external_id', 'LIKE', '%' . $keyword . '%'));
        }

        if (isset($filters['category']) && is_string($filters['category']) && $filters['category'] !== '') {
            $query->where('sku', 'LIKE', $filters['category'] . '%');
        }

        // Soft-deleted products stay stored for order history but are
        // hidden from listings/search by default. Pass is_deleted
        // explicitly (0/1), or ''/'all' to list everything. find() is
        // intentionally not filtered so orders keep resolving them.
        if ($this->hasColumn($this->table('products'), 'is_deleted')) {
            if (!array_key_exists('is_deleted', $filters)) {
                $query->where('is_deleted', 0);
            } elseif ($filters['is_deleted'] !== '' && $filters['is_deleted'] !== 'all') {
                $query->where('is_deleted', (bool) $filters['is_deleted'] ? 1 : 0);
            }
        }

        return $query;
    }

    private function ordering(array $sort): array
    {
        $column = 'created_at';
        $direction = 'DESC';

        foreach ($sort as $key => $value) {
            $key = strtolower((string) preg_replace('/([a-z])([A-Z])/', '$1_$2', $key));
            if (!in_array($key, ['created_at', 'id', 'updated_at', 'price', 'name', 'sku'], true)) {
                continue;
            }
            $column = $key;
            $direction = strtolower((string) $value) === 'asc' ? 'ASC' : 'DESC';
            break;
        }

        return [$column, $direction];
    }
}