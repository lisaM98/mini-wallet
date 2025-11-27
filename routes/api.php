<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\WalletController;
/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
//     return $request->user();
// });
// Route::get('/test', function() {
//     return "OK";
// });

Route::post('register', [AuthController::class,'register']);
Route::post('login', [AuthController::class,'login']);
Route::middleware('auth:api')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);
});

Route::middleware(['auth:api','throttle:60,1'])->group(function(){
    Route::get('wallet/balance', [WalletController::class,'balance']);
    Route::post('wallet/add', [WalletController::class,'addFunds']);
    Route::post('wallet/withdraw', [WalletController::class,'withdraw']);
    Route::post('wallet/transfer', [WalletController::class,'transfer']);
    Route::get('transactions', [WalletController::class, 'transactions']);
});



