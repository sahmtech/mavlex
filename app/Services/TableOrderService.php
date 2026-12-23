<?php

namespace App\Services;

use App\Contact;
use App\Exceptions\TableOrderException;
use App\Restaurant\ResTable;
use App\Restaurant\TableOrder;
use App\Restaurant\TableOrderLine;
use App\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Restaurant table orders. Every change locks the order row, so two devices working on the same table
 * cannot lose each other's items, and the totals are always calculated here from the lines.
 */
class TableOrderService
{
    private $socket;

    public function __construct(SocketService $socket)
    {
        $this->socket = $socket;
    }

    public function openOrders(User $user, $location_id)
    {
        $this->checkLocation($user, $location_id);

        return TableOrder::where('business_id', $user->business_id)
            ->where('location_id', $location_id)
            ->where('status', 'open')
            ->with(['lines', 'table', 'waiter', 'creator'])
            ->orderByDesc('id')
            ->get();
    }

    public function find(User $user, $id)
    {
        $order = TableOrder::where('business_id', $user->business_id)->find($id);
        if (empty($order)) {
            throw new TableOrderException('not_found', 404);
        }
        $this->checkLocation($user, $order->location_id);

        return $order;
    }

    public function create(User $user, array $data)
    {
        $stored = $this->byUuid($user, $data['uuid']);
        if (! empty($stored)) {
            return $stored;
        }

        $table = ResTable::where('business_id', $user->business_id)
            ->where('location_id', $data['location_id'])
            ->find($data['table_id']);
        if (empty($table)) {
            throw new TableOrderException('table_not_found', 422);
        }
        $this->checkLocation($user, $table->location_id);

        if (! empty($data['contact_id'])
            && ! Contact::where('business_id', $user->business_id)->where('id', $data['contact_id'])->exists()) {
            throw new TableOrderException('contact_not_found', 422);
        }

        try {
            return DB::transaction(function () use ($user, $data, $table) {
                $order = TableOrder::create([
                    'uuid' => $data['uuid'],
                    'business_id' => $user->business_id,
                    'location_id' => $table->location_id,
                    'res_table_id' => $table->id,
                    'open_table_key' => $table->id,
                    'order_no' => $this->nextNumber($table->location_id),
                    'status' => 'open',
                    'source' => $data['source'],
                    'contact_id' => $data['contact_id'] ?? null,
                    'waiter_id' => $data['source'] === 'waiter' ? $user->id : null,
                    'notes' => $data['notes'] ?? null,
                    'version' => 0,
                    'created_by' => $user->id,
                ]);
                $added = $this->storeLines($order, $user, $data['lines']);

                return $this->changed($order, $user, 'created', ['lines' => $added]);
            }, 3);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            // Another request was faster: the same one sent twice, or another device on the same table
            $stored = $this->byUuid($user, $data['uuid']);
            if (! empty($stored)) {
                return $stored;
            }
            $open = TableOrder::where('open_table_key', $table->id)->first();
            if (empty($open)) {
                throw $e;
            }
            throw new TableOrderException('table_has_order', 409, $open);
        }
    }

    public function addLines(User $user, $id, array $lines, $notes = null)
    {
        return $this->change($user, $id, function (TableOrder $order) use ($user, $lines, $notes) {
            $known = $order->lines()->whereIn('uuid', array_column($lines, 'uuid'))->pluck('uuid')->all();
            $new = array_values(array_filter($lines, function ($line) use ($known) {
                return ! in_array($line['uuid'], $known, true);
            }));
            if (empty($new)) {
                return $order;
            }
            $this->checkEditable($order);

            if (! is_null($notes)) {
                $order->notes = $notes;
            }
            $added = $this->storeLines($order, $user, $new);

            return $this->changed($order, $user, 'lines_added', ['lines' => $added]);
        });
    }

    /** Removes an item with its add-ons; the order is cancelled with its last item */
    public function removeLine(User $user, $id, $line_uuid)
    {
        return $this->change($user, $id, function (TableOrder $order) use ($user, $line_uuid) {
            $line = $order->lines()->where('uuid', $line_uuid)->first();
            if (empty($line)) {
                throw new TableOrderException('line_not_found', 404);
            }
            if (! empty($line->cancelled_at)) {
                return $order;
            }
            if (! empty($line->billed_at)) {
                throw new TableOrderException('line_billed', 409, $order);
            }
            $this->checkEditable($order);

            $removed = $order->lines()->whereNull('cancelled_at')
                ->where(function ($q) use ($line) {
                    $q->where('id', $line->id)->orWhere('parent_line_id', $line->id);
                })->pluck('uuid')->all();
            TableOrderLine::where('table_order_id', $order->id)->whereIn('uuid', $removed)
                ->update(['cancelled_at' => now(), 'cancelled_by' => $user->id]);

            if (! $this->unpaid($order)->whereNull('parent_line_id')->exists()) {
                $this->closeAs($order, $user, 'cancelled');
            }

            return $this->changed($order, $user, 'line_removed', ['lines' => $removed]);
        });
    }

    public function take(User $user, $id)
    {
        return $this->change($user, $id, function (TableOrder $order) use ($user) {
            if ($order->status !== 'open') {
                throw new TableOrderException('closed', 409, $order);
            }
            if ($order->waiter_id == $user->id) {
                return $order;
            }
            if (! empty($order->waiter_id)) {
                throw new TableOrderException('taken', 409, $order);
            }
            $order->waiter_id = $user->id;

            return $this->changed($order, $user, 'taken');
        });
    }

    /** Items cannot be added or removed while a cashier is taking the payment */
    public function startCheckout(User $user, $id)
    {
        return $this->change($user, $id, function (TableOrder $order) use ($user) {
            if ($order->status !== 'open') {
                throw new TableOrderException('closed', 409, $order);
            }
            if ($order->isInCheckout() && $order->checkout_by != $user->id) {
                throw new TableOrderException('in_checkout', 409, $order);
            }
            $order->checkout_by = $user->id;
            $order->checkout_at = now();

            return $this->changed($order, $user, 'checkout_started');
        });
    }

    public function stopCheckout(User $user, $id)
    {
        return $this->change($user, $id, function (TableOrder $order) use ($user) {
            if ($order->status !== 'open' || empty($order->checkout_at)) {
                return $order;
            }
            if ($order->isInCheckout() && $order->checkout_by != $user->id) {
                throw new TableOrderException('in_checkout', 409, $order);
            }
            $order->checkout_by = null;
            $order->checkout_at = null;

            return $this->changed($order, $user, 'checkout_stopped');
        });
    }

    /**
     * Records the invoice that paid $line_uuids. The money was already received, possibly while offline, so
     * this is never refused because of the lock. Items that are not in the invoice stay open on the table.
     */
    public function close(User $user, $id, $invoice_no, array $line_uuids)
    {
        return $this->change($user, $id, function (TableOrder $order) use ($user, $invoice_no, $line_uuids) {
            $lines = $order->lines()->whereIn('uuid', $line_uuids)->get();
            if ($lines->count() !== count(array_unique($line_uuids))) {
                throw new TableOrderException('line_not_found', 422, $order);
            }
            if ($lines->contains(function ($line) use ($invoice_no) {
                return ! empty($line->billed_at) && $line->invoice_no !== $invoice_no;
            })) {
                throw new TableOrderException('already_billed', 409, $order);
            }
            $new = $lines->whereNull('billed_at');
            if ($new->isEmpty()) {
                return $order;
            }

            TableOrderLine::whereIn('id', $new->pluck('id'))->update(['billed_at' => now(), 'invoice_no' => $invoice_no]);
            $order->invoice_no = $invoice_no;
            $order->checkout_by = null;
            $order->checkout_at = null;

            $remaining = $order->status === 'open' ? $this->unpaid($order)->pluck('uuid')->all() : [];
            if (empty($remaining)) {
                $this->closeAs($order, $user, 'paid');
            }

            return $this->changed($order, $user, 'paid', [
                'invoice_no' => $invoice_no,
                'lines' => $new->pluck('uuid')->all(),
                'removed_before_payment' => $new->whereNotNull('cancelled_at')->pluck('uuid')->all(),
                'remaining' => $remaining,
            ]);
        });
    }

    public function cancel(User $user, $id, $reason = null)
    {
        return $this->change($user, $id, function (TableOrder $order) use ($user, $reason) {
            if ($order->status === 'cancelled') {
                return $order;
            }
            if ($order->status !== 'open') {
                throw new TableOrderException('closed', 409, $order);
            }
            if ($order->isInCheckout() && $order->checkout_by != $user->id) {
                throw new TableOrderException('in_checkout', 409, $order);
            }
            $this->unpaid($order)->update(['cancelled_at' => now(), 'cancelled_by' => $user->id]);
            $order->cancel_reason = $reason;
            $this->closeAs($order, $user, 'cancelled');

            return $this->changed($order, $user, 'cancelled', ['reason' => $reason]);
        });
    }

    private function change(User $user, $id, callable $callback)
    {
        $this->find($user, $id);

        return DB::transaction(function () use ($id, $callback) {
            return $callback(TableOrder::lockForUpdate()->findOrFail($id));
        }, 3);
    }

    private function byUuid(User $user, $uuid)
    {
        $order = TableOrder::where('business_id', $user->business_id)->where('uuid', $uuid)->first();
        if (! empty($order)) {
            $this->checkLocation($user, $order->location_id);
        }

        return $order;
    }

    private function checkLocation(User $user, $location_id)
    {
        $permitted = $user->permitted_locations($user->business_id);
        if ($permitted !== 'all' && ! in_array($location_id, $permitted)) {
            throw new TableOrderException('location_denied', 403);
        }
    }

    private function checkEditable(TableOrder $order)
    {
        if ($order->status !== 'open') {
            throw new TableOrderException('closed', 409, $order);
        }
        if ($order->isInCheckout()) {
            throw new TableOrderException('in_checkout', 409, $order);
        }
    }

    private function unpaid(TableOrder $order)
    {
        return TableOrderLine::where('table_order_id', $order->id)->whereNull('cancelled_at')->whereNull('billed_at');
    }

    /** An order that was partly paid before its other items were cancelled is a paid order */
    private function closeAs(TableOrder $order, User $user, $status)
    {
        if ($status === 'cancelled' && $order->lines()->whereNotNull('billed_at')->exists()) {
            $status = 'paid';
        }
        $order->status = $status;
        $order->open_table_key = null;
        $order->checkout_by = null;
        $order->checkout_at = null;
        $order->closed_by = $user->id;
        $order->closed_at = now();
    }

    private function nextNumber($location_id)
    {
        // A single UPDATE takes the lock and returns the number: insert-then-lock deadlocks when several
        // devices order at the same moment
        $increase = function () use ($location_id) {
            return DB::update('UPDATE table_order_counters SET last_no = LAST_INSERT_ID(last_no + 1) WHERE location_id = ?', [$location_id]);
        };
        if (! $increase()) {
            DB::table('table_order_counters')->insertOrIgnore(['location_id' => $location_id, 'last_no' => 0]);
            $increase();
        }

        return (int) DB::selectOne('SELECT LAST_INSERT_ID() AS no')->no;
    }

    private function storeLines(TableOrder $order, User $user, array $lines)
    {
        // The product is taken from the variation: an add-on is the variation of a modifier product
        $variations = DB::table('variations as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $order->business_id)
            ->whereNull('v.deleted_at')
            ->whereIn('v.id', array_column($lines, 'variation_id'))
            ->get(['v.id', 'v.product_id', 'p.name'])
            ->keyBy('id');

        // Items first, so that an add-on finds its item whatever the order they were sent in
        usort($lines, function ($a, $b) {
            return (int) ! empty($a['parent_uuid']) <=> (int) ! empty($b['parent_uuid']);
        });

        $added = [];
        foreach ($lines as $line) {
            $variation = $variations->get($line['variation_id']);
            if (empty($variation)) {
                throw new TableOrderException('product_not_found', 422);
            }
            $parent_id = null;
            if (! empty($line['parent_uuid'])) {
                $parent_id = $this->unpaid($order)->whereNull('parent_line_id')->where('uuid', $line['parent_uuid'])->value('id');
                if (empty($parent_id)) {
                    throw new TableOrderException('parent_not_found', 422);
                }
            }
            TableOrderLine::create([
                'table_order_id' => $order->id,
                'uuid' => $line['uuid'],
                'parent_line_id' => $parent_id,
                'product_id' => $variation->product_id,
                'variation_id' => $variation->id,
                'name' => $line['name'] ?? $variation->name,
                'variation_name' => $line['variation_name'] ?? null,
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'] ?? 0,
                'unit_price_inc_tax' => $line['unit_price_inc_tax'],
                'tax_1' => $line['tax_1'] ?? null,
                'tax_2' => $line['tax_2'] ?? null,
                'tax_total' => $line['tax_total'] ?? null,
                'note' => $line['note'] ?? null,
                'created_by' => $user->id,
            ]);
            $added[] = $line['uuid'];
        }

        return $added;
    }

    /** Recalculates the totals, increases the version, saves and writes the log */
    private function changed(TableOrder $order, User $user, $action, array $details = [])
    {
        // What is still to be paid; for a closed order, what was paid
        $lines = $order->status === 'open'
            ? $this->unpaid($order)->get()
            : $order->lines()->whereNotNull('billed_at')->get();
        $addons = $lines->whereNotNull('parent_line_id');
        $products = $lines->whereNull('parent_line_id');
        $sum = function ($lines) {
            return round($lines->sum(function ($line) {
                return $line->quantity * $line->unit_price_inc_tax;
            }), 4);
        };
        $order->products_count = $products->sum('quantity');
        $order->addons_count = $addons->sum('quantity');
        $order->products_total = $sum($products);
        $order->addons_total = $sum($addons);
        $order->total = $order->products_total + $order->addons_total;
        $order->version = $order->version + 1;
        $order->save();

        DB::table('table_order_logs')->insert([
            'table_order_id' => $order->id,
            'action' => $action,
            'user_id' => $user->id,
            'details' => empty($details) ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);

        $event = ['paid' => 'order.closed', 'cancelled' => 'order.cancelled'][$order->status]
            ?? ($action === 'created' ? 'order.created' : 'order.updated');
        $this->socket->toLocation($order->location_id, $event, [
            'order_id' => $order->id,
            'uuid' => $order->uuid,
            'location_id' => $order->location_id,
            'table_id' => $order->res_table_id,
            'version' => $order->version,
            'status' => $order->status,
            'in_checkout' => $order->isInCheckout(),
            'action' => $action,
            // Who made the change: the apps alert only for changes made by someone else
            'by' => $user->id,
        ]);

        return $order;
    }
}
