<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\Workspace;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DocumentsController
{
    public function __construct(private Ledger $ledger) {}

    public function index(Request $request)
    {
        $table = $this->table($request);
        $search = $request->query('q');
        $status = $request->query('status');
        $documents = self::query($table, is_string($search) ? $search : '', is_string($status) ? $status : '')
            ->orderByDesc('date')->orderByDesc('id')->paginate(12)->withQueryString();

        return view('documents', compact('documents', 'table'));
    }

    public static function query(string $table, string $search = '', string $status = '')
    {
        $party = $table === 'sales' ? 'customer' : 'supplier';
        $query = DB::table($table)->leftJoin($party.'s', $party.'s.id', '=', $table.'.'.$party.'_id')
            ->select($table.'.*', $party.'s.name as party_name')
            ->selectSub(DB::table('payments')->selectRaw('COALESCE(SUM(amount), 0)')->where('document_type', $table)->whereColumn('document_id', $table.'.id'), 'paid')
            ->selectSub(DB::table('returns')->selectRaw('COALESCE(SUM(total), 0)')->where('document_type', $table)->whereColumn('document_id', $table.'.id'), 'credited')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where($table.'.number', 'like', '%'.$search.'%')->orWhere($party.'s.name', 'like', '%'.$search.'%')));

        if (in_array($status, ['Paid', 'Partial', 'Unpaid', 'Cancelled'], true)) {
            return DB::query()->fromSub($query, 'documents')->whereRaw(match ($status) {
                'Paid' => 'cancelled_at IS NULL AND total - credited <= paid',
                'Partial' => 'cancelled_at IS NULL AND total - credited > paid AND paid > 0',
                'Unpaid' => 'cancelled_at IS NULL AND total - credited > paid AND paid = 0',
                'Cancelled' => 'cancelled_at IS NOT NULL',
            });
        }

        return $query;
    }

    public static function status(object $document): string
    {
        return match (true) {
            $document->cancelled_at !== null => 'Cancelled',
            $document->paid >= $document->total - $document->credited => 'Paid',
            $document->paid > 0 => 'Partial',
            default => 'Unpaid',
        };
    }

    public function create(Request $request)
    {
        $table = $this->table($request);
        $sale = $table === 'sales';
        $products = DB::table('products')->where('active', true)->orderBy('name')->get()
            ->map(function ($product) {
                $product->image = $product->image ? route('products.image', $product->id) : null;
                return $product;
            });
        $parties = DB::table($sale ? 'customers' : 'suppliers')->orderBy('name')->get(['id', 'name']);
        $key = old('request_id', (string) Str::uuid());
        $categories = DB::table('categories')->orderBy('name')->get();

        return view('billing', compact('table', 'sale', 'products', 'parties', 'key', 'categories'));
    }

    public function store(Request $request)
    {
        $table = $this->table($request);
        $sale = $table === 'sales';
        $data = $request->validate([
            'request_id' => 'required|uuid',
            'date' => 'required|date_format:Y-m-d|before_or_equal:today',
            $sale ? 'customer_id' : 'supplier_id' => $sale ? 'nullable|exists:customers,id' : 'required|exists:suppliers,id',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:2000',
            'discount' => 'nullable|numeric|decimal:0,2|min:0|max:999999999',
            'tax_override' => 'nullable|numeric|decimal:0,2|min:0|max:100',
            'mode' => ['required', Rule::in(array_keys(Workspace::MODES))],
            'paid' => 'nullable|numeric|decimal:0,2|min:0|max:999999999',
            'items' => 'required|array|min:1|max:100',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.quantity' => 'required|numeric|decimal:0,3|min:0.001|max:1000000',
            'items.*.unit_price' => $sale ? 'exclude' : 'required|numeric|decimal:0,2|min:0|max:1000000',
        ]);
        $id = $this->ledger->record($table, $data, $request->user()->id);
        $destination = route($table.'.show', $id);
        $message = $sale ? 'Invoice generated.' : 'Purchase recorded.';
        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);
            return response()->json(['url' => $destination]);
        }

        return redirect($destination)->with('success', $message);
    }

    public function show(Request $request, int $id)
    {
        $table = $this->table($request);
        $document = $this->ledger->document($table, $id);
        return view('document', compact('table', 'document'));
    }

    public function payment(Request $request, int $id)
    {
        $data = $request->validate([
            'request_id' => 'required|uuid', 'amount' => 'required|numeric|decimal:0,2|min:0.01|max:999999999',
            'mode' => 'required|in:cash,upi,card',
        ]);
        $this->ledger->pay($this->table($request), $id, $data, $request->user()->id);
        return back()->with('success', 'Payment recorded.');
    }

    public function return(Request $request, int $id)
    {
        $data = $request->validate([
            'request_id' => 'required|uuid', 'mode' => 'required|in:cash,upi,card', 'notes' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1|max:100', 'items.*.id' => 'required|integer|distinct',
            'items.*.quantity' => 'nullable|numeric|decimal:0,3|min:0|max:1000000', 'items.*.sellable' => 'nullable|boolean',
        ]);
        $this->ledger->returnItems($this->table($request), $id, $data, $request->user()->id);
        return back()->with('success', 'Return recorded.');
    }

    public function cancel(Request $request, int $id)
    {
        $this->ledger->cancel($this->table($request), $id, $request->user()->id);
        return back()->with('success', 'Document cancelled.');
    }

    public function invoice(Request $request, int $id, string $format)
    {
        $document = $this->ledger->document('sales', $id);
        $logo = $document->business->logo;
        $logo = $logo && Storage::disk('local')->exists($logo)
            ? 'data:'.Storage::disk('local')->mimeType($logo).';base64,'.base64_encode(Storage::disk('local')->get($logo))
            : null;
        if ($request->boolean('download')) {
            $pdf = Pdf::loadView('invoice', compact('document', 'format', 'logo'))
                ->setPaper($format === 'a4' ? 'a4' : [0, 0, 226.77, max(420, 460 + $document->items->count() * 36)]);
            return $pdf->download($document->number.'.pdf');
        }
        return response()->view('invoice', compact('document', 'format', 'logo'))->header('Cache-Control', 'private, no-store');
    }

    private function table(Request $request): string
    {
        return str_starts_with($request->route()->getName(), 'purchases') ? 'purchases' : 'sales';
    }
}
