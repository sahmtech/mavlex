<?php

namespace App\Rules;

use App\Utils\TurnstileUtil;
use Illuminate\Contracts\Validation\Rule;

class Turnstile implements Rule
{
    public function passes($attribute, $value)
    {
        return app(TurnstileUtil::class)->verify($value, request()->ip());
    }

    public function message()
    {
        return __('turnstile.failed');
    }
}
