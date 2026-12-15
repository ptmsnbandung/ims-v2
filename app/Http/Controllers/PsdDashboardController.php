<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class PsdDashboardController extends Controller
{
    public function index(): View
    {
        $jsonPath = resource_path('data/psd_analytics.json');
        abort_unless(File::exists($jsonPath), 404, 'File psd_analytics.json belum tersedia.');

        $analytics = json_decode(File::get($jsonPath), true);

        return view('psd.dashboard', [
            'analytics' => $analytics,
        ]);
    }
}
