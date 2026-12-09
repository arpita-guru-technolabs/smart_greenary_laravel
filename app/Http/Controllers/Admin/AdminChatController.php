<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Kreait\Laravel\Firebase\Facades\Firebase;

class AdminChatController extends Controller
{
    public function index()
    {
        return view('admin.chat');
    }

    public function token()
    {
        $admin = auth('admin')->user();

        $token = Firebase::auth()->createCustomToken('admin_' . $admin->id, [
            'role' => 'admin',
        ]);

        return response()->json(['token' => $token->toString()]);
    }
}