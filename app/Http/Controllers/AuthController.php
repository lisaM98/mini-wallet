<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'name'=>'required|string|max:255',
                'email'=>'required|email|unique:users,email',
                'password'=>'required|min:8|confirmed',
                'currency'=>'required|string|size:3'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();

            $user = User::create([
                'name'=>$validated['name'],
                'email'=>$validated['email'],
                'password'=>Hash::make($validated['password']),
            ]);

            $wallet = Wallet::create([
                'user_id' => $user->id,
                'currency' => strtoupper($validated['currency']),
                'balance' => 0
            ]);

            $token = JWTAuth::fromUser($user);
            
            return response()->json([
                'message' => 'User registered successfully',
                'user'=>$user,
                'wallet'=>$wallet,
                'token'=>$token
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function login(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email'    => 'required|email',
                'password' => 'required'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Validation failed',
                    'errors'  => $validator->errors()
                ], 422);
            }

            if (!$token = auth('api')->attempt($validator->validated())) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Invalid email or password'
                ], 401);
            }

            return response()->json([
                'status' => 'success',
                'token'  => $token,
                'user'   => auth('api')->user()
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function me(){
        $user = auth('api')->user();

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Token is missing or invalid.'
            ], 401);
        }

        return response()->json([
            'status' => 'success',
            'user' => $user
        ]);
    }
    public function logout()
    {
        try {
            auth('api')->logout();

            return response()->json([
                'status'  => 'success',
                'message' => 'Logged out successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Failed to logout'
            ], 500);
        }
    }
}

