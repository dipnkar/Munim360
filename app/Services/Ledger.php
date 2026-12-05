<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Ledger
{
    public function record(string $table, array $data, int $user): int
    {
        return DB::transaction(function () use ($table, $data, $user) {
            $settings = DB::table('settings')->lockForUpdate()->find(1);
            $existing = DB::table($table)->where('request_id', $data['request_id'])->first();
            if ($existing) {
                abort_unless((int) $existing->user_id === $user, 409);
                return $existing->id;
            }

            $sale = $table === 'sales';
            $partyField = $sale ? 'customer_id' : 'supplier_id';
            $partyId = $data[$partyField] ?? null;
            $party = $partyId ? DB::table($sale ? 'customers' : 'suppliers')->find($partyId) : null;
            $productIds = array_column($data['items'], 'product_id');
            $products = DB::table('products')->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $items = [];

            foreach ($data['items'] as $line) {
                $product = $products[$line['product_id']];
                $quantity = Workspace::minor($line['quantity'], 1000);
                if ($sale && (!$product->active || $product->stock < $quantity)) {
                    $this->invalid('items', "Insufficient available stock for {$product->name}.");
                }
                $price = $sale ? (int) $product->selling_price : Workspace::minor($line['unit_price']);
                $items[] = [
                    'product_id' => $product->id, 'name' => $product->name, 'sku' => $product->sku,
                    'unit' => $product->unit, 'quantity' => $quantity, 'unit_price' => $price,
                    'unit_cost' => $sale ? (int) $product->purchase_price : $price,
                    'tax_rate' => isset($data['tax_override']) ? Workspace::minor($data['tax_override']) : (int) $product->tax_rate,
                    'subtotal' => Workspace::proportion($price, $quantity, 1000),
                ];
            }

            $subtotal = array_sum(array_column($items, 'subtotal'));
            $discount = Workspace::minor($data['discount'] ?? 0);
            if ($discount > $subtotal) {
                $this->invalid('discount', 'The discount exceeds the subtotal.');
            }

            $runningSubtotal = 0;
            $allocated = 0;
            $tax = 0;
            foreach ($items as &$item) {
                $runningSubtotal += $item['subtotal'];
                $runningDiscount = Workspace::proportion($discount, $runningSubtotal, $subtotal);
                $item['discount'] = $runningDiscount - $allocated;
                $allocated = $runningDiscount;
                $net = $item['subtotal'] - $item['discount'];
                $item['tax'] = Workspace::proportion($net, $item['tax_rate'], 10000);
                $item['total'] = $net + $item['tax'];
                $tax += $item['tax'];
            }
            unset($item);

            $total = $subtotal - $discount + $tax;
            $mode = $data['mode'];
            $paid = isset($data['paid']) ? Workspace::minor($data['paid']) : ($mode === 'credit' ? 0 : $total);
            if ($paid > $total || ($mode === 'credit' && $paid > 0)) {
                $this->invalid('paid', 'Enter a valid payment for the selected payment method.');
            }
            if ($paid < $total && !$partyId) {
                $this->invalid($partyField, 'Select a customer or supplier to record an outstanding balance.');
            }

            $id = DB::table($table)->insertGetId([
                'request_id' => $data['request_id'], $partyField => $partyId, 'user_id' => $user,
                'date' => $data['date'], 'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
                'party_snapshot' => $party ? json_encode((array) $party, JSON_THROW_ON_ERROR) : null,
                'business_snapshot' => $sale ? json_encode((array) $settings, JSON_THROW_ON_ERROR) : null,
                'subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax, 'total' => $total,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $number = ($sale ? $settings->invoice_prefix : 'PUR').'-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
            DB::table($table)->where('id', $id)->update(['number' => $number]);
            [$itemsTable, $foreignKey] = $this->itemsTable($table);
            foreach ($items as $item) {
                DB::table($itemsTable)->insert($item + [$foreignKey => $id]);
                $product = $products[$item['product_id']];
                $this->move($product, $sale ? -$item['quantity'] : $item['quantity'], $sale ? 'sale' : 'purchase', $user, $number);
            }
            if ($paid > 0) {
                $this->insertPayment($table, $id, $data['request_id'], $data['date'], $mode, $paid, $user);
            }
            Workspace::log($user, $sale ? 'Sale created' : 'Purchase recorded', $number);

            return $id;
        }, 3);
    }

    public function document(string $table, int $id, bool $lock = false): object
    {
        $document = DB::table($table)->when($lock, fn ($query) => $query->lockForUpdate())->find($id);
        abort_unless($document, 404);
        [$itemsTable, $foreignKey] = $this->itemsTable($table);
        $document->items = DB::table($itemsTable)->where($foreignKey, $id)->orderBy('id')->get();
        $document->payments = $this->related('payments', $table, $id)->orderBy('id')->get();
        $document->returns = $this->related('returns', $table, $id)->orderBy('id')->get();
        $document->returnedItems = DB::table('return_items')->whereIn('return_id', $document->returns->pluck('id'))
            ->selectRaw('document_item_id, SUM(quantity) as quantity, SUM(total) as total, SUM(tax) as tax')
            ->groupBy('document_item_id')->get()->keyBy('document_item_id');
        $document->paid = (int) $document->payments->sum('amount');
        $document->credited = (int) $document->returns->sum('total');
        $document->due = $document->cancelled_at ? 0 : $document->total - $document->credited - $document->paid;
        $document->party = json_decode($document->party_snapshot ?? 'null');
        $document->business = json_decode($document->business_snapshot ?? 'null') ?? Workspace::settings();

        return $document;
    }

    public function pay(string $table, int $id, array $data, int $user): void
    {
        DB::transaction(function () use ($table, $id, $data, $user) {
            $record = $this->document($table, $id, true);
            if ($record->payments->contains('request_id', $data['request_id'])) {
                return;
            }
            $amount = Workspace::minor($data['amount']);
            if ($record->cancelled_at || $amount > $record->due) {
                $this->invalid('amount', 'The payment exceeds the outstanding balance.');
            }
            $this->insertPayment($table, $id, $data['request_id'], today()->toDateString(), $data['mode'], $amount, $user);
            Workspace::log($user, 'Payment recorded', $record->number);
        }, 3);
    }

    public function returnItems(string $table, int $id, array $data, int $user): void
    {
        DB::transaction(function () use ($table, $id, $data, $user) {
            $record = $this->document($table, $id, true);
            if ($record->returns->contains('request_id', $data['request_id'])) {
                return;
            }
            if ($record->cancelled_at) {
                $this->invalid('items', 'This document has been cancelled.');
            }

            $sale = $table === 'sales';
            $items = $record->items->keyBy('id');
            $products = DB::table('products')->whereIn('id', $items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $returns = [];
            $total = 0;
            foreach ($data['items'] as $line) {
                $quantity = Workspace::minor($line['quantity'] ?? 0, 1000);
                if ($quantity === 0) {
                    continue;
                }
                $item = $items->get($line['id']);
                $previous = $record->returnedItems->get($line['id']);
                $cumulative = $quantity + ($previous->quantity ?? 0);
                if (!$item || $cumulative > $item->quantity) {
                    $this->invalid('items', 'A return quantity exceeds the remaining quantity.');
                }
                $sellable = $sale && !empty($line['sellable']);
                $product = $products[$item->product_id];
                $credit = Workspace::proportion($item->total, $cumulative, $item->quantity) - ($previous->total ?? 0);
                $tax = Workspace::proportion($item->tax, $cumulative, $item->quantity) - ($previous->tax ?? 0);
                $total += $credit;
                if (!$sale || $sellable) {
                    $this->move($product, $sale ? $quantity : -$quantity, $sale ? 'sale return' : 'purchase return', $user, $record->number);
                }
                $returns[] = [
                    'document_item_id' => $item->id, 'product_id' => $product->id, 'quantity' => $quantity,
                    'total' => $credit, 'tax' => $tax, 'sellable' => $sellable,
                ];
            }
            if (!$returns) {
                $this->invalid('items', 'Enter a quantity for at least one item.');
            }
            $returnId = DB::table('returns')->insertGetId([
                'document_type' => $table, 'document_id' => $id, 'request_id' => $data['request_id'], 'user_id' => $user,
                'date' => today(), 'total' => $total, 'notes' => $data['notes'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('return_items')->insert(array_map(fn ($item) => $item + ['return_id' => $returnId], $returns));
            $refund = max(0, $total - $record->due);
            if ($refund) {
                $this->insertPayment($table, $id, $data['request_id'], today()->toDateString(), $data['mode'], -$refund, $user);
            }
            Workspace::log($user, 'Return recorded', $record->number);
        }, 3);
    }

    public function cancel(string $table, int $id, int $user): void
    {
        DB::transaction(function () use ($table, $id, $user) {
            $record = $this->document($table, $id, true);
            if ($record->cancelled_at) {
                return;
            }
            if ($record->paid > 0 || $record->returns->isNotEmpty()) {
                $this->invalid('cancel', 'Use a return for documents with payments or existing returns.');
            }
            $sale = $table === 'sales';
            $products = DB::table('products')->whereIn('id', $record->items->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($record->items as $item) {
                $this->move($products[$item->product_id], $sale ? $item->quantity : -$item->quantity, $sale ? 'sale cancelled' : 'purchase cancelled', $user, $record->number);
            }
            DB::table($table)->where('id', $id)->update(['cancelled_at' => now(), 'updated_at' => now()]);
            Workspace::log($user, 'Document cancelled', $record->number);
        }, 3);
    }

    public function move(object $product, int $change, string $kind, int $user, ?string $reference = null, ?string $notes = null): void
    {
        $balance = $product->stock + $change;
        if ($balance < 0) {
            $this->invalid('quantity', "This movement would leave {$product->name} with negative stock.");
        }
        DB::table('products')->where('id', $product->id)->update(['stock' => $balance, 'updated_at' => now()]);
        DB::table('stock_movements')->insert([
            'product_id' => $product->id, 'user_id' => $user, 'kind' => $kind, 'quantity' => $change, 'balance' => $balance,
            'reference' => $reference, 'notes' => $notes, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function itemsTable(string $table): array
    {
        return $table === 'sales' ? ['sale_items', 'sale_id'] : ['purchase_items', 'purchase_id'];
    }

    private function related(string $relation, string $table, int $id)
    {
        return DB::table($relation)->where('document_type', $table)->where('document_id', $id);
    }

    private function insertPayment(string $table, int $id, string $key, string $date, string $mode, int $amount, int $user): void
    {
        DB::table('payments')->insert([
            'document_type' => $table, 'document_id' => $id, 'request_id' => $key,
            'user_id' => $user, 'date' => $date, 'mode' => $mode, 'amount' => $amount,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
