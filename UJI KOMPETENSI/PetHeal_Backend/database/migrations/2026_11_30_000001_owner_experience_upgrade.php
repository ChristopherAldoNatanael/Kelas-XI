<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade pengalaman pemilik klinik (lihat AUDIT_WEB_PEMILIK_KLINIK.md).
 *
 * Satu migrasi untuk seluruh kolom baru supaya urutan deploy jelas dan tidak
 * bergantung pada belasan migrasi kecil. Semua penambahan bersifat aditif:
 * tidak ada kolom lama yang diubah bentuk atau dibuang, sehingga rollback
 * cukup menghapus yang ditambahkan di sini.
 *
 * Isi:
 *  - users.disabled_at / last_login_at  → staf bisa dinonaktifkan tanpa hapus,
 *    dan pemilik bisa melihat aktivitas terakhir (P0-4, P3-3).
 *  - staff_invitations                  → undangan staf ber-token oleh pemilik
 *    klinik, pola sama dengan undangan portal dokter (P0-4).
 *  - clinics.is_published               → klinik baru tidak tayang sebelum
 *    pemilik menyatakan siap (P1-5). Default true untuk data lama.
 *  - clinic_closures                     → libur/tutup sementara massal (P1-7).
 *  - clinic_experience_reviews.reply     → pemilik bisa membalas ulasan (P1-18).
 *  - index audit log & booking           → filter & notifikasi tetap cepat (P1-19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'disabled_at')) {
                $table->timestamp('disabled_at')->nullable()->after('email_verified_at');
            }
            if (! Schema::hasColumn('users', 'last_login_at')) {
                $table->timestamp('last_login_at')->nullable()->after('disabled_at');
            }
        });

        if (! Schema::hasTable('staff_invitations')) {
            Schema::create('staff_invitations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
                $table->string('email');
                $table->string('name');
                $table->string('role')->default('clinic_admin');
                $table->string('token_hash', 64)->unique();
                $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('expires_at');
                $table->timestamp('accepted_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();

                // Satu email hanya boleh punya satu undangan hidup per klinik.
                $table->index(['clinic_id', 'email', 'accepted_at'], 'idx_staff_invitation_lookup');
            });
        }

        Schema::table('clinics', function (Blueprint $table) {
            if (! Schema::hasColumn('clinics', 'is_published')) {
                $table->boolean('is_published')->default(true)->after('is_active');
            }
            if (! Schema::hasColumn('clinics', 'published_at')) {
                $table->timestamp('published_at')->nullable()->after('is_published');
            }
        });

        if (! Schema::hasTable('clinic_closures')) {
            Schema::create('clinic_closures', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
                $table->date('start_date');
                $table->date('end_date');
                $table->string('reason', 200);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['clinic_id', 'start_date', 'end_date'], 'idx_clinic_closure_range');
            });
        }

        Schema::table('clinic_experience_reviews', function (Blueprint $table) {
            if (! Schema::hasColumn('clinic_experience_reviews', 'reply')) {
                $table->text('reply')->nullable()->after('review');
            }
            if (! Schema::hasColumn('clinic_experience_reviews', 'replied_at')) {
                $table->timestamp('replied_at')->nullable()->after('reply');
            }
            if (! Schema::hasColumn('clinic_experience_reviews', 'replied_by')) {
                $table->foreignId('replied_by')->nullable()->after('replied_at')
                    ->constrained('users')->nullOnDelete();
            }
        });

        // Index untuk filter audit log dan lonceng notifikasi. Dicek dulu agar
        // migrasi aman dijalankan ulang pada database yang sudah pernah diubah.
        $this->addIndexIfMissing('audit_logs', ['clinic_id', 'created_at'], 'idx_audit_clinic_created');
        $this->addIndexIfMissing('audit_logs', ['clinic_id', 'action', 'created_at'], 'idx_audit_clinic_action_created');
        $this->addIndexIfMissing('audit_logs', ['clinic_id', 'user_id', 'created_at'], 'idx_audit_clinic_user_created');
        $this->addIndexIfMissing('bookings', ['clinic_id', 'created_at'], 'idx_bookings_clinic_created');
        $this->addIndexIfMissing('bookings', ['clinic_id', 'booking_date', 'status'], 'idx_bookings_clinic_date_status');

        // Klinik yang ada sejak sebelum kolom ini dibuat tetap tayang, agar
        // upgrade tidak tiba-tiba menyembunyikan klinik yang sudah beroperasi.
        DB::table('clinics')->whereNull('is_published')->update([
            'is_published' => true,
            'published_at' => now(),
        ]);
    }

    public function down(): void
    {
        $this->dropIndexIfExists('bookings', 'idx_bookings_clinic_date_status');
        $this->dropIndexIfExists('bookings', 'idx_bookings_clinic_created');
        $this->dropIndexIfExists('audit_logs', 'idx_audit_clinic_user_created');
        $this->dropIndexIfExists('audit_logs', 'idx_audit_clinic_action_created');
        $this->dropIndexIfExists('audit_logs', 'idx_audit_clinic_created');

        Schema::table('clinic_experience_reviews', function (Blueprint $table) {
            if (Schema::hasColumn('clinic_experience_reviews', 'replied_by')) {
                $table->dropConstrainedForeignId('replied_by');
            }
            foreach (['reply', 'replied_at'] as $column) {
                if (Schema::hasColumn('clinic_experience_reviews', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::dropIfExists('clinic_closures');

        Schema::table('clinics', function (Blueprint $table) {
            foreach (['is_published', 'published_at'] as $column) {
                if (Schema::hasColumn('clinics', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::dropIfExists('staff_invitations');

        Schema::table('users', function (Blueprint $table) {
            foreach (['disabled_at', 'last_login_at'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function addIndexIfMissing(string $table, array $columns, string $name): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        if ($this->indexExists($table, $name)) {
            return;
        }

        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
    }

    private function dropIndexIfExists(string $table, string $name): void
    {
        if (Schema::hasTable($table) && $this->indexExists($table, $name)) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
        }
    }

    private function indexExists(string $table, string $name): bool
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            $rows = DB::select("PRAGMA index_list('{$table}')");
            foreach ($rows as $row) {
                if (($row->name ?? null) === $name) {
                    return true;
                }
            }

            return false;
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $name)
            ->exists();
    }
};
