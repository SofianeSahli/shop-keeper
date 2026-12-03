<?php

use Illuminate\Support\Facades\Route;

it('has no route under an operator prefix', function () {
    $operatorRoutes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'operator'));

    expect($operatorRoutes)->toHaveCount(0);
});

it('writes through the catalog module only on shop product routes behind sign-in and a shop', function () {
    $writeMethods = ['POST', 'PATCH', 'PUT', 'DELETE'];
    $catalogWrites = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_contains($route->getActionName(), 'App\\Modules\\Catalog\\'))
        ->filter(fn ($route) => array_intersect($route->methods(), $writeMethods) !== []);

    expect($catalogWrites)->not->toBeEmpty();

    foreach ($catalogWrites as $route) {
        expect($route->getActionName())->toContain('ShopProductController');
        expect($route->gatherMiddleware())->toContain('auth:sanctum');
    }
});
