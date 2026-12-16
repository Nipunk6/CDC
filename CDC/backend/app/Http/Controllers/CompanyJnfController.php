<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJnfRequest;
use App\Models\Jnf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A company's JNFs; the actions live in CompanyFormController. */
class CompanyJnfController extends CompanyFormController
{
    protected const KIND = 'jnf';

    public function show(Request $request, Jnf $jnf): JsonResponse
    {
        return $this->showForm($request, $jnf);
    }

    public function store(StoreJnfRequest $request): JsonResponse
    {
        return $this->storeForm($request);
    }

    public function update(StoreJnfRequest $request, Jnf $jnf): JsonResponse
    {
        return $this->updateForm($request, $jnf);
    }

    public function destroy(Request $request, Jnf $jnf): JsonResponse
    {
        return $this->destroyForm($request, $jnf);
    }

    public function duplicate(Request $request, Jnf $jnf): JsonResponse
    {
        return $this->duplicateForm($request, $jnf);
    }

    public function requestEditAccess(Request $request, Jnf $jnf): JsonResponse
    {
        return $this->requestEditAccessForm($request, $jnf);
    }
}
