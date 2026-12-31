<?php

namespace App\Http\Controllers;

use App\Services\HomePage;
use Illuminate\Support\Facades\Auth;

class HomeController extends Controller
{
    public function index(HomePage $homePage)
    {
        $user = Auth::user();

        if (!$user) {
            return redirect()->route('login');
        }

        return redirect()->intended($homePage->addressFor($user));
    }
}
