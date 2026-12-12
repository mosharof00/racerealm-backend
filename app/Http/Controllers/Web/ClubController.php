<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\ClubService;

class ClubController extends Controller
{
    public function __construct(private readonly ClubService $clubService) {}

    public function index(): string
    {
        return 'working';
    }
}
