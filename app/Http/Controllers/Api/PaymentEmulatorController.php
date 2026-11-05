<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class PaymentEmulatorController extends Controller
{
    public function verify(Request $request)
    {
        return response()->json([
            'success' => 0,
            'error' => 'Проверка покупок Google Play пока не настроена',
        ], 501);
    }
}
