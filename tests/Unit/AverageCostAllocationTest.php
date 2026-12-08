<?php

namespace Tests\Unit;

use App\Utils\TransactionUtil;
use PHPUnit\Framework\TestCase;

class AverageCostAllocationTest extends TestCase
{
    public function test_average_cost_splits_quantity_by_stock_on_hand(): void
    {
        $util = new TransactionUtil();
        $rows = [
            $this->line(1, 10, 4),
            $this->line(2, 30, 8),
        ];

        $result = $util->allocateStockQuantities($rows, 10, 'avco');

        $this->assertEqualsWithDelta(0.0, $result['remaining'], 0.0001);
        $this->assertEqualsWithDelta(2.5, $result['allocations'][0]['quantity'], 0.0001);
        $this->assertEqualsWithDelta(7.5, $result['allocations'][1]['quantity'], 0.0001);
        $this->assertEqualsWithDelta(70.0, $this->cost($result['allocations']), 0.0001);
        $this->assertEqualsWithDelta(7.0, $this->cost($result['allocations']) / 10, 0.0001);
    }

    public function test_average_cost_uses_every_available_line_when_stock_is_insufficient(): void
    {
        $util = new TransactionUtil();
        $rows = [
            $this->line(1, 10, 5),
            $this->line(2, 10, 15),
        ];

        $result = $util->allocateStockQuantities($rows, 25, 'avco');

        $this->assertEqualsWithDelta(5.0, $result['remaining'], 0.0001);
        $this->assertEqualsWithDelta(10.0, $result['allocations'][0]['quantity'], 0.0001);
        $this->assertEqualsWithDelta(10.0, $result['allocations'][1]['quantity'], 0.0001);
        $this->assertEqualsWithDelta(10.0, $this->cost($result['allocations']) / 20, 0.0001);
    }

    public function test_fifo_and_lifo_still_consume_a_single_purchase_line_first(): void
    {
        $util = new TransactionUtil();
        $oldest_first = [
            $this->line(1, 10, 5),
            $this->line(2, 10, 15),
        ];
        $newest_first = [
            $this->line(2, 10, 15),
            $this->line(1, 10, 5),
        ];

        $fifo = $util->allocateStockQuantities($oldest_first, 10, 'fifo');
        $lifo = $util->allocateStockQuantities($newest_first, 10, 'lifo');

        $this->assertEqualsWithDelta(10.0, $fifo['allocations'][0]['quantity'], 0.0001);
        $this->assertCount(1, $fifo['allocations']);
        $this->assertEqualsWithDelta(50.0, $this->cost($fifo['allocations']), 0.0001);

        $this->assertEqualsWithDelta(10.0, $lifo['allocations'][0]['quantity'], 0.0001);
        $this->assertCount(1, $lifo['allocations']);
        $this->assertEqualsWithDelta(150.0, $this->cost($lifo['allocations']), 0.0001);
    }

    public function test_uneven_average_split_keeps_the_sold_quantity(): void
    {
        $util = new TransactionUtil();
        $rows = [
            $this->line(1, 1, 10),
            $this->line(2, 1, 20),
            $this->line(3, 1, 30),
        ];

        $result = $util->allocateStockQuantities($rows, 1, 'avco');
        $allocated = 0.0;
        foreach ($result['allocations'] as $allocation) {
            $allocated += $allocation['quantity'];
        }

        $this->assertEqualsWithDelta(1.0, $allocated, 0.0001);
        $this->assertEqualsWithDelta(0.0, $result['remaining'], 0.0001);
        $this->assertEqualsWithDelta(20.0, $this->cost($result['allocations']), 0.01);
    }

    private function line($id, $quantity, $price)
    {
        return (object) [
            'purchase_lines_id' => $id,
            'quantity_available' => $quantity,
            'price' => $price,
        ];
    }

    private function cost(array $allocations)
    {
        $cost = 0.0;
        foreach ($allocations as $allocation) {
            $cost += $allocation['quantity'] * $allocation['row']->price;
        }

        return $cost;
    }
}
