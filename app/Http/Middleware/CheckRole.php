<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (!$user || !$user->role) {
            abort(403, 'Unauthorized');
        }
        foreach ($roles as $role) {
            if (strtolower($user->role) === strtolower($role)) {
                return $next($request);
            }
        }
        abort(403, 'Unauthorized - insufficient role');
    }
}
