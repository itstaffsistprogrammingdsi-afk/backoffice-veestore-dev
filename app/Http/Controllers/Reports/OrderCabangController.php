<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\StoreOrder;
use App\Services\StockReservationService;
use App\Services\StoreOrderNotifier;
use App\Services\StoreOrderReservationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OrderCabangController extends Controller
{
    private const VALID_STATUSES = [
        'draft',
        'requested',
        'approved',
        'rejected',
        'processing',
        'shipped',

        'cancelled',
        'packing',
        'partial_approved',
        'received',
        'partial_received',
    ];

    private const STATUS_LABELS = [
        'draft' => 'Draft',
        'requested' => 'Diminta',
        'approved' => 'Disetujui',
        'partial_approved' => 'Disetujui sebagian',
        'rejected' => 'Ditolak',
        'processing' => 'Diproses',
        'packing' => 'Dikemas',
        'shipped' => 'Dikirim',
        'received' => 'Diterima',
        'partial_received' => 'Diterima sebagian',
        'cancelled' => 'Dibatalkan',
    ];

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $status = $request->has('status')
            ? strtolower(trim((string) $request->query('status', '')))
            : '';

        if ($status !== '' && ! in_array($status, self::VALID_STATUSES, true)) {
            $status = '';
        }

        $from = $request->query('from') ?: null;
        $to = $request->query('to') ?: null;

        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $dateExpression = 'COALESCE(date, requested_at::date, created_at::date)';

        $orders = StoreOrder::with(['store:id,name', 'warehouse:id,name'])
            ->whereRaw("COALESCE(order_number, '') NOT LIKE 'TRF-%'")
            ->withSum('details', 'requested_qty')
            ->withSum('details', 'approved_qty')
            ->withSum('details', 'received_qty')
            ->when($q !== '', function ($qq) use ($q) {
                $qq->where('order_number', 'ILIKE', "%{$q}%");
            })
            ->when($status !== '', function ($qq) use ($status) {
                $qq->where('status', $status);
            })
            ->when($from, fn ($qq) => $qq->whereRaw("{$dateExpression} >= ?", [$from]))
            ->when($to, fn ($qq) => $qq->whereRaw("{$dateExpression} <= ?", [$to]))
            ->orderByDesc('created_at')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (StoreOrder $order): array => [
                'id' => (string) $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'status_label' => self::STATUS_LABELS[$order->status] ?? $order->status,
                'date' => optional($order->date)->toDateString(),
                'created_at' => optional($order->created_at)->toIso8601String(),
                'store' => $order->store ? [
                    'id' => (string) $order->store->id,
                    'name' => $order->store->name,
                ] : null,
                'warehouse' => $order->warehouse ? [
                    'id' => (string) $order->warehouse->id,
                    'name' => $order->warehouse->name,
                ] : null,
                'requested_qty' => (int) ($order->details_sum_requested_qty ?? 0),
                'approved_qty' => (int) ($order->details_sum_approved_qty ?? 0),
                'received_qty' => (int) ($order->details_sum_received_qty ?? 0),
            ]);

        $stores = DB::table('stores')->orderBy('name')->get(['id', 'name']);

        return Inertia::render('Reports/OrderCabang', [
            'orders' => $orders,
            'stores' => $stores,
            'statuses' => self::VALID_STATUSES,
            'filters' => [
                'q' => $q,
                'status' => $status,
                'from' => $from,
                'to' => $to,
            ],
            'urls' => [
                'index' => route('reports.order-cabang.index'),
                'show' => route('reports.order-cabang.show', ['order' => '__ID__']),
                'approval' => route('operations.store-orders.index'),
                'receive' => route('reports.order-cabang.receive', ['order' => '__ID__']),
                'request' => route('reports.order-cabang.request', ['order' => '__ID__']),
            ],
        ]);
    }

    public function show(StoreOrder $order)
    {
        $this->ensureNotTransfer($order);

        $order->load([
            'store:id,name',
            'warehouse:id,name',
            'details' => function ($q) {
                $q->select(
                    'id',
                    'store_order_id',
                    'product_id',
                    'product_price_id',
                    'product_price',
                    'requested_qty',
                    'approved_qty',
                    'received_qty',
                    'note'
                );
            },
            'details.product:id,name',
        ]);

        $productIds = $order->details
            ->pluck('product_id')
            ->filter(fn ($x) => is_string($x) && Str::isUuid($x))
            ->unique()
            ->values()
            ->all();

        $productImages = collect();

        if (! empty($productIds) && Schema::hasTable('product_images')) {
            $productImages = DB::table('product_images')
                ->select('product_id', 'image_url')
                ->whereIn('product_id', $productIds)
                ->where('is_main', true)
                ->where('status_active', 'active')
                ->get()
                ->keyBy('product_id');
        }

        return response()->json([
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'status_label' => self::STATUS_LABELS[$order->status] ?? $order->status,
            'date' => optional($order->date)->toDateString(),
            'store_id' => $order->store_id,
            'warehouse_id' => $order->warehouse_id,
            'store' => $order->store ? [
                'id' => $order->store->id,
                'name' => $order->store->name,
            ] : null,
            'warehouse' => $order->warehouse ? [
                'id' => $order->warehouse->id,
                'name' => $order->warehouse->name,
            ] : null,
            'details' => $order->details->map(function ($d) use ($productImages) {
                $imageUrl = optional($productImages->get($d->product_id))->image_url;

                return [
                    'id' => $d->id,
                    'product_id' => $d->product_id,
                    'product_price_id' => $d->product_price_id,
                    'product_price' => $d->product_price,
                    'requested_qty' => (int) $d->requested_qty,
                    'approved_qty' => (int) ($d->approved_qty ?? 0),
                    'received_qty' => (int) ($d->received_qty ?? 0),
                    'note' => $d->note,
                    'warehouse_id' => null,
                    'detail_warehouse_id' => null,
                    'product' => $d->relationLoaded('product') && $d->product
                        ? [
                            'id' => $d->product->id,
                            'name' => $d->product->name,
                            'image_url' => $imageUrl,
                        ]
                        : null,
                    'detail_warehouse' => null,
                ];
            })->values(),
        ]);
    }

    public function requestSubmit(StoreOrder $order, StoreOrderNotifier $notifier, StoreOrderReservationService $reservations)
    {
        $this->ensureNotTransfer($order);

        if (! $order->isEditable()) {
            return back()->withErrors(['status' => 'Order tidak bisa di-request.']);
        }

        $order->update([
            'status' => 'requested',
            'requested_at' => now(),
        ]);

        $notifier->requested($order->fresh(['store', 'warehouse']));

        $reservations->reserve($order->fresh(['details']));

        return back()->with('success', 'Pesanan dikirim untuk persetujuan.');
    }

    public function stockByWarehouse(Request $request)
    {
        $warehouseId = (string) $request->query('warehouse_id', '');

        if (! Str::isUuid($warehouseId)) {
            return response()->json([
                'warehouse_id' => null,
                'warehouse_name' => null,
                'stocks' => [],
                'stock_details' => [],
            ]);
        }

        $warehouse = DB::table('warehouses')
            ->where('id', $warehouseId)
            ->whereNull('deleted_at')
            ->first(['id', 'name']);

        if (! $warehouse) {
            return response()->json([
                'warehouse_id' => null,
                'warehouse_name' => null,
                'stocks' => [],
                'stock_details' => [],
            ]);
        }

        $uuidIds = collect(explode(',', (string) $request->query('product_ids', '')))
            ->map(fn ($x) => trim($x))
            ->filter(fn ($x) => $x !== '' && Str::isUuid($x))
            ->values()
            ->all();

        $stockData = $this->getStockDataByProduct($warehouse->id, $uuidIds);

        return response()->json([
            'warehouse_id' => $warehouse->id,
            'warehouse_name' => $warehouse->name,
            'stocks' => $stockData['stocks'],
            'stock_details' => $stockData['details'],
        ]);
    }

    public function receive(Request $request, StoreOrder $order, StockReservationService $reservations)
    {
        $this->ensureNotTransfer($order);

        $data = $request->validate([
            'received_qty' => ['required', 'array', 'min:1'],
            'received_qty.*' => ['nullable', 'integer', 'min:0'],
        ]);

        $receivedInput = $data['received_qty'];

        DB::transaction(function () use ($order, $receivedInput, $reservations): void {
            $lockedOrder = StoreOrder::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder) {
                throw ValidationException::withMessages([
                    'status' => 'Order tidak ditemukan.',
                ]);
            }

            if (! in_array(strtolower((string) $lockedOrder->status), ['approved', 'partial_approved', 'processing', 'packing', 'shipped', 'partial_received'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Order belum dapat diterima atau sudah selesai diproses.',
                ]);
            }

            $details = $lockedOrder->details()
                ->select(['id', 'product_id', 'approved_qty', 'received_qty'])
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($details->isEmpty()) {
                throw ValidationException::withMessages([
                    'status' => 'Detail order tidak ditemukan.',
                ]);
            }

            foreach (array_keys($receivedInput) as $detailId) {
                if (! $details->has($detailId)) {
                    throw ValidationException::withMessages([
                        'status' => 'Detail penerimaan tidak valid.',
                    ]);
                }
            }

            $receivedByDetail = [];

            foreach ($details as $detail) {
                $received = (int) ($receivedInput[$detail->id] ?? $detail->received_qty ?? 0);

                if ($received > (int) ($detail->approved_qty ?? 0)) {
                    throw ValidationException::withMessages([
                        'status' => 'Qty diterima tidak boleh melebihi qty yang disetujui.',
                    ]);
                }

                $receivedByDetail[(string) $detail->id] = $received;
            }

            foreach ($details as $detail) {
                DB::table('store_order_details')
                    ->where('id', $detail->id)
                    ->update([
                        'received_qty' => $receivedByDetail[(string) $detail->id],
                        'updated_at' => now(),
                    ]);
            }

            $allReceived = $details->every(function ($detail) use ($receivedByDetail): bool {
                $approved = (int) ($detail->approved_qty ?? 0);

                return $approved === 0
                    || $receivedByDetail[(string) $detail->id] >= $approved;
            });

            $lockedOrder->update(['status' => $allReceived ? 'received' : 'partial_received']);
            $reservations->completeStoreOrder((string) $lockedOrder->id);
        });

        return back()->with('success', 'Penerimaan disimpan. Qty dipesan berkurang sesuai qty yang sudah diterima.');
    }

    private function ensureNotTransfer(StoreOrder $order): void
    {
        abort_if(str_starts_with((string) $order->order_number, 'TRF-'), 404);
    }

    private function getStockDataByProduct(string $warehouseId, array $productIds = []): array
    {
        $uuidIds = array_values(array_filter(
            $productIds,
            fn ($x) => is_string($x) && Str::isUuid($x)
        ));

        $bindings = [
            'warehouse_id_stock' => $warehouseId,
        ];

        $whereStock = '';

        if (! empty($uuidIds)) {
            $stockPlaceholders = [];

            foreach ($uuidIds as $i => $uuid) {
                $stockKey = "product_stock_{$i}";
                $stockPlaceholders[] = ":{$stockKey}";
                $bindings[$stockKey] = $uuid;
            }

            $whereStock = ' AND i.product_id IN ('.implode(',', $stockPlaceholders).') ';
        }

        $sql = <<<SQL
SELECT
    i.product_id,

    SUM(
        CASE
            WHEN LOWER(COALESCE(c.status::text, c.name, '')) = 'good'
            THEN 1 ELSE 0
        END
    )::int AS qty_good,

    SUM(
        CASE
            WHEN LOWER(COALESCE(c.status::text, c.name, '')) = 'good_after_repair'
            THEN 1 ELSE 0
        END
    )::int AS qty_good_after_repair,

    SUM(
        CASE
            WHEN LOWER(COALESCE(c.status::text, c.name, '')) = 'bad'
            THEN 1 ELSE 0
        END
    )::int AS qty_bad,

    (
        SUM(
            CASE
                WHEN LOWER(COALESCE(c.status::text, c.name, '')) = 'good'
                THEN 1 ELSE 0
            END
        ) +
        SUM(
            CASE
                WHEN LOWER(COALESCE(c.status::text, c.name, '')) = 'good_after_repair'
                THEN 1 ELSE 0
            END
        )
    )::int AS qty_available_stock

FROM items i
JOIN warehouse_items wi
    ON wi.item_id = i.id
LEFT JOIN item_conditions c
    ON c.id = i.current_condition_id
WHERE wi.warehouse_id = :warehouse_id_stock
  AND i.status = 'warehouse_stock'
  {$whereStock}
GROUP BY
    i.product_id
SQL;

        $rows = DB::select($sql, $bindings);

        // Stok yang sudah di-reservasi lewat tabel stock_reservations
        // (reference_type ecommerce_order maupun store_order) berstatus active.
        $reservedMap = $this->getActiveReservationMap($warehouseId, $uuidIds);

        $stocks = [];
        $details = [];

        foreach ($rows as $row) {
            $productId = (string) $row->product_id;
            $reserved = (int) ($reservedMap[$productId] ?? 0);

            $available = max(0, (int) $row->qty_available_stock - $reserved);

            $stocks[$productId] = $available;

            $details[$productId] = [
                'qty_good' => (int) $row->qty_good,
                'qty_good_after_repair' => (int) $row->qty_good_after_repair,
                'qty_bad' => (int) $row->qty_bad,
                'qty_available_stock' => (int) $row->qty_available_stock,
                'qty_reserved' => $reserved,
                'qty_available_after_order' => $available,
            ];
        }

        foreach ($uuidIds as $productId) {
            if (! array_key_exists($productId, $stocks)) {
                $reserved = (int) ($reservedMap[$productId] ?? 0);

                $stocks[$productId] = 0;

                $details[$productId] = [
                    'qty_good' => 0,
                    'qty_good_after_repair' => 0,
                    'qty_bad' => 0,
                    'qty_available_stock' => 0,
                    'qty_reserved' => $reserved,
                    'qty_available_after_order' => 0,
                ];
            }
        }

        return [
            'stocks' => $stocks,
            'details' => $details,
        ];
    }

    private function getActiveReservationMap(string $warehouseId, array $productIds = []): array
    {
        if (! Schema::hasTable('stock_reservations')) {
            return [];
        }

        return app(StockReservationService::class)
            ->remainingByLocation('warehouse')
            ->get()
            ->filter(function ($row) use ($warehouseId, $productIds): bool {
                return (string) $row->location_id === $warehouseId
                    && (empty($productIds) || in_array((string) $row->product_id, $productIds, true));
            })
            ->pluck('qty_reserved', 'product_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }
}
