<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the signed-in landing page.
     */
    public function __invoke(): View
    {
        return view('dashboard');
    }
}
