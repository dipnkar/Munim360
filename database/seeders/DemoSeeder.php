<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Ledger;
use App\Services\Workspace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    public function run(Ledger $ledger): void
    {
        if (!app()->environment(['local', 'testing']) || DB::table('users')->exists() || DB::table('products')->exists()) {
            $this->command?->warn('The demo seeder requires a fresh local workspace.');
            return;
        }

        DB::transaction(function () use ($ledger) {
            $admin = User::create([
                'name' => 'Aarav Mehta', 'email' => 'demo@munim360.test',
                'password' => 'Munim360-Demo!', 'role' => 'admin',
            ]);
            $timestamps = ['created_at' => now(), 'updated_at' => now()];
            $categories = [];
            foreach (['Stationery', 'Desk essentials', 'Drinkware'] as $category) {
                $categories[$category] = DB::table('categories')->insertGetId(['name' => $category] + $timestamps);
            }
            $products = [];
            foreach ([
                ['Hardcover notebook', 'NTB-001', 'Stationery', 105, 180, 280],
                ['Gel pen set', 'PEN-002', 'Stationery', 85, 149, 250],
                ['Stainless steel bottle', 'BTL-003', 'Drinkware', 360, 595, 175],
                ['Desktop calculator', 'CAL-004', 'Desk essentials', 320, 560, 150],
                ['A4 document file', 'FIL-005', 'Stationery', 62, 105, 225],
                ['Compact stapler', 'STP-006', 'Desk essentials', 135, 225, 160],
                ['Kraft desk organizer', 'ORG-007', 'Desk essentials', 240, 425, 3],
                ['A5 sketchbook', 'SKT-008', 'Stationery', 135, 229, 0],
                ['Matte ceramic mug', 'MUG-009', 'Drinkware', 165, 295, 4],
                ['Precision scissors', 'SCI-010', 'Desk essentials', 85, 149, 2],
            ] as [$name, $sku, $category, $cost, $price, $opening]) {
                $id = DB::table('products')->insertGetId([
                    'name' => $name, 'sku' => $sku, 'category_id' => $categories[$category],
                    'purchase_price' => $cost * 100, 'selling_price' => $price * 100, 'tax_rate' => 1200,
                    'minimum_stock' => 5000, 'unit' => 'pcs',
                ] + $timestamps);
                if ($opening) {
                    $ledger->move(DB::table('products')->find($id), $opening * 1000, 'opening', $admin->id);
                }
                $products[] = ['id' => $id, 'cost' => $cost];
            }
            $customers = [];
            foreach (['Prisha Sharma', 'Northstar Studio', 'Vihaan Patel', 'The Paper Room', 'Ananya Iyer', 'Bright Desk Co.'] as $name) {
                $customers[] = DB::table('customers')->insertGetId(['name' => $name] + $timestamps);
            }
            $supplier = DB::table('suppliers')->insertGetId(['name' => 'Metro Office Supply'] + $timestamps);
            $expenseCategory = DB::table('expense_categories')->insertGetId(['name' => 'Shipping'] + $timestamps);
            for ($index = 47; $index >= 0; $index--) {
                $date = today()->subDays($index)->toDateString();
                $product = $products[$index % 6];
                if ($index % 3 === 0) {
                    $ledger->record('purchases', [
                        'request_id' => (string) Str::uuid(), 'supplier_id' => $supplier, 'date' => $date, 'mode' => 'upi',
                        'items' => [['product_id' => $product['id'], 'quantity' => 5 + (($index * 13) % 14), 'unit_price' => $product['cost']]],
                    ], $admin->id);
                }
                $ledger->record('sales', [
                    'request_id' => (string) Str::uuid(), 'customer_id' => $customers[intdiv($index, 2) % 6], 'date' => $date,
                    'mode' => ['upi', 'cash', 'card', 'credit'][$index % 4], 'paid' => $index % 7 === 1 && $index % 4 !== 3 ? 180 : null,
                    'items' => [
                        ['product_id' => $product['id'], 'quantity' => 2 + (($index * 7) % 10)],
                        ['product_id' => $products[($index + 3) % 6]['id'], 'quantity' => 1 + (($index * 3) % 5)],
                    ],
                ], $admin->id);
                if ($index % 9 === 0) {
                    DB::table('expenses')->insert([
                        'name' => 'Local courier', 'user_id' => $admin->id, 'expense_category_id' => $expenseCategory,
                        'date' => $date, 'amount' => Workspace::minor(450 + ($index % 11) * 30), 'mode' => 'upi',
                    ] + $timestamps);
                }
            }
        });
    }
}
