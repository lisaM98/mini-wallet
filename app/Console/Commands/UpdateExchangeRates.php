<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use App\Models\ExchangeRate;

class UpdateExchangeRates extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:update-exchange-rates';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $response = Http::get("https://api.exchangerate.host/latest?base=USD"); 
        if (!$response->successful()) {
            $this->error("Failed to fetch exchange rates.");
            return;
        }
        $rates = $response->json()['rates'];
        foreach($rates as $target => $rate) {
            ExchangeRate::updateOrCreate(
                ['base'=>'USD','target'=>$target],
                ['rate'=>$rate, 'updated_at'=>now()]
            );
        }
    }
}
