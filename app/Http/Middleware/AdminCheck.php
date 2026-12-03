<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminCheck
{
    
    public function handle(Request $request, Closure $next)
    {
        $id=$request->user()->id;
        $isAdmin=DB::table('roles')
            ->where('user_id', $id)
            ->where('name', 'admin')
            ->exists();
        if($isAdmin){
            return $next($request);
        }
        return response([
            "message"=>"Kamu tidak memiliki akses",
        ],403);
        
    }
}
