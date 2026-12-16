<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInfRequest;
use App\Models\Inf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A company's INFs; the actions live in CompanyFormController. */
class CompanyInfController extends CompanyFormController
{
    protected const KIND = 'inf';

    public function show(Request $request, Inf $inf): JsonResponse
    {
        return $this->showForm($request, $inf);
    }

    public function store(StoreInfRequest $request): JsonResponse
    {
        return $this->storeForm($request);
    }

    public function update(StoreInfRequest $request, Inf $inf): JsonResponse
    {
        return $this->updateForm($request, $inf);
    }

    public function destroy(Request $request, Inf $inf): JsonResponse
    {
        return $this->destroyForm($request, $inf);
    }

    public function duplicate(Request $request, Inf $inf): JsonResponse
    {
        return $this->duplicateForm($request, $inf);
    }

    public function requestEditAccess(Request $request, Inf $inf): JsonResponse
    {
        return $this->requestEditAccessForm($request, $inf);
    }
}
