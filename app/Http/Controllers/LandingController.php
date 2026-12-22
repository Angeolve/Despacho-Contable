<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function __invoke(): View
    {
        $publications = Service::query()->where('is_active', true)->orderBy('id')->get();

        return view('welcome', [
            'calculator' => $publications->firstWhere('code', Service::TAX_CALCULATOR),
            'individualServices' => $publications->filter(fn (Service $service) => $service->publication_type === Service::INDIVIDUAL && $service->code !== Service::TAX_CALCULATOR),
            'packages' => $publications->filter(fn (Service $service) => $service->publication_type === Service::PACKAGE),
            'hasProvisionalPrices' => $publications->contains(fn (Service $service) => $service->price_provisional),
        ]);
    }
}
