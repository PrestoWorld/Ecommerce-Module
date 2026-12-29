<?php

declare(strict_types=1);

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Schema\AbstractTable;
use PrestoWorld\Database\MigrationInterface;

/**
 * 002_add_subsite_id_to_carts
 *
 * Scope carts by BookPress subsite so two BookPress stores under the same
 * business no longer share a single cart (cross-site cart leak).
 *
 * Existing installations that already ran 001_order_tables lack the
 * subsite_id column on pw_carts; this migration adds it idempotently.
 * Fresh installations get the column directly from 001_order_tables.
 */
return new class implements MigrationInterface {
    public function up(DatabaseInterface $db, string $prefix): void
    {
        $name = $prefix . 'carts';
        if (!$db->hasTable($name)) {
            return;
        }

        $table = $this->schema($db, $name);
        if (!$table->hasColumn('subsite_id')) {
            $table->column('subsite_id')->string(128)->nullable();
            $table->save();
        }
    }

    public function down(DatabaseInterface $db, string $prefix): void
    {
        $name = $prefix . 'carts';
        if (!$db->hasTable($name)) {
            return;
        }

        $table = $this->schema($db, $name);
        if ($table->hasColumn('subsite_id')) {
            $table->dropColumn('subsite_id');
            $table->save();
        }
    }

    /**
     * @param non-empty-string $name
     */
    private function schema(DatabaseInterface $db, string $name): AbstractTable
    {
        $table = $db->table($name);

        if (!$table instanceof \Cycle\Database\Table) {
            throw new \RuntimeException("Expected concrete Cycle table for {$name}, got " . $table::class);
        }

        return $table->getSchema();
    }
};
