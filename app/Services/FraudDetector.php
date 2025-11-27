<?php 
namespace App\Services;

use Carbon\Carbon;
use App\Models\Wallet;
use App\Models\User;
use App\Models\Transaction;
use App\Models\FraudAlert;
class FraudDetector
{
    public static function check(int $userId, float $amount, string $direction = 'debit')
    {
        $user = User::find($userId);
        $wallet = $user->wallet;
        $dailyLimit = config('wallet.daily_limit', 10000); // in wallet currency
        $highValueThreshold = config('wallet.high_value_threshold', 2000);
        $highValueWindowMinutes = 60;
        $highValueCountLimit = 3;

        $today = Carbon::now()->startOfDay();
        $dailyTotal = Transaction::where('wallet_id', $wallet->id)
            ->where('type', 'debit')
            ->where('created_at','>=',$today)
            ->sum('amount_converted');

        if($direction === 'debit' && bcadd($dailyTotal, $amount, 6) > $dailyLimit){
            FraudAlert::create([
                'user_id'=>$userId,
                'reason'=>'daily_limit_exceeded',
                'details'=>['daily_total'=>$dailyTotal,'attempt'=>$amount,'limit'=>$dailyLimit]
            ]);
            abort(422, 'Daily transaction limit exceeded');
        }

        $since = Carbon::now()->subMinutes($highValueWindowMinutes);
        $countHigh = Transaction::where('wallet_id',$wallet->id)
            ->where('type','debit')
            ->where('amount_converted','>=',$highValueThreshold)
            ->where('created_at','>=',$since)
            ->count();

        if($amount >= $highValueThreshold && $countHigh + 1 >= $highValueCountLimit){
            FraudAlert::create([
                'user_id'=>$userId,
                'reason'=>'rapid_high_value_tx',
                'details'=>['count'=>$countHigh+1,'window_minutes'=>$highValueWindowMinutes]
            ]);
            abort(403, 'Suspicious activity detected — contact support');
        }

        return true;
    }
}
