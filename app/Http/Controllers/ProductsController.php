<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

class ProductsController
{
    private const COLUMNS = ['name', 'category', 'sku', 'barcode', 'purchase_price', 'selling_price', 'tax_rate', 'unit', 'opening_stock', 'minimum_stock', 'active'];

    public function __construct(private Ledger $ledger) {}

    public function index(Request $request)
    {
        $products = $this->query($request)->orderByDesc('products.id')->paginate(12)->withQueryString();
        $categories = DB::table('categories')->orderBy('name')->get();
        $defaultTax = (int) Workspace::settings()->default_tax;
        return view('products', compact('products', 'categories', 'defaultTax'));
    }

    public function save(Request $request, ?int $id = null)
    {
        $product = $id ? DB::table('products')->find($id) : null;
        abort_if($id && !$product, 404);
        $data = $request->validate($this->rules($id) + ['image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096']);
        unset($data['image']);
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('products', 'local');
        }
        try {
            $this->saveProduct($data, $request->user()->id, $id);
        } catch (\Throwable $exception) {
            if (isset($data['image'])) {
                Storage::disk('local')->delete($data['image']);
            }
            throw $exception;
        }
        if (isset($data['image']) && $product?->image) {
            Storage::disk('local')->delete($product->image);
        }

        return back()->with('success', $id ? 'Product updated.' : 'Product added.');
    }

    public function image(int $product)
    {
        $path = DB::table('products')->where('id', $product)->value('image');
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->response($path, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function category(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120|unique:categories']);
        DB::table('categories')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
        return back()->with('success', 'Category added.');
    }

    public function inventory(Request $request)
    {
        $products = $this->query($request)
            ->selectSub(DB::table('stock_movements')->selectRaw('COALESCE(SUM(quantity), 0)')->where('kind', 'purchase')->whereColumn('product_id', 'products.id'), 'purchased')
            ->selectSub(DB::table('stock_movements')->selectRaw('COALESCE(SUM(-quantity), 0)')->where('kind', 'sale')->whereColumn('product_id', 'products.id'), 'sold')
            ->orderBy('products.name')->paginate(12)->withQueryString();
        $options = DB::table('products')->orderBy('name')->get(['id', 'name', 'unit', 'sku']);
        $history = DB::table('stock_movements')->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->when($request->filled('product'), fn ($q) => $q->where('product_id', $request->integer('product')))
            ->select('stock_movements.*', 'products.name', 'products.unit')->latest('stock_movements.id')
            ->paginate(10, ['*'], 'history')->withQueryString();
        return view('inventory', compact('products', 'options', 'history'));
    }

    public function adjust(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|exists:products,id', 'kind' => 'required|in:inward,outward,adjustment',
            'quantity' => 'required|numeric|decimal:0,3|between:-1000000,1000000', 'notes' => 'required|string|max:1000',
        ]);
        DB::transaction(function () use ($data, $request) {
            $product = DB::table('products')->lockForUpdate()->find($data['product_id']);
            $quantity = Workspace::minor($data['quantity'], 1000);
            if ($quantity === 0 || ($data['kind'] !== 'adjustment' && $quantity < 0)) {
                throw ValidationException::withMessages(['quantity' => 'Enter a positive quantity for inward or outward movements, or a signed quantity for an adjustment.']);
            }
            $this->ledger->move($product, $data['kind'] === 'outward' ? -$quantity : $quantity, $data['kind'], $request->user()->id, null, $data['notes']);
            Workspace::log($request->user()->id, 'Stock adjusted', $product->sku);
        }, 3);
        return back()->with('success', 'Stock updated.');
    }

    public function export(Request $request)
    {
        return response()->streamDownload(function () use ($request) {
            $path = tempnam(storage_path('app/private'), 'products-');
            $writer = new Writer();
            $writer->openToFile($path);
            try {
                $writer->addRow(Row::fromValues(self::COLUMNS));
                if (!$request->boolean('template')) {
                    foreach ($this->query($request)->orderBy('products.id')->cursor() as $product) {
                        $writer->addRow(Row::fromValues([
                            $product->name, $product->category, $product->sku, $product->barcode,
                            $product->purchase_price / 100, $product->selling_price / 100, $product->tax_rate / 100,
                            $product->unit, Workspace::quantity($product->stock), Workspace::quantity($product->minimum_stock), (int) $product->active,
                        ]));
                    }
                }
                $writer->close();
                readfile($path);
            } finally {
                unlink($path);
            }
        }, $request->boolean('template') ? 'product-import-template.xlsx' : 'munim360-products.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx|max:5120']);
        $reader = new Reader();
        $rows = [];
        try {
            $reader->open($request->file('file')->getRealPath());
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                    if (count($rows) > 1001) {
                        throw ValidationException::withMessages(['file' => 'Import up to 1,000 products at a time.']);
                    }
                }
                break;
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Exception) {
            throw ValidationException::withMessages(['file' => 'Unable to read this Excel workbook.']);
        } finally {
            $reader->close();
        }
        $header = array_shift($rows);
        if ($header !== self::COLUMNS || !$rows) {
            throw ValidationException::withMessages(['file' => 'Use the provided template and include at least one product.']);
        }
        DB::transaction(function () use ($rows, $request) {
            foreach ($rows as $index => $row) {
                $data = array_combine(self::COLUMNS, array_pad(array_slice($row, 0, count(self::COLUMNS)), count(self::COLUMNS), null));
                $category = $data['category'];
                if (is_string($category) && trim($category) !== '' && mb_strlen($category) <= 120) {
                    $category = trim($category);
                    DB::table('categories')->insertOrIgnore(['name' => $category, 'created_at' => now(), 'updated_at' => now()]);
                    $data['category_id'] = DB::table('categories')->where('name', $category)->value('id');
                }
                foreach (['sku', 'barcode'] as $field) {
                    $data[$field] = is_scalar($data[$field]) && trim((string) $data[$field]) !== '' ? trim((string) $data[$field]) : null;
                }
                $validator = Validator::make($data, $this->rules() + ['category' => 'nullable|string|max:120']);
                if ($validator->fails()) {
                    throw ValidationException::withMessages(['file' => 'Row '.($index + 2).': '.$validator->errors()->first()]);
                }
                $this->saveProduct($validator->validated(), $request->user()->id);
            }
        }, 3);
        return back()->with('success', count($rows).' products imported.');
    }

    private function query(Request $request)
    {
        $search = $request->query('q', '');
        return DB::table('products')->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->select('products.*', 'categories.name as category')
            ->when(is_string($search) && $search !== '', fn ($query) => $query->where(fn ($q) => $q->where('products.name', 'like', '%'.$search.'%')->orWhere('products.sku', 'like', '%'.$search.'%')->orWhere('products.barcode', 'like', '%'.$search.'%')))
            ->when($request->integer('category'), fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->query('stock') === 'low', fn ($q) => $q->where('stock', '>', 0)->whereColumn('stock', '<=', 'minimum_stock'))
            ->when($request->query('stock') === 'out', fn ($q) => $q->where('stock', 0))
            ->when($request->query('stock') === 'attention', fn ($q) => $q->where('active', true)->whereColumn('stock', '<=', 'minimum_stock'))
            ->when($request->query('stock') === 'ok', fn ($q) => $q->whereColumn('stock', '>', 'minimum_stock'));
    }

    private function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:160', 'category_id' => 'nullable|exists:categories,id',
            'sku' => ['required', 'string', 'max:100', Rule::unique('products')->ignore($id)],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products')->ignore($id)],
            'purchase_price' => 'required|numeric|decimal:0,2|between:0,1000000',
            'selling_price' => 'required|numeric|decimal:0,2|between:0,1000000',
            'tax_rate' => 'required|numeric|decimal:0,2|between:0,100',
            'unit' => 'required|string|max:24',
            'opening_stock' => 'nullable|numeric|decimal:0,3|between:0,1000000',
            'minimum_stock' => 'required|numeric|decimal:0,3|between:0,1000000',
            'active' => 'required|boolean',
        ];
    }

    private function saveProduct(array $data, int $user, ?int $id = null): void
    {
        $opening = Workspace::minor($data['opening_stock'] ?? 0, 1000);
        unset($data['opening_stock'], $data['category']);
        foreach (['purchase_price', 'selling_price', 'tax_rate', 'minimum_stock'] as $field) {
            $data[$field] = Workspace::minor($data[$field], $field === 'minimum_stock' ? 1000 : 100);
        }
        DB::transaction(function () use ($data, $user, $id, $opening) {
            if ($id) {
                DB::table('products')->where('id', $id)->update($data + ['updated_at' => now()]);
            } else {
                $productId = DB::table('products')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
                if ($opening) {
                    $this->ledger->move(DB::table('products')->find($productId), $opening, 'opening', $user);
                }
            }
            Workspace::log($user, $id ? 'Product updated' : 'Product added', $data['sku']);
        }, 3);
    }
}
