<?php

namespace Modules\Expense\Entities;

use Illuminate\Database\Eloquent\Model;

class ExpenseReceiptHash extends Model
{
    public $timestamps = false;

    protected $fillable = ['company_id', 'expense_claim_id', 'hash'];
}
