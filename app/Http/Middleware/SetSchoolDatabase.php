<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class SetSchoolDatabase
{
    public function handle(Request $request, Closure $next): Response
    {
        // Receive school code from React request header
        if ($request->is('api/admission/payment/callback')) {
            return $next($request);
        }
        $school = strtoupper(trim(
            $request->header('X-School-Code', '')
        ));
        $allowedSchools = ['SACS', 'HSCS', 'JPS', 'STCS'];

        if (!in_array($school, $allowedSchools, true)) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid or missing school code',
            ], 400);
        }

        if (!config("database.connections.{$school}")) {
            return response()->json([
                'status' => false,
                'message' => 'School database not configured',
            ], 400);
        }

        // Switch Laravel default database connection
        DB::setDefaultConnection($school);
        $request->attributes->set('school_code', $school);

        return $next($request);
    }
}