<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role', 16)->default('staff');
            $table->rememberToken();
            $table->timestamps();
        });
        foreach (['categories', 'expense_categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->timestamps();
            });
        }
        foreach (['customers', 'suppliers'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('phone')->nullable();
                $table->string('email')->nullable();
                $table->text('address')->nullable();
                $table->string('gstin', 25)->nullable();
                $table->timestamps();
            });
        }
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained();
            $table->string('name');
            $table->string('sku')->unique();
            $table->string('barcode')->nullable()->unique();
            $table->string('image')->nullable();
            $table->string('unit', 24)->default('pcs');
            $table->unsignedBigInteger('purchase_price');
            $table->unsignedBigInteger('selling_price');
            $table->unsignedSmallInteger('tax_rate')->default(0);
            $table->unsignedBigInteger('stock')->default(0);
            $table->unsignedBigInteger('minimum_stock')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('business_name')->default('Munim360');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->string('gstin', 25)->nullable();
            $table->string('logo')->nullable();
            $table->string('invoice_prefix', 12)->default('INV');
            $table->text('invoice_note')->nullable();
            $table->unsignedSmallInteger('default_tax')->default(0);
            $table->timestamps();
        });
        foreach (['sales' => 'customer', 'purchases' => 'supplier'] as $name => $party) {
            Schema::create($name, function (Blueprint $table) use ($name, $party) {
                $table->id();
                $table->string('number', 36)->nullable()->unique();
                $table->uuid('request_id')->unique();
                $table->foreignId($party.'_id')->nullable()->constrained($party.'s');
                $table->foreignId('user_id')->constrained();
                $table->date('date')->index();
                $table->json('party_snapshot')->nullable();
                $table->json('business_snapshot')->nullable();
                $table->string('reference')->nullable();
                $table->unsignedBigInteger('subtotal');
                $table->unsignedBigInteger('discount')->default(0);
                $table->unsignedBigInteger('tax')->default(0);
                $table->unsignedBigInteger('total');
                $table->text('notes')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();
            });
            $singular = $name === 'sales' ? 'sale' : 'purchase';
            Schema::create($singular.'_items', function (Blueprint $table) use ($name, $singular) {
                $table->id();
                $table->foreignId($singular.'_id')->constrained($name);
                $table->foreignId('product_id')->constrained();
                $table->string('name');
                $table->string('sku');
                $table->string('unit', 24);
                $table->unsignedBigInteger('quantity');
                $table->unsignedBigInteger('unit_price');
                $table->unsignedBigInteger('unit_cost');
                $table->unsignedSmallInteger('tax_rate');
                $table->unsignedBigInteger('subtotal');
                $table->unsignedBigInteger('discount');
                $table->unsignedBigInteger('tax');
                $table->unsignedBigInteger('total');
            });
        }
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 16);
            $table->unsignedBigInteger('document_id');
            $table->index(['document_type', 'document_id']);
            $table->uuid('request_id')->unique();
            $table->foreignId('user_id')->constrained();
            $table->date('date');
            $table->string('mode', 16);
            $table->bigInteger('amount');
            $table->timestamps();
        });
        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 16);
            $table->unsignedBigInteger('document_id');
            $table->index(['document_type', 'document_id']);
            $table->uuid('request_id')->unique();
            $table->foreignId('user_id')->constrained();
            $table->date('date');
            $table->unsignedBigInteger('total');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained('returns');
            $table->unsignedBigInteger('document_item_id');
            $table->foreignId('product_id')->constrained();
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('tax')->default(0);
            $table->boolean('sellable');
        });
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('kind', 30);
            $table->bigInteger('quantity');
            $table->unsignedBigInteger('balance');
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_category_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('name');
            $table->date('date')->index();
            $table->unsignedBigInteger('amount');
            $table->string('mode', 16);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('action');
            $table->string('description');
            $table->timestamps();
        });
        \Illuminate\Support\Facades\DB::table('settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        foreach (['activity_logs', 'expenses', 'stock_movements', 'return_items', 'returns', 'payments', 'purchase_items', 'purchases', 'sale_items', 'sales', 'settings', 'products', 'suppliers', 'customers', 'expense_categories', 'categories', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
