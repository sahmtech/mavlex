<?php

namespace Modules\Connector\Http\Controllers\Api;

use App\Exceptions\TableOrderException;
use App\Restaurant\TableOrder;
use App\Services\TableOrderService;
use Illuminate\Http\Request;

/**
 * @group Table orders
 * @authenticated
 *
 * Orders of the restaurant tables, shared by the waiter, cashier and kitchen apps.
 * A refused operation returns {"error": {"code", "message"}, "data": the current order or null}.
 */
class TableOrderController extends ApiController
{
    private $service;

    public function __construct(TableOrderService $service)
    {
        parent::__construct();
        $this->service = $service;
    }

    public function index(Request $request)
    {
        $data = $request->validate(['location_id' => 'required|integer']);

        return $this->run(function () use ($request, $data) {
            return $this->service->openOrders($this->cashierUser($request), $data['location_id'])
                ->map(function ($order) {
                    return $this->format($order);
                })->values();
        });
    }

    public function show(Request $request, $id)
    {
        return $this->run(function () use ($request, $id) {
            return $this->service->find($this->cashierUser($request), $id);
        });
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'uuid' => 'required|uuid',
            'location_id' => 'required|integer',
            'table_id' => 'required|integer',
            'source' => 'required|in:waiter,cashier',
            'contact_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:2000',
        ] + $this->lineRules());

        return $this->run(function () use ($request, $data) {
            return $this->service->create($this->cashierUser($request), $data);
        });
    }

    public function addLines(Request $request, $id)
    {
        $data = $request->validate(['notes' => 'nullable|string|max:2000'] + $this->lineRules());

        return $this->run(function () use ($request, $id, $data) {
            return $this->service->addLines($this->cashierUser($request), $id, $data['lines'], $data['notes'] ?? null);
        });
    }

    public function removeLine(Request $request, $id, $line)
    {
        return $this->run(function () use ($request, $id, $line) {
            return $this->service->removeLine($this->cashierUser($request), $id, $line);
        });
    }

    public function take(Request $request, $id)
    {
        return $this->run(function () use ($request, $id) {
            return $this->service->take($this->cashierUser($request), $id);
        });
    }

    public function startCheckout(Request $request, $id)
    {
        return $this->run(function () use ($request, $id) {
            return $this->service->startCheckout($this->cashierUser($request), $id);
        });
    }

    public function stopCheckout(Request $request, $id)
    {
        return $this->run(function () use ($request, $id) {
            return $this->service->stopCheckout($this->cashierUser($request), $id);
        });
    }

    public function close(Request $request, $id)
    {
        $data = $request->validate([
            'invoice_no' => 'required|string|max:191',
            'line_uuids' => 'required|array|min:1',
            'line_uuids.*' => 'required|uuid',
        ]);

        return $this->run(function () use ($request, $id, $data) {
            return $this->service->close($this->cashierUser($request), $id, $data['invoice_no'], $data['line_uuids']);
        });
    }

    public function cancel(Request $request, $id)
    {
        $data = $request->validate(['reason' => 'nullable|string|max:500']);

        return $this->run(function () use ($request, $id, $data) {
            return $this->service->cancel($this->cashierUser($request), $id, $data['reason'] ?? null);
        });
    }

    private function lineRules()
    {
        return [
            'lines' => 'required|array|min:1|max:300',
            'lines.*.uuid' => 'required|uuid|distinct',
            'lines.*.parent_uuid' => 'nullable|uuid',
            'lines.*.variation_id' => 'required|integer',
            'lines.*.name' => 'nullable|string|max:191',
            'lines.*.variation_name' => 'nullable|string|max:191',
            'lines.*.quantity' => 'required|numeric|gt:0|max:100000',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
            'lines.*.unit_price_inc_tax' => 'required|numeric|min:0',
            'lines.*.tax_1' => 'nullable|numeric|min:0',
            'lines.*.tax_2' => 'nullable|numeric|min:0',
            'lines.*.tax_total' => 'nullable|numeric|min:0',
            'lines.*.note' => 'nullable|string|max:500',
        ];
    }

    private function run(callable $callback)
    {
        try {
            $result = $callback();

            return response()->json(['data' => $result instanceof TableOrder ? $this->format($result->fresh()) : $result]);
        } catch (TableOrderException $e) {
            return response()->json([
                'error' => ['code' => $e->reason, 'message' => $e->getMessage()],
                'data' => empty($e->order) ? null : $this->format($e->order->fresh()),
            ], $e->status);
        }
    }

    private function format(TableOrder $order)
    {
        $order->loadMissing(['lines', 'table', 'waiter', 'creator']);
        $name = function ($user) {
            return empty($user) ? null : trim($user->first_name.' '.$user->last_name);
        };
        $date = function ($value) {
            return empty($value) ? null : $value->format('Y-m-d H:i:s');
        };
        $uuids = $order->lines->pluck('uuid', 'id');

        return [
            'id' => $order->id,
            'uuid' => $order->uuid,
            'order_no' => $order->order_no,
            'version' => $order->version,
            'location_id' => $order->location_id,
            'table_id' => $order->res_table_id,
            'table_name' => optional($order->table)->name,
            'status' => $order->status,
            'in_checkout' => $order->isInCheckout(),
            'checkout_by' => $order->isInCheckout() ? $order->checkout_by : null,
            'source' => $order->source,
            'contact_id' => $order->contact_id,
            'waiter_id' => $order->waiter_id,
            'waiter_name' => $name($order->waiter),
            'created_by' => $order->created_by,
            'created_by_name' => $name($order->creator),
            'notes' => $order->notes,
            'products_count' => (float) $order->products_count,
            'addons_count' => (float) $order->addons_count,
            'products_total' => (float) $order->products_total,
            'addons_total' => (float) $order->addons_total,
            'total' => (float) $order->total,
            'invoice_no' => $order->invoice_no,
            'cancel_reason' => $order->cancel_reason,
            'created_at' => $date($order->created_at),
            'closed_at' => $date($order->closed_at),
            'lines' => $order->lines->whereNull('cancelled_at')->map(function ($line) use ($uuids) {
                return [
                    'uuid' => $line->uuid,
                    'parent_uuid' => empty($line->parent_line_id) ? null : $uuids->get($line->parent_line_id),
                    'product_id' => $line->product_id,
                    'variation_id' => $line->variation_id,
                    'name' => $line->name,
                    'variation_name' => $line->variation_name,
                    'quantity' => (float) $line->quantity,
                    'unit_price' => (float) $line->unit_price,
                    'unit_price_inc_tax' => (float) $line->unit_price_inc_tax,
                    'tax_1' => is_null($line->tax_1) ? null : (float) $line->tax_1,
                    'tax_2' => is_null($line->tax_2) ? null : (float) $line->tax_2,
                    'tax_total' => is_null($line->tax_total) ? null : (float) $line->tax_total,
                    'note' => $line->note,
                    'kitchen_status' => $line->kitchen_status,
                    'billed' => ! empty($line->billed_at),
                    'invoice_no' => $line->invoice_no,
                ];
            })->values(),
        ];
    }
}
