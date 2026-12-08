<?php

namespace Modules\Accounting\Exceptions;

/**
 * Thrown when a ledger change would fall in a closed (locked) accounting period.
 * The message is user readable.
 */
class PeriodLockedException extends \RuntimeException
{
}
