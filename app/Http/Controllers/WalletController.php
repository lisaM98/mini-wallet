<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Wallet;
use App\Models\User;
use App\Models\Transaction;
use App\Services\CurrencyConverter;
use App\Services\FraudDetector;
use Illuminate\Support\Facades\Validator;

class WalletController extends Controller
{
    public function balance()
    {
        try {
            $user = auth('api')->user();

            if (!$user || !$user->wallet) {
                return response()->json([
                    'message' => 'Wallet not found',
                ], 404);
            }

            return response()->json([
                'balance'  => $user->wallet->balance,
                'currency' => $user->wallet->currency
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Something went wrong',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    public function addFunds(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'amount'   => 'required|numeric|min:0.01',
                'currency' => 'required|string|size:3'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors'  => $validator->errors(),
                    'message' => 'Validation failed'
                ], 422);
            }

            $v = $validator->validated();
            $user = auth('api')->user();
            $wallet = $user->wallet;

            $amountConverted = CurrencyConverter::convert(
                $v['amount'],
                $v['currency'],
                $wallet->currency
            );

            FraudDetector::check($user->id, $amountConverted, 'credit');

            DB::transaction(function () use ($wallet, $v, $amountConverted) {
                $w = Wallet::where('id', $wallet->id)->lockForUpdate()->first();

                $w->balance = bcadd($w->balance, $amountConverted, 6);
                $w->save();

                Transaction::create([
                    'wallet_id'        => $w->id,
                    'type'             => 'credit',
                    'amount'           => $v['amount'],
                    'currency'         => strtoupper($v['currency']),
                    'amount_converted' => $amountConverted,
                    'balance_after'    => $w->balance,
                    'meta'             => ['source' => 'add_funds']
                ]);
            });

            return response()->json([
                'message' => 'Money added successfully',
                'success' => true
            ]);

        } catch (\Exception $e) {

            return response()->json([
                'message' => 'Transaction failed',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    public function withdraw(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'amount'   => 'required|numeric|min:0.01',
                'currency' => 'required|string|size:3',
            ],[
                'amount.required' => 'Amount is required',
                'amount.numeric'  => 'Amount must be a number',
                'amount.min'      => 'Amount must be at least 0.01',

                'currency.required' => 'Currency is required',
                'currency.string'   => 'Currency must be a string',
                'currency.size'     => 'Currency must be a 3-letter code',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors'  => $validator->errors()
                ], 422);
            }

            $v = $validator->validated();

            $user = auth('api')->user();
            $wallet = $user->wallet;

            $amountConverted = CurrencyConverter::convert(
                $v['amount'], 
                $v['currency'], 
                $wallet->currency
            );

            FraudDetector::check($user->id, $amountConverted, 'debit');


            DB::transaction(function() use ($wallet, $v, $amountConverted){

                $w = Wallet::where('id', $wallet->id)->lockForUpdate()->first();

                if (bccomp($w->balance, $amountConverted, 6) === -1) {
                    throw new \Exception('Insufficient funds');
                }

                $w->balance = bcsub($w->balance, $amountConverted, 6);
                $w->save();

                Transaction::create([
                    'wallet_id'        => $w->id,
                    'type'             => 'debit',
                    'amount'           => $v['amount'],
                    'currency'         => strtoupper($v['currency']),
                    'amount_converted' => $amountConverted,
                    'balance_after'    => $w->balance,
                    'meta'             => ['destination' => 'withdraw'],
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Withdrawal successful'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function transfer(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'to_email' => 'required|email',
                'amount'   => 'required|numeric|min:0.01',
                'currency' => 'required|string|size:3',
                'note'     => 'nullable|string|max:255'
            ],[
                'to_email.required' => 'Recipient email is required',
                'to_email.email'    => 'Recipient email must be valid',

                'amount.required' => 'Amount is required',
                'amount.numeric'  => 'Amount must be numeric',
                'amount.min'      => 'Amount must be at least 0.01',

                'currency.required' => 'Currency is required',
                'currency.string'   => 'Currency must be a valid string',
                'currency.size'     => 'Currency must be a 3-letter code',

                'note.string' => 'Note must be a string',
                'note.max'    => 'Note cannot exceed 255 characters'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors'  => $validator->errors()
                ], 422);
            }

            $v = $validator->validated();

            // ---------------- BUSINESS LOGIC ----------------

            $fromUser = auth('api')->user();
            $toUser   = User::where('email', $v['to_email'])->first();
            if (!$toUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Recipient not found'
                ], 404);
            }

            if ($toUser->id === $fromUser->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot transfer to your own account'
                ], 422);
            }

            $fromWallet = $fromUser->wallet;
            $toWallet   = $toUser->wallet;

            $amountConvertedFrom = CurrencyConverter::convert(
                $v['amount'],
                $v['currency'],
                $fromWallet->currency
            );

            $amountConvertedTo = CurrencyConverter::convert(
                $v['amount'],
                $v['currency'],
                $toWallet->currency
            );

            FraudDetector::check($fromUser->id, $amountConvertedFrom, 'debit');

            // ---------------- ATOMIC TRANSACTION ----------------

            DB::transaction(function() use ($fromWallet, $toWallet, $amountConvertedFrom, $amountConvertedTo, $v, $fromUser, $toUser) {

                $fw = Wallet::where('id', $fromWallet->id)->lockForUpdate()->first();
                $tw = Wallet::where('id', $toWallet->id)->lockForUpdate()->first();

                if (bccomp($fw->balance, $amountConvertedFrom, 6) === -1) {
                    throw new \Exception('Insufficient funds');
                }

                $fw->balance = bcsub($fw->balance, $amountConvertedFrom, 6);
                $fw->save();

                $tw->balance = bcadd($tw->balance, $amountConvertedTo, 6);
                $tw->save();

                Transaction::create([
                    'wallet_id'        => $fw->id,
                    'type'             => 'debit',
                    'amount'           => $v['amount'],
                    'currency'         => strtoupper($v['currency']),
                    'amount_converted' => $amountConvertedFrom,
                    'balance_after'    => $fw->balance,
                    'meta'             => [
                        'to_user_id' => $toUser->id,
                        'note'       => $v['note'] ?? null
                    ]
                ]);

                Transaction::create([
                    'wallet_id'        => $tw->id,
                    'type'             => 'credit',
                    'amount'           => $v['amount'],
                    'currency'         => strtoupper($v['currency']),
                    'amount_converted' => $amountConvertedTo,
                    'balance_after'    => $tw->balance,
                    'meta'             => [
                        'from_user_id' => $fromUser->id,
                        'note'         => $v['note'] ?? null
                    ]
                ]);
            });


            // ---------------- SUCCESS RESPONSE ----------------
            return response()->json([
                'success' => true,
                'message' => 'Transfer completed successfully'
            ]);


        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function transactions(Request $request){
        $wallet = auth('api')->user()->wallet;
        $q = Transaction::where('wallet_id',$wallet->id)->orderBy('created_at','desc');
        $perPage = $request->get('per_page', 20);
        return response()->json($q->paginate($perPage));
    }
}

