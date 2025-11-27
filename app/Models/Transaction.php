<?php

namespace App\Models;

use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;
    protected $casts = ['meta' => 'array'];
    protected $fillable = [
        'wallet_id','type','amount','currency','amount_converted','balance_after','meta'
    ];
    public function wallet(){ return $this->belongsTo(Wallet::class); }
}
