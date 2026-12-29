<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema untuk F02 (profil & alamat), F10 (verifikasi pembayaran).
 *
 * Semua pembuatan tabel/kolom dijaga (guarded) agar migration ini tetap
 * aman dijalankan bila sebagian sudah dibuat manual oleh anggota tim.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('phone')->nullable();
            });
        }

        if (! Schema::hasTable('addresses')) {
            Schema::create('addresses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('label')->nullable();
                $table->string('recipient_name');
                $table->string('phone');
                $table->text('address');
                $table->string('city')->nullable();
                $table->string('district')->nullable();
                $table->string('postal_code')->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->boolean('is_default')->default(false)->index();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('payments') && ! Schema::hasColumn('payments', 'verified_by')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->foreignId('verified_by')->nullable()
                    ->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payments') && Schema::hasColumn('payments', 'verified_by')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropConstrainedForeignId('verified_by');
            });
        }

        Schema::dropIfExists('addresses');

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('phone');
            });
        }
    }
};
