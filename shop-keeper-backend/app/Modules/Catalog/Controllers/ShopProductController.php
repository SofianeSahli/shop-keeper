<?php

namespace App\Modules\Catalog\Controllers;

use App\Modules\Catalog\Actions\CreateShopProduct;
use App\Modules\Catalog\Actions\ListLowStockProducts;
use App\Modules\Catalog\Actions\RemoveShopProduct;
use App\Modules\Catalog\Actions\RestoreShopProduct;
use App\Modules\Catalog\Actions\UpdateShopProduct;
use App\Modules\Catalog\Controllers\Requests\CreateShopProductRequest;
use App\Modules\Catalog\Controllers\Requests\ListProductsRequest;
use App\Modules\Catalog\Controllers\Requests\UpdateShopProductRequest;
use App\Modules\Catalog\Controllers\Resources\ShopProductResource;
use App\Modules\Catalog\Models\ShopProduct;
use App\Shared\CurrentShop;
use App\Shared\Errors\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class ShopProductController
{
    public function index(ListProductsRequest $request, CurrentShop $currentShop): AnonymousResourceCollection
    {
        $pageSize = $request->pageSize();
        $showsRemoved = $request->showsRemoved();
        $products = ShopProduct::query()
            ->ofShop($currentShop->shopId)
            ->when($showsRemoved, fn (Builder $query) => $query->whereNotNull('removed_at'), fn (Builder $query) => $query->whereNull('removed_at'))
            ->with('globalProduct.names')
            ->orderBy('compared_name')
            ->orderBy('identity_key')
            ->cursorPaginate($pageSize)
            ->withQueryString();

        return ShopProductResource::collection($products);
    }

    public function lowStock(
        ListProductsRequest $request,
        CurrentShop $currentShop,
        ListLowStockProducts $listLowStockProducts,
    ): AnonymousResourceCollection {
        $pageSize = $request->pageSize();
        $products = $listLowStockProducts->handle($currentShop->shopId, $pageSize);

        return ShopProductResource::collection($products);
    }

    public function store(CreateShopProductRequest $request, CurrentShop $currentShop, CreateShopProduct $createShopProduct): JsonResponse
    {
        $newShopProduct = $request->newShopProduct($currentShop->shopId);
        $created = $createShopProduct->handle($newShopProduct);

        return (new ShopProductResource($created->product))
            ->response()
            ->setStatusCode($created->wasCreated ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function show(string $product, CurrentShop $currentShop): ShopProductResource
    {
        $foundProduct = $this->productOfShop($currentShop, $product);
        Gate::authorize('view', $foundProduct);

        return new ShopProductResource($foundProduct);
    }

    public function update(
        UpdateShopProductRequest $request,
        string $product,
        CurrentShop $currentShop,
        UpdateShopProduct $updateShopProduct,
    ): ShopProductResource {
        $foundProduct = $this->productOfShop($currentShop, $product);
        Gate::authorize('update', $foundProduct);

        $changes = $request->changes();
        $updatedProduct = $updateShopProduct->handle($foundProduct, $changes);

        return new ShopProductResource($updatedProduct);
    }

    public function remove(string $product, CurrentShop $currentShop, RemoveShopProduct $removeShopProduct): ShopProductResource
    {
        $foundProduct = $this->productOfShop($currentShop, $product);
        Gate::authorize('update', $foundProduct);

        $removedProduct = $removeShopProduct->handle($foundProduct);

        return new ShopProductResource($removedProduct);
    }

    public function restore(string $product, CurrentShop $currentShop, RestoreShopProduct $restoreShopProduct): ShopProductResource
    {
        $foundProduct = $this->productOfShop($currentShop, $product);
        Gate::authorize('update', $foundProduct);

        $restoredProduct = $restoreShopProduct->handle($foundProduct);

        return new ShopProductResource($restoredProduct);
    }

    private function productOfShop(CurrentShop $currentShop, string $productId): ShopProduct
    {
        return ShopProduct::query()
            ->ofShop($currentShop->shopId)
            ->whereUuid($productId)
            ->with('globalProduct.names')
            ->first() ?? throw new ApiException('product.not_found', Response::HTTP_NOT_FOUND);
    }
}
