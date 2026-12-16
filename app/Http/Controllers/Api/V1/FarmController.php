<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\FarmResource;
use Illuminate\Http\Request;

class FarmController extends Controller
{
    public function index(Request $request)
    {
        $farms = $request->user()->farms()
            ->wherePivot('status', 'active')
            ->where('farms.status', 'active')
            ->orderBy('farms.name')
            ->get();

        return FarmResource::collection($farms);
    }
}
