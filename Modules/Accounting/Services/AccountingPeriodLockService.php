<?php

namespace Modules\Accounting\Services;

/**
 * Kept for existing callers: closed period rules live in LedgerService.
 */
class AccountingPeriodLockService
{
    public function isLocked(int $businessId, $operationDate): bool
    {
        return LedgerService::isLocked($businessId, $operationDate);
    }

    public function assertUnlocked(int $businessId, $operationDate): void
    {
        LedgerService::assertOpen($businessId, $operationDate);
    }
}
