<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Services\PlanService;
class PlanController extends Controller {public function index(PlanService $plans){return response()->json($plans->catalog());}}
