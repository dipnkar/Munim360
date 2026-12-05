<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\Process\Process;

class WorkspaceController
{
    public function login()
    {
        return view('login');
    }

    public function authenticate(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'The email or password is incorrect.'])->onlyInput('email', 'remember');
        }
        $request->session()->regenerate();
        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function dashboard(Request $request)
    {
        $range = in_array($request->integer('days'), [7, 30, 90], true) ? $request->integer('days') : 30;
        $end = CarbonImmutable::today();
        $start = $end->subDays($range - 1);
        $totals = $this->totals($start, $end);
        $prior = $this->totals($start->subDays($range), $start->subDay());
        $stockValue = DB::table('products')->where('active', true)->selectRaw('COALESCE(SUM(ROUND(stock * purchase_price / 1000)),0) as value')->value('value');
        $recent = DocumentsController::query('sales')->orderByDesc('date')->orderByDesc('id')->limit(5)->get();
        $stockQuery = DB::table('products')->where('active', true)->whereColumn('stock', '<=', 'minimum_stock');
        $lowCount = (clone $stockQuery)->count();
        $lowStock = $stockQuery->orderBy('stock')->orderBy('name')->limit(4)->get();
        $chart = $this->chart($start, $end);
        return view('dashboard', compact('range', 'totals', 'prior', 'stockValue', 'recent', 'lowStock', 'lowCount', 'chart'));
    }

    public function reports(Request $request)
    {
        $filters = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $start = isset($filters['from']) ? CarbonImmutable::parse($filters['from']) : CarbonImmutable::today()->startOfMonth();
        $end = isset($filters['to']) ? CarbonImmutable::parse($filters['to']) : CarbonImmutable::today();
        if ($end->lt($start) || $start->diffInDays($end) > 366) {
            return redirect()->route('reports')->withErrors(['to' => 'Choose a date range of up to one year.']);
        }
        $totals = $this->totals($start, $end);
        $chart = $this->chart($start, $end);
        $stock = DB::table('products')->selectRaw('COUNT(*) as count, COALESCE(SUM(ROUND(stock * purchase_price / 1000)), 0) as value')
            ->where('active', true)->first();
        $expenses = DB::table('expenses')->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('expense_categories.name, SUM(amount) as total')->groupBy('expense_categories.name')->orderByDesc('total')->get();
        return view('reports', compact('start', 'end', 'totals', 'chart', 'stock', 'expenses'));
    }

    public function listing(Request $request)
    {
        $section = $request->route()->getName();
        $search = $request->query('q', '');
        $query = DB::table($section)->select($section.'.*')
            ->when(is_string($search) && $search !== '', fn ($q) => $q->where($section.'.name', 'like', '%'.$search.'%'));
        $categories = collect();
        if ($section === 'expenses') {
            $query->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
                ->addSelect('expense_categories.name as category')->orderByDesc('date');
            $categories = DB::table('expense_categories')->orderBy('name')->get();
        }
        $records = $query->orderByDesc($section.'.id')->paginate(12)->withQueryString();
        return view('records', compact('section', 'records', 'categories'));
    }

    public function party(Request $request, int $id)
    {
        $customer = $request->routeIs('customers.show');
        $section = $customer ? 'customers' : 'suppliers';
        $table = $customer ? 'sales' : 'purchases';
        $party = DB::table($section)->find($id);
        abort_unless($party, 404);
        $foreign = $customer ? 'customer_id' : 'supplier_id';
        $query = DocumentsController::query($table)->where($foreign, $id);
        $due = DB::query()->fromSub(clone $query, 'documents')->whereNull('cancelled_at')
            ->selectRaw('COALESCE(SUM(total - credited - paid), 0) as balance')->value('balance');
        $documents = $query->orderByDesc('date')->orderByDesc('id')->paginate(12);
        return view('party', compact('party', 'section', 'table', 'due', 'documents'));
    }

    public function save(Request $request, ?int $id = null)
    {
        $section = str($request->route()->getName())->before('.')->toString();
        $user = $request->user()->id;
        $expense = $section === 'expenses';
        $rules = ['name' => 'required|string|max:160'];
        $rules += $expense ? [
            'expense_category_id' => 'nullable|exists:expense_categories,id|required_without:new_category',
            'new_category' => 'nullable|string|max:120',
            'date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'amount' => 'required|numeric|decimal:0,2|min:0.01|max:999999999',
            'mode' => 'required|in:cash,upi,card',
            'notes' => 'nullable|string|max:2000',
        ] : [
            'email' => 'nullable|email|max:255', 'phone' => 'nullable|string|max:35',
            'address' => 'nullable|string|max:1000', 'gstin' => 'nullable|string|max:25',
        ];
        $data = $request->validate($rules);
        DB::transaction(function () use ($data, $section, $user, $id, $expense) {
            if ($expense) {
                $category = Arr::pull($data, 'new_category');
                if ($category) {
                    DB::table('expense_categories')->insertOrIgnore(['name' => $category, 'created_at' => now(), 'updated_at' => now()]);
                    $data['expense_category_id'] = DB::table('expense_categories')->where('name', $category)->value('id');
                }
                $data['amount'] = Workspace::minor($data['amount']);
            }
            if ($id) {
                abort_unless(DB::table($section)->where('id', $id)->exists(), 404);
                DB::table($section)->where('id', $id)->update($data + ['updated_at' => now()]);
            } else {
                DB::table($section)->insert($data + ($expense ? ['user_id' => $user] : []) + ['created_at' => now(), 'updated_at' => now()]);
            }
            Workspace::log($user, $id ? 'Record updated' : 'Record added', $data['name']);
        }, 3);
        return back()->with('success', $id ? 'Changes saved.' : 'Record added.');
    }

    public function settings()
    {
        $settings = Workspace::settings();
        $users = User::orderBy('name')->get();
        $activity = DB::table('activity_logs')->join('users', 'users.id', '=', 'activity_logs.user_id')
            ->select('activity_logs.*', 'users.name')->latest('activity_logs.id')->paginate(10);
        return view('settings', compact('settings', 'users', 'activity'));
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'business_name' => 'required|string|max:160', 'email' => 'nullable|email|max:255', 'phone' => 'nullable|string|max:35',
            'address' => 'nullable|string|max:1000', 'gstin' => 'nullable|string|max:25', 'invoice_prefix' => 'required|alpha_dash:ascii|max:12',
            'invoice_note' => 'nullable|string|max:500', 'default_tax' => 'required|numeric|decimal:0,2|between:0,100',
            'logo' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);
        unset($data['logo']);
        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'local');
        }
        $data['default_tax'] = Workspace::minor($data['default_tax']);
        $data['invoice_prefix'] = strtoupper($data['invoice_prefix']);
        DB::transaction(function () use ($data, $request) {
            DB::table('settings')->where('id', 1)->update($data + ['updated_at' => now()]);
            Workspace::log($request->user()->id, 'Settings updated', $data['business_name']);
        }, 3);
        return back()->with('success', 'Settings saved.');
    }

    public function addUser(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:160', 'email' => 'required|email|max:255|unique:users',
            'password' => 'required|string|min:10|max:72|confirmed', 'role' => ['required', Rule::in(['admin', 'staff'])],
        ]);
        DB::transaction(function () use ($data, $request) {
            User::create($data);
            Workspace::log($request->user()->id, 'User added', $data['email']);
        }, 3);
        return back()->with('success', 'User added.');
    }

    public function backup(Request $request)
    {
        $connection = config('database.connections.mysql');
        abort_unless(DB::getDefaultConnection() === 'mysql', 400);
        $path = tempnam(storage_path('app/private'), 'database-');
        $environment = ['MYSQL_PWD' => (string) $connection['password']];
        if (PHP_OS_FAMILY === 'Windows' && ($systemRoot = getenv('SystemRoot'))) {
            $environment['SystemRoot'] = $systemRoot;
        }
        try {
            $process = new Process([
                config('database.dump_binary'),
                '--host='.$connection['host'], '--port='.$connection['port'], '--user='.$connection['username'],
                '--single-transaction', '--no-tablespaces', '--result-file='.$path, '--databases', $connection['database'],
            ], null, $environment);
            $process->setTimeout(90)->mustRun();
        } catch (\RuntimeException $exception) {
            unlink($path);
            report($exception);
            return back()->withErrors(['backup' => 'Database export failed. Check the configured mysqldump executable and database permissions.']);
        }
        Workspace::log($request->user()->id, 'Database exported', $connection['database']);
        return response()->download($path, 'munim360-'.now()->format('Y-m-d-His').'.sql', ['Content-Type' => 'application/sql'])
            ->deleteFileAfterSend();
    }

    private function totals(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $dates = [$start->toDateString(), $end->toDateString()];
        $sales = DB::table('sales')->whereBetween('date', $dates)->whereNull('cancelled_at');
        $saleTotals = (clone $sales)->selectRaw('COALESCE(SUM(total),0) as total, COALESCE(SUM(tax),0) as tax')->first();
        $cost = DB::table('sale_items')->whereIn('sale_id', (clone $sales)->select('id'))
            ->selectRaw('COALESCE(SUM(ROUND(unit_cost * quantity / 1000)),0) as cost')->value('cost');
        $returns = DB::table('returns')->join('return_items', 'return_items.return_id', '=', 'returns.id')
            ->join('sale_items', 'sale_items.id', '=', 'return_items.document_item_id')
            ->where('document_type', 'sales')->whereBetween('returns.date', $dates)
            ->selectRaw('COALESCE(SUM(return_items.total),0) as total, COALESCE(SUM(return_items.tax),0) as tax, COALESCE(SUM(CASE WHEN sellable THEN ROUND(sale_items.unit_cost * return_items.quantity / 1000) ELSE 0 END),0) as cost')->first();
        $purchases = DB::table('purchases')->whereBetween('date', $dates)->whereNull('cancelled_at')->sum('total')
            - DB::table('returns')->where('document_type', 'purchases')->whereBetween('date', $dates)->sum('total');
        $salesTotal = $saleTotals->total - $returns->total;
        $profit = $salesTotal - $saleTotals->tax + $returns->tax - $cost + $returns->cost;
        $expenses = (int) DB::table('expenses')->whereBetween('date', $dates)->sum('amount');
        return ['sales' => $salesTotal, 'purchases' => $purchases, 'profit' => $profit, 'expenses' => $expenses, 'net' => $profit - $expenses];
    }

    private function chart(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $series = [];
        $dates = [$start->toDateString(), $end->toDateString()];
        foreach (['sales', 'purchases'] as $table) {
            $documents = DB::table($table)->whereNull('cancelled_at')->whereBetween('date', $dates)
                ->selectRaw('date, SUM(total) as total')->groupBy('date')->pluck('total', 'date');
            $credits = DB::table('returns')->where('document_type', $table)->whereBetween('date', $dates)
                ->selectRaw('date, SUM(total) as total')->groupBy('date')->pluck('total', 'date');
            $buckets = [];
            $step = max(1, (int) ceil(($start->diffInDays($end) + 1) / 12));
            for ($day = $start, $index = 0; $day <= $end; $day = $day->addDay(), $index++) {
                $bucket = $start->addDays(intdiv($index, $step) * $step)->format('d M');
                $date = $day->toDateString();
                $buckets[$bucket] = ($buckets[$bucket] ?? 0) + (($documents[$date] ?? 0) - ($credits[$date] ?? 0)) / 100;
            }
            $series[] = ['name' => ucfirst($table), 'data' => array_values($buckets)];
        }
        return ['labels' => array_keys($buckets), 'series' => $series];
    }
}
