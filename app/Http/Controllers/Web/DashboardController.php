<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Web\DashboardService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(DashboardService $service): Response
    {
        return Inertia::render('dashboard', [
            'stats' => $service->getDashboardData(),
        ]);
    }
}
