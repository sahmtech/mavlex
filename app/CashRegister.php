<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class CashRegister extends Model
{
    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'denominations' => 'array',
    ];

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = ['id'];

    /**
     * Get the Cash registers transactions.
     */
    public function cash_register_transactions()
    {
        return $this->hasMany(\App\CashRegisterTransaction::class);
    }

    /**
     * Shift open datetime. Falls back to the first linked sale when the
     * register itself was saved without an open time.
     */
    public static function openTimeExpression()
    {
        return "COALESCE(cash_registers.created_at, (SELECT MIN(t.transaction_date) FROM cash_register_transactions crt INNER JOIN transactions t ON t.id = crt.transaction_id WHERE crt.cash_register_id = cash_registers.id AND t.transaction_date IS NOT NULL))";
    }
}
