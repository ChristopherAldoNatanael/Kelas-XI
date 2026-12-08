<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feed notifikasi admin dipolling setiap 30 detik oleh setiap staf. Query-nya
 * selalu: user_id + clinic_id + read_at IS NULL, urut id. Indeks gabungan ini
 * membuat dua query (count + 8 baris) tetap memakai index, bukan scan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notifications') && ! $this->indexExists('notifications', 'idx_notifications_feed')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->index(
                    ['user_id', 'clinic_id', 'read_at', 'id'],
                    'idx_notifications_feed'
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notifications') && $this->indexExists('notifications', 'idx_notifications_feed')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropIndex('idx_notifications_feed');
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $connection = Schema::getConnection();

        if ($connection->getDriverName() !== 'mysql') {
            return false;
        }

        $database = $connection->getDatabaseName();

        return $connection->selectOne(
            'SELECT COUNT(*) AS total FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ?',
            [$database, $table, $index]
        )->total > 0;
    }
};
