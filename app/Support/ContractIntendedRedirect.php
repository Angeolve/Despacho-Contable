<?php

namespace App\Support;

use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use App\Services\CommerceGate;
use Illuminate\Http\Request;

class ContractIntendedRedirect
{
    public static function pull(Request $request, User $user): ?string
    {
        $intended = $request->session()->pull('url.intended');
        if (! is_string($intended) || $user->role?->name !== Role::CLIENTE
            || ! $user->hasVerifiedEmail() || ! app(CommerceGate::class)->allows($user)) {
            return null;
        }
        $parts = parse_url($intended);
        if ($parts === false || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ($parts['host'] ?? '') !== $request->getHost()
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || ! preg_match('~^/contratar/([a-z0-9_\-]+)$~D', $parts['path'] ?? '', $matches)) {
            return null;
        }
        $service = Service::query()->where('code', $matches[1])->where('is_active', true)
            ->where('price_type', Service::FIXED)->first();

        return $service ? route('client.contracts.summary', $service->code) : null;
    }
}
