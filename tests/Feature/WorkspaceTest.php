<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public $mockConsoleOutput = false;

    public function test_billing_is_atomic_and_uses_catalogue_prices_when_retried(): void
    {
        $staff = $this->user('staff');
        $this->actingAs($staff);
        $product = $this->product();
        $customer = DB::table('customers')->insertGetId(['name' => 'Northstar']);
        $request = [
            'request_id' => (string) Str::uuid(), 'date' => today()->toDateString(), 'customer_id' => $customer,
            'mode' => 'upi', 'paid' => 100, 'discount' => 50,
            'items' => [['product_id' => $product, 'quantity' => 2.5, 'unit_price' => 0.01]],
        ];

        $this->postJson('/sales', $request)->assertOk();
        $this->postJson('/sales', $request)->assertOk();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('products', ['id' => $product, 'stock' => 1500]);
        $this->assertDatabaseHas('sales', ['subtotal' => 50000, 'discount' => 5000, 'tax' => 8100, 'total' => 53100]);

        $request['request_id'] = (string) Str::uuid();
        $this->postJson('/sales', $request)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->postJson('/products/'.$product, ['selling_price' => 1])->assertForbidden();
    }

    public function test_purchases_returns_and_payments_preserve_stock_and_balance(): void
    {
        $this->actingAs($this->user());
        $product = $this->product();
        $supplier = DB::table('suppliers')->insertGetId(['name' => 'Office supply']);

        $this->postJson('/purchases', [
            'request_id' => (string) Str::uuid(), 'date' => today()->toDateString(), 'supplier_id' => $supplier,
            'mode' => 'cash', 'paid' => 350, 'items' => [['product_id' => $product, 'quantity' => 4, 'unit_price' => 100]],
        ])->assertOk();
        $purchase = app(Ledger::class)->document('purchases', 1);
        $this->assertSame(12200, $purchase->due);
        $this->assertDatabaseHas('products', ['id' => $product, 'stock' => 8000]);

        $data = ['request_id' => (string) Str::uuid(), 'mode' => 'cash', 'items' => [
            ['id' => $purchase->items->first()->id, 'quantity' => 2],
        ]];
        $this->post('/purchases/1/return', $data)->assertSessionHasNoErrors();
        $this->post('/purchases/1/return', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $product, 'stock' => 6000]);
        $this->assertDatabaseHas('payments', ['document_type' => 'purchases', 'amount' => -11400]);
        $this->assertDatabaseCount('returns', 1);
        $this->assertSame(0, app(Ledger::class)->document('purchases', 1)->due);
    }

    public function test_workspace_pages_and_invoice_pdf_render(): void
    {
        $this->withoutVite();
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Munim');
        $this->actingAs($this->user());
        $product = $this->product();
        $customer = DB::table('customers')->insertGetId(['name' => 'Northstar']);
        $this->postJson('/sales', [
            'request_id' => (string) Str::uuid(), 'date' => today()->toDateString(), 'customer_id' => $customer,
            'mode' => 'credit', 'items' => [['product_id' => $product, 'quantity' => 1]],
        ])->assertOk();

        foreach (['/', '/products', '/inventory', '/sales', '/purchases', '/sales/new', '/purchases/new', '/sales/1',
            '/invoices?status=Unpaid', '/customers', '/customers/'.$customer, '/suppliers', '/expenses', '/reports', '/settings',
            '/invoices/1/a4', '/invoices/1/thermal'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->get('/invoices/1/a4?download=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/invoices/1/thermal?download=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_excel_import_keeps_identifiers_and_creates_opening_stock(): void
    {
        $this->actingAs($this->user());
        $path = tempnam(storage_path('app/private'), 'import-');
        try {
            $writer = new Writer();
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues(['name', 'category', 'sku', 'barcode', 'purchase_price', 'selling_price', 'tax_rate', 'unit', 'opening_stock', 'minimum_stock', 'active']));
            $writer->addRow(Row::fromValues(['Ruler', 'Stationery', '0001', '0000001', 15, 20, 18, 'pcs', 10, 2, 1]));
            $writer->close();

            $file = new UploadedFile($path, 'products.xlsx', null, null, true);
            $this->post('/products/import', ['file' => $file])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('products', ['sku' => '0001', 'barcode' => '0000001', 'stock' => 10000]);
            $this->assertDatabaseHas('stock_movements', ['kind' => 'opening', 'quantity' => 10000]);
            $this->post('/products/import', ['file' => $file])->assertSessionHasErrors('file');
            $this->assertDatabaseCount('products', 1);
        } finally {
            unlink($path);
        }
    }

    private function user(string $role = 'admin'): User
    {
        return User::create(['name' => 'Test User', 'email' => 'test@example.com', 'password' => 'test-password', 'role' => $role]);
    }

    private function product(): int
    {
        return DB::table('products')->insertGetId([
            'name' => 'Notebook', 'sku' => 'NB-100', 'unit' => 'pcs',
            'purchase_price' => 13000, 'selling_price' => 20000, 'tax_rate' => 1800,
            'stock' => 4000, 'minimum_stock' => 1000,
        ]);
    }
}
