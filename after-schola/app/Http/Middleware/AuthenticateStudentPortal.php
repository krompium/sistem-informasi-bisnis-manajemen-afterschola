<?php

namespace App\Http\Middleware;

use App\Models\StudentPortalToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Authenticates isolated Student Portal bearer tokens (never accepted by Sanctum user routes). */
class AuthenticateStudentPortal
{
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();
        if (! $bearer || ! str_starts_with($bearer, 'std_')) {
            return response()->json(['message' => 'Silakan masuk dengan Kode Siswa dan PIN.'], 401);
        }

        $hash = hash('sha256', $bearer);
        $token = StudentPortalToken::where('token_hash', $hash)
            ->where('expires_at', '>', now())
            ->with('student')
            ->first();

        if (! $token || ! $token->student || ! $token->student->pin_enabled) {
            return response()->json(['message' => 'Sesi portal siswa tidak valid atau telah berakhir.'], 401);
        }

        $token->update(['last_used_at' => now()]);
        $request->attributes->set('student_portal_student', $token->student);
        $request->attributes->set('student_portal_token', $token);

        return $next($request);
    }
}
