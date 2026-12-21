<?php

namespace App\Exceptions;

/**
 * A refused table order operation. $reason is the key of lang/table_orders.php and the code that the apps read.
 */
class TableOrderException extends \Exception
{
    public $reason;

    public $status;

    public $order;

    public function __construct($reason, $status = 409, $order = null)
    {
        parent::__construct(__('table_orders.'.$reason));
        $this->reason = $reason;
        $this->status = $status;
        $this->order = $order;
    }
}
