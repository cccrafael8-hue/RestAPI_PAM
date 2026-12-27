<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema inti NusaMart untuk F01 (role user), F06 (detail produk),
 * F11 (status pesanan), dan F14 (ulasan & rating).
 *
 * Semua pembuatan tabel/kolom dijaga (guarded) agar migration ini tetap
 * aman dijalankan bila sebagian tabel sudah dibuat manual oleh anggota tim.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            if (! Schema::hasColumn('users', 'role')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->string('role')->default('customer')->index();
                });
            }

            if (! Schema::hasColumn('users', 'photo_url')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->string('photo_url')->nullable();
                });
            }
        }

        if (! Schema::hasTable('categories')) {
            Schema::create('categories', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('image_url')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('products')) {
            Schema::create('products', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->nullable()
                    ->constrained('categories')->nullOnDelete();
                $table->string('name');
                $table->text('description')->nullable();
                $table->decimal('price', 15, 2);
                $table->integer('stock')->default(0);
                $table->integer('weight_grams')->default(0);
                $table->string('image_url')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('product_images')) {
            Schema::create('product_images', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->string('image_url');
                $table->boolean('is_primary')->default(false);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('orders')) {
            Schema::create('orders', function (Blueprint $table) {
                $table->id();
                $table->string('order_number')->unique();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('status')->default('menunggu_pembayaran')->index();
                $table->decimal('subtotal', 15, 2)->default(0);
                $table->decimal('shipping_cost', 15, 2)->default(0);
                $table->decimal('total', 15, 2)->default(0);
                $table->string('courier')->nullable();
                $table->string('tracking_number')->nullable();
                $table->text('cancellation_reason')->nullable();
                $table->json('address_snapshot')->nullable();
                $table->timestamp('payment_deadline')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('order_items')) {
            Schema::create('order_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                // Produk tidak boleh dihapus permanen bila pernah dipesan,
                // agar riwayat pesanan dan ulasan (F14) tetap utuh.
                $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
                $table->string('product_name');
                $table->decimal('price', 15, 2);
                $table->integer('quantity');
                $table->decimal('subtotal', 15, 2);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('order_status_logs')) {
            Schema::create('order_status_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->string('status');
                $table->text('note')->nullable();
                $table->foreignId('changed_by')->nullable()
                    ->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('reviews')) {
            Schema::create('reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_item_id')->unique()
                    ->constrained('order_items')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedTinyInteger('rating');
                $table->text('comment')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('order_status_logs');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');

        if (Schema::hasTable('users')) {
            if (Schema::hasColumn('users', 'photo_url')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->dropColumn('photo_url');
                });
            }

            if (Schema::hasColumn('users', 'role')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->dropColumn('role');
                });
            }
        }
    }
};
