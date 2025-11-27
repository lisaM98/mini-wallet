<?php 
namespace App\Services;
use App\Models\Wallet;
use App\Models\User;
use App\Models\Transaction;
use App\Models\ExchangeRate;
class CurrencyConverter
{
    // convert $amount from $fromCurrency to $toCurrency
    public static function convert(float $amount, string $from, string $to): float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);
        if($from === $to) return round($amount,6);

        // try direct rate
        $rate = ExchangeRate::where('base', $from)->where('target', $to)->first();
        if($rate) return round($amount * $rate->rate, 6);

        // try inverse
        $inv = ExchangeRate::where('base',$to)->where('target',$from)->first();
        if($inv) return round($amount / $inv->rate, 6);

        // As fallback, convert via USD
        $via1 = ExchangeRate::where('base',$from)->where('target','USD')->first();
        $via2 = ExchangeRate::where('base','USD')->where('target',$to)->first();
        if($via1 && $via2){
            return round($amount * $via1->rate * $via2->rate, 6);
        }

        throw new \Exception("Exchange rate not found for {$from} to {$to}");
    }
}
